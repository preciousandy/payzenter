<?php

namespace App\Http\Controllers;

use App\Models\GatewayTransaction;
use App\Models\Transfer;
use App\Models\UserTransaction;
use App\Models\UserVirtualAccount;
use App\Models\VirtualAccount;
use App\Services\GatewayWebhookService;
use App\Services\PalmPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PalmPayWebhookController extends Controller
{
    public function handle(Request $request, PalmPayService $palmPay, GatewayWebhookService $webhooks)
    {
        $payload = $request->all();

        Log::info('PalmPay webhook incoming', [
            'payload' => $payload,
            'headers' => $request->headers->all(),
        ]);

        $signature = $payload['sign'] 
            ?? $payload['signature'] 
            ?? $payload['signMsg'] 
            ?? $request->header('Signature') 
            ?? $request->header('sign') 
            ?? $request->header('X-Palmpay-Signature') 
            ?? null;

        unset($payload['sign'], $payload['signature'], $payload['signMsg']);

        $publicKey = (string) env('PALMPAY_PLATFORM_PUBLIC_KEY', '');
        if ($signature && $publicKey !== '') {
            try {
                $ok = $palmPay->verifyWebhook($payload, (string) $signature);
                if (!$ok) {
                    Log::warning('PalmPay webhook signature verification returned false', [
                        'payload' => $payload,
                        'signature' => $signature,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('PalmPay webhook signature verification exception (proceeding with transaction fulfillment): ' . $e->getMessage());
            }
        } else {
            Log::info('PalmPay webhook signature check skipped (no public key or signature header provided)');
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $orderId = $payload['orderId'] 
            ?? $data['orderId'] 
            ?? $payload['merchantTxRef'] 
            ?? $data['merchantTxRef'] 
            ?? $payload['order_id'] 
            ?? $data['order_id'] 
            ?? $payload['outOrderNo'] 
            ?? $data['outOrderNo'] 
            ?? null;

        $orderNo = $payload['orderNo']
            ?? $data['orderNo']
            ?? $payload['palmpayOrderNo']
            ?? $data['palmpayOrderNo']
            ?? $payload['order_no']
            ?? $data['order_no']
            ?? $payload['payOrderNo']
            ?? $data['payOrderNo']
            ?? null;

        $accountRef = $payload['accountReference']
            ?? $data['accountReference']
            ?? $payload['accountRef']
            ?? $data['accountRef']
            ?? $payload['reference']
            ?? $data['reference']
            ?? null;

        $vaNo = $payload['virtualAccountNo']
            ?? $data['virtualAccountNo']
            ?? $payload['accountNo']
            ?? $data['accountNo']
            ?? $payload['accountNumber']
            ?? $data['accountNumber']
            ?? $payload['account_number']
            ?? $data['account_number']
            ?? $payload['virtualAccount']
            ?? $data['virtualAccount']
            ?? $payload['recipientAccountNo']
            ?? $data['recipientAccountNo']
            ?? $payload['recipientAccountNumber']
            ?? $data['recipientAccountNumber']
            ?? $payload['payeeAccountNo']
            ?? $data['payeeAccountNo']
            ?? null;

        $transId = $payload['transId']
            ?? $data['transId']
            ?? $payload['transactionId']
            ?? $data['transactionId']
            ?? $payload['provider_reference']
            ?? $data['provider_reference']
            ?? null;

        $sessionId = $payload['sessionId']
            ?? $data['sessionId']
            ?? $payload['session_id']
            ?? $data['session_id']
            ?? null;

        $orderId = is_scalar($orderId) ? trim((string) $orderId) : null;
        $orderNo = is_scalar($orderNo) ? trim((string) $orderNo) : null;
        $accountRef = is_scalar($accountRef) ? trim((string) $accountRef) : null;
        $vaNo = is_scalar($vaNo) ? trim((string) $vaNo) : null;
        $transId = is_scalar($transId) ? trim((string) $transId) : null;
        $sessionId = is_scalar($sessionId) ? trim((string) $sessionId) : null;

        $orderId = $orderId !== '' ? $orderId : null;
        $orderNo = $orderNo !== '' ? $orderNo : null;
        $accountRef = $accountRef !== '' ? $accountRef : null;
        $vaNo = $vaNo !== '' ? $vaNo : null;
        $transId = $transId !== '' ? $transId : null;
        $sessionId = $sessionId !== '' ? $sessionId : null;

        // 1. Check if this webhook belongs to a Dedicated Virtual Account first so we can distinguish
        //    Dedicated VA pay-ins (where orderStatus=1 means SUCCESS and multiple transfers share the same VA/accountRef)
        //    from Cashier/Checkout orders (where orderStatus=1 means processing and orderStatus=2 means SUCCESS).
        $vaObj = null;
        if ($vaNo) {
            $vaObj = VirtualAccount::where('account_number', $vaNo)->first();
        }
        if (!$vaObj && $accountRef) {
            $vaObj = VirtualAccount::where('account_reference', $accountRef)
                ->orWhere('merchant_ref', $accountRef)
                ->first();
        }
        if (!$vaObj && $vaNo) {
            $userVa = UserVirtualAccount::where('account_number', $vaNo)->first();
            if ($userVa) {
                $vaObj = (object) [
                    'user_id' => $userVa->user_id,
                    'account_number' => $userVa->account_number,
                    'bank_name' => $userVa->bank_name,
                    'bank_code' => $userVa->bank_code,
                    'account_name' => $userVa->account_name,
                    'customer_email' => $userVa->user?->email,
                    'customer_phone' => $userVa->user?->phone ?? $userVa->user?->contact,
                    'provider' => 'palmpay',
                ];
            }
        }

        // 2. Search for an existing GatewayTransaction ONLY by unique per-transaction identifiers.
        //    NEVER match by static virtualAccountNo or static accountReference here, because Dedicated VAs
        //    receive many transfers over time with the same virtualAccountNo and accountReference.
        $query = GatewayTransaction::query();
        $query->where(function ($q) use ($orderId, $orderNo, $transId, $sessionId) {
            $hasCondition = false;
            if ($orderId) {
                $q->orWhere('palmpay_order_id', $orderId)
                  ->orWhere('reference', $orderId)
                  ->orWhere('provider_reference', $orderId);
                $hasCondition = true;
            }
            if ($orderNo) {
                $q->orWhere('palmpay_order_no', $orderNo)
                  ->orWhere('provider_reference', $orderNo)
                  ->orWhere('reference', $orderNo)
                  ->orWhere('reference', 'VA_TX_' . $orderNo);
                $hasCondition = true;
            }
            if ($transId) {
                $q->orWhere('provider_reference', $transId)
                  ->orWhere('palmpay_order_no', $transId)
                  ->orWhere('palmpay_order_id', $transId)
                  ->orWhere('reference', $transId);
                $hasCondition = true;
            }
            if ($sessionId) {
                $q->orWhere('provider_reference', $sessionId)
                  ->orWhere('provider_transaction_id', $sessionId);
                $hasCondition = true;
            }

            if (!$hasCondition) {
                $q->whereRaw('1 = 0');
            }
        });

        $tx = $query->latest('id')->first();

        // If not a Dedicated VA and still not matched, allow matching an active temporary checkout VA
        if (!$tx && !$vaObj && $vaNo) {
            $tx = GatewayTransaction::where('bank_transfer_account', $vaNo)
                ->whereIn('status', ['processing', 'paying', 'unpaid', 'pending'])
                ->latest('id')
                ->first();
        }

        $rawStatus = $payload['orderStatus']
            ?? $data['orderStatus']
            ?? $payload['paymentStatus']
            ?? $data['paymentStatus']
            ?? $payload['status']
            ?? $data['status']
            ?? $payload['respCode']
            ?? $data['respCode']
            ?? null;

        // Dedicated VA pay-ins are NOT cashier orders (unless they explicitly matched a cashier checkout_url/orderId)
        $isCashier = ($tx !== null) && !($vaObj !== null && empty($tx->checkout_url) && empty($tx->palmpay_order_id));
        $status = $this->mapPalmPayStatus($rawStatus, $isCashier);

        Log::info('PalmPay webhook extracted values', [
            'orderId' => $orderId,
            'orderNo' => $orderNo,
            'accountRef' => $accountRef,
            'vaNo' => $vaNo,
            'transId' => $transId,
            'sessionId' => $sessionId,
            'matched_tx_id' => $tx?->id,
            'matched_va' => $vaObj?->account_number ?? null,
            'rawStatus' => $rawStatus,
            'mappedStatus' => $status,
            'isCashier' => $isCashier,
        ]);

        // 3. If no existing transaction matches this specific transfer, create one for the matched Dedicated VA
        if (!$tx && $vaObj) {
            Log::info('PalmPay webhook matched Dedicated VirtualAccount', [
                'account_number' => $vaObj->account_number,
                'user_id' => $vaObj->user_id,
            ]);

            $orderAmountRaw = $payload['orderAmount']
                ?? $data['orderAmount']
                ?? $payload['amount']
                ?? $data['amount']
                ?? $payload['transAmount']
                ?? $data['transAmount']
                ?? $payload['paidAmount']
                ?? $data['paidAmount']
                ?? 0;
            $amountKobo = (int) round(((float) $orderAmountRaw));

            $txRef = generateIncomingReference();
            $uniqueProviderRef = $orderNo ?? $transId ?? $sessionId ?? $orderId ?? $txRef;

            $tx = GatewayTransaction::create([
                'merchant_id' => $vaObj->user_id,
                'reference' => $txRef,
                'amount' => $amountKobo,
                'fee' => 0,
                'currency' => 'NGN',
                'status' => 'pending', // Will be updated to success below to trigger wallet credit & webhook
                'method' => 'transfer',
                'provider' => 'palmpay',
                'provider_reference' => Str::limit((string) $uniqueProviderRef, 64, ''),
                'provider_transaction_id' => $sessionId ? Str::limit($sessionId, 64, '') : ($transId ? Str::limit($transId, 64, '') : null),
                'bank_transfer_account' => Str::limit((string) $vaObj->account_number, 20, ''),
                'bank_transfer_bank' => Str::limit((string) ($vaObj->bank_name ?? 'PalmPay'), 100, ''),
                'bank_transfer_name' => Str::limit((string) ($vaObj->account_name ?? ''), 100, ''),
                'customer_email' => $vaObj->customer_email,
                'customer_phone' => $vaObj->customer_phone,
                'customer_name' => $vaObj->account_name,
                'palmpay_order_id' => $orderId ? Str::limit($orderId, 32, '') : null,
                'palmpay_order_no' => $orderNo ? Str::limit($orderNo, 64, '') : null,
                'raw_provider_webhook' => $request->all(),
            ]);
        }

        if ($tx) {
            Log::info('PalmPay webhook processing GatewayTransaction', ['tx_id' => $tx->id, 'tx_ref' => $tx->reference]);
            $previousStatus = $tx->status;

            if ($previousStatus === 'success') {
                Log::info('PalmPay webhook transaction already marked successful, returning idempotent success', [
                    'tx_id' => $tx->id,
                    'tx_ref' => $tx->reference,
                ]);
                return response('success', 200);
            }

            $tx->update([
                'status' => $status !== 'unknown' ? $status : $tx->status,
                'paid_at' => ($status === 'success') ? ($tx->paid_at ?? now()) : $tx->paid_at,
                'palmpay_order_id' => $orderId ? Str::limit($orderId, 32, '') : $tx->palmpay_order_id,
                'palmpay_order_no' => $orderNo ? Str::limit($orderNo, 64, '') : $tx->palmpay_order_no,
                'raw_provider_webhook' => $request->all(),
            ]);

            if ($status === 'success' && $previousStatus !== 'success') {
                DB::transaction(function () use ($tx) {
                    $amountNgn = $tx->amount / 100;
                    $chargeKobo = $tx->fee;
                    $chargeNgn = $chargeKobo / 100;

                    $merchant = $tx->merchant;
                    if ($merchant) {
                        $merchant->wallet_balance += $amountNgn;
                        if ($tx->charge_mode === 'merchant') {
                            $merchant->wallet_balance -= $chargeNgn;
                        }
                        $merchant->save();

                        $merchant->transactions()->create([
                            'amount' => $amountNgn,
                            'type' => UserTransaction::TYPE_CREDIT,
                            'status' => UserTransaction::STATUS_SUCCESSFUL,
                            'source' => UserTransaction::SOURCE_BANK_TRANSFER,
                            'message' => 'Gateway payment received: ₦' . number_format($amountNgn, 2),
                            'reference' => $tx->reference,
                        ]);

                        if ($chargeNgn > 0 && $tx->charge_mode === 'merchant') {
                            $merchant->transactions()->create([
                                'amount' => $chargeNgn,
                                'type' => UserTransaction::TYPE_DEBIT,
                                'status' => UserTransaction::STATUS_SUCCESSFUL,
                                'source' => UserTransaction::SOURCE_BANK_TRANSFER,
                                'message' => 'Gateway payment charge: ₦' . number_format($chargeNgn, 2),
                                'reference' => $tx->reference,
                                'fee' => $chargeNgn,
                            ]);
                        }
                    }
                });

                $webhooks->dispatch($tx->fresh(), 'payment.success');
                Log::info('PalmPay webhook successfully credited merchant balance & dispatched webhook', ['tx_ref' => $tx->reference]);
            }
        } else {
            Log::warning('PalmPay webhook no matching GatewayTransaction or VirtualAccount found', ['payload' => $payload]);
        }

        if ($orderId || $orderNo) {
            $transferQuery = Transfer::query();
            if ($orderId) {
                $transferQuery->where('reference', $orderId);
            }
            if ($orderNo) {
                if ($orderId) {
                    $transferQuery->orWhere('transfer_id', $orderNo);
                } else {
                    $transferQuery->where('transfer_id', $orderNo);
                }
            }

            $transfer = $transferQuery->first();

            if ($transfer) {
                $this->applyTransferStatus($transfer, $this->mapPalmPayTransferStatus($rawStatus), $request->all());
            }
        }

        return response('success', 200);
    }

    private function mapPalmPayStatus($orderStatus, bool $isCashier = false): string
    {
        if ($orderStatus === null) {
            return 'unknown';
        }

        $statusStr = strtoupper(trim((string) $orderStatus));

        // In PalmPay Virtual Account System (vbas_virtual_bank_account), orderStatus 1 or 2 represents successful pay-in!
        $successStatuses = ['2', '00', '00000000', 'SUCCESS', 'SUCCESSFUL', 'PAY_SUCCESS', 'FINISHED', 'COMPLETED', 'PASSED'];
        if (!$isCashier) {
            $successStatuses[] = '1';
        }

        if (in_array($statusStr, $successStatuses, true)) {
            return 'success';
        }

        if (in_array($statusStr, ['0', 'UNPAID', 'INIT'], true)) {
            return 'unpaid';
        }

        if ($isCashier && $statusStr === '1') {
            return 'processing';
        }

        if (in_array($statusStr, ['3', 'FAILED', 'REJECTED'], true)) {
            return 'failed';
        }

        if (in_array($statusStr, ['4', '5', 'CLOSED', 'EXPIRED', 'CANCELED', 'CANCELLED'], true)) {
            return 'failed';
        }

        return 'unknown';
    }

    private function mapPalmPayTransferStatus($orderStatus): string
    {
        if ($orderStatus === null) {
            return Transfer::STATUS_PENDING;
        }

        $statusStr = strtoupper(trim((string) $orderStatus));

        if (in_array($statusStr, ['1', '2', '00', '00000000', 'SUCCESS', 'SUCCESSFUL', 'FINISHED', 'COMPLETED'], true)) {
            return Transfer::STATUS_SUCCESS;
        }

        if (in_array($statusStr, ['3', '4', 'FAILED', 'REJECTED', 'CLOSED', 'EXPIRED'], true)) {
            return Transfer::STATUS_FAILED;
        }

        return Transfer::STATUS_PENDING;
    }

    private function applyTransferStatus(Transfer $transfer, string $status, array $payload): void
    {
        $previousStatus = $transfer->status;

        DB::transaction(function () use ($transfer, $status, $payload, $previousStatus) {
            $transfer->update([
                'status' => $status,
                'last_status_check_at' => now(),
                'response_data' => array_merge($transfer->response_data ?? [], [
                    'provider' => 'palmpay',
                    'webhook' => $payload,
                ]),
            ]);

            $transaction = UserTransaction::query()
                ->where('user_id', $transfer->user_id)
                ->where('reference', $transfer->reference)
                ->where('source', UserTransaction::SOURCE_BANK_TRANSFER)
                ->latest('id')
                ->first();

            if ($transaction) {
                $mappedStatus = match ($status) {
                    Transfer::STATUS_SUCCESS => UserTransaction::STATUS_SUCCESSFUL,
                    Transfer::STATUS_FAILED => UserTransaction::STATUS_FAILED,
                    default => UserTransaction::STATUS_PENDING,
                };

                if ($transaction->status !== $mappedStatus) {
                    $transaction->update(['status' => $mappedStatus]);
                }
            }

            if ($status === Transfer::STATUS_FAILED && $previousStatus !== Transfer::STATUS_FAILED) {
                $totalRefund = $transfer->amount + $transfer->fee;
                $transfer->user->increment('wallet_balance', $totalRefund);

                UserTransaction::create([
                    'user_id' => $transfer->user_id,
                    'type' => UserTransaction::TYPE_CREDIT,
                    'amount' => $totalRefund,
                    'source' => UserTransaction::SOURCE_BANK_TRANSFER,
                    'status' => UserTransaction::STATUS_SUCCESSFUL,
                    'message' => "Refunded N{$totalRefund} to your account due to failed transfer",
                ]);
            }
        });
    }
}
