<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Collection;

class KikoMarketplaceInsights
{
    /**
     * Detect requests asking for store or breeder recommendations in Dunia Ikan.
     */
    public function isStoreRecommendationRequest(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        if ($normalized === '' || mb_strlen($normalized) > 400) {
            return false;
        }

        // Ignore seller onboarding questions about opening their own store
        if (preg_match('/\b(?:cara\s+(?:buka|daftar|buat)|daftar\s+jadi\s+penjual|buka\s+toko\s+sendiri)\b/iu', $normalized) === 1) {
            return false;
        }

        return preg_match('/\b(?:toko|penangkar|seller|penjual|farm|breeder|store)\b.{0,45}\b(?:bagus|terbaik|rekomen|rekomendasi|rekomendasiin|recommended|terpercaya|rating|bintang|mana|apa\s+aja|populer|favorit|rame|ramai|top|best)\b|\b(?:rekomen|rekomendasi|rekomendasiin|sarankan|saranin|kasih\s+tau|tunjukin|best|top)\b.{0,30}\b(?:toko|penangkar|seller|penjual|farm|breeder|store)\b/iu', $normalized) === 1;
    }

    /**
     * Detect requests asking for popular, best-selling, or heavily carted fish/products.
     */
    public function isTrendingProductRequest(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        if ($normalized === '' || mb_strlen($normalized) > 400) {
            return false;
        }

        return preg_match('/\b(?:lagi\s+)?(?:rame|ramai|viral|hits|ngetren|trending|populer|paling\s+banyak|banyak\s+(?:masuk|di)\s+keranjang|rame\s+(?:di\s+)?keranjang|ramai\s+(?:di\s+)?keranjang|terlaris|paling\s+laris|paling\s+laku|best\s*seller|most\s+popular|paling\s+(?:dicari|diminati|disukai|favorit)|sering\s+dibeli|banyak\s+pembeli)\b/iu', $normalized) === 1;
    }

    /**
     * Return active verified stores ranked by rating, reviews, completed orders, and active stock.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     slug: string,
     *     city: string,
     *     logo_url: ?string,
     *     rating_avg: float,
     *     reviews_count: int,
     *     active_products_count: int,
     *     completed_orders_count: int,
     *     has_doa_policy: bool
     * }>
     */
    public function recommendStores(string $message, int $limit = 3): array
    {
        $stores = Store::query()
            ->where('is_active', true)
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->withCount([
                'products as active_products_count' => fn ($q) => $q->where('is_active', true)->where('stock', '>', 0),
                'orders as completed_orders_count' => fn ($q) => $q->where('status', '!=', 'cancelled'),
            ])
            ->get();

        if ($stores->isEmpty()) {
            return [];
        }

        $lowerMessage = mb_strtolower($message);
        $cityMatched = $stores->filter(function (Store $store) use ($lowerMessage): bool {
            $city = mb_strtolower(trim((string) $store->city));
            if ($city === '') {
                return false;
            }
            $shortCity = trim((string) preg_replace('/^(?:kota|kabupaten|kab\.?)\s+/iu', '', $city));

            return ($shortCity !== '' && str_contains($lowerMessage, $shortCity))
                || str_contains($lowerMessage, $city);
        });

        $pool = $cityMatched->isNotEmpty() ? $cityMatched : $stores;

        return $pool
            ->sort(function (Store $a, Store $b): int {
                $avgCmp = round((float) ($b->reviews_avg_rating ?? 0), 2) <=> round((float) ($a->reviews_avg_rating ?? 0), 2);
                if ($avgCmp !== 0) {
                    return $avgCmp;
                }

                $revCmp = ((int) $b->reviews_count) <=> ((int) $a->reviews_count);
                if ($revCmp !== 0) {
                    return $revCmp;
                }

                $ordCmp = ((int) $b->completed_orders_count) <=> ((int) $a->completed_orders_count);
                if ($ordCmp !== 0) {
                    return $ordCmp;
                }

                return ((int) $b->active_products_count) <=> ((int) $a->active_products_count);
            })
            ->take($limit)
            ->values()
            ->map(static fn (Store $store): array => [
                'id' => (int) $store->id,
                'name' => (string) $store->name,
                'slug' => (string) $store->slug,
                'city' => (string) $store->city,
                'logo_url' => $store->logo_url,
                'rating_avg' => $store->reviews_count > 0 ? round((float) $store->reviews_avg_rating, 1) : 0.0,
                'reviews_count' => (int) $store->reviews_count,
                'active_products_count' => (int) $store->active_products_count,
                'completed_orders_count' => (int) $store->completed_orders_count,
                'has_doa_policy' => trim((string) $store->doa_policy) !== '',
            ])
            ->all();
    }

