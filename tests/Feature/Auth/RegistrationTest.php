<?php

namespace Tests\Feature\Auth;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\FishGuides\Pages\CreateFishGuide;
use App\Filament\Resources\FishGuides\Pages\ListFishGuides;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Category;
use App\Models\FishGuide;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '0812-3456-7890',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'phone' => '081234567890',
            'role' => 'buyer',
            'seller_status' => 'none',
        ]);
    }

    public function test_seller_registration_requires_store_name_and_starts_pending(): void
    {
        $invalid = $this->post('/register', [
            'name' => 'Calon Penjual',
            'email' => 'calon@example.com',
            'phone' => '081234567890',
            'password' => 'password',
            'password_confirmation' => 'password',
            'account_type' => 'seller',
        ]);

        $invalid->assertSessionHasErrors('seller_store_name');
        $this->assertGuest();

        $response = $this->post('/register', [
            'name' => 'Calon Penjual',
            'email' => 'calon@example.com',
            'phone' => '+62 812-3456-7890',
            'password' => 'password',
            'password_confirmation' => 'password',
            'account_type' => 'seller',
            'seller_store_name' => 'Garuda Koi Farm',
            'seller_application_note' => 'Budidaya koi berkualitas di Bandung',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'calon@example.com')->firstOrFail();
        $this->assertSame('+6281234567890', $user->phone);
        $this->assertSame('buyer', $user->role);
        $this->assertSame('pending', $user->seller_status);
        $this->assertSame('Garuda Koi Farm', $user->seller_store_name);

        // Dashboard routes pending seller applicant to verification status page, and seller routes stay blocked
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('seller.store.create'));

        $this->actingAs($user)
            ->get('/seller/products')
            ->assertStatus(403);
    }

    public function test_registration_rejects_invalid_emails(): void
    {
        foreach (['budi@gmail', 'budi@gmailcom', 'budi@gmail.', 'budi@gmail.c', 'budi@.com'] as $badEmail) {
            $this->post('/register', [
                'name' => 'Pembeli Uji',
                'email' => $badEmail,
                'phone' => '081234567890',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'account_type' => 'buyer',
            ])->assertSessionHasErrors('email');

            $this->assertGuest();
        }
    }

    public function test_registration_and_seller_application_require_valid_phone(): void
    {
        foreach (['', '12345', '1234567890', '0800000000', '0812abcd567'] as $badPhone) {
            $this->post('/register', [
                'name' => 'Pembeli Tanpa HP Valid',
                'email' => 'buyer-phone-check@gmail.com',
                'phone' => $badPhone,
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'account_type' => 'buyer',
            ])->assertSessionHasErrors('phone');

            $this->assertGuest();
        }

        foreach (['', '12345', '0800000000'] as $badPhone) {
            $this->post('/register', [
                'name' => 'Penjual Tanpa HP Valid',
                'email' => 'seller-phone-check@gmail.com',
                'phone' => $badPhone,
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'account_type' => 'seller',
                'seller_store_name' => 'Nusantara Koi',
            ])->assertSessionHasErrors('phone');

            $this->assertGuest();
        }

        $buyerWithoutPhone = User::factory()->create([
            'role' => 'buyer',
            'seller_status' => 'none',
            'phone' => null,
        ]);

        $this->actingAs($buyerWithoutPhone)->post('/seller/register', [
            'seller_store_name' => 'Farm Tanpa Nomor',
            'phone' => '12345',
        ])->assertSessionHasErrors('phone');

        $approvedSeller = User::factory()->create([
            'role' => 'seller',
            'seller_status' => 'approved',
            'phone' => '081234567890',
        ]);

        $this->actingAs($approvedSeller)->post('/seller/register', [
            'name' => 'Toko Nomor Salah',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'address' => 'Jl. Asia Afrika No. 1',
            'phone' => '1234567890',
        ])->assertSessionHasErrors('phone');
    }

    public function test_unverified_buyer_cannot_bypass_admin_approval_via_seller_register(): void
    {
        $buyer = User::factory()->create([
            'role' => 'buyer',
            'seller_status' => 'none',
        ]);

        $response = $this->actingAs($buyer)->post('/seller/register', [
            'seller_store_name' => 'Bypass Farm',
            'phone' => '081299887766',
            'seller_application_note' => 'Ingin langsung jualan',
        ]);

        $response->assertRedirect(route('seller.store.create'));

        $buyer->refresh();
        $this->assertSame('081299887766', $buyer->phone);
        $this->assertSame('buyer', $buyer->role);
        $this->assertSame('pending', $buyer->seller_status);
        $this->assertNull($buyer->store);
    }

    public function test_admin_can_approve_and_reject_seller_applications(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $applicant = User::factory()->create([
            'role' => 'buyer',
            'seller_status' => 'pending',
            'seller_store_name' => 'Nusantara Betta',
        ]);
        $rejectedApplicant = User::factory()->create([
            'role' => 'buyer',
            'seller_status' => 'pending',
            'seller_store_name' => 'Toko Ditolak',
        ]);

        $adminPath = '/'.config('app.admin_path');

        // Default /admin and legacy /admin-portal paths return 404 so panel location stays hidden
        $this->actingAs($applicant)->get('/admin')->assertNotFound();
        $this->actingAs($applicant)->get('/admin-portal/users')->assertNotFound();

        // Admin approves first applicant via Filament UserResource table action
        $this->actingAs($admin, 'admin');

        Livewire::test(ListUsers::class)
            ->callTableAction('approveSeller', $applicant);

        $applicant->refresh();
        $this->assertSame('seller', $applicant->role);
        $this->assertSame('approved', $applicant->seller_status);
        $this->assertNotNull($applicant->seller_reviewed_at);

        // Approved seller can now open their store at /seller/register
        $this->actingAs($applicant)
            ->post('/seller/register', [
                'name' => 'Nusantara Betta',
                'city' => 'Kota Bandung',
                'province' => 'Jawa Barat',
                'address' => 'Jl. Braga No. 12',
                'phone' => '081234567890',
            ])
            ->assertRedirect(route('seller.products.index'));

        $this->assertDatabaseHas('stores', [
            'user_id' => $applicant->id,
            'name' => 'Nusantara Betta',
        ]);

        // Admin rejects second applicant via Filament UserResource table action
        $this->actingAs($admin, 'admin');

        Livewire::test(ListUsers::class)
            ->callTableAction('rejectSeller', $rejectedApplicant);

        $rejectedApplicant->refresh();
        $this->assertSame('buyer', $rejectedApplicant->role);
        $this->assertSame('rejected', $rejectedApplicant->seller_status);
        $this->actingAs($rejectedApplicant)
            ->get('/seller/products')
            ->assertStatus(403);

        // Filament Users management page renders cleanly for admin
        $this->actingAs($admin, 'admin')
            ->get($adminPath.'/users')
            ->assertStatus(200);
    }

    public function test_admin_dashboard_and_filament_crud_routes_are_connected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'buyer', 'seller_status' => 'none']);
        $adminPath = '/'.config('app.admin_path');

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertRedirect(url($adminPath));

        foreach ([
            $adminPath,
            $adminPath.'/transaction-reports',
            $adminPath.'/fish-guides',
            $adminPath.'/categories',
            $adminPath.'/products',
            $adminPath.'/stores',
            $adminPath.'/orders',
            $adminPath.'/users',
        ] as $filamentPath) {
            $this->actingAs($admin, 'admin')->get($filamentPath)->assertStatus(200);
        }

        // Guessable default /admin and legacy /admin-portal paths return 404.
        foreach (['/admin', '/admin/login', '/admin/users', '/admin-portal', '/admin-portal/reports'] as $hiddenPath) {
            $this->actingAs($admin, 'admin')->get($hiddenPath)->assertNotFound();
        }

        $this->actingAs($admin, 'admin');

        // Category CRUD in Filament
        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Udang Hias',
                'slug' => 'udang-hias',
                'description' => 'Caridina & Neocaridina',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = Category::where('slug', 'udang-hias')->firstOrFail();
        $category->delete();

        // FishGuide CRUD + toggleActive in Filament
        Livewire::test(CreateFishGuide::class)
            ->fillForm([
                'title' => 'Karantina Ikan Baru',
                'fish_type' => 'Semua Ikan',
                'category' => 'Perawatan Dasar',
                'symptoms' => 'Stres perjalanan',
                'possible_causes' => 'Aklimatisasi mendadak',
                'care_instructions' => 'Apungkan kantong 15 menit',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $guide = FishGuide::where('title', 'Karantina Ikan Baru')->firstOrFail();

        Livewire::test(ListFishGuides::class)
            ->callTableAction('toggleActive', $guide);

        $this->assertFalse($guide->fresh()->is_active);
        $guide->delete();

        // User role update in Filament EditUser
        Livewire::test(EditUser::class, ['record' => $buyer->getRouteKey()])
            ->fillForm([
                'role' => 'seller',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('seller', $buyer->fresh()->role);
    }
}
