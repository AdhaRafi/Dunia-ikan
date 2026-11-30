<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\FishGuide;
use App\Models\Product;
use App\Models\User;
use App\Services\KikoImageGenerator;
use App\Services\KikoImageSearch;
use App\Services\KikoMarketplaceInsights;
use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class ChatbotController extends Controller
{
    public function __construct(
        public KikoImageGenerator $imageGenerator,
        public KikoImageSearch $imageSearch,
        public KikoMarketplaceInsights $marketplaceInsights,
    ) {}

    public function listSessions(Request $request): JsonResponse
    {
        $user = $this->resolveChatUser($request);
        $sessions = $this->ownedSessionsQuery($request, $user)
            ->has('messages')
            ->withCount('messages')
            ->with('latestMessage')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->take(25)
            ->get()
            ->map(function (ChatSession $session): array {
                $latest = $session->latestMessage;
                $preview = '';
                if ($latest) {
                    $raw = trim((string) ($latest->message ?? ''));
                    $preview = $raw !== ''
                        ? Str::limit($raw, 72)
                        : ($latest->image_path ? '[Foto]' : '');
                }

                return [
                    'id' => $session->id,
                    'session_token' => $session->session_token,
                    'title' => $session->title ?: 'Percakapan Kiko',
                    'preview' => $preview,
                    'message_count' => (int) $session->messages_count,
                    'updated_at' => $session->updated_at?->toIso8601String(),
                    'time_label' => $this->formatSessionTime($session->updated_at),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'sessions' => $sessions,
        ]);
    }

    public function deleteSession(Request $request, string $sessionToken): JsonResponse
    {
        $user = $this->resolveChatUser($request);
        $session = ChatSession::where('session_token', $sessionToken)->first();

        if (! $session) {
            abort(404);
        }

        if (! $this->canAccessSession($request, $user, $session)) {
            abort(403);
        }

        $imagePaths = $session->messages()
            ->whereNotNull('image_path')
            ->pluck('image_path');

        foreach ($imagePaths as $imagePath) {
            MediaStorage::delete((string) $imagePath);
        }

        $session->messages()->delete();
        $session->delete();

        $nextToken = null;
        if ($request->hasSession()) {
            $tokens = array_values(array_filter(
                $this->getSessionTokens($request),
                static fn (string $token): bool => ! hash_equals($token, $sessionToken),
            ));
            $request->session()->put('chat_session_tokens', $tokens);

            $bound = (string) $request->session()->get('chat_session_token', '');
            if ($bound !== '' && hash_equals($bound, $sessionToken)) {
                $nextToken = Str::random(40);
                $request->session()->put('chat_session_token', $nextToken);
            } else {
                $nextToken = $bound !== '' ? $bound : Str::random(40);
            }
        } else {
            $nextToken = Str::random(40);
        }

        return response()->json([
            'deleted_token' => $sessionToken,
            'next_session_token' => $nextToken,
            'sessions_count' => $this->countOwnedSessions($request, $user),
        ]);
    }

    public function getHistory(Request $request): JsonResponse
    {
        $user = $this->resolveChatUser($request);
        $requested = trim((string) $request->input('session_token', ''));
        $freshToken = $request->hasSession() ? (string) $request->session()->get('chat_session_fresh_token', '') : '';
        $sessionsCount = $this->countOwnedSessions($request, $user);

        // Honor a freshly reset empty chat session until the user sends a message or switches chats.
        if ($freshToken !== '' && ($requested === '' || hash_equals($freshToken, $requested))) {
            $freshSession = ChatSession::where('session_token', $freshToken)->first();
            if (! $freshSession) {
                return response()->json([
                    'messages' => [],
                    'session_token' => $freshToken,
                    'session_title' => null,
                    'sessions_count' => $sessionsCount,
                ]);
            }
        }

        $sessionToken = $this->resolveSessionToken($request, false);
        $session = $sessionToken
            ? $this->ownedSessionsQuery($request, $user)
                ->where('session_token', $sessionToken)
                ->first()
            : null;

        if (! $session && $user) {
            $session = ChatSession::where('user_id', $user->id)
                ->has('messages')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->first();
            if ($session) {
                $sessionToken = $session->session_token;
                if ($request->hasSession()) {
                    $request->session()->put('chat_session_token', $sessionToken);
                }
            }
        }

        if (! $session) {
            return response()->json([
                'messages' => [],
                'session_token' => $sessionToken ?? $this->ensureBoundSessionToken($request),
                'session_title' => null,
                'sessions_count' => $sessionsCount,
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->forget('chat_session_fresh_token');
        }

        $messages = $session->messages()->with('fishGuides')->get();

        return response()->json([
            'session_id' => $session->id,
            'session_token' => $session->session_token,
            'session_title' => $session->title,
            'messages' => $messages,
            'sessions_count' => $sessionsCount,
        ]);
    }

    public function newSession(Request $request): JsonResponse
    {
        $user = $this->resolveChatUser($request);
        $token = Str::random(40);
        if ($request->hasSession()) {
            $request->session()->put('chat_session_token', $token);
            $request->session()->put('chat_session_fresh_token', $token);
        }

        return response()->json([
            'session_token' => $token,
            'messages' => [],
            'sessions_count' => $this->countOwnedSessions($request, $user),
        ]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:1000',
            'session_token' => 'nullable|string|max:100',
            'image' => 'nullable|file|image|mimes:jpeg,png,jpg,webp|max:3072',
        ]);

        $userMessage = trim($request->input('message'));
        $user = $this->resolveChatUser($request);
        $sessionToken = $this->resolveSessionToken($request, true);

        // Ambil atau buat sesi chat yang terikat ketat ke pemilik sesi ini
        $session = ChatSession::where('session_token', $sessionToken)->first();

        if ($session && $session->user_id !== null && (! $user || $session->user_id !== $user->id)) {
            return response()->json([
                'message' => 'Akses ke sesi percakapan ditolak.',
            ], 403);
        }

        if (! $session) {
            $session = ChatSession::create([
                'session_token' => $sessionToken,
                'user_id' => $user?->id,
                'title' => Str::limit($userMessage, 40),
            ]);
        } else {
            if ($user && ! $session->user_id) {
                $session->update(['user_id' => $user->id]);
            }

            if ($session->title === 'Percakapan Baru') {
                $session->update(['title' => Str::limit($userMessage, 40)]);
            }
        }

        // Simpan gambar jika diunggah
        $imagePath = null;
        $imageBase64 = null;
        $imageMime = null;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $imagePath = MediaStorage::store($file, 'chat_uploads');
            $imageBase64 = base64_encode(file_get_contents($file->getRealPath()));
            $imageMime = $file->getMimeType();
        }

        // Simpan pesan user
        $userChat = ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender' => 'user',
            'message' => $userMessage,
            'image_path' => $imagePath,
        ]);

        $isPureGreeting = $this->isPureGreeting($userMessage);
        $isImageRequest = $imagePath === null && $this->imageGenerator->isImageRequest($userMessage);
        $isPhotoSearchRequest = $imagePath === null && ! $isImageRequest && $this->imageSearch->isPhotoSearchRequest($userMessage);
        $isStoreRequest = $imagePath === null && ! $isImageRequest && ! $isPureGreeting && $this->marketplaceInsights->isStoreRecommendationRequest($userMessage);
        $isTrendingRequest = $imagePath === null && ! $isImageRequest && ! $isPureGreeting && $this->marketplaceInsights->isTrendingProductRequest($userMessage);

        // Skip catalog/guide substring lookups on pure greetings, image requests, or dedicated store/trending queries.
        if ($isPureGreeting || $isImageRequest) {
            $matchingGuides = collect();
            $matchingProducts = collect();
        } else {
            // 1. Cari panduan kesehatan aktif dari database berdasarkan kata kunci
            $searchTerms = preg_split('/\s+/', strtolower($userMessage));
            $guideQuery = FishGuide::where('is_active', true);

            $guideQuery->where(function ($q) use ($searchTerms) {
                foreach ($searchTerms as $term) {
                    if (strlen($term) >= 3) {
                        $q->orWhereLike('title', "%{$term}%")
                            ->orWhereLike('fish_type', "%{$term}%")
                            ->orWhereLike('symptoms', "%{$term}%")
                            ->orWhereLike('category', "%{$term}%");
                    }
                }
            });

            $matchingGuides = $guideQuery->take(3)->get();

            // 2. Cari produk ikan hias relevan dari database (stok > 0 dan aktif)
            if ($isTrendingRequest) {
                $matchingProducts = collect();
            } else {
                $productQuery = Product::with(['store', 'category', 'fishDetail'])
                    ->where('is_active', true)
                    ->where('stock', '>', 0);

                // Filter apakah user menyebut jenis ikan atau kategori
                $productQuery->where(function ($q) use ($searchTerms) {
                    foreach ($searchTerms as $term) {
                        if (strlen($term) >= 3) {
                            $q->orWhereLike('name', "%{$term}%")
                                ->orWhereHas('fishDetail', function ($fq) use ($term) {
                                    $fq->whereLike('species_name', "%{$term}%")
                                        ->orWhereLike('morph_trait', "%{$term}%")
                                        ->orWhereLike('care_level', "%{$term}%");
                                });
                        }
                    }
                });

                $matchingProducts = $productQuery->take(4)->get();

                // Jika tidak ada kata kunci spesifik produk ikan (dan bukan pertanyaan khusus toko), sertakan rekomendasi ikan pemula/populer
                if ($matchingProducts->isEmpty() && ! $isStoreRequest && (str_contains(strtolower($userMessage), 'rekomendasi') || str_contains(strtolower($userMessage), 'beli') || str_contains(strtolower($userMessage), 'ikan'))) {
                    $matchingProducts = Product::with(['store', 'category', 'fishDetail'])
                        ->where('is_active', true)
                        ->where('stock', '>', 0)
                        ->whereHas('category', fn ($q) => $q->where('slug', 'ikan-hias'))
                        ->take(3)
                        ->get();
                }
            }
        }

        $hasPreviousTurns = ChatMessage::where('chat_session_id', $session->id)
            ->where('id', '<', $userChat->id)
            ->exists();

        // Siapkan respons AI atau Fallback
        $apiKey = config('services.gemini.api_key');
        $model = config('services.gemini.model', 'gemini-3.5-flash-lite');
        $assistantReply = null;
        $assistantImagePath = null;
        $referenceImages = [];
        $recommendedStores = [];
        $trendingProductsData = [];
        $isFallback = false;

        if ($isPhotoSearchRequest) {
            $referenceImages = $this->imageSearch->search($userMessage, $apiKey, $model, 3);
        }

        if ($isStoreRequest) {
            $recommendedStores = $this->marketplaceInsights->recommendStores($userMessage, 3);
        }

        if ($isTrendingRequest) {
            $trendingProductsData = $this->marketplaceInsights->trendingProducts($userMessage, 4);
        }

        if ($isImageRequest) {
            $imageRateKey = 'kiko-image:'.($user ? 'u:'.$user->id : 'ip:'.$request->ip());

            if (RateLimiter::tooManyAttempts($imageRateKey, 5)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($imageRateKey) / 60));
                $assistantReply = "Batas generate gambar sementara sudah tercapai (maks 5 gambar per 10 menit). Coba lagi sekitar {$minutes} menit lagi ya!";
                $isFallback = true;
            } else {
                RateLimiter::hit($imageRateKey, 600);
                $generated = $this->imageGenerator->generate($userMessage, $apiKey, $model);

                if ($generated !== null) {
                    $assistantImagePath = MediaStorage::storeBytes(
                        $generated['bytes'],
                        'chat_generated',
                        $generated['mime'],
                    );
                    $assistantReply = $generated['caption'];
                } else {
                    $assistantReply = 'Maaf, mesin generator gambar Kiko sedang sibuk atau gagal membuat gambar barusan. Coba kirim ulang perintah gambarnya sebentar lagi ya!';
                    $isFallback = true;
                }
            }
        } elseif (! empty($apiKey)) {
            try {
                // Susun konteks panduan database untuk disuntikkan ke prompt Gemini
                $guidesContext = $matchingGuides->map(function ($g) {
                    return "Judul: {$g->title}\nJenis Ikan: {$g->fish_type}\nGejala: {$g->symptoms}\nPenyebab: {$g->possible_causes}\nPenanganan: {$g->care_instructions}\nPencegahan: {$g->prevention}\nSumber: {$g->source}";
                })->implode("\n---\n");

                if ($isPureGreeting) {
                    $greetingInstruction = 'pengguna baru saja menyapa: balas sapaan mereka secara natural mengikuti gaya bahasa, energi, dan panggilan mereka (misal kalau disapa "eyowww bro", balas santai seperti "Eyowww bro! Lagi cari ikan hias apa nih, atau mau ngobrol soal akuarium?", kalau "assalamualaikum" balas "Waalaikumsalam!", kalau formal balas sopan) lalu tawarkan bantuan singkat seputar ikan hias atau akuarium';
                } elseif ($hasPreviousTurns) {
                    $greetingInstruction = 'ini percakapan lanjutan: dilarang mengulang sapaan pembuka (seperti Halo, Hai, Halo Kak), langsung lanjut jawab luwes sesuai gaya bahasa pengguna';
                } else {
                    $greetingInstruction = 'langsung jawab ke intinya sesuai gaya bahasa pengguna (santai kalau mereka santai, sopan kalau mereka formal) tanpa basa-basi pembuka yang kaku';
                }

                $photoSearchNote = $referenceImages !== []
                    ? "\n4. Foto referensi asli sudah otomatis dilampirkan di bawah jawabanmu. Jelaskan singkat (2-3 kalimat ramah) ciri khas atau info menarik tentang ikan/topik yang diminta tanpa mengatakan kamu tidak bisa menampilkan gambar."
                    : '';

                $insightsContext = $this->marketplaceInsights->formatPromptContext($recommendedStores, $trendingProductsData);
                $marketplaceNote = $insightsContext !== ''
                    ? "\n5. Data nyata marketplace Dunia Ikan saat ini (gunakan nama toko/produk dan angka persis dari data berikut, dilarang mengarang nama toko fiktif; kartu toko/produk sudah otomatis dilampirkan di bawah jawabanmu):\n{$insightsContext}"
                    : '';

                $systemPrompt = "Konteks peran: Kamu adalah Kiko, teman ngobrol dan asisten pehobi ikan hias di Dunia Ikan yang membantu soal perawatan ikan hias, akuarium, dan pilihan produk.
Pedoman Penting:
1. Konsultasi kesehatan ikan: Jawaban hanya berisi kemungkinan awal dan hal yang perlu diperiksa (kualitas air, suhu, pH, aerasi). BUKAN diagnosis pasti dokter hewan. Jangan meresepkan obat kimia keras atau dosis berbahaya. Untuk gejala berat atau ikan lemas parah, sarankan bantuan ahli kesehatan hewan.
2. Gunakan informasi panduan resmi database berikut jika relevan:
{$guidesContext}
3. Gaya jawaban: Bersikaplah luwes, hangat, dan tidak kaku seperti robot. Sesuaikan gaya bahasa dan panggilan dengan pengguna (jika mereka santai/gaul, balas santai dan akrab dengan gaya yang sefrekuensi; jika mereka sopan/formal, balas sopan dan ramah; jangan memulai dengan panggilan gaul bila pengguna tidak memakainya). Mulailah langsung pada inti jawaban dengan ringkas dan jelas dalam Bahasa Indonesia tanpa memperkenalkan nama atau peran di awal kalimat ({$greetingInstruction}). Tulis teks polos bersih tanpa markup Markdown seperti tanda bintang (** atau *), pagar (#), garis ---, atau backtick (`); gunakan daftar angka (1., 2.) atau simbol peluru (•) saja.{$photoSearchNote}{$marketplaceNote}";

                $recentTurns = ChatMessage::where('chat_session_id', $session->id)
                    ->where('id', '<', $userChat->id)
                    ->orderByDesc('id')
                    ->take(6)
                    ->get()
                    ->reverse()
                    ->map(fn (ChatMessage $m) => ($m->sender === 'user' ? 'Pengguna: ' : 'Kiko: ').$m->message)
                    ->implode("\n");

                $conversationBlock = $recentTurns !== ''
                    ? "\n\nRiwayat Percakapan Sebelumnya:\n{$recentTurns}"
                    : '';

                $parts = [
                    ['text' => $systemPrompt.$conversationBlock."\n\nPesan Pengguna:\n".$userMessage],
                ];

                if ($imageBase64 && $imageMime) {
                    $parts[] = [
                        'inline_data' => [
                            'mime_type' => $imageMime,
                            'data' => $imageBase64,
                        ],
                    ];
                }

                $candidateModels = array_values(array_unique(array_filter([
                    $model,
                    'gemini-3.8-flash',
                    'gemini-3.5-flash-lite',
                ])));

                foreach ($candidateModels as $attemptModel) {
                    $payload = [
                        'contents' => [
                            ['role' => 'user', 'parts' => $parts],
                        ],
                    ];

                    // Limit reasoning latency on Gemini 3.x / 4.x models and keep answers crisp.
                    if (str_starts_with($attemptModel, 'gemini-3') || str_starts_with($attemptModel, 'gemini-4')) {
                        $payload['generationConfig'] = [
                            'thinkingConfig' => [
                                'thinkingLevel' => 'low',
                            ],
                            'maxOutputTokens' => 1024,
                        ];
                    }

                    // Force IPv4 in containerized runtimes to avoid IPv6 egress stalls.
                    $response = Http::withHeaders([
                        'x-goog-api-key' => $apiKey,
                    ])
                        ->withOptions(['force_ip_resolve' => 'v4'])
                        ->connectTimeout(5)
                        ->timeout(25)
                        ->post(
                            "https://generativelanguage.googleapis.com/v1beta/models/{$attemptModel}:generateContent",
                            $payload
                        );

                    if ($response->successful()) {
                        $json = $response->json();
                        $assistantReply = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
                        if (is_string($assistantReply) && trim($assistantReply) !== '') {
                            break;
                        }
                    }

                    Log::warning('Gemini API request failed', [
                        'model' => $attemptModel,
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);

                    if (! in_array($response->status(), [404, 429, 500, 502, 503, 504], true)) {
                        break;
                    }
                }
                if (! $assistantReply && ! $imageBase64) {
                    $assistantReply = $this->generateReplyWithCloudflare($systemPrompt, $conversationBlock, $userMessage);
                }
            } catch (\Throwable $e) {
                Log::error('Gemini API Exception', ['error' => $e->getMessage()]);
            }
        }

        // Jika Gemini belum dikonfigurasi atau respon gagal, tampilkan pesan transparan + panduan database
        if (! $assistantReply) {
            $isFallback = true;
            if ($matchingGuides->isNotEmpty()) {
                $assistantReply = "Layanan AI eksternal saat ini sedang tidak tersedia. Berikut panduan resmi dari basis data Dunia Ikan yang relevan dengan pertanyaan Anda:\n\n";
                foreach ($matchingGuides as $idx => $g) {
                    $assistantReply .= ($idx + 1).". {$g->title} ({$g->fish_type})\n";
                    $assistantReply .= "• Gejala: {$g->symptoms}\n";
                    $assistantReply .= "• Penanganan awal: {$g->care_instructions}\n\n";
                }
                $assistantReply .= '(Catatan: Ini adalah pertolongan pertama, pastikan segera cek parameter air seperti suhu dan amonia).';
            } elseif ($recommendedStores !== [] && $trendingProductsData !== []) {
                $assistantReply = 'Ini rekomendasi toko terbaik sekaligus ikan yang lagi ramai diminati di Dunia Ikan saat ini. Kamu bisa langsung klik kartunya di bawah ya!';
            } elseif ($recommendedStores !== []) {
                $assistantReply = 'Ini rekomendasi toko terbaik di Dunia Ikan berdasarkan rating ulasan, pesanan, dan stok aktifnya. Klik kartunya di bawah untuk langsung cek katalog tokonya ya!';
            } elseif ($trendingProductsData !== []) {
                $assistantReply = 'Ini ikan dan produk yang lagi paling ramai masuk keranjang dan diminati di Dunia Ikan saat ini:';
            } elseif ($referenceImages !== []) {
                $assistantReply = 'Ini beberapa foto referensi asli yang Kiko temukan buatmu! Klik fotonya kalau mau lihat ukuran penuh ya.';
            } elseif ($matchingProducts->isNotEmpty()) {
                $assistantReply = 'Berikut beberapa rekomendasi produk ikan hias dan perlengkapan aktif di katalog Dunia Ikan sesuai kata kunci Anda:';
            } elseif ($isPureGreeting) {
                $assistantReply = $this->buildFallbackGreeting($userMessage);
            } else {
                $assistantReply = "Layanan Gemini AI sedang offline. Silakan jelaskan jenis ikan Anda dan gejala yang terlihat (misal: 'cupang bintik putih' atau 'ikan lemas mengambang') agar panduan perawatan dari database bisa langsung dicocokkan.";
            }
        }

        $assistantReply = $this->stripMarkdown((string) $assistantReply);
        if (! $isPureGreeting && ! $isImageRequest) {
            $assistantReply = $this->stripLeadingGreetings($assistantReply);
        }

        $recommendedProductsData = $trendingProductsData !== []
            ? $trendingProductsData
            : $matchingProducts->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'price' => $p->price,
                    'stock' => $p->stock,
                    'image' => $p->image,
                    'store_name' => $p->store->name,
                    'store_city' => $p->store->city,
                    'category' => $p->category->name,
                    'species' => $p->fishDetail?->species_name,
                    'morph' => $p->fishDetail?->morph_trait,
                    'sex' => $p->fishDetail?->sex,
                ];
            })->toArray();

        // Simpan pesan asisten ke database
        $assistantChat = ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender' => 'assistant',
            'message' => $assistantReply,
            'image_path' => $assistantImagePath,
            'reference_images' => $referenceImages !== [] ? $referenceImages : null,
            'recommended_products' => $recommendedProductsData,
            'recommended_stores' => $recommendedStores !== [] ? $recommendedStores : null,
        ]);

        // Hubungkan referensi panduan yang digunakan
        if ($matchingGuides->isNotEmpty()) {
            $assistantChat->fishGuides()->sync($matchingGuides->pluck('id'));
        }

        $session->touch();
        $this->rememberSessionToken($request, $session->session_token);

        return response()->json([
            'status' => 'success',
            'session_token' => $session->session_token,
            'session_title' => $session->title,
            'user_message' => $userChat,
            'assistant_message' => $assistantChat->load('fishGuides'),
            'matching_guides' => $matchingGuides,
            'reference_images' => $referenceImages,
            'recommended_products' => $recommendedProductsData,
            'recommended_stores' => $recommendedStores,
            'is_fallback' => $isFallback,
            'sessions_count' => $this->countOwnedSessions($request, $user),
        ]);
    }

    private function resolveChatUser(Request $request): ?User
    {
        return $request->user() ?? $request->user('sanctum');
    }

    private function resolveSessionToken(Request $request, bool $createIfMissing): ?string
    {
        $user = $this->resolveChatUser($request);
        $requested = trim((string) $request->input('session_token', ''));
        $hasSession = $request->hasSession();
        $bound = $hasSession ? (string) $request->session()->get('chat_session_token', '') : '';
        $guestTokens = $this->getSessionTokens($request);

        if ($user) {
            if ($requested !== '') {
                $owned = ChatSession::where('session_token', $requested)
                    ->where(function ($q) use ($user, $guestTokens): void {
                        $q->where('user_id', $user->id);
                        if ($guestTokens !== []) {
                            $q->orWhere(function ($guestQuery) use ($guestTokens): void {
                                $guestQuery->whereNull('user_id')->whereIn('session_token', $guestTokens);
                            });
                        }
                    })
                    ->first();

                if ($owned) {
                    if ($hasSession) {
                        $request->session()->put('chat_session_token', $owned->session_token);
                    }

                    return $owned->session_token;
                }

                // Allow starting a brand-new empty session from the token generated by newSession().
                if ($createIfMissing && strlen($requested) >= 32 && ! ChatSession::where('session_token', $requested)->exists()) {
                    if ($hasSession) {
                        $request->session()->put('chat_session_token', $requested);
                    }

                    return $requested;
                }
            }

            if ($createIfMissing && $bound !== '' && ! ChatSession::where('session_token', $bound)->exists()) {
                return $bound;
            }

            $existingOwned = ChatSession::where('user_id', $user->id)
                ->has('messages')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->first();
            if ($existingOwned) {
                if ($hasSession) {
                    $request->session()->put('chat_session_token', $existingOwned->session_token);
                }

                return $existingOwned->session_token;
            }

            return $createIfMissing ? $this->ensureBoundSessionToken($request) : null;
        }

        if ($hasSession && $requested !== '' && in_array($requested, $guestTokens, true)) {
            $request->session()->put('chat_session_token', $requested);

            return $requested;
        }

        if ($bound !== '') {
            return $bound;
        }

        // Stateless guest API clients (mobile app) may continue their own unowned guest session token.
        if (! $hasSession && $requested !== '' && strlen($requested) >= 32) {
            $guestSession = ChatSession::where('session_token', $requested)
                ->whereNull('user_id')
                ->first();

            if ($guestSession) {
                return $guestSession->session_token;
            }
        }

        return $createIfMissing ? $this->ensureBoundSessionToken($request) : null;
    }

    /**
     * @return Builder<ChatSession>
     */
    private function ownedSessionsQuery(Request $request, ?User $user)
    {
        $guestTokens = $this->getSessionTokens($request);

        if ($user) {
            return ChatSession::query()->where(function ($q) use ($user, $guestTokens): void {
                $q->where('user_id', $user->id);
                if ($guestTokens !== []) {
                    $q->orWhere(function ($guestQuery) use ($guestTokens): void {
                        $guestQuery->whereNull('user_id')->whereIn('session_token', $guestTokens);
                    });
                }
            });
        }

        if ($guestTokens !== []) {
            return ChatSession::query()
                ->whereNull('user_id')
                ->whereIn('session_token', $guestTokens);
        }

        // Stateless API guest accessing a single session token directly
        $requested = trim((string) $request->input('session_token', ''));
        if (! $request->hasSession() && strlen($requested) >= 32) {
            return ChatSession::query()
                ->whereNull('user_id')
                ->where('session_token', $requested);
        }

        return ChatSession::query()->whereRaw('1 = 0');
    }

    private function canAccessSession(Request $request, ?User $user, ChatSession $session): bool
    {
        if ($user && $session->user_id === $user->id) {
            return true;
        }

        if ($session->user_id === null) {
            $guestTokens = $this->getSessionTokens($request);
            if (in_array($session->session_token, $guestTokens, true)) {
                return true;
            }
        }

        return false;
    }

    private function countOwnedSessions(Request $request, ?User $user): int
    {
        return $this->ownedSessionsQuery($request, $user)->has('messages')->count();
    }

    /**
     * @return list<string>
     */
    private function getSessionTokens(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $tokens = $request->session()->get('chat_session_tokens', []);
        $list = is_array($tokens)
            ? array_values(array_filter(array_map('strval', $tokens), static fn (string $v): bool => $v !== ''))
            : [];

        $bound = (string) $request->session()->get('chat_session_token', '');
        if ($bound !== '' && ! in_array($bound, $list, true)) {
            $list[] = $bound;
        }

        return $list;
    }

    private function rememberSessionToken(Request $request, string $token): void
    {
        if (! $request->hasSession() || $token === '') {
            return;
        }

        $tokens = array_values(array_filter(
            $this->getSessionTokens($request),
            static fn (string $existing): bool => ! hash_equals($existing, $token),
        ));
        array_unshift($tokens, $token);
        $tokens = array_slice($tokens, 0, 25);

        $request->session()->put('chat_session_tokens', $tokens);
        $request->session()->put('chat_session_token', $token);
        $request->session()->forget('chat_session_fresh_token');
    }

    private function formatSessionTime(?Carbon $timestamp): string
    {
        if (! $timestamp) {
            return '';
        }

        $wib = $timestamp->copy()->timezone('Asia/Jakarta');
        $today = now('Asia/Jakarta');

        if ($wib->isSameDay($today)) {
            return $wib->format('H:i');
        }

        if ($wib->isSameDay($today->copy()->subDay())) {
            return 'Kemarin';
        }

        return $wib->format('d M');
    }

    private function ensureBoundSessionToken(Request $request): string
    {
        if ($request->hasSession()) {
            $bound = (string) $request->session()->get('chat_session_token', '');
            if ($bound !== '') {
                return $bound;
            }

            $token = Str::random(40);
            $request->session()->put('chat_session_token', $token);

            return $token;
        }

        return Str::random(40);
    }

    /**
     * Secondary LLM backup via Cloudflare Workers AI when Gemini experiences transient 503/429 spikes.
     */
    private function generateReplyWithCloudflare(string $systemPrompt, string $conversationBlock, string $userMessage): ?string
    {
        $accountId = trim((string) config('services.image_gen.cloudflare_account_id', ''));
        $token = trim((string) config('services.image_gen.cloudflare_ai_token', ''));
        if ($accountId === '' || $token === '') {
            return null;
        }

        try {
            $response = Http::withToken($token)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(5)
                ->timeout(20)
                ->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/@cf/meta/llama-3.1-8b-instruct", [
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt.$conversationBlock],
                        ['role' => 'user', 'content' => $userMessage],
                    ],
                    'max_tokens' => 512,
                ]);

            if (! $response->successful()) {
                Log::warning('Cloudflare Workers AI chat backup failed', [
                    'status' => $response->status(),
                ]);

                return null;
            }

            $text = data_get($response->json(), 'result.response')
                ?? data_get($response->json(), 'result.choices.0.message.content');

            return is_string($text) && trim($text) !== '' ? trim($text) : null;
        } catch (\Throwable $e) {
            Log::warning('Cloudflare Workers AI chat backup exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Detect casual, slang, Islamic, English, or formal standalone greetings without a fish question.
     */
    private function isPureGreeting(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        if ($normalized === '' || mb_strlen($normalized) > 60) {
            return false;
        }

        $greeting = '(?:h+a+l+o+|h+a+i+|h+i+|h+e+l+o+|h+e+y+|h+e+i+|e+y+o+w*|y+o+w*|w+o+y+|w+o+i+|o+i+|p+|s+u+p+|w+a+s+s+u+p+|w+h+a+t+s+u+p+|p+e+r+m+i+s+i+|a+s+s+a+l+a+m+u+?a+l+a+i+k+u+m+|s+a+l+a+m+|(?:selamat|met)\s+(?:pagi|siang|sore|malam)|pagi+|siang+|sore+|malam+|apa\s+kabar|gimana\s+kabar|tes+|test+|ping+)';
        $address = '(?:kiko|bro+|bre+|bray+|bang+|bg|mas|mbak|mba|kak(?:ak)?|gan|bos+|min|cuy+|coy+|sob|sobat|bestie|guys|gaes|man|mate|dude|bot|ai)';

        return (bool) preg_match(
            '/^'.$greeting.'(?:\s+'.$address.'){0,2}(?:\s+(?:apa\s+kabar|gimana\s+kabar|nih|dong|ya+))?[\s!?.,~]*$/iu',
            $normalized,
        );
    }

    /**
     * Mirror the user's greeting style cleanly when the external AI service is unavailable.
     */
    private function buildFallbackGreeting(string $message): string
    {
        $clean = trim(preg_replace('/[\s!?.,~]+$/u', '', trim($message)) ?? '');
        $lower = mb_strtolower($clean);

        if (preg_match('/assalamu?alaikum/i', $lower) === 1) {
            return 'Waalaikumsalam! Ada yang bisa Kiko bantu soal ikan hias, perawatan akuarium, atau cari produk di Dunia Ikan?';
        }

        if (preg_match('/\b(pagi|siang|sore|malam)\b/i', $lower, $timeMatch) === 1) {
            $period = ucfirst(mb_strtolower($timeMatch[1]));

            return "{$period}! Ada yang bisa Kiko bantu seputar ikan hias atau perawatan akuarium hari ini?";
        }

        if (preg_match('/^(?:e+y+o+w*|y+o+w*|w+o+y+|w+o+i+|o+i+|s+u+p+|w+a+s+s+u+p+|w+h+a+t+s+u+p+|h+e+y+|h+e+i+)/i', $lower) === 1) {
            $echo = ucfirst($clean);

            return "{$echo}! Lagi cari ikan hias apa nih, atau mau ngobrol soal perawatan akuarium?";
        }

        if (preg_match('/^(?:p+|tes+|test+|ping+)$/i', $lower) === 1) {
            return 'Yo, hadir! Mau tanya soal ikan hias, kualitas air, atau lagi cari koleksi ikan tertentu?';
        }

        if (preg_match('/\b(bro+|bre+|bray+|bang+|bg|cuy+|coy+|gan|bos+|sob|bestie|guys|gaes)\b/i', $lower, $callMatch) === 1) {
            $call = mb_strtolower($callMatch[1]);

            return "Halo {$call}! Lagi nyari ikan hias apa nih, atau ada kendala di akuarium?";
        }

        return 'Halo! Ada yang bisa Kiko bantu terkait ikan hias, perawatan akuarium, atau pilihan produk di Dunia Ikan?';
    }

    /**
     * Strip raw Markdown syntax so assistant replies render cleanly without stray asterisks.
     */
    private function stripMarkdown(string $text): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $text) ?: [$text];
        $cleaned = array_map(static function (string $line): string {
            if (preg_match('/^\s*[-*_]{3,}\s*$/', $line) === 1) {
                return '';
            }

            $line = preg_replace('/^\s*#{1,6}\s*/', '', $line) ?? $line;
            $line = preg_replace('/^\s*[\*\-]\s+/', '• ', $line) ?? $line;

            return $line;
        }, $lines);

        $result = implode("\n", $cleaned);
        $result = preg_replace('/\*\*(.+?)\*\*/s', '$1', $result) ?? $result;
        $result = preg_replace('/\*([^\s*](?:[^*]*[^\s*])?)\*/', '$1', $result) ?? $result;
        $result = str_replace(['**', '`'], '', $result);
        $result = preg_replace("/\n{3,}/", "\n\n", $result) ?? $result;

        return trim($result);
    }

    /**
     * Remove repetitive greetings and Kiko self-introductions from answers.
     */
    private function stripLeadingGreetings(string $text): string
    {
        $pattern = '/^(?:(?:halo|hai|hi|hello|selamat\s+(?:pagi|siang|sore|malam)|salam)(?:\s+(?:kak(?:ak)?|sobat(?:ku|\s+ikan)?|teman|gan|kiko))?[!,.:\s]+)+(?:(?:saya|aku)\s+kiko\b[^\n.!?]*[.!?\s]+(?:senang\s+(?:sekali\s+)?bisa\s+membantu[^\n.!?]*[.!?\s]+)?)?/iu';

        $stripped = preg_replace($pattern, '', $text);
        if (is_string($stripped) && trim($stripped) !== '') {
            return ucfirst(ltrim($stripped));
        }

        $fallback = preg_replace(
            '/^(?:(?:saya|aku)\s+kiko\b[^\n.!?]*[.!?\s]+(?:senang\s+(?:sekali\s+)?bisa\s+membantu[^\n.!?]*[.!?\s]+)?)/iu',
            '',
            $text,
        );

        if (is_string($fallback) && trim($fallback) !== '') {
            return ucfirst(ltrim($fallback));
        }

        return $text;
    }
}