    /**
     * Return active in-stock products ranked by live cart demand, sales, favorites, and views.
     *
     * @return list<array<string, mixed>>
     */
    public function trendingProducts(string $message, int $limit = 4): array
    {
        $lower = mb_strtolower($message);
        $fishOnly = str_contains($lower, 'ikan')
            && ! str_contains($lower, 'alat')
            && ! str_contains($lower, 'filter')
            && ! str_contains($lower, 'pakan')
            && ! str_contains($lower, 'tanaman');

        $baseQuery = Product::query()
            ->with(['store', 'category', 'fishDetail'])
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->withCount(['cartItems', 'favorites'])
            ->withSum('cartItems', 'quantity')
            ->withSum([
                'orderItems as sold_quantity' => fn ($q) => $q->whereHas('order', fn ($oq) => $oq->where('status', '!=', 'cancelled')),
            ], 'quantity');

        /** @var Collection<int, Product> $products */
        $products = $fishOnly
            ? (clone $baseQuery)->whereHas('category', fn ($q) => $q->where('slug', 'ikan-hias'))->get()
            : $baseQuery->get();

        if ($products->isEmpty() && $fishOnly) {
            $products = $baseQuery->get();
        }

        if ($products->isEmpty()) {
            return [];
        }

        $cartFocus = preg_match('/\b(?:keranjang|cart)\b/iu', $lower) === 1;
        $salesFocus = preg_match('/\b(?:terlaris|laris|laku|dibeli|best\s*seller)\b/iu', $lower) === 1;
        $favoriteFocus = preg_match('/\b(?:favorit|disukai|wishlist)\b/iu', $lower) === 1;

        return $products
            ->sort(function (Product $a, Product $b) use ($cartFocus, $salesFocus, $favoriteFocus): int {
                $aCart = (int) ($a->cart_items_sum_quantity ?? 0);
                $bCart = (int) ($b->cart_items_sum_quantity ?? 0);
                $aSold = (int) ($a->sold_quantity ?? 0);
                $bSold = (int) ($b->sold_quantity ?? 0);
                $aFav = (int) ($a->favorites_count ?? 0);
                $bFav = (int) ($b->favorites_count ?? 0);
                $aViews = (int) ($a->views ?? 0);
                $bViews = (int) ($b->views ?? 0);

                if ($cartFocus && $bCart !== $aCart) {
                    return $bCart <=> $aCart;
                }
                if ($salesFocus && $bSold !== $aSold) {
                    return $bSold <=> $aSold;
                }
                if ($favoriteFocus && $bFav !== $aFav) {
                    return $bFav <=> $aFav;
                }

                $aScore = ($aCart * 5) + ($aSold * 4) + ($aFav * 3) + min($aViews, 500) * 0.05;
                $bScore = ($bCart * 5) + ($bSold * 4) + ($bFav * 3) + min($bViews, 500) * 0.05;
                $scoreCmp = $bScore <=> $aScore;
                if ($scoreCmp !== 0) {
                    return $scoreCmp;
                }

                return $bViews <=> $aViews;
            })
            ->take($limit)
            ->values()
            ->map(function (Product $p) use ($cartFocus, $salesFocus, $favoriteFocus): array {
                $cartQty = (int) ($p->cart_items_sum_quantity ?? 0);
                $soldQty = (int) ($p->sold_quantity ?? 0);
                $favCount = (int) ($p->favorites_count ?? 0);
                $views = (int) ($p->views ?? 0);

                $badge = $this->resolveTrendBadge($cartQty, $soldQty, $favCount, $views, $cartFocus, $salesFocus, $favoriteFocus);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'price' => $p->price,
                    'stock' => $p->stock,
                    'image' => $p->image,
                    'store_name' => $p->store?->name ?? 'Dunia Ikan',
                    'store_city' => $p->store?->city ?? '',
                    'category' => $p->category?->name ?? '',
                    'species' => $p->fishDetail?->species_name,
                    'morph' => $p->fishDetail?->morph_trait,
                    'sex' => $p->fishDetail?->sex,
                    'trend_badge' => $badge,
                    'cart_count' => $cartQty,
                    'sold_count' => $soldQty,
                    'favorites_count' => $favCount,
                    'views' => $views,
                ];
            })
            ->all();
    }

    /**
     * Format live store and trending product data into a compact prompt context block for Kiko.
     *
     * @param  list<array<string, mixed>>  $stores
     * @param  list<array<string, mixed>>  $trendingProducts
     */
    public function formatPromptContext(array $stores, array $trendingProducts): string
    {
        $blocks = [];

        if ($stores !== []) {
            $lines = array_map(static function (array $s, int $idx): string {
                $rating = $s['reviews_count'] > 0
                    ? "rating {$s['rating_avg']}/5 ({$s['reviews_count']} ulasan)"
                    : 'penangkar terverifikasi (belum ada ulasan)';

                return ($idx + 1).". {$s['name']} ({$s['city']}) - {$rating}, {$s['active_products_count']} produk aktif, {$s['completed_orders_count']} pesanan";
            }, $stores, array_keys($stores));

            $blocks[] = "Data Toko Aktif Dunia Ikan (urut terbaik):\n".implode("\n", $lines);
        }

        if ($trendingProducts !== []) {
            $lines = array_map(static function (array $p, int $idx): string {
                $price = 'Rp '.number_format((float) $p['price'], 0, ',', '.');
                $stats = [];
                if ($p['cart_count'] > 0) {
                    $stats[] = "{$p['cart_count']} di keranjang";
                }
                if ($p['sold_count'] > 0) {
                    $stats[] = "{$p['sold_count']} terjual";
                }
                if ($p['favorites_count'] > 0) {
                    $stats[] = "{$p['favorites_count']} favorit";
                }
                if ($stats === []) {
                    $stats[] = "{$p['views']} dilihat";
                }

                return ($idx + 1).". {$p['name']} ({$price}, toko {$p['store_name']}, stok {$p['stock']}) - ".implode(', ', $stats);
            }, $trendingProducts, array_keys($trendingProducts));

            $blocks[] = "Data Ikan/Produk Paling Ramai di Dunia Ikan saat ini:\n".implode("\n", $lines);
        }

        return implode("\n\n", $blocks);
    }

    private function resolveTrendBadge(
        int $cartQty,
        int $soldQty,
        int $favCount,
        int $views,
        bool $cartFocus,
        bool $salesFocus,
        bool $favoriteFocus,
    ): string {
        if ($cartFocus && $cartQty > 0) {
            return "{$cartQty} di keranjang";
        }
        if ($salesFocus && $soldQty > 0) {
            return "Terjual {$soldQty}";
        }
        if ($favoriteFocus && $favCount > 0) {
            return "{$favCount} favorit";
        }
        if ($cartQty > 0) {
            return "{$cartQty} di keranjang";
        }
        if ($soldQty > 0) {
            return "Terjual {$soldQty}";
        }
        if ($favCount > 0) {
            return "{$favCount} favorit";
        }

        return $views > 0 ? "Populer · {$views}x dilihat" : 'Populer';
    }
}
