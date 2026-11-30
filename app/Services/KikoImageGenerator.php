<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class KikoImageGenerator
{
    private const MAX_IMAGE_BYTES = 5_242_880;

    /**
     * Detect explicit Indonesian or English image generation commands without catching normal photo questions.
     */
    public function isImageRequest(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        if ($normalized === '' || mb_strlen($normalized) > 600) {
            return false;
        }

        if (preg_match('/^(?:tolong\s+|coba\s+|kiko[\s,]+)?(?:gambarin|gambarkan|ilustrasikan)\b/iu', $normalized) === 1) {
            return true;
        }

        if (preg_match('/\b(?:generate|generat|buat|buatkan|buatin|bikin|bikinin|render|desain|desainkan|ciptakan|cetakkan|draw|create|make)\b.{0,28}\b(?:gambar|foto|ilustrasi|visual|wallpaper|poster|sketsa|konsep\s+aquascape|image|picture|photo|illustration|artwork|drawing)\b/iu', $normalized) === 1) {
            return true;
        }

        return preg_match('/\b(?:gambar|ilustrasi|image)\s+(?:kan|in)\b/iu', $normalized) === 1;
    }

    /**
     * Extract the core visual subject from the user's message.
     */
    public function extractPrompt(string $message): string
    {
        $cleaned = trim($message);
        $cleaned = preg_replace(
            '/^(?:(?:halo|hai|hey|yo+|eyow+|kiko|tolong|coba|dong|plis|please)[\s,!:]+)*/iu',
            '',
            $cleaned,
        ) ?? $cleaned;
        $cleaned = preg_replace(
            '/^(?:generate|generat|buatkan|buatin|buat|bikinin|bikin|gambarin|gambarkan|ilustrasikan|desainkan|render|draw|create|make)\s+(?:aku\s+|saya\s+|dong\s+|an?\s+)?(?:gambar|foto|ilustrasi|visual|wallpaper|poster|sketsa|image|picture|photo|illustration|artwork|drawing)?\s*(?:tentang|soal|dari|of|about)?\s*/iu',
            '',
            $cleaned,
        ) ?? $cleaned;

        $subject = trim($cleaned, " \t\n\r\0\x0B.,!?\"'");

        return Str::limit($subject !== '' ? $subject : trim($message), 350, '');
    }

    /**
     * Generate a raster image using the best available configured provider:
     * 1. Cloudflare Workers AI (FLUX.1-schnell)
     * 2. Gemini Native Image (if GEMINI_IMAGE_MODEL is configured)
     * 3. Pollinations.ai (FLUX, zero-key default)
     *
     * @return array{bytes: string, mime: string, provider: string, caption: string}|null
     */
    public function generate(string $userMessage, ?string $geminiApiKey = null, ?string $geminiModel = null): ?array
    {
        $subject = $this->extractPrompt($userMessage);
        $visualPrompt = $this->enhancePrompt($subject, $geminiApiKey, $geminiModel);
        $caption = "Ini dia gambar \"{$subject}\" yang Kiko buatkan buatmu. Kalau mau diubah warna, gaya, atau detailnya, bilang aja ya!";

        $cfAccountId = trim((string) config('services.image_gen.cloudflare_account_id', ''));
        $cfToken = trim((string) config('services.image_gen.cloudflare_ai_token', ''));
        if ($cfAccountId !== '' && $cfToken !== '') {
            $cfResult = $this->generateWithCloudflare($visualPrompt, $cfAccountId, $cfToken);
            if ($cfResult !== null) {
                return [...$cfResult, 'provider' => 'cloudflare', 'caption' => $caption];
            }
        }

        $geminiImageModel = trim((string) config('services.gemini.image_model', ''));
        if ($geminiApiKey && $geminiImageModel !== '') {
            $geminiResult = $this->generateWithGemini($visualPrompt, $geminiApiKey, $geminiImageModel);
            if ($geminiResult !== null) {
                return [...$geminiResult, 'provider' => 'gemini', 'caption' => $caption];
            }
        }

        if ((bool) config('services.image_gen.pollinations_enabled', true)) {
            $pollinationsResult = $this->generateWithPollinations($visualPrompt);
            if ($pollinationsResult !== null) {
                return [...$pollinationsResult, 'provider' => 'pollinations', 'caption' => $caption];
            }
        }

        return null;
    }

    /**
     * Refine Indonesian requests into a concise English visual prompt via Gemini when available.
     */
    private function enhancePrompt(string $subject, ?string $geminiApiKey, ?string $geminiModel): string
    {
        if (! $geminiApiKey) {
            return $subject.', detailed crisp lighting, high quality';
        }

        try {
            $model = $geminiModel ?: 'gemini-2.5-flash-lite';
            $payload = [
                'contents' => [[
                    'role' => 'user',
                    'parts' => [[
                        'text' => "Translate and expand this user image request into one concise English image generation prompt (max 45 words, vivid visual details, no markdown, no quotes, output prompt text only):\n{$subject}",
                    ]],
                ]],
                'generationConfig' => [
                    'maxOutputTokens' => 120,
                ],
            ];

            if (str_starts_with($model, 'gemini-3') || str_starts_with($model, 'gemini-4')) {
                $payload['generationConfig']['thinkingConfig'] = ['thinkingLevel' => 'low'];
            }

            $response = Http::withHeaders(['x-goog-api-key' => $geminiApiKey])
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(4)
                ->timeout(10)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);

            if ($response->successful()) {
                $refined = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
                $refined = trim(str_replace(["\r", "\n", '"', '*'], [' ', ' ', '', ''], $refined));
                if ($refined !== '' && mb_strlen($refined) <= 400) {
                    return $refined;
                }
            }
        } catch (Throwable) {
            // Fall back silently to the user's extracted subject.
        }

        return $subject.', detailed crisp lighting, high quality';
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    private function generateWithCloudflare(string $prompt, string $accountId, string $token): ?array
    {
        $model = (string) config('services.image_gen.cloudflare_model', '@cf/black-forest-labs/flux-1-schnell');

        try {
            $response = Http::withToken($token)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(5)
                ->timeout(35)
                ->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/{$model}", [
                    'prompt' => $prompt,
                    'steps' => 4,
                ]);

            if (! $response->successful()) {
                Log::warning('Cloudflare Workers AI image generation failed', [
                    'status' => $response->status(),
                ]);

                return null;
            }

            $base64 = data_get($response->json(), 'result.image');
            if (is_string($base64) && $base64 !== '') {
                $bytes = base64_decode($base64, true);
                if (is_string($bytes)) {
                    $mime = $this->detectRasterMime($bytes);
                    if ($mime !== null) {
                        return ['bytes' => $bytes, 'mime' => $mime];
                    }
                }
            }

            $raw = $response->body();
            $mime = $this->detectRasterMime($raw);
            if ($mime !== null) {
                return ['bytes' => $raw, 'mime' => $mime];
            }
        } catch (Throwable $e) {
            Log::warning('Cloudflare Workers AI image exception', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    private function generateWithGemini(string $prompt, string $apiKey, string $imageModel): ?array
    {
        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(5)
                ->timeout(35)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$imageModel}:generateContent", [
                    'contents' => [[
                        'parts' => [['text' => $prompt]],
                    ]],
                    'generationConfig' => [
                        'responseModalities' => ['TEXT', 'IMAGE'],
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('Gemini image generation failed', [
                    'model' => $imageModel,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $parts = data_get($response->json(), 'candidates.0.content.parts', []);
            if (is_array($parts)) {
                foreach ($parts as $part) {
                    $data = data_get($part, 'inlineData.data') ?? data_get($part, 'inline_data.data');
                    if (is_string($data) && $data !== '') {
                        $bytes = base64_decode($data, true);
                        if (is_string($bytes)) {
                            $mime = $this->detectRasterMime($bytes);
                            if ($mime !== null) {
                                return ['bytes' => $bytes, 'mime' => $mime];
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Gemini image generation exception', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    private function generateWithPollinations(string $prompt): ?array
    {
        $encoded = rawurlencode(Str::limit($prompt, 380, ''));
        $seed = random_int(1, 999_999);
        $url = "https://image.pollinations.ai/prompt/{$encoded}?width=768&height=768&model=flux&nologo=true&seed={$seed}";

        try {
            $response = Http::withHeaders([
                'Accept' => 'image/jpeg,image/png,image/webp',
                'User-Agent' => 'DuniaIkan-Kiko/1.0',
            ])
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(8)
                ->timeout(40)
                ->get($url);

            if (! $response->successful()) {
                Log::warning('Pollinations image generation failed', [
                    'status' => $response->status(),
                ]);

                return null;
            }

            $raw = $response->body();
            $mime = $this->detectRasterMime($raw);
            if ($mime !== null) {
                return ['bytes' => $raw, 'mime' => $mime];
            }
        } catch (Throwable $e) {
            Log::warning('Pollinations image generation exception', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Verify binary magic bytes and size cap so error HTML is never persisted as an image.
     */
    private function detectRasterMime(string $bytes): ?string
    {
        $length = strlen($bytes);
        if ($length < 32 || $length > self::MAX_IMAGE_BYTES) {
            return null;
        }

        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }

        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }

        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        return null;
    }
}
