<?php

namespace Tests\Feature;

use App\Services\KikoImageSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotImageSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_photo_search_detector_matches_real_photo_requests_and_ignores_uploads_or_greetings(): void
    {
        $search = app(KikoImageSearch::class);

        $this->assertTrue($search->isPhotoSearchRequest('cariin foto ikan mandarin'));
        $this->assertTrue($search->isPhotoSearchRequest('tunjukin gambar asli ikan discus'));
        $this->assertTrue($search->isPhotoSearchRequest('kasih lihat foto ikan badut'));
        $this->assertTrue($search->isPhotoSearchRequest('foto ikan channa auranti'));
        $this->assertTrue($search->isPhotoSearchRequest('show photo of neon tetra'));

        $this->assertFalse($search->isPhotoSearchRequest('bisa kirim foto kondisi ikan sakit?'));
        $this->assertFalse($search->isPhotoSearchRequest('eyowww bro'));
        $this->assertFalse($search->isPhotoSearchRequest('rekomendasi pakan ikan cupang'));
    }

    public function test_kiko_searches_real_fish_photos_filters_untrusted_urls_and_persists_in_history(): void
    {
        config([
            'services.gemini.api_key' => 'AIzaTestGeminiKey',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://api.inaturalist.org/v1/taxa*' => Http::response([
                'results' => [[
                    'name' => 'Synchiropus splendidus',
                    'preferred_common_name' => 'Mandarinfish',
                    'default_photo' => [
                        'medium_url' => 'https://static.inaturalist.org/photos/1001/medium.jpg',
                        'original_url' => 'https://static.inaturalist.org/photos/1001/original.jpg',
                        'attribution' => '(c) Reef Diver, CC-BY',
                    ],
                ]],
            ], 200),
            'https://api.inaturalist.org/v1/observations*' => Http::response([
                'results' => [
                    [
                        'taxon' => ['name' => 'Synchiropus splendidus', 'preferred_common_name' => 'Mandarinfish'],
                        'photos' => [[
                            'url' => 'https://inaturalist-open-data.s3.amazonaws.com/photos/2002/square.jpg',
                            'attribution' => '(c) Marine Bio, CC-BY',
                        ]],
                    ],
                    [
                        'taxon' => ['name' => 'Synchiropus splendidus'],
                        'photos' => [[
                            // Untrusted host must be filtered out by allowlist
                            'url' => 'https://evil.example.com/photos/9999/square.jpg',
                        ]],
                    ],
                ],
            ], 200),
            'https://commons.wikimedia.org/w/api.php*' => Http::response([
                'query' => [
                    'pages' => [
                        '1' => [
                            'title' => 'File:Mandarin_anim.gif',
                            'imageinfo' => [[
                                'mime' => 'image/gif',
                                'thumburl' => 'https://upload.wikimedia.org/wikipedia/commons/a/a1/Mandarin_anim.gif',
                                'url' => 'https://upload.wikimedia.org/wikipedia/commons/a/a1/Mandarin_anim.gif',
                            ]],
                        ],
                        '2' => [
                            'title' => 'File:Synchiropus_splendidus_2_Luc_Viatour.jpg',
                            'imageinfo' => [[
                                'mime' => 'image/jpeg',
                                'thumburl' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/1/12/Synchiropus.jpg/640px-Synchiropus.jpg',
                                'url' => 'https://upload.wikimedia.org/wikipedia/commons/1/12/Synchiropus.jpg',
                            ]],
                        ],
                    ],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => 'Ikan mandarin punya warna biru-oranye mencolok dan cocok untuk tank air laut matang berbatu hidup.',
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->postJson('/chatbot/message', [
            'message' => 'cariin foto ikan mandarin',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('is_fallback', false)
            ->assertJsonCount(3, 'reference_images')
            ->assertJsonCount(3, 'assistant_message.reference_images')
            ->assertJsonPath('reference_images.0.source', 'iNaturalist')
            ->assertJsonPath('reference_images.0.url', 'https://static.inaturalist.org/photos/1001/medium.jpg')
            ->assertJsonPath('reference_images.1.url', 'https://inaturalist-open-data.s3.amazonaws.com/photos/2002/medium.jpg')
            ->assertJsonPath('reference_images.2.source', 'Wikimedia');

        $token = (string) $response->json('session_token');

        // Persisted reference_images reload cleanly from history
        $this->getJson('/chatbot/history?session_token='.$token)
            ->assertOk()
            ->assertJsonCount(3, 'messages.1.reference_images');
    }

    public function test_kiko_photo_search_works_cleanly_in_offline_gemini_fallback_mode(): void
    {
        config(['services.gemini.api_key' => null]);

        Http::preventStrayRequests();
        Http::fake([
            'https://api.inaturalist.org/v1/taxa*' => Http::response([
                'results' => [[
                    'name' => 'Amphiprion ocellaris',
                    'preferred_common_name' => 'Ocellaris Clownfish',
                    'default_photo' => [
                        'medium_url' => 'https://static.inaturalist.org/photos/3001/medium.jpg',
                        'original_url' => 'https://static.inaturalist.org/photos/3001/original.jpg',
                        'attribution' => 'iNaturalist',
                    ],
                ]],
            ], 200),
            'https://api.inaturalist.org/v1/observations*' => Http::response(['results' => []], 200),
            'https://commons.wikimedia.org/w/api.php*' => Http::response(['query' => ['pages' => []]], 200),
        ]);

        $response = $this->postJson('/chatbot/message', [
            'message' => 'tunjukin foto ikan badut',
        ]);

        $response->assertOk()
            ->assertJsonPath('is_fallback', true)
            ->assertJsonCount(1, 'reference_images');
        $this->assertStringContainsString('foto referensi asli', (string) $response->json('assistant_message.message'));
    }
}
