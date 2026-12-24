<?php

namespace App\Http\Controllers;

use App\Models\GatewayTransaction;
use App\Models\User;
use App\Models\UserVirtualAccount;
use App\Models\VirtualAccount;
use App\Services\GatewayWebhookService;
use App\Services\MerchantSettlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class HopePsbWebhookController extends Controller
{
    public function handle(
        Request $request,
        GatewayWebhookService $webhooks,
        MerchantSettlementService $settlementService
    ) {
        $raw = $request->all();

        Log::info('HopePSB webhook incoming', [
            'payload' => $raw,
            'ip' => $request->ip(),
        ]);

        $data = is_array($raw['data'] ?? null) ? $raw['data'] : $raw;

        $flow = strtolower(trim((string) ($data['flow'] ?? $raw['flow'] ?? 'credit')));
        if ($flow !== '' && $flow !== 'credit') {
            Log::info('HopePSB webhook ignored non-credit flow', ['flow' => $flow]);
            return response()->json(['status' => 'ignored', 'message' => 'Non-credit transaction'], 200);
        }

        $accountNo = trim((string) (
            $data['account']
            ?? $raw['account']
            ?? $data['accountNumber']
            ?? $raw['accountNumber']
            ?? ''
        ));

        $amountRaw = $data['amount'] ?? $raw['amount'] ?? 0;
        $amountNgn = (float) $amountRaw;
        $amountKobo = (int) round($amountNgn * 100);

        $reference = trim((string) ($data['reference'] ?? $raw['reference'] ?? ''));
        $txId = trim((string) ($data['id'] ?? $raw['id'] ?? ''));
        $senderName = trim((string) ($data['sender'] ?? $raw['sender'] ?? 'Bank Transfer'));
        $senderBank = trim((string) ($data['senderBank'] ?? $raw['senderBank'] ?? ''));
        $narration = trim((string) ($data['narration'] ?? $raw['narration'] ?? ''));

        if ($accountNo === '' || $amountKobo <= 0) {
            Log::warning('HopePSB webhook missing account or invalid amount', [
                'account' => $accountNo,
                'amount' => $amountRaw,
            ]);
            return response()->json(['status' => 'ignored', 'message' => 'Missing account or amount'], 200);
        }

        $virtualAccount = VirtualAccount::where('account_number', $accountNo)->first();
        $userVirtualAccount = null;

        if (!$virtualAccount) {
            $userVirtualAccount = UserVirtualAccount::where('account_number', $accountNo)->first();
        }

        if (!$virtualAccount && !$userVirtualAccount) {
            Log::warning('HopePSB webhook: virtual account not found', ['account' => $accountNo]);
            return response()->json(['status' => 'not_found', 'message' => 'Virtual account not found'], 200);
        }

        $merchantId = $virtualAccount ? $virtualAccount->user_id : $userVirtualAccount->user_id;
        $merchant = User::find($merchantId);

        if (!$merchant) {
            Log::warning('HopePSB webhook: merchant not found', ['merchant_id' => $merchantId]);
            return response()->json(['status' => 'not_found', 'message' => 'Merchant not found'], 200);
        }

        // Idempotency check using unique provider reference / transaction ID
        $existingTx = GatewayTransaction::where(function ($q) use ($reference, $txId) {
            $matched = false;
            if ($reference !== '') {
                $q->where('provider_reference', $reference)
                  ->orWhere('reference', $reference);
                $matched = true;
            }
            if ($txId !== '') {
                if ($matched) {
                    $q->orWhere('provider_transaction_id', $txId)
                      ->orWhere('provider_reference', $txId);
                } else {
                    $q->where('provider_transaction_id', $txId)
                      ->orWhere('provider_reference', $txId);
                    $matched = true;
                }
            }
            if (!$matched) {
                $q->whereRaw('1 = 0');
            }
        })->latest('id')->first();

        if ($existingTx && $existingTx->status === 'success') {
            Log::info('HopePSB webhook already fulfilled (idempotent)', [
                'reference' => $reference,
                'tx_id' => $existingTx->id,
            ]);
            return response()->json(['status' => 'success', 'message' => 'Already processed'], 200);
        }

        $chargeBreakdown = $settlementService->calculateCharges($amountKobo, true);
        $txRef = $existingTx ? $existingTx->reference : generateIncomingReference();
        $uniqueProviderRef = $reference !== '' ? $reference : ($txId !== '' ? $txId : $txRef);

        if (!$existingTx) {
            $tx = GatewayTransaction::create([
                'merchant_id' => $merchant->id,
                'reference' => $txRef,
                'amount' => $amountKobo,
                'fee' => $chargeBreakdown['charge_kobo'],
                'charge_mode' => 'merchant',
                'currency' => 'NGN',
                'status' => 'success',
                'paid_at' => now(),
                'method' => 'transfer',
                'provider' => 'hopepsb',
                'provider_reference' => Str::limit($uniqueProviderRef, 64, ''),
                'provider_transaction_id' => $txId !== '' ? Str::limit($txId, 64, '') : null,
                'bank_transfer_account' => Str::limit($accountNo, 20, ''),
                'bank_transfer_bank' => Str::limit((string) ($virtualAccount?->bank_name ?? $userVirtualAccount?->bank_name ?? 'HopePSB'), 100, ''),
                'bank_transfer_name' => Str::limit((string) ($virtualAccount?->account_name ?? $userVirtualAccount?->account_name ?? $merchant->name), 100, ''),
                'customer_email' => $virtualAccount?->customer_email ?? $merchant->email,
                'customer_phone' => $virtualAccount?->customer_phone ?? $merchant->phone ?? $merchant->contact,
                'customer_name' => $senderName,
                'raw_provider_webhook' => $raw,
            ]);
        } else {
            $tx = $existingTx;
            $tx->update([
                'status' => 'success',
                'paid_at' => $tx->paid_at ?? now(),
                'fee' => $chargeBreakdown['charge_kobo'],
                'raw_provider_webhook' => $raw,
            ]);
        }

        // Debit platform charges FIRST, then credit net amount to merchant
        $settlementService->creditMerchantAfterCharges(
            $tx->fresh(),
            true,
            "HopePSB virtual account payment from {$senderName}"
        );

        // Dispatch merchant webhooks
        if ($virtualAccount) {
            $fundingData = [
                'amount' => $amountNgn,
                'currency' => 'NGN',
                'reference' => $txRef,
                'sessionId' => $uniqueProviderRef,
                'sourceAccountName' => $senderName,
                'sourceAccountNumber' => null,
                'sourceBankName' => $senderBank ?: null,
                'narration' => $narration ?: null,
            ];

            $webhooks->dispatchVirtualAccountFunding($virtualAccount, $fundingData);
            $webhooks->dispatch($tx->fresh(), 'payment.success');
        }

        Log::info('HopePSB webhook fulfilled successfully', [
            'merchant_id' => $merchant->id,
            'account' => $accountNo,
            'amount_ngn' => $amountNgn,
            'charge_ngn' => $chargeBreakdown['charge_ngn'],
            'net_ngn' => $chargeBreakdown['net_ngn'],
            'reference' => $txRef,
        ]);

        return response()->json(['status' => 'success', 'message' => 'Webhook processed'], 200);
    }
}

