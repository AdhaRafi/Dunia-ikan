<?php

namespace Tests\Feature;

use App\Models\StoredMedia;
use App\Services\KikoImageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatbotImageGenerationTest extends TestCase
{
    use RefreshDatabase;

    private function fakeJpegBytes(): string
    {
        return "\xFF\xD8\xFF\xE0".str_repeat("\x00\x11", 64)."\xFF\xD9";
    }

    public function test_image_request_detector_matches_generation_commands_and_ignores_regular_questions(): void
    {
        $generator = app(KikoImageGenerator::class);

        $this->assertTrue($generator->isImageRequest('kiko bikinin gambar aquascape iwagumi'));
        $this->assertTrue($generator->isImageRequest('tolong buatkan ilustrasi ikan cupang halfmoon merah'));
        $this->assertTrue($generator->isImageRequest('generate gambar ikan arwana super red'));
        $this->assertTrue($generator->isImageRequest('gambarkan kolam koi minimalis'));
        $this->assertTrue($generator->isImageRequest('create an image of neon tetra tank'));

        $this->assertFalse($generator->isImageRequest('bisa kirim foto kondisi ikan sakit?'));
        $this->assertFalse($generator->isImageRequest('eyowww bro'));
        $this->assertFalse($generator->isImageRequest('rekomendasi ikan cupang pemula'));
    }

    public function test_kiko_generates_and_persists_image_and_cleans_it_on_session_delete(): void
    {
        Storage::fake('public');
        RateLimiter::clear('kiko-image:ip:127.0.0.1');

        config([
            'services.gemini.api_key' => 'AIzaTestGeminiKey',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.image_model' => null,
            'services.image_gen.cloudflare_account_id' => null,
            'services.image_gen.cloudflare_ai_token' => null,
            'services.image_gen.pollinations_enabled' => true,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => 'Vibrant blue halfmoon betta fish swimming in a sunlit planted aquarium',
                        ]],
                    ],
                ]],
            ], 200),
            'https://image.pollinations.ai/*' => Http::response($this->fakeJpegBytes(), 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $response = $this->postJson('/chatbot/message', [
            'message' => 'kiko bikinin gambar cupang halfmoon biru di aquascape',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('is_fallback', false)
            ->assertJsonCount(0, 'recommended_products');

        $imagePath = (string) $response->json('assistant_message.image_path');
        $sessionToken = (string) $response->json('session_token');

        $this->assertStringStartsWith('chat_generated/', $imagePath);
        $this->assertStringEndsWith('.jpg', $imagePath);
        Storage::disk('public')->assertExists($imagePath);
        $this->assertDatabaseHas('stored_media', ['path' => $imagePath, 'mime_type' => 'image/jpeg']);

        // Image is served cleanly via /storage/{path}
        $this->get('/storage/'.$imagePath)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Deleting the session also removes the generated image cleanly
        $this->deleteJson('/chatbot/sessions/'.$sessionToken)->assertOk();
        Storage::disk('public')->assertMissing($imagePath);
        $this->assertSame(0, StoredMedia::where('path', $imagePath)->count());
    }

    public function test_cloudflare_workers_ai_takes_priority_when_configured(): void
    {
        Storage::fake('public');
        RateLimiter::clear('kiko-image:ip:127.0.0.1');

        config([
            'services.gemini.api_key' => null,
            'services.image_gen.cloudflare_account_id' => 'acct-test-123',
            'services.image_gen.cloudflare_ai_token' => 'cf-secret-token',
            'services.image_gen.cloudflare_model' => '@cf/black-forest-labs/flux-1-schnell',
            'services.image_gen.pollinations_enabled' => true,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/acct-test-123/ai/run/*' => Http::response([
                'success' => true,
                'result' => [
                    'image' => base64_encode($this->fakeJpegBytes()),
                ],
            ], 200),
        ]);

        $response = $this->postJson('/chatbot/message', [
            'message' => 'generate gambar ikan koi kohaku',
        ]);

        $response->assertOk()
            ->assertJsonPath('is_fallback', false);

        $imagePath = (string) $response->json('assistant_message.image_path');
        $this->assertStringStartsWith('chat_generated/', $imagePath);
        Storage::disk('public')->assertExists($imagePath);
    }

    public function test_image_generation_enforces_rate_limit_and_handles_upstream_failures(): void
    {
        Storage::fake('public');
        RateLimiter::clear('kiko-image:ip:127.0.0.1');

        config([
            'services.gemini.api_key' => null,
            'services.image_gen.cloudflare_account_id' => null,
            'services.image_gen.cloudflare_ai_token' => null,
            'services.image_gen.pollinations_enabled' => true,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://image.pollinations.ai/*' => Http::response('<html>503 busy</html>', 503),
        ]);

        $failed = $this->postJson('/chatbot/message', [
            'message' => 'buatkan gambar ikan discus',
        ]);

        $failed->assertOk()
            ->assertJsonPath('is_fallback', true)
            ->assertJsonPath('assistant_message.image_path', null);
        $this->assertStringContainsString('gagal membuat gambar', (string) $failed->json('assistant_message.message'));

        // Hit the remaining 4 attempts to reach the 5/10min cap, then verify the 6th is blocked locally
        for ($i = 0; $i < 4; $i++) {
            RateLimiter::hit('kiko-image:ip:127.0.0.1', 600);
        }

        $limited = $this->postJson('/chatbot/message', [
            'message' => 'buatkan gambar ikan discus merah',
        ]);

        $limited->assertOk()
            ->assertJsonPath('is_fallback', true)
            ->assertJsonPath('assistant_message.image_path', null);
        $this->assertStringContainsString('maks 5 gambar', (string) $limited->json('assistant_message.message'));
    }
}
