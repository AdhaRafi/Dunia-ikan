<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoredMedia;
use App\Models\User;
use App\Support\MediaStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MediaStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_image_persists_to_database_and_serves_when_disk_is_cleared(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('fish-preview.png', 16, 16);
        $path = MediaStorage::store($file, 'products');

        $this->assertNotSame('', $path);
        Storage::disk('public')->assertExists($path);

        $record = StoredMedia::where('path', $path)->first();
        $this->assertNotNull($record);
        $this->assertSame('image/png', $record->mime_type);
        $this->assertGreaterThan(0, $record->size);

        $expectedBytes = Storage::disk('public')->get($path);

        // Simulate a serverless cold start where /tmp/storage files have been wiped.
        Storage::disk('public')->delete($path);
        Storage::disk('public')->assertMissing($path);

        $response = $this->get('/storage/'.$path);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
        $this->assertSame($expectedBytes, $response->getContent());
    }

    public function test_deleting_media_removes_both_disk_file_and_database_record(): void
    {
        Storage::fake('public');

        $path = MediaStorage::store(UploadedFile::fake()->image('store-logo.jpg'), 'stores');
        $this->assertNotNull(StoredMedia::where('path', $path)->first());

        MediaStorage::delete('/storage/'.$path);

        Storage::disk('public')->assertMissing($path);
        $this->assertNull(StoredMedia::where('path', $path)->first());
        $this->get('/storage/'.$path)->assertNotFound();
    }

    public function test_storage_route_returns_not_found_for_missing_or_traversal_paths(): void
    {
        Storage::fake('public');

        $this->get('/storage/products/missing-file.jpg')->assertNotFound();
        $this->get('/storage/..%2F.env')->assertNotFound();
        $this->get('/storage/stores/../secret.png')->assertNotFound();
    }

    public function test_filament_product_image_upload_persists_public_url_and_flushes_catalog_cache(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create(['role' => 'seller']);
        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Farm Cupang Nusantara',
            'slug' => 'farm-cupang-nusantara',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'address' => 'Jl. Ikan No. 1',
            'phone' => '081234567890',
            'is_active' => true,
        ]);
        $category = Category::create([
            'name' => 'Ikan Hias',
            'slug' => 'ikan-hias',
        ]);
        $product = Product::create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Cupang Plakat',
            'slug' => 'cupang-plakat',
            'description' => 'Cupang sehat siap kirim.',
            'price' => 220000,
            'stock' => 8,
            'image' => '/images/products/cupang-plakat.jpg',
            'is_active' => true,
        ]);

        // Seed stale homepage cache before editing in Filament.
        Cache::put('home_page_payload_v3', ['stale' => true], 60);

        $this->actingAs($admin, 'admin');

        // 1. Editing non-image fields must preserve existing static /images/products/... path.
        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm([
                'name' => 'Cupang Ijo',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Cupang Ijo', $product->name);
        $this->assertSame('/images/products/cupang-plakat.jpg', $product->image);
        $this->assertFalse(Cache::has('home_page_payload_v3'));

        // 2. Replacing the image in Filament (clearing existing FilePond entry then uploading new file)
        // saves to public disk + stored_media with /storage/ URL.
        $upload = UploadedFile::fake()->image('cupang-ijo.png', 24, 24);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->set('data.image', [])
            ->fillForm([
                'image' => $upload,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertNotNull($product->image);
        $this->assertStringStartsWith('/storage/products/', $product->image);

        $storagePath = MediaStorage::normalizePath($product->image);
        Storage::disk('public')->assertExists($storagePath);
        $this->assertNotNull(StoredMedia::where('path', $storagePath)->first());

        // Simulate Railway container disk wipe and verify storefront image route still serves 200.
        Storage::disk('public')->delete($storagePath);
        $this->get($product->image)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Filament preview metadata also resolves from stored_media fallback.
        $preview = MediaStorage::filamentUploadedFile($product->image);
        $this->assertNotNull($preview);
        $this->assertSame(url($product->image), $preview['url']);
        $this->assertSame('image/png', $preview['type']);
    }

    public function test_product_image_accessor_normalizes_bare_storage_paths(): void
    {
        $product = new Product(['image' => 'products/legacy-upload.jpg']);
        $this->assertSame('/storage/products/legacy-upload.jpg', $product->image);

        $staticProduct = new Product(['image' => '/images/products/cupang-halfmoon.jpg']);
        $this->assertSame('/images/products/cupang-halfmoon.jpg', $staticProduct->image);

        $externalProduct = new Product(['image' => 'https://example.com/fish.webp']);
        $this->assertSame('https://example.com/fish.webp', $externalProduct->image);
    }
}
