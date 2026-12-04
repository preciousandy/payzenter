<?php

namespace Tests\Feature;

use App\Models\GatewayTransaction;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Services\GatewayWebhookService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class PalmPayWebhookTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dedicated_va_payin_records_and_credits_even_with_existing_processing_and_same_account_ref(): void
    {
        $merchant = User::firstOrFail();
        $initialBalance = (float) $merchant->wallet_balance;

        $vaNumber = '6699' . rand(100000, 999999);
        $staticRef = '090' . rand(10000000, 99999999);

        VirtualAccount::create([
            'user_id' => $merchant->id,
            'customer_email' => 'customer@vtuloaded.test',
            'customer_phone' => $staticRef,
            'account_number' => $vaNumber,
            'bank_name' => 'PalmPay',
            'bank_code' => '100033',
            'account_name' => 'PZ Test Customer',
            'account_reference' => $staticRef,
            'provider' => 'palmpay',
            'merchant_ref' => $staticRef,
        ]);

        // Legacy/stale processing transaction on the same VA
        GatewayTransaction::create([
            'merchant_id' => $merchant->id,
            'reference' => 'PZ' . Str::lower(Str::random(23)),
            'amount' => 100000,
            'fee' => 0,
            'currency' => 'NGN',
            'status' => 'processing',
            'method' => 'transfer',
            'provider' => 'palmpay',
            'provider_reference' => 'OLD_PROC_' . Str::random(8),
            'bank_transfer_account' => $vaNumber,
        ]);

        // Previous successful transaction that stored static accountRef as provider_reference
        GatewayTransaction::create([
            'merchant_id' => $merchant->id,
            'reference' => 'PZ' . Str::lower(Str::random(23)),
            'amount' => 50000,
            'fee' => 0,
            'currency' => 'NGN',
            'status' => 'success',
            'method' => 'transfer',
            'provider' => 'palmpay',
            'provider_reference' => $staticRef,
            'bank_transfer_account' => $vaNumber,
        ]);

        $webhookMock = Mockery::mock(GatewayWebhookService::class);
        $webhookMock->shouldReceive('dispatch')->once()->andReturnNull();
        $this->app->instance(GatewayWebhookService::class, $webhookMock);

        $newOrderNo = 'MI' . time() . rand(1000, 9999);

        $response = $this->postJson('/webhook/palmpay', [
            'orderNo' => $newOrderNo,
            'orderStatus' => 1, // PalmPay VA pay-in SUCCESS
            'orderAmount' => 25000, // ₦250.00
            'virtualAccountNo' => $vaNumber,
            'accountReference' => $staticRef,
            'sessionId' => 'SESS' . Str::random(12),
        ]);

        $response->assertStatus(200);
        $response->assertSee('success');

        $recorded = GatewayTransaction::where('palmpay_order_no', $newOrderNo)->first();
        $this->assertNotNull($recorded, 'New VA pay-in transaction must be recorded in PayZenter');
        $this->assertEquals('success', $recorded->status);
        $this->assertEquals(25000, $recorded->amount);

        $merchant->refresh();
        $this->assertEquals($initialBalance + 250.0, (float) $merchant->wallet_balance);

        // Retry with the exact same orderNo must be idempotent (no duplicate, no double credit)
        $retryResponse = $this->postJson('/webhook/palmpay', [
            'orderNo' => $newOrderNo,
            'orderStatus' => 1,
            'orderAmount' => 25000,
            'virtualAccountNo' => $vaNumber,
            'accountReference' => $staticRef,
        ]);

        $retryResponse->assertStatus(200);
        $this->assertEquals(1, GatewayTransaction::where('palmpay_order_no', $newOrderNo)->count());
        $merchant->refresh();
        $this->assertEquals($initialBalance + 250.0, (float) $merchant->wallet_balance);
    }

    public function test_cashier_checkout_order_respects_processing_then_success(): void
    {
        $merchant = User::firstOrFail();
        $initialBalance = (float) $merchant->wallet_balance;

        $orderId = Str::random(32);
        $orderNo = 'MI_CASHIER_' . rand(10000, 99999);

        $tx = GatewayTransaction::create([
            'merchant_id' => $merchant->id,
            'reference' => 'PZ' . Str::lower(Str::random(23)),
            'amount' => 15000, // ₦150.00
            'fee' => 0,
            'currency' => 'NGN',
            'status' => 'unpaid',
            'method' => 'transfer',
            'provider' => 'palmpay',
            'palmpay_order_id' => $orderId,
            'palmpay_order_no' => $orderNo,
            'checkout_url' => 'https://checkout.palmpay.test/123',
        ]);

        $webhookMock = Mockery::mock(GatewayWebhookService::class);
        $webhookMock->shouldReceive('dispatch')->once()->andReturnNull();
        $this->app->instance(GatewayWebhookService::class, $webhookMock);

        // Step 1: orderStatus = 1 (paying/processing for cashier)
        $this->postJson('/webhook/palmpay', [
            'orderId' => $orderId,
            'orderNo' => $orderNo,
            'orderStatus' => 1,
            'orderAmount' => 15000,
        ])->assertStatus(200);

        $tx->refresh();
        $this->assertEquals('processing', $tx->status);
        $merchant->refresh();
        $this->assertEquals($initialBalance, (float) $merchant->wallet_balance);

        // Step 2: orderStatus = 2 (success for cashier)
        $this->postJson('/webhook/palmpay', [
            'orderId' => $orderId,
            'orderNo' => $orderNo,
            'orderStatus' => 2,
            'orderAmount' => 15000,
        ])->assertStatus(200);

        $tx->refresh();
        $this->assertEquals('success', $tx->status);
        $merchant->refresh();
        $this->assertEquals($initialBalance + 150.0, (float) $merchant->wallet_balance);
    }
}

