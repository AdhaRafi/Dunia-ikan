<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Favorite;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreReview;
use App\Models\User;
use App\Services\KikoMarketplaceInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotMarketplaceInsightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_intent_detectors_match_store_and_trending_queries_cleanly(): void
    {
        $insights = app(KikoMarketplaceInsights::class);

        $this->assertTrue($insights->isStoreRecommendationRequest('rekomendasiin toko yang mana dong yang bagus'));
        $this->assertTrue($insights->isStoreRecommendationRequest('toko di Bandung yang ratingnya tinggi mana?'));
        $this->assertTrue($insights->isStoreRecommendationRequest('penangkar terpercaya di dunia ikan'));

        $this->assertFalse($insights->isStoreRecommendationRequest('cara buka toko sendiri gimana'));
        $this->assertFalse($insights->isStoreRecommendationRequest('eyowww bro'));

        $this->assertTrue($insights->isTrendingProductRequest('ikan yang lagi rame keranjang mana'));
        $this->assertTrue($insights->isTrendingProductRequest('ikan hias paling laris sekarang apa?'));
        $this->assertTrue($insights->isTrendingProductRequest('produk yang paling banyak disukai'));

        $this->assertFalse($insights->isTrendingProductRequest('cupang saya bintik putih'));
    }

    public function test_kiko_recommends_top_rated_stores_and_hides_private_store_fields(): void
    {
        config(['services.gemini.api_key' => null]);

        $sellerA = User::factory()->create(['role' => 'seller']);
        $sellerB = User::factory()->create(['role' => 'seller']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $cat = Category::create(['name' => 'Ikan Hias', 'slug' => 'ikan-hias']);

        $storeLower = Store::create([
            'user_id' => $sellerA->id,
            'name' => 'Toko Biasa',
            'slug' => 'toko-biasa',
            'city' => 'Kota Surabaya',
            'address' => 'Jl. Rahasia 1',
            'phone' => '081111111111',
            'bank_account_number' => '999888777',
            'is_active' => true,
        ]);

        $storeTop = Store::create([
            'user_id' => $sellerB->id,
            'name' => 'Bandung Koi Juara',
            'slug' => 'bandung-koi-juara',
            'city' => 'Kota Bandung',
            'address' => 'Jl. Rahasia 2',
            'phone' => '082222222222',
            'bank_account_number' => '123456789',
            'is_active' => true,
        ]);

        Product::create([
            'store_id' => $storeTop->id,
            'category_id' => $cat->id,
            'name' => 'Koi Kohaku Grade A',
            'slug' => 'koi-kohaku-grade-a',
            'description' => 'Koi Kohaku sehat ukuran 20 cm.',
            'price' => 250000,
            'stock' => 5,
            'image' => '/images/products/koi-kohaku.jpg',
            'is_active' => true,
        ]);

        StoreReview::create(['store_id' => $storeLower->id, 'user_id' => $buyer->id, 'rating' => 3, 'comment' => 'Lumayan']);
        StoreReview::create(['store_id' => $storeTop->id, 'user_id' => $buyer->id, 'rating' => 5, 'comment' => 'Sangat sehat']);

        $res = $this->postJson('/chatbot/message', [
            'message' => 'rekomendasiin toko yang mana dong yang bagus',
        ]);

        $res->assertOk()
            ->assertJsonCount(2, 'recommended_stores')
            ->assertJsonPath('recommended_stores.0.slug', 'bandung-koi-juara')
            ->assertJsonPath('recommended_stores.0.rating_avg', 5)
            ->assertJsonPath('recommended_stores.0.reviews_count', 1)
            ->assertJsonPath('recommended_stores.0.active_products_count', 1)
            ->assertJsonCount(0, 'recommended_products');

        $raw = (string) $res->getContent();
        $this->assertStringNotContainsString('123456789', $raw);
        $this->assertStringNotContainsString('082222222222', $raw);
        $this->assertStringNotContainsString('Jl. Rahasia', $raw);

        // City filter narrows directly to matching city store
        $cityRes = $this->postJson('/chatbot/message', [
            'message' => 'rekomendasiin toko bagus di Bandung',
        ]);

        $cityRes->assertOk()
            ->assertJsonCount(1, 'recommended_stores')
            ->assertJsonPath('recommended_stores.0.slug', 'bandung-koi-juara');
    }

    public function test_kiko_ranks_trending_fish_by_live_cart_and_sales_demand(): void
    {
        config([
            'services.gemini.api_key' => 'AIzaTestGeminiKey',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);

        $seller = User::factory()->create(['role' => 'seller']);
        $buyer1 = User::factory()->create(['role' => 'buyer']);
        $buyer2 = User::factory()->create(['role' => 'buyer']);
        $cat = Category::create(['name' => 'Ikan Hias', 'slug' => 'ikan-hias']);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Aquatic Heritage',
            'slug' => 'aquatic-heritage',
            'city' => 'Kota Bandung',
            'address' => 'Jl. Ikan No. 1',
            'phone' => '081234567890',
            'is_active' => true,
        ]);

        $fishNormal = Product::create([
            'store_id' => $store->id,
            'category_id' => $cat->id,
            'name' => 'Neon Tetra Biasa',
            'slug' => 'neon-tetra-biasa',
            'description' => 'Ikan schooling aquascape.',
            'price' => 25000,
            'stock' => 20,
            'image' => '/images/products/neon-tetra.jpg',
            'is_active' => true,
            'views' => 15,
        ]);

        $fishHotCart = Product::create([
            'store_id' => $store->id,
            'category_id' => $cat->id,
            'name' => 'Cupang Halfmoon Royal Blue',
            'slug' => 'cupang-halfmoon-royal-blue',
            'description' => 'Cupang halfmoon sirip lebar biru metalik.',
            'price' => 120000,
            'stock' => 10,
            'image' => '/images/products/cupang-halfmoon.jpg',
            'is_active' => true,
            'views' => 50,
        ]);

        // 4 units in carts for Cupang Halfmoon
        CartItem::create(['user_id' => $buyer1->id, 'product_id' => $fishHotCart->id, 'quantity' => 3]);
        CartItem::create(['user_id' => $buyer2->id, 'product_id' => $fishHotCart->id, 'quantity' => 1]);
        Favorite::create(['user_id' => $buyer1->id, 'product_id' => $fishNormal->id]);

        // Cancelled order must not inflate sales ranking
        $cancelledOrder = Order::create([
            'order_number' => 'DI-CANCEL-1',
            'buyer_id' => $buyer1->id,
            'store_id' => $store->id,
            'status' => 'cancelled',
            'payment_method' => 'qris',
            'payment_status' => 'unpaid',
            'total_product_amount' => 250000,
            'shipping_cost' => 15000,
            'grand_total' => 265000,
            'shipping_recipient_name' => 'Buyer 1',
            'shipping_phone' => '08123456789',
            'shipping_city' => 'Bandung',
            'shipping_address' => 'Jl. Test',
        ]);
        OrderItem::create([
            'order_id' => $cancelledOrder->id,
            'product_id' => $fishNormal->id,
            'product_name' => $fishNormal->name,
            'price' => 25000,
            'quantity' => 10,
            'subtotal' => 250000,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => 'Yang lagi paling ramai masuk keranjang sekarang itu Cupang Halfmoon Royal Blue dari Aquatic Heritage dengan 4 ekor di keranjang!',
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $res = $this->postJson('/chatbot/message', [
            'message' => 'ikan yang lagi rame keranjang mana',
        ]);

        $res->assertOk()
            ->assertJsonPath('is_fallback', false)
            ->assertJsonPath('recommended_products.0.slug', 'cupang-halfmoon-royal-blue')
            ->assertJsonPath('recommended_products.0.cart_count', 4)
            ->assertJsonPath('recommended_products.0.trend_badge', '4 di keranjang')
            ->assertJsonPath('recommended_products.1.sold_count', 0);

        Http::assertSent(function ($request): bool {
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text');

            return str_contains($prompt, 'Cupang Halfmoon Royal Blue')
                && str_contains($prompt, '4 di keranjang');
        });
    }
}
