# Dunia Ikan — Marketplace Ikan Hias & Aquascape

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3%2F8.4-777BB4?style=flat-square&logo=php&logoColor=white)
![React](https://img.shields.io/badge/React-18-61DAFB?style=flat-square&logo=react&logoColor=black)
![Inertia.js](https://img.shields.io/badge/Inertia.js-v2-9553E9?style=flat-square)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)
![Filament](https://img.shields.io/badge/Filament-v5-FDAE4B?style=flat-square)

**Dunia Ikan** adalah platform marketplace multi-penjual untuk ikan hias tropis (air tawar, air laut, air payau), varian/morph genetik, serta flora dan perlengkapan aquascape yang terinspirasi dari pola taksonomi dan standar keselamatan hewan [MorphMarket](https://www.morphmarket.com/).

---

## Tech Stack

| Lapisan | Teknologi |
| --- | --- |
| **Backend & Auth** | Laravel 13 (`^13.17`), PHP 8.3/8.4, Laravel Breeze, Laravel Sanctum, Ziggy |
| **Frontend & UI** | React 18, Inertia.js v2, Vite 6, Tailwind CSS 3, Headless UI, Hugeicons SVG |
| **Admin Panel** | Filament v5 (jalur dinamis `/{ADMIN_PATH}`, default lokal `/kelola-dunia-ikan`) |
| **Database** | PostgreSQL (produksi), SQLite / MySQL (pengembangan lokal) |
| **Integrasi & Keamanan** | Midtrans Snap, Google & Facebook OAuth, Cloudflare Turnstile, Google Gemini AI (Asisten Kiko) |
| **Container & Deploy** | Docker multi-stage (`Dockerfile.vercel`), FrankenPHP + Caddy (`Caddyfile`), Railway |
| **Testing & Formatter** | PHPUnit 12, Laravel Pint |

---

## Fitur Utama

1. **Taksonomi Biologi & Filter Spesimen (`FishDetail`)**
   - Pencatatan nama ilmiah, morph/trait, jenis kelamin (`male`, `female`, `pair`, `unsexed`), fase ukuran, tipe air (`freshwater`, `saltwater`, `brackish`), minimal volume tank, rentang suhu & pH, tingkat perawatan, temperamen, dan asal pembiakan.
2. **Standar Garansi Hidup (D.O.A. Policy) & Ulasan Toko**
   - Setiap toko memiliki kebijakan garansi Death On Arrival yang ditampilkan pada halaman produk dan profil toko, beserta rating & ulasan pembeli (`StoreReview`).
3. **Checkout Multi-Toko & Tiga Jalur Pembayaran**
   - Pesanan dipisah otomatis per toko.
   - Mendukung **Midtrans Snap** (QRIS, Virtual Account, Kartu, dll. lengkap dengan webhook `/midtrans/notification`, sinkronisasi status, dan halaman finish), **Transfer Bank Manual / Unggah Bukti Bayar**, serta **COD (Bayar di Tempat)** yang langsung diproses toko.
4. **Dual Auth Guard Terisolasi (`web` & `admin`) + OAuth + Anti-Bot**
   - Login Pembeli & Penjual melalui `/login` (`guard: web`), termasuk login sosial Google/Facebook dan registrasi penangkar baru melalui `/register`.
   - Login Administrator terpisah melalui `/{ADMIN_PATH}/login` (`guard: admin`, default lokal `/kelola-dunia-ikan/login`), sementara jalur umum `/admin` dinonaktifkan (404) demi keamanan.
   - Autentikasi dilindungi **Cloudflare Turnstile** (saat key dikonfigurasi) dan rate limiting percobaan login.
5. **Chatbot Asisten AI "Kiko" (Google Gemini)**
   - Konsultasi gejala penyakit ikan, rekomendasi stok produk/toko dari database, pencarian foto referensi, dan ilustrasi ikan. Jika `GEMINI_API_KEY` belum diisi atau layanan tidak tersedia, chatbot memakai fallback panduan perawatan (`FishGuide`) dan katalog aktif.
6. **UI Dwibahasa (`ID` / `EN`) & Dark/Light Mode**
   - Pengaturan bahasa dan tema tersedia di header aplikasi (`resources/js/lib/i18n.jsx`, `TopHeader.jsx`).

---

## Struktur Proyek

> **Catatan Arsitektur (Laravel + Inertia Monolith):**
> Dunia Ikan menggunakan struktur resmi **Laravel MVC + Inertia.js**, di mana kode **Backend** (`app/`, `routes/`, `bootstrap/`, `config/`) dan **Frontend React** (`resources/`, `public/`) berada dalam satu repository terpadu agar routing, validasi, autentikasi session, build Vite, dan deployment Docker Railway berjalan mulus tanpa lapisan proxy terpisah.
> Untuk melihat folder terkelompok secara visual per bagian (**Backend**, **Frontend**, **Database**, **Testing**, **Docs**) di VS Code, buka file `dunia-ikan.code-workspace` melalui **File -> Open Workspace from File...**.

### Pembagian Area Utama

| Bagian | Lokasi Folder | Fungsi Utama |
| --- | --- | --- |
| **Backend (Umum, Pembeli & API)** | `app/Http/Controllers/`, `app/Http/Middleware/`, `app/Http/Requests/`, `app/Http/Resources/`, `app/Models/`, `app/Services/`, `app/Support/`, `routes/`, `bootstrap/` | Logika bisnis marketplace, REST API v1, autentikasi (email & OAuth), validasi kontak, chat toko, komunitas, Midtrans, dan chatbot Kiko |
| **Backend (Penjual / Seller)** | `app/Http/Controllers/Seller/` | Kelola profil toko, produk/morf ikan, dan pesanan masuk khusus akun penjual |
| **Admin Panel (Filament v5)** | `app/Filament/`, `app/Http/Controllers/Admin/`, `app/Providers/Filament/`, `app/Services/AdminAnalyticsService.php` | Dashboard analitik & peta distribusi kota Indonesia, persetujuan penjual, CRUD master data, dan ekspor laporan CSV |
| **Frontend (Publik & Pembeli)** | `resources/js/Components/`, `resources/js/Layouts/` (`AppLayout`, `GuestLayout`), `resources/js/Pages/`, `resources/js/lib/`, `resources/css/`, `resources/views/`, `public/` | Antarmuka React + Inertia + Tailwind, komponen UI, ikon Hugeicons, tema gelap/terang, i18n (`ID`/`EN`), dan aset statis |
| **Frontend (Portal Penjual)** | `resources/js/Layouts/SellerLayout.jsx`, `resources/js/Pages/Seller/` | Dashboard khusus penjual (produk, badge notifikasi & pengelolaan pesanan masuk, profil toko & DOA) |
| **Database** | `database/` (`migrations/`, `seeders/`, `factories/`) | Skema tabel PostgreSQL/SQLite, data awal, dan factory untuk testing |
| **Testing** | `tests/` (`Feature/`, `Unit/`) | Pengujian otomatis PHPUnit (marketplace, auth, social auth, chat, Midtrans, API v1, laporan admin, keamanan) |
| **Dokumentasi** | `docs/` | Dokumen analisis kebutuhan dan laporan proyek |
| **Konfigurasi & Deploy** | `config/`, `Caddyfile`, `Dockerfile.vercel`, `docker-entrypoint.sh` | Pengaturan framework Laravel, guard auth, dan pipeline Docker/Railway |

### Pohon Folder Berlabel

```text
.
├── app/                                            # [BACKEND & ADMIN] Seluruh kode PHP aplikasi Laravel
│   ├── Filament/                                   # [ADMIN] Panel Admin Filament v5 (/{ADMIN_PATH})
│   │   ├── Pages/
│   │   │   ├── Auth/AdminLogin.php                 # [ADMIN] Halaman login admin + Turnstile & rate limit
│   │   │   ├── Dashboard.php                       # [ADMIN] Beranda dashboard analitik admin
│   │   │   └── TransactionReports.php              # [ADMIN] Halaman laporan & rekap transaksi
│   │   ├── Resources/                              # [ADMIN] CRUD Filament: Categories, FishGuides, Orders, Products, Stores, Users
│   │   └── Widgets/                                # [ADMIN] Grafik tren penjualan, peta distribusi kota Indonesia, statistik & top transaksi
│   ├── Http/
│   │   ├── Controllers/                            # [BACKEND] Pengendali request web & API
│   │   │   ├── Admin/                              # [ADMIN] ReportController (ekspor CSV laporan transaksi admin)
│   │   │   ├── Api/                                # [BACKEND / API] SystemController & endpoint REST API V1
│   │   │   ├── Auth/                               # [BACKEND / AUTH] Login, register, OAuth Google/Facebook, reset password, logout admin
│   │   │   ├── Seller/                             # [BACKEND / SELLER] Manajemen toko, produk, dan pesanan penjual (/seller/*)
│   │   │   └── *.php                               # [BACKEND / BUYER] Beranda, katalog, toko, favorit, keranjang, checkout, order, ulasan, panduan, chat toko, komunitas, chatbot Kiko, Midtrans, sitemap
│   │   ├── Middleware/                             # [BACKEND] Role guard (EnsureUserHasRole), AuthenticateAdminPanel, shared props Inertia, & SecurityHeaders
│   │   ├── Requests/                               # [BACKEND] Validasi request (LoginRequest, ProfileUpdateRequest)
│   │   └── Resources/                              # [BACKEND / API] Transformasi JSON API (Product, Store, Category, FishDetail, FishGuide, User, Cart, Address, Order)
│   ├── Models/                                     # [BACKEND / DATA] Model Eloquent (User, Store, Product, FishDetail, Order, StoreConversation, StoreMessage, GlobalMessage, Favorite, ChatSession, StoredMedia, dll.)
│   ├── Providers/                                  # [BACKEND & ADMIN] AppServiceProvider & Filament/AdminPanelProvider
│   ├── Services/                                   # [BACKEND & ADMIN] AdminAnalyticsService, TurnstileVerifier, KikoMarketplaceInsights, KikoImageSearch, KikoImageGenerator
│   └── Support/                                    # [BACKEND] Helper bersama (ContactValidation, MediaStorage, SeoMetadata)
├── bootstrap/                                      # [BACKEND] Konfigurasi boot Laravel, middleware, CSRF exception Midtrans, route sitemap/robots, & error Inertia
├── config/                                         # [CONFIG] Pengaturan Laravel (auth guard web/admin, admin_path, services, cors, sanctum, ziggy)
├── database/                                       # [DATABASE] Skema & data basis data
│   ├── factories/                                  # [DATABASE / TESTING] Factory data dummy untuk PHPUnit
│   ├── migrations/                                 # [DATABASE] Migrasi tabel marketplace, chat toko, komunitas, favorit, Midtrans, dll.
│   └── seeders/                                    # [DATABASE] DatabaseSeeder, FishSpeciesExpansionSeeder, StoreReviewSeeder
├── docs/                                           # [DOCS] Dokumen analisis kebutuhan dan laporan proyek
├── public/                                         # [FRONTEND / ASET] File publik yang diakses langsung browser
│   ├── images/                                     # [FRONTEND] Logo brand, banner, kategori, foto produk, avatar & maskot Kiko
│   └── videos/                                     # [FRONTEND] Video latar hero halaman utama
├── resources/                                      # [FRONTEND] Kode antarmuka pengguna (React + Inertia + Tailwind + Blade)
│   ├── css/app.css                                 # [FRONTEND] Entry styling Tailwind CSS & token tema laut
│   ├── js/
│   │   ├── Components/                             # [FRONTEND] Komponen UI: TopHeader, UserDropdown, Sidebar, Footer, ProductCard, ChatbotWidget, KikoAquariumCanvas, FaqSection, Icons, dll.
│   │   ├── Layouts/                                # [FRONTEND] Kerangka halaman: AppLayout (publik/pembeli), GuestLayout (login/daftar), SellerLayout ([FRONTEND / SELLER])
│   │   ├── Pages/                                  # [FRONTEND] Halaman Inertia per fitur
│   │   │   ├── Auth/                               # [FRONTEND / AUTH] Login, Register, lupa/reset kata sandi
│   │   │   ├── Chat/, Community/, Favorites/       # [FRONTEND / BUYER] Chat Toko 2 arah, chat global komunitas, daftar favorit
│   │   │   ├── Products/, Stores/, Guides/         # [FRONTEND / PUBLIK] Katalog ikan, halaman toko, panduan perawatan
│   │   │   ├── Cart/, Checkout/, Orders/, Addresses/, Profile/ # [FRONTEND / BUYER] Keranjang, checkout, pesanan, buku alamat, profil akun
│   │   │   ├── Seller/                             # [FRONTEND / SELLER] Portal penjual (kelola produk, pesanan masuk, buat/edit toko)
│   │   │   ├── Errors/                             # [FRONTEND] Halaman error 403/404 Inertia
│   │   │   └── Welcome.jsx                         # [FRONTEND / PUBLIK] Halaman beranda utama
│   │   └── lib/                                    # [FRONTEND] Helper client (i18n.jsx, navigation.js, guideMeta.js, validation.js)
│   └── views/                                      # [FRONTEND & ADMIN] app.blade.php (root Inertia) & view Blade kustom Filament (tema, Turnstile, peta kota, laporan)
├── routes/                                         # [BACKEND / ROUTING] Pemetaan URL ke controller
│   ├── web.php                                     # [BACKEND] Route publik, pembeli, penjual (/seller/*), chat, Midtrans, chatbot, & ekspor laporan admin
│   ├── auth.php                                    # [BACKEND / AUTH] Route login, register, OAuth sosial, verifikasi email, reset sandi
│   ├── api.php                                     # [BACKEND / API] Endpoint REST API (/api/health, /api/user, /api/v1/*)
│   └── console.php                                 # [BACKEND / CLI] Perintah Artisan CLI
├── tests/                                          # [TESTING] Suite pengujian otomatis PHPUnit
│   ├── Feature/                                    # [TESTING] Tes fitur (Auth, Api/V1, Marketplace, Midtrans, StoreChat, GlobalChat, Favorite, AdminReport, Profile, SecurityHardening, Chatbot)
│   └── Unit/                                       # [TESTING] Tes unit terisolasi
├── Caddyfile                                       # [CONFIG & DEPLOY] Webserver FrankenPHP/Caddy
├── Dockerfile.vercel                               # [CONFIG & DEPLOY] Multi-stage Docker image aktif untuk Railway (Node 22 + FrankenPHP PHP 8.4)
└── docker-entrypoint.sh                            # [CONFIG & DEPLOY] Skrip startup container (migrasi & cache)
```

---

## Cara Menggunakan & Menjalankan Lokal

### 1. Persyaratan Sistem
- **PHP >= 8.3** (disarankan PHP 8.4) dengan ekstensi `pdo_pgsql` / `pdo_sqlite`, `intl`, `mbstring`, `bcmath`, `zip`, `gd`
- **Composer**
- **Node.js >= 18 & npm**
- **Database:** PostgreSQL (direkomendasikan untuk produksi) atau SQLite (praktis untuk lokal)

### 2. Instalasi Dependensi & Pengaturan `.env`
```bash
git clone https://github.com/AdhaRafi/Dunia-ikan.git
cd Dunia-ikan

composer install
cp .env.example .env
php artisan key:generate
```

> **Keamanan `.env`:** File `.env` dan `.env.*` (kecuali `.env.example`) sudah masuk dalam `.gitignore`. Jangan pernah menonaktifkan aturan tersebut atau meng-commit kunci API/rahasia asli ke GitHub.

### 3. Konfigurasi Database & Integrasi di `.env`

**Opsi A — PostgreSQL (Default `.env.example`)**
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=dunia_ikan
DB_USERNAME=postgres
DB_PASSWORD=secret
```
*(Untuk managed PostgreSQL seperti Neon/Supabase/Railway, Anda juga dapat memakai `DB_URL`.)*

**Opsi B — SQLite (Cepat Tanpa Server Database)**
```env
DB_CONNECTION=sqlite
```
*(Pastikan file `database/database.sqlite` ada dan hapus/komentari baris `DB_HOST`..`DB_SSLMODE` di `.env`.)*

**Integrasi Opsional di `.env`:**
- **Chatbot Gemini:** isi `GEMINI_API_KEY` dan `GEMINI_MODEL=gemini-3.5-flash-lite` (bila kosong, fallback database tetap berjalan).
- **Midtrans Snap:** isi `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, dan `MIDTRANS_IS_PRODUCTION=false` untuk sandbox.
- **Google / Facebook OAuth:** isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` (dan padanannya untuk Facebook jika dipakai).
- **Cloudflare Turnstile:** isi `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, serta daftar host di `TURNSTILE_HOSTNAMES=localhost,127.0.0.1`.
- **Panel Admin:** atur `ADMIN_PATH` (default lokal `kelola-dunia-ikan`, gunakan nilai unik di produksi).
- **Tombol Demo di `/login`:** set `APP_DEMO_MODE=false` untuk produksi publik, atau `true` bila ingin menampilkan tombol pengisi kredensial demo lokal.

### 4. Migrasi, Seeding, dan Symlink Storage
```bash
php artisan migrate --seed
php artisan storage:link
```
*(Gunakan `php artisan migrate:fresh --seed` untuk mereset database dari awal dan mengisi ulang data seeder.)*

### 5. Build Aset Frontend & Jalankan Server
```bash
npm install --ignore-scripts
npm run build
```

Jalankan server pengembangan Laravel + Vite:
```bash
composer run dev
```
Atau jalankan di dua terminal terpisah:
```bash
php artisan serve
npm run dev
```

Akses aplikasi di browser:
- **Marketplace:** `http://localhost:8000`
- **Login Pembeli / Penjual:** `http://localhost:8000/login`
- **Panel Admin (Filament):** `http://localhost:8000/kelola-dunia-ikan/login` (atau sesuai `ADMIN_PATH` di `.env`)

---

## Pengujian & Pemeriksaan Kualitas Kode

Jalankan suite PHPUnit (katalog, checkout multi-toko & COD, Midtrans webhook, autentikasi, chatbot, laporan admin, serta security hardening):
```bash
php artisan test --compact
```

Periksa gaya kode PHP menggunakan Laravel Pint:
```bash
php vendor/bin/pint --test --format agent
```

---

## Deployment Container / Railway

Repository ini memakai `Dockerfile.vercel`, `docker-entrypoint.sh`, dan `Caddyfile` (FrankenPHP PHP 8.4) untuk deployment produksi di **Railway** (`https://dunia-ikan-production.up.railway.app`). Untuk deploy produksi:
1. Atur environment variable di dashboard hosting (`APP_KEY`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `ADMIN_PATH`, `SESSION_DRIVER=database`, koneksi PostgreSQL `DB_*` / `DATABASE_URL`, `RUN_BOOT_MIGRATIONS=true`, `TURNSTILE_*`, `MIDTRANS_*`, `GOOGLE_*`, `GEMINI_*`).
2. Pastikan `APP_DEMO_MODE=false` pada deployment publik.
