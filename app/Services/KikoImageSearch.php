<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class KikoImageSearch
{
    private const ALLOWED_HOSTS = [
        'static.inaturalist.org',
        'inaturalist-open-data.s3.amazonaws.com',
        'upload.wikimedia.org',
        'thumb.wikimedia.org',
        'commons.wikimedia.org',
    ];

    /**
     * Fast local mapping from common Indonesian aquarium terms to accurate scientific/English queries.
     *
     * @var array<string, string>
     */
    private const FISH_QUERY_MAP = [
        'cupang' => 'Betta splendens',
        'betta' => 'Betta splendens',
        'arwana' => 'Scleropages formosus',
        'arowana' => 'Scleropages formosus',
        'ikan badut' => 'Amphiprion ocellaris',
        'clownfish' => 'Amphiprion ocellaris',
        'nemo' => 'Amphiprion ocellaris',
        'mas koki' => 'Carassius auratus',
        'ikan koki' => 'Carassius auratus',
        'koki' => 'Carassius auratus',
        'koi' => 'Cyprinus rubrofuscus',
        'discus' => 'Symphysodon',
        'guppy' => 'Poecilia reticulata',
        'molly' => 'Poecilia sphenops',
        'platy' => 'Xiphophorus maculatus',
        'neon tetra' => 'Paracheirodon innesi',
        'cardinal tetra' => 'Paracheirodon axelrodi',
        'manfish' => 'Pterophyllum scalare',
        'angelfish' => 'Pterophyllum scalare',
        'louhan' => 'Flowerhorn cichlid',
        'channa auranti' => 'Channa aurantimaculata',
        'channa maru' => 'Channa marulioides',
        'channa andrao' => 'Channa andrao',
        'channa pulchra' => 'Channa pulchra',
        'channa' => 'Channa',
        'blue tang' => 'Paracanthurus hepatus',
        'dory' => 'Paracanthurus hepatus',
        'yellow tang' => 'Zebrasoma flavescens',
        'mandarin' => 'Synchiropus splendidus',
        'oscar' => 'Astronotus ocellatus',
        'corydoras' => 'Corydoras',
        'sapu-sapu' => 'Hypostomus plecostomus',
        'pleco' => 'Hypostomus plecostomus',
        'zebra danio' => 'Danio rerio',
        'rasbora' => 'Trigonostigma heteromorpha',
        'buntal' => 'Dichotomyctere nigroviridis',
        'puffer' => 'Tetraodontidae',
        'sumpit' => 'Toxotes jaculatrix',
        'botia' => 'Chromobotia macracanthus',
        'ramirezi' => 'Mikrogeophagus ramirezi',
        'udang hias' => 'Neocaridina davidi',
        'anubias' => 'Anubias barteri',
        'bucephalandra' => 'Bucephalandra',
    ];

    /**
     * Detect requests asking Kiko to find or show real reference photos (distinct from upload or AI generation).
     */
    public function isPhotoSearchRequest(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        if ($normalized === '' || mb_strlen($normalized) > 400) {
            return false;
        }

        // Ignore questions about uploading a photo to Kiko
        if (preg_match('/\b(?:kirim|upload|unggah|lampir|attach)\s+(?:foto|gambar)\b/iu', $normalized) === 1) {
            return false;
        }

        if (preg_match('/\b(?:cari|cariin|carikan|search|searching|tunjuk|tunjukin|tunjukkan|lihat|liat|lihatin|liatin|kasih\s+li(?:h)?at|tampil|tampilin|tampilkan|contoh|referensi|show|find)\b.{0,28}\b(?:foto|gambar|pic|picture|photo|image)\b/iu', $normalized) === 1) {
            return true;
        }

        return preg_match('/^(?:kiko[\s,]+)?(?:foto|gambar)\s+(?:asli\s+)?(?:ikan|aquascape|tanaman|udang|karang|coral)\b/iu', $normalized) === 1;
    }

    /**
     * Extract the subject phrase from a photo search message.
     */
    public function extractSubject(string $message): string
    {
        $cleaned = trim($message);
        $cleaned = preg_replace(
            '/^(?:(?:halo|hai|hey|yo+|eyow+|kiko|tolong|coba|dong|plis|please)[\s,!:]+)*/iu',
            '',
            $cleaned,
        ) ?? $cleaned;
        $cleaned = preg_replace(
            '/^(?:cariin|carikan|cari|searching|search|tunjukin|tunjukkan|tunjuk|kasih\s+li(?:h)?at|lihatin|liatin|lihat|liat|tampilin|tampilkan|contoh|referensi|show|find)\s+(?:aku\s+|saya\s+|dong\s+|me\s+)?(?:foto|gambar|pic|picture|photo|image)?\s*(?:asli\s+)?(?:dari\s+|tentang\s+|soal\s+|of\s+|about\s+)?/iu',
            '',
            $cleaned,
        ) ?? $cleaned;
        $cleaned = preg_replace('/^(?:foto|gambar)\s+(?:asli\s+)?/iu', '', $cleaned) ?? $cleaned;

        $subject = trim($cleaned, " \t\n\r\0\x0B.,!?\"'");

        return Str::limit($subject !== '' ? $subject : trim($message), 120, '');
    }

    /**
     * Search real open-licensed fish and aquarium reference photos from iNaturalist and Wikimedia Commons.
     *
     * @return list<array{url: string, full_url: string, title: string, source: string, attribution: string}>
     */
    public function search(string $userMessage, ?string $geminiApiKey = null, ?string $geminiModel = null, int $limit = 3): array
    {
        $subject = $this->extractSubject($userMessage);
        if ($subject === '') {
            return [];
        }

        $query = $this->resolveSearchQuery($subject, $geminiApiKey, $geminiModel);
        $results = [];
        $seen = [];

        $appendUnique = function (array $items) use (&$results, &$seen, $limit): void {
            foreach ($items as $item) {
                if (count($results) >= $limit) {
                    return;
                }
                if (! $this->isAllowedImageUrl($item['url']) || ! $this->isAllowedImageUrl($item['full_url'])) {
                    continue;
                }
                if (isset($seen[$item['url']])) {
                    continue;
                }
                $seen[$item['url']] = true;
                $results[] = $item;
            }
        };

        $appendUnique($this->searchInaturalist($query, $limit));

        if (count($results) < $limit) {
            $appendUnique($this->searchWikimedia($query, $limit));
        }

        return $results;
    }

    private function resolveSearchQuery(string $subject, ?string $geminiApiKey, ?string $geminiModel): string
    {
        $lower = mb_strtolower($subject);

        foreach (self::FISH_QUERY_MAP as $keyword => $scientific) {
            if (str_contains($lower, $keyword)) {
                return $scientific;
            }
        }

        if ($geminiApiKey) {
            try {
                $model = $geminiModel ?: 'gemini-2.5-flash-lite';
                $payload = [
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [[
                            'text' => "Convert this Indonesian ornamental fish or aquarium photo search term into the single best scientific species name or concise 2-3 word English search query for Wikimedia Commons/iNaturalist. Output ONLY the search term, no punctuation, no quotes:\n{$subject}",
                        ]],
                    ]],
                    'generationConfig' => [
                        'maxOutputTokens' => 32,
                    ],
                ];

                if (str_starts_with($model, 'gemini-3') || str_starts_with($model, 'gemini-4')) {
                    $payload['generationConfig']['thinkingConfig'] = ['thinkingLevel' => 'low'];
                }

                $response = Http::withHeaders(['x-goog-api-key' => $geminiApiKey])
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->connectTimeout(4)
                    ->timeout(8)
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);

                if ($response->successful()) {
                    $translated = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
                    $translated = trim(str_replace(["\r", "\n", '"', "'", '*'], [' ', ' ', '', '', ''], $translated));
                    if ($translated !== '' && mb_strlen($translated) <= 80) {
                        return $translated;
                    }
                }
            } catch (Throwable) {
                // Fall back cleanly to the cleaned subject.
            }
        }

        return preg_replace('/^ikan\s+/iu', '', $subject) ?: $subject;
    }

    /**
     * @return list<array{url: string, full_url: string, title: string, source: string, attribution: string}>
     */
    private function searchInaturalist(string $query, int $limit): array
    {
        $items = [];

        try {
            $taxaRes = Http::withHeaders(['User-Agent' => 'DuniaIkan/1.0 (https://dunia-ikan-production.up.railway.app)'])
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(4)
                ->timeout(8)
                ->get('https://api.inaturalist.org/v1/taxa', [
                    'q' => $query,
                    'per_page' => 2,
                ]);

            $topTaxon = null;
            if ($taxaRes->successful()) {
                $results = $taxaRes->json('results', []);
                if (is_array($results)) {
                    foreach ($results as $taxon) {
                        $medium = (string) data_get($taxon, 'default_photo.medium_url', '');
                        if ($medium === '') {
                            continue;
                        }
                        $topTaxon ??= (string) data_get($taxon, 'name', '');
                        $title = (string) (data_get($taxon, 'preferred_common_name') ?: data_get($taxon, 'name') ?: $query);
                        $original = (string) (data_get($taxon, 'default_photo.original_url') ?: str_replace('/medium.', '/large.', $medium));
                        $items[] = [
                            'url' => $medium,
                            'full_url' => $original,
                            'title' => Str::limit($title, 60),
                            'source' => 'iNaturalist',
                            'attribution' => (string) data_get($taxon, 'default_photo.attribution', 'iNaturalist'),
                        ];
                    }
                }
            }

            if (count($items) < $limit && $topTaxon !== null && $topTaxon !== '') {
                $obsRes = Http::withHeaders(['User-Agent' => 'DuniaIkan/1.0 (https://dunia-ikan-production.up.railway.app)'])
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->connectTimeout(4)
                    ->timeout(8)
                    ->get('https://api.inaturalist.org/v1/observations', [
                        'taxon_name' => $topTaxon,
                        'photos' => 'true',
                        'quality_grade' => 'research',
                        'per_page' => $limit,
                    ]);

                if ($obsRes->successful()) {
                    $obsList = $obsRes->json('results', []);
                    if (is_array($obsList)) {
                        foreach ($obsList as $obs) {
                            $square = (string) data_get($obs, 'photos.0.url', '');
                            if ($square === '') {
                                continue;
                            }
                            $medium = str_replace('square.', 'medium.', $square);
                            $large = str_replace('square.', 'large.', $square);
                            $title = (string) (data_get($obs, 'taxon.preferred_common_name') ?: data_get($obs, 'taxon.name') ?: $topTaxon);
                            $items[] = [
                                'url' => $medium,
                                'full_url' => $large,
                                'title' => Str::limit($title, 60),
                                'source' => 'iNaturalist',
                                'attribution' => (string) data_get($obs, 'photos.0.attribution', 'iNaturalist'),
                            ];
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('iNaturalist photo search exception', ['error' => $e->getMessage()]);
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * @return list<array{url: string, full_url: string, title: string, source: string, attribution: string}>
     */
    private function searchWikimedia(string $query, int $limit): array
    {
        $items = [];

        try {
            $res = Http::withHeaders(['User-Agent' => 'DuniaIkan/1.0 (https://dunia-ikan-production.up.railway.app)'])
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(4)
                ->timeout(8)
                ->get('https://commons.wikimedia.org/w/api.php', [
                    'action' => 'query',
                    'generator' => 'search',
                    'gsrsearch' => 'filetype:bitmap '.$query,
                    'gsrnamespace' => 6,
                    'gsrlimit' => $limit + 3,
                    'prop' => 'imageinfo',
                    'iiprop' => 'url|mime',
                    'iiurlwidth' => 640,
                    'format' => 'json',
                ]);

            if (! $res->successful()) {
                return [];
            }

            $pages = $res->json('query.pages', []);
            if (! is_array($pages)) {
                return [];
            }

            foreach ($pages as $page) {
                $info = data_get($page, 'imageinfo.0', []);
                $mime = (string) data_get($info, 'mime', '');
                if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    continue;
                }

                $thumbUrl = (string) (data_get($info, 'thumburl') ?: data_get($info, 'url', ''));
                $fullUrl = (string) (data_get($info, 'url') ?: $thumbUrl);
                if ($thumbUrl === '') {
                    continue;
                }

                $rawTitle = (string) data_get($page, 'title', $query);
                $cleanTitle = preg_replace('/^File:|\.[a-zA-Z0-9]+$/u', '', $rawTitle) ?? $rawTitle;
                $cleanTitle = trim(str_replace('_', ' ', $cleanTitle));

                $items[] = [
                    'url' => $thumbUrl,
                    'full_url' => $fullUrl,
                    'title' => Str::limit($cleanTitle !== '' ? $cleanTitle : $query, 60),
                    'source' => 'Wikimedia',
                    'attribution' => 'Wikimedia Commons',
                ];
            }
        } catch (Throwable $e) {
            Log::warning('Wikimedia Commons photo search exception', ['error' => $e->getMessage()]);
        }

        return array_slice($items, 0, $limit);
    }

    private function isAllowedImageUrl(string $url): bool
    {
        if (! str_starts_with($url, 'https://')) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && in_array(strtolower($host), self::ALLOWED_HOSTS, true);
    }
}
