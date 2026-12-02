<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.midtrans.server_key' => config('services.midtrans.server_key') ?: 'SB-Mid-server-TestKey123',
            'services.midtrans.client_key' => config('services.midtrans.client_key') ?: 'SB-Mid-client-TestKey123',
            'services.midtrans.is_production' => false,
        ]);
        $this->seed();
    }

    public function test_buyer_can_request_snap_token_for_order(): void
    {
        $buyer = User::where('role', 'buyer')->first();
        $store = Store::first();
        $product = Product::first();

        $order = Order::create([
            'order_number' => 'DI-TEST-12345',
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'status' => 'pending_payment',
            'payment_method' => 'midtrans',
            'payment_status' => 'unpaid',
            'total_product_amount' => 50000,
            'shipping_cost' => 20000,
            'grand_total' => 70000,
            'shipping_recipient_name' => 'Budi Tester',
            'shipping_phone' => '081234567890',
            'shipping_city' => 'Bandung',
            'shipping_address' => 'Jl. Ikan Hias No. 1',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 50000,
            'quantity' => 1,
            'subtotal' => 50000,
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'mock-snap-token-xyz',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/mock',
            ], 201),
        ]);

        $response = $this->actingAs($buyer)->postJson("/orders/{$order->order_number}/snap-token");

        $response->assertStatus(200);
        $response->assertJson([
            'snap_token' => 'mock-snap-token-xyz',
        ]);

        $this->assertEquals('mock-snap-token-xyz', $order->fresh()->snap_token);
    }

    public function test_midtrans_webhook_verifies_payment_with_valid_signature(): void
    {
        $buyer = User::where('role', 'buyer')->first();
        $store = Store::first();

        $order = Order::create([
            'order_number' => 'DI-WEBHOOK-999',
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'status' => 'pending_payment',
            'payment_method' => 'midtrans',
            'payment_status' => 'unpaid',
            'total_product_amount' => 100000,
            'shipping_cost' => 20000,
            'grand_total' => 120000,
            'shipping_recipient_name' => 'Budi Tester',
            'shipping_phone' => '081234567890',
            'shipping_city' => 'Bandung',
            'shipping_address' => 'Jl. Ikan Hias No. 1',
        ]);

        $serverKey = config('services.midtrans.server_key');
        $orderId = $order->order_number;
        $statusCode = '200';
        $grossAmount = '120000.00';
        $signature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        $payload = [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
        ];

        $response = $this->postJson('/midtrans/notification', $payload);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'OK']);

        $this->assertEquals('verified', $order->fresh()->payment_status);
        $this->assertEquals('processing', $order->fresh()->status);
    }

    public function test_midtrans_webhook_rejects_invalid_signature(): void
    {
        $payload = [
            'order_id' => 'DI-FAKE-000',
            'status_code' => '200',
            'gross_amount' => '100000',
            'signature_key' => 'invalid-signature-hash',
            'transaction_status' => 'settlement',
        ];

        $response = $this->postJson('/midtrans/notification', $payload);

        $response->assertStatus(403);
    }

    public function test_snap_token_reports_clear_error_when_keys_missing_or_unauthorized(): void
    {
        $buyer = User::where('role', 'buyer')->firstOrFail();
        $store = Store::firstOrFail();
        $product = Product::firstOrFail();

        $order = Order::create([
            'order_number' => 'DI-MISS-001',
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'status' => 'pending_payment',
            'payment_method' => 'midtrans',
            'payment_status' => 'unpaid',
            'total_product_amount' => 50000,
            'shipping_cost' => 20000,
            'grand_total' => 70000,
            'shipping_recipient_name' => 'Budi Tester',
            'shipping_phone' => '081234567890',
            'shipping_city' => 'Bandung',
            'shipping_address' => 'Jl. Ikan Hias No. 1',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 50000,
            'quantity' => 1,
            'subtotal' => 50000,
        ]);

        config([
            'services.midtrans.server_key' => null,
            'services.midtrans.client_key' => null,
        ]);

        $this->actingAs($buyer)
            ->postJson("/orders/{$order->order_number}/snap-token")
            ->assertStatus(500)
            ->assertJsonPath('message', 'Pembayaran otomatis Midtrans belum aktif: MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY belum dikonfigurasi di server.');

        config([
            'services.midtrans.server_key' => 'Mid-server-WrongEnv',
            'services.midtrans.client_key' => 'Mid-client-WrongEnv',
            'services.midtrans.is_production' => false,
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'error_messages' => ['Access denied due to unauthorized transaction, please check client or server key'],
            ], 401),
        ]);

        $this->actingAs($buyer)
            ->postJson("/orders/{$order->order_number}/snap-token")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kunci Midtrans tidak valid atau tidak sesuai dengan mode Sandbox/Production.');
    }

    public function test_snap_payload_sets_finish_callback_omits_mismatched_items_and_shares_info_flash(): void
    {
        $buyer = User::where('role', 'buyer')->firstOrFail();
        $store = Store::firstOrFail();
        $product = Product::firstOrFail();

        $order = Order::create([
            'order_number' => 'DI-CB-001',
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'status' => 'pending_payment',
            'payment_method' => 'midtrans',
            'payment_status' => 'unpaid',
            'total_product_amount' => 50000,
            'shipping_cost' => 0,
            'grand_total' => 55000,
            'shipping_recipient_name' => 'Budi Tester',
            'shipping_phone' => '081234567890',
            'shipping_city' => 'Bandung',
            'shipping_address' => 'Jl. Ikan Hias No. 1',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 50000,
            'quantity' => 1,
            'subtotal' => 50000,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'mock-snap-cb-token',
            ], 201),
            'https://api.sandbox.midtrans.com/v2/DI-CB-001/status' => Http::response([
                'transaction_status' => 'pending',
                'payment_type' => 'qris',
            ], 200),
        ]);

        $this->actingAs($buyer)
            ->postJson("/orders/{$order->order_number}/snap-token")
            ->assertOk()
            ->assertJsonPath('snap_token', 'mock-snap-cb-token');

        Http::assertSent(function ($request) use ($order): bool {
            if ($request->url() !== 'https://app.sandbox.midtrans.com/snap/v1/transactions') {
                return false;
            }

            $data = $request->data();

            return ($data['callbacks']['finish'] ?? null) === route('orders.show', $order->order_number)
                && ! array_key_exists('item_details', $data);
        });

        $this->actingAs($buyer)
            ->from("/orders/{$order->order_number}")
            ->post("/orders/{$order->order_number}/midtrans-status")
            ->assertRedirect("/orders/{$order->order_number}")
            ->assertSessionHas('info');

        $this->actingAs($buyer)
            ->get("/orders/{$order->order_number}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('flash.info', 'Transaksi diterima dan menunggu penyelesaian pembayaran di Midtrans.')
            );
    }
}
