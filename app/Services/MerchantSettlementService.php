<?php

namespace App\Services;

use App\Helpers\SettingHelper;
use App\Models\GatewayTransaction;
use App\Models\User;
use App\Models\UserTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MerchantSettlementService
{
    /**
     * Calculate platform charges and net merchant settlement amount.
     */
    public function calculateCharges(int $amountKobo, bool $isVirtualAccount = false): array
    {
        $grossNgn = round(max(0, $amountKobo) / 100, 2);

        if ($isVirtualAccount) {
            $fixedFee = (float) SettingHelper::get(SettingHelper::VIRTUAL_ACCOUNT_FIXED_FEE, 0);
            $percentageFee = (float) SettingHelper::get(SettingHelper::VIRTUAL_ACCOUNT_PERCENTAGE_FEE, 0);

            // Fall back to gateway payment fees if virtual account fees are not separately configured
            if ($fixedFee <= 0 && $percentageFee <= 0) {
                $fixedFee = (float) SettingHelper::get(SettingHelper::GATEWAY_PAYMENT_FIXED_FEE, 0);
                $percentageFee = (float) SettingHelper::get(SettingHelper::GATEWAY_PAYMENT_PERCENTAGE_FEE, 0);
            }
        } else {
            $fixedFee = (float) SettingHelper::get(SettingHelper::GATEWAY_PAYMENT_FIXED_FEE, 0);
            $percentageFee = (float) SettingHelper::get(SettingHelper::GATEWAY_PAYMENT_PERCENTAGE_FEE, 0);
        }

        $chargeNgn = $grossNgn > 0 ? (float) getTotalFee($grossNgn, $fixedFee, $percentageFee) : 0.0;
        $chargeNgn = round(min($grossNgn, max(0, $chargeNgn)), 2);
        $chargeKobo = (int) round($chargeNgn * 100);

        $netNgn = round(max(0, $grossNgn - $chargeNgn), 2);
        $netKobo = max(0, $amountKobo - $chargeKobo);

        return [
            'gross_ngn' => $grossNgn,
            'charge_ngn' => $chargeNgn,
            'charge_kobo' => $chargeKobo,
            'net_ngn' => $netNgn,
            'net_kobo' => $netKobo,
        ];
    }

    /**
     * Debit platform charges FIRST, then credit only the net amount to the merchant's wallet.
     * Runs atomically inside a DB transaction with row-level locking and idempotency protection.
     */
    public function creditMerchantAfterCharges(
        GatewayTransaction $tx,
        bool $isVirtualAccount = false,
        ?string $customSourceLabel = null
    ): array {
        return DB::transaction(function () use ($tx, $isVirtualAccount, $customSourceLabel) {
            $lockedTx = GatewayTransaction::where('id', $tx->id)->lockForUpdate()->first();
            if (!$lockedTx) {
                return ['credited' => false, 'reason' => 'Transaction not found'];
            }

            // Idempotency guard: prevent double-crediting the same transaction reference
            $alreadyCredited = UserTransaction::query()
                ->where('user_id', $lockedTx->merchant_id)
                ->where('reference', $lockedTx->reference)
                ->where('type', UserTransaction::TYPE_CREDIT)
                ->exists();

            if ($alreadyCredited) {
                return ['credited' => false, 'reason' => 'Already credited'];
            }

            $merchant = User::where('id', $lockedTx->merchant_id)->lockForUpdate()->first();
            if (!$merchant) {
                return ['credited' => false, 'reason' => 'Merchant not found'];
            }

            $grossNgn = round($lockedTx->amount / 100, 2);

            // Step 1: Ensure platform charge is calculated and saved on the transaction
            $chargeKobo = (int) ($lockedTx->fee ?? 0);
            if ($chargeKobo <= 0 && $lockedTx->amount > 0) {
                $calc = $this->calculateCharges((int) $lockedTx->amount, $isVirtualAccount);
                $chargeKobo = $calc['charge_kobo'];
                if ($chargeKobo > 0) {
                    $lockedTx->update(['fee' => $chargeKobo]);
                }
            }

            $chargeNgn = round($chargeKobo / 100, 2);

            // Step 2: Debit platform charge BEFORE crediting the merchant
            // If charge_mode is 'customer', the customer already paid the fee on top of the gross amount.
            // Otherwise ('merchant' or default), deduct the charge from the settlement amount first.
            $merchantPaysCharge = ($lockedTx->charge_mode ?? 'merchant') !== 'customer';
            $deductedChargeNgn = $merchantPaysCharge ? round(min($grossNgn, max(0, $chargeNgn)), 2) : 0.0;
            $netCreditNgn = round(max(0, $grossNgn - $deductedChargeNgn), 2);

            // Record the platform charge debit first (audit trail)
            if ($deductedChargeNgn > 0) {
                $merchant->transactions()->create([
                    'amount' => $deductedChargeNgn,
                    'type' => UserTransaction::TYPE_DEBIT,
                    'status' => UserTransaction::STATUS_SUCCESSFUL,
                    'source' => UserTransaction::SOURCE_BANK_TRANSFER,
                    'message' => ($isVirtualAccount ? 'Virtual account charge deducted: ' : 'Gateway payment charge deducted: ')
                        . '₦' . number_format($deductedChargeNgn, 2),
                    'reference' => $lockedTx->reference . '_fee',
                    'fee' => $deductedChargeNgn,
                ]);
            }

            // Step 3: Credit ONLY the net amount (after charges) to the merchant's wallet
            if ($netCreditNgn > 0) {
                $merchant->increment('wallet_balance', $netCreditNgn);
            }

            $label = $customSourceLabel ?: ($isVirtualAccount ? 'Virtual account payment settled' : 'Gateway payment settled');
            $creditMessage = $deductedChargeNgn > 0
                ? "{$label}: ₦" . number_format($netCreditNgn, 2)
                    . ' (Gross: ₦' . number_format($grossNgn, 2)
                    . ', Charge: ₦' . number_format($deductedChargeNgn, 2) . ')'
                : "{$label}: ₦" . number_format($netCreditNgn, 2);

            $merchant->transactions()->create([
                'amount' => $netCreditNgn,
                'type' => UserTransaction::TYPE_CREDIT,
                'status' => UserTransaction::STATUS_SUCCESSFUL,
                'source' => UserTransaction::SOURCE_BANK_TRANSFER,
                'message' => $creditMessage,
                'reference' => $lockedTx->reference,
                'fee' => $deductedChargeNgn,
            ]);

            Log::info('Merchant credited after deducting platform charges', [
                'tx_id' => $lockedTx->id,
                'reference' => $lockedTx->reference,
                'merchant_id' => $merchant->id,
                'gross_ngn' => $grossNgn,
                'charge_deducted_ngn' => $deductedChargeNgn,
                'net_credited_ngn' => $netCreditNgn,
                'charge_mode' => $lockedTx->charge_mode ?? 'merchant',
            ]);

            return [
                'credited' => true,
                'gross_ngn' => $grossNgn,
                'charge_ngn' => $deductedChargeNgn,
                'net_ngn' => $netCreditNgn,
            ];
        });
    }
}

