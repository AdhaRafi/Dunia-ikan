<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\AdminLogin as FilamentLogin;
use App\Models\Address;
use App\Models\Category;
use App\Models\FishGuide;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_homepage_loads_successfully_with_data(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
    }

    public function test_catalog_can_be_filtered(): void
    {
        $response = $this->get('/products?category=ikan-hias&water_type=freshwater&sex=male');
        $response->assertStatus(200);
    }

    public function test_product_detail_page_loads_with_fish_morph_details(): void
    {
        $product = Product::whereHas('fishDetail')->first();
        $response = $this->get("/products/{$product->slug}");
        $response->assertStatus(200);
    }

    public function test_buyer_can_add_item_to_cart_with_stock_validation(): void
    {
        $buyer = User::where('role', 'buyer')->first();
        $product = Product::where('stock', '>', 2)->first();

        $response = $this->actingAs($buyer)->post('/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('cart_items', [
            'user_id' => $buyer->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        // Attempt to exceed stock
        $excessResponse = $this->actingAs($buyer)->post('/cart', [
            'product_id' => $product->id,
            'quantity' => 9999,
        ]);
        $excessResponse->assertSessionHas('error');
    }

    public function test_checkout_creates_orders_per_store_and_decrements_stock(): void
    {
        $buyer = User::where('role', 'buyer')->first();
        $address = Address::where('user_id', $buyer->id)->first();
        $product = Product::where('stock', '>', 5)->first();
        $initialStock = $product->stock;

        $this->actingAs($buyer)->post('/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $checkoutResponse = $this->actingAs($buyer)->post('/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'bank_transfer',
            'shipping_notes' => 'Tolong box styrofoam tebal',
        ]);

        $this->assertDatabaseHas('orders', [
            'buyer_id' => $buyer->id,
            'store_id' => $product->store_id,
            'payment_method' => 'bank_transfer',
            'status' => 'pending_payment',
        ]);

        // Assert stock decremented
        $this->assertEquals($initialStock - 2, $product->fresh()->stock);

        // Assert cart cleared
        $this->assertDatabaseMissing('cart_items', [
            'user_id' => $buyer->id,
        ]);
    }

    public function test_chatbot_returns_guides_and_recommendations(): void
    {
        $response = $this->postJson('/chatbot/message', [
            'message' => 'Ikan cupang saya ada bintik putih di sirip',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'session_token',
            'assistant_message',
            'matching_guides',
            'recommended_products',
        ]);
    }

    public function test_authenticated_user_can_start_new_chatbot_session(): void
    {
        $buyer = User::where('role', 'buyer')->first();

        $this->actingAs($buyer)->postJson('/chatbot/message', [
            'message' => 'Halo Kiko',
        ])->assertStatus(200);

        $reset = $this->actingAs($buyer)->postJson('/chatbot/new');
        $reset->assertStatus(200)->assertJson(['messages' => []]);
        $newToken = $reset->json('session_token');

        $history = $this->actingAs($buyer)->getJson('/chatbot/history?session_token='.$newToken);
        $history->assertStatus(200)
            ->assertJson([
                'session_token' => $newToken,
                'messages' => [],
            ]);
    }

    public function test_unauthorized_user_cannot_access_seller_or_admin_routes(): void
    {
        $buyer = User::where('role', 'buyer')->first();
        $adminPath = '/'.config('app.admin_path');

        // Guessable /admin and legacy /admin-portal paths always return 404
        $this->actingAs($buyer)->get('/admin')->assertNotFound();
        $this->actingAs($buyer)->get('/admin-portal')->assertNotFound();

        // Buyer logged in on web guard trying to reach custom admin path gets sent to separate admin login
        $this->actingAs($buyer)->get($adminPath)->assertRedirect($adminPath.'/login');

        // Buyer authenticated on admin guard receives stealth 404 (not 403)
        $this->actingAs($buyer, 'admin')->get($adminPath)->assertNotFound();

        // Buyer trying to access seller products
        $sellerResponse = $this->actingAs($buyer)->get('/seller/products');
        $sellerResponse->assertStatus(403);
    }

    public function test_catalog_search_supports_fish_tools_and_plants(): void
    {
        foreach (['cupang', 'filter', 'alat', 'tumbuhan'] as $term) {
            $response = $this->get("/products?q={$term}");
            $response->assertStatus(200);
            $response->assertInertia(fn ($page) => $page
                ->component('Products/Index')
                ->where('products.total', fn ($total) => $total > 0)
            );
        }
    }

    public function test_seller_can_upload_preserve_and_remove_store_profile_photo(): void
    {
        Storage::fake('public');

        $seller = User::where('role', 'seller')->first();
        $store = $seller->store;

        $payload = [
            'name' => $store->name,
            'city' => $store->city,
            'province' => $store->province,
            'address' => $store->address,
            'phone' => $store->phone,
            'description' => $store->description,
        ];

        $this->actingAs($seller)->post('/seller/store', [
            ...$payload,
            'logo' => UploadedFile::fake()->image('store-logo.png', 300, 300),
        ])->assertRedirect();

        $store->refresh();
        $this->assertNotNull($store->logo);
        Storage::disk('public')->assertExists($store->logo);
        $this->assertEquals('/storage/'.$store->logo, $store->logo_url);

        // Updating other fields without a new logo must keep the uploaded logo
        $savedPath = $store->logo;
        $this->actingAs($seller)->post('/seller/store', [
            ...$payload,
            'description' => 'Deskripsi diperbarui',
        ])->assertRedirect();

        $store->refresh();
        $this->assertEquals($savedPath, $store->logo);

        // Homepage exposes logo_url for featured stores
        $this->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Welcome')
                ->where('featuredStores.0.logo_url', '/storage/'.$savedPath)
            );

        // Removing logo clears it cleanly
        $this->actingAs($seller)->post('/seller/store', [
            ...$payload,
            'remove_logo' => true,
        ])->assertRedirect();

        $store->refresh();
        $this->assertNull($store->logo);
        $this->assertNull($store->logo_url);
        Storage::disk('public')->assertMissing($savedPath);
    }

    public function test_buyers_can_rate_stores_and_product_detail_exposes_store_rating(): void
    {
        $product = Product::with('store')->whereHas('fishDetail')->first();
        $store = $product->store;
        $buyer = User::where('role', 'buyer')->first();
        $owner = $store->user;

        // Guest cannot post a review
        $this->post("/stores/{$store->slug}/reviews", [
            'rating' => 5,
            'comment' => 'Mantap',
        ])->assertRedirect('/login');

        // Store owner cannot rate their own store
        $this->actingAs($owner)->post("/stores/{$store->slug}/reviews", [
            'rating' => 5,
            'comment' => 'Toko saya sendiri',
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('store_reviews', [
            'store_id' => $store->id,
            'user_id' => $owner->id,
        ]);

        // Buyer submits a valid rating
        $this->actingAs($buyer)->post("/stores/{$store->slug}/reviews", [
            'rating' => 4,
            'comment' => 'Ikan datang lincah dan packing aman.',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('store_reviews', [
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'rating' => 4,
        ]);

        // Buyer can update their existing rating cleanly
        $this->actingAs($buyer)->post("/stores/{$store->slug}/reviews", [
            'rating' => 5,
            'comment' => 'Update setelah 2 hari ikan tetap sehat!',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('store_reviews', [
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'rating' => 5,
            'comment' => 'Update setelah 2 hari ikan tetap sehat!',
        ]);

        // Invalid rating is rejected
        $this->actingAs($buyer)->post("/stores/{$store->slug}/reviews", [
            'rating' => 6,
        ])->assertSessionHasErrors('rating');

        // Product detail & store pages return storeRating props cleanly
        $this->actingAs($buyer)->get("/products/{$product->slug}")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Products/Show')
                ->where('storeRating.canReview', true)
                ->where('storeRating.userReview.rating', 5)
                ->where('storeRating.count', fn ($c) => $c >= 1)
            );
    }

    public function test_guides_hub_and_detail_pages_render_with_category_counts_and_search(): void
    {
        $this->get('/guides')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Guides/Index')
                ->where('totalGuides', fn ($total) => $total >= 4)
                ->has('categories')
                ->has('categoryCounts')
                ->where('popularGuides', fn ($items) => count($items) >= 3)
                ->where('guides.data', fn ($items) => count($items) >= 1)
            );

        $this->get('/guides?q=parasit')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Guides/Index')
                ->where('guides.total', fn ($total) => $total >= 1)
            );

        $guideId = FishGuide::where('is_active', true)->value('id');

        $this->get("/guides/{$guideId}")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Guides/Show')
                ->where('guide.id', $guideId)
            );
    }

    public function test_live_visitor_stats_resist_incognito_bot_and_ip_flood_abuse(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0'])
            ->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('visitorStats.today', 1)
                ->where('visitorStats.month', 1)
                ->where('visitorStats.year', 1)
            );

        // Same session on subsequent navigation should not inflate today's count
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0'])
            ->get('/products')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('visitorStats.today', 1)
                ->where('visitorStats.month', 1)
                ->where('visitorStats.year', 1)
            );

        // Clearing cookies / opening Incognito from same IP + User-Agent does NOT inflate count
        $this->flushSession();
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0'])
            ->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('visitorStats.today', 1)
                ->where('visitorStats.month', 1)
                ->where('visitorStats.year', 1)
            );

        // Crawlers and CLI HTTP clients (e.g. Googlebot, curl) are ignored
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->withHeaders(['User-Agent' => 'curl/8.5.0'])
            ->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('visitorStats.today', 1));

        // A genuinely distinct visitor IP increments all three counters live
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'])
            ->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('visitorStats.today', 2)
                ->where('visitorStats.month', 2)
                ->where('visitorStats.year', 2)
            );

        // Rotating fake User-Agents from a single flood IP is capped at 10 per day
        for ($i = 1; $i <= 12; $i++) {
            $this->flushSession();
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
                ->withHeaders(['User-Agent' => "CustomBrowser/{$i}.0"])
                ->get('/')
                ->assertStatus(200);
        }

        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8'])
            ->withHeaders(['User-Agent' => 'curl/8.5.0'])
            ->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('visitorStats.today', 12)
                ->where('visitorStats.month', 12)
                ->where('visitorStats.year', 12)
            );
    }

    public function test_cod_checkout_skips_pending_payment_blocks_midtrans_and_verifies_on_delivery(): void
    {
        $buyer = User::where('role', 'buyer')->first();
        $address = Address::where('user_id', $buyer->id)->first();
        $product = Product::where('stock', '>', 5)->with('store.user')->first();
        $seller = $product->store->user;

        $this->actingAs($buyer)->post('/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $response = $this->actingAs($buyer)->post('/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ]);

        $order = Order::where('buyer_id', $buyer->id)->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('cod', $order->payment_method);
        $this->assertSame('processing', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
        $response->assertRedirect(route('orders.show', $order->order_number));

        $this->actingAs($buyer)
            ->postJson("/orders/{$order->order_number}/snap-token")
            ->assertStatus(400)
            ->assertJsonPath('message', 'Pesanan COD dibayar tunai saat kurir tiba dan tidak menggunakan pembayaran Midtrans.');

        $this->actingAs($seller)
            ->post("/seller/orders/{$order->id}/shipping", [
                'shipping_courier' => 'Kurir Toko',
                'shipping_tracking_number' => 'COD-RESI-001',
            ])
            ->assertSessionHas('success');

        $this->actingAs($buyer)
            ->post("/orders/{$order->order_number}/confirm")
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame('verified', $order->payment_status);
    }

    public function test_manual_qris_checkout_requires_store_qris_image(): void
    {
        $buyer = User::where('role', 'buyer')->firstOrFail();
        $address = Address::where('user_id', $buyer->id)->firstOrFail();
        $product = Product::where('stock', '>', 5)->with('store')->firstOrFail();
        $store = $product->store;
        $store->update(['qris_image' => null]);

        $this->actingAs($buyer)->post('/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $this->actingAs($buyer)
            ->get('/checkout')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('supportsManualQris', false));

        $this->actingAs($buyer)
            ->post('/checkout', [
                'address_id' => $address->id,
                'payment_method' => 'qris',
            ])
            ->assertSessionHas('error');

        $store->update(['qris_image' => 'stores/qris/sample.png']);

        $this->actingAs($buyer)
            ->get('/checkout')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('supportsManualQris', true));

        $this->actingAs($buyer)
            ->post('/checkout', [
                'address_id' => $address->id,
                'payment_method' => 'qris',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'payment_method' => 'qris',
            'status' => 'pending_payment',
        ]);
    }

    public function test_custom_inertia_error_pages_render_for_404_and_403_html_requests(): void
    {
        $this->get('/halaman-yang-tidak-pernah-ada')
            ->assertStatus(404)
            ->assertInertia(fn ($page) => $page
                ->component('Errors/HttpError')
                ->where('status', 404)
            );

        $this->get('/products/ikan-fiktif-404')
            ->assertStatus(404)
            ->assertInertia(fn ($page) => $page
                ->component('Errors/HttpError')
                ->where('status', 404)
            );

        $buyer = User::where('role', 'buyer')->firstOrFail();
        $this->actingAs($buyer)
            ->get('/admin')
            ->assertStatus(404)
            ->assertInertia(fn ($page) => $page
                ->component('Errors/HttpError')
                ->where('status', 404)
            );

        $this->actingAs($buyer)
            ->get('/seller/products')
            ->assertStatus(403)
            ->assertInertia(fn ($page) => $page
                ->component('Errors/HttpError')
                ->where('status', 403)
            );

        $this->getJson('/api/tidak-ada')->assertStatus(404)->assertJsonStructure(['message']);
    }

    public function test_admin_can_log_in_separately_while_buyer_session_remains_active(): void
    {
        $buyer = User::where('role', 'buyer')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        // Log in as buyer on default web guard
        $this->post('/login', [
            'email' => $buyer->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($buyer, 'web');

        $adminPath = '/'.config('app.admin_path');

        // Default /admin returns 404 while custom admin path is gated by its separate login
        $this->get('/admin')->assertNotFound();
        $this->get('/admin/login')->assertNotFound();
        $this->get($adminPath)->assertRedirect($adminPath.'/login');
        $this->get($adminPath.'/fish-guides')->assertRedirect($adminPath.'/login');
        $this->get($adminPath.'/transaction-reports')->assertRedirect($adminPath.'/login');
        $this->get($adminPath.'/login')
            ->assertStatus(200)
            ->assertSee('Login Admin Dunia Ikan');

        // Reject wrong password
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'Adminkuy@kuyloh.com',
                'password' => 'wrong-password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        $this->assertGuest('admin');

        // Log into admin panel via Filament Livewire login with mixed-case email while web buyer remains logged in
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'Adminkuy@kuyloh.com',
                'password' => 'Asikinwow99@1',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertSame('adminkuy@kuyloh.com', $admin->email);
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertAuthenticatedAs($buyer, 'web');

        // Unified Filament admin dashboard works while buyer storefront routes stay isolated
        $this->get($adminPath)
            ->assertStatus(200)
            ->assertSee('Ringkasan Platform')
            ->assertSee('Pendapatan Terverifikasi')
            ->assertSee('Total Penjualan')
            ->assertSee('Aktivitas Pesanan')
            ->assertSee('Transaksi Terbesar')
            ->assertSee('Pesanan Berdasarkan Kota');

        $this->get('/admin-portal')->assertNotFound();
        $this->get('/orders')->assertStatus(200);

        // Logging out of admin keeps the buyer web session intact
        $this->post($adminPath.'/logout')->assertRedirect($adminPath.'/login');
        $this->assertGuest('admin');
        $this->assertAuthenticatedAs($buyer, 'web');
    }

    public function test_homepage_cache_invalidates_when_seller_creates_product(): void
    {
        $this->get('/')->assertStatus(200);

        $seller = User::where('role', 'seller')->whereHas('store')->firstOrFail();
        $category = Category::where('slug', 'ikan-hias')->firstOrFail();

        $this->actingAs($seller)
            ->post('/seller/products', [
                'category_id' => $category->id,
                'name' => 'Betta Cache Flush Specimen',
                'description' => 'Freshly added betta specimen for homepage cache invalidation.',
                'price' => 150000,
                'stock' => 4,
                'is_active' => true,
                'is_fish' => true,
                'species_name' => 'Betta splendens',
                'morph_trait' => 'Galaxy',
            ])
            ->assertRedirect(route('seller.products.index'));

        $this->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('featuredFish.0.name', 'Betta Cache Flush Specimen'));
    }

    public function test_cached_home_and_product_filters_survive_database_serialization_without_php_classes(): void
    {
        config(['cache.default' => 'database']);
        Cache::purge('database');

        // Prime cache (miss), then verify second hit unserializes pure arrays even with serializable_classes=false.
        $this->get('/')->assertStatus(200);
        $this->get('/')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->has('categories.0.slug')
                ->has('featuredFish.0.name')
                ->has('featuredStores.0.slug')
            );

        $this->get('/products?water_type=freshwater')->assertStatus(200);
        $this->get('/products?water_type=freshwater')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->has('categories.0.slug')
                ->has('cities.0')
            );
    }

    public function test_seo_metadata_structured_data_robots_and_sitemap_render_cleanly(): void
    {
        config(['services.google.site_verification' => 'verify-dunia-ikan-123']);

        $home = $this->get('/')->assertStatus(200);
        $home->assertSee('<meta name="application-name" content="Dunia Ikan">', false);
        $home->assertSee('<meta name="google-site-verification" content="verify-dunia-ikan-123">', false);
        $home->assertSee('application/ld+json', false);
        $home->assertSee('"alternateName":["DuniaIkan","Dunia Ikan Aquatic"]', false);
        $home->assertSee('SearchAction', false);
        $home->assertSee('?q={search_term_string}', false);
        $home->assertSee('<noscript>', false);

        $catalog = $this->get('/products?category=ikan-hias&utm_source=test')->assertStatus(200);
        $catalog->assertSee('rel="canonical" href="'.url('/products?category=ikan-hias').'"', false);

        $productSlug = Product::where('is_active', true)->value('slug');
        $productPage = $this->get("/products/{$productSlug}")->assertStatus(200);
        $productPage->assertSee('property="og:type" content="product"', false);
        $productPage->assertSee('"priceCurrency":"IDR"', false);
        $productPage->assertSee('"BreadcrumbList"', false);

        $guideId = FishGuide::where('is_active', true)->value('id');
        $guidePage = $this->get("/guides/{$guideId}")->assertStatus(200);
        $guidePage->assertSee('property="og:type" content="article"', false);
        $guidePage->assertSee('"@type":"Article"', false);

        $storeSlug = Store::where('is_active', true)->value('slug');
        $storePage = $this->get("/stores/{$storeSlug}")->assertStatus(200);
        $storePage->assertSee('"@type":["LocalBusiness","Store"]', false);

        $loginPage = $this->get('/login')->assertStatus(200);
        $loginPage->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $robots = $this->get('/robots.txt')->assertStatus(200);
        $robots->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $robots->assertSee('Disallow: /admin', false);
        $robots->assertSee('Sitemap: '.url('/sitemap.xml'), false);
        $this->assertEmpty($robots->headers->getCookies());
        $this->assertStringContainsString('public', (string) $robots->headers->get('Cache-Control'));

        $sitemap = $this->get('/sitemap.xml')->assertStatus(200);
        $sitemap->assertSee('xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"', false);
        $sitemap->assertSee('/products?water_type=saltwater', false);
        $this->assertEmpty($sitemap->headers->getCookies());
        $this->assertStringContainsString('public', (string) $sitemap->headers->get('Cache-Control'));
    }

    public function test_seller_receives_pending_incoming_order_count_in_shared_inertia_props(): void
    {
        $store = Store::firstOrFail();
        $seller = User::findOrFail($store->user_id);
        $buyer = User::where('role', 'buyer')->firstOrFail();

        Order::where('store_id', $store->id)->delete();

        $makeOrder = fn (string $num, string $status): Order => Order::create([
            'order_number' => $num,
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'status' => $status,
            'payment_method' => 'midtrans',
            'payment_status' => $status === 'processing' ? 'verified' : 'unpaid',
            'total_product_amount' => 50000,
            'shipping_cost' => 20000,
            'grand_total' => 70000,
            'shipping_recipient_name' => 'Buyer Test',
            'shipping_phone' => '081234567890',
            'shipping_city' => 'Bandung',
            'shipping_address' => 'Jl. Ikan No. 1',
        ]);

        $processingOrder = $makeOrder('DI-BADGE-01', 'processing');
        $makeOrder('DI-BADGE-02', 'awaiting_confirmation');
        $makeOrder('DI-BADGE-03', 'shipped');
        $makeOrder('DI-BADGE-04', 'pending_payment');

        $this->actingAs($seller)
            ->get('/seller/orders')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sellerPendingOrderCount', 2));

        $processingOrder->update(['status' => 'shipped']);

        $this->actingAs($seller)
            ->get('/seller/orders')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sellerPendingOrderCount', 1));

        $this->actingAs($buyer)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sellerPendingOrderCount', 0));
    }
}
