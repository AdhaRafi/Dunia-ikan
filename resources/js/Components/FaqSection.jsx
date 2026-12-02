import { useMemo, useState } from 'react';
import { MessageSquare, Minus, Plus, Search, X } from '@/Components/Icons';
import { useLanguage } from '@/lib/i18n';

const FAQ_GROUPS = [
    {
        id: 'shopping',
        label: { id: 'Belanja & Katalog', en: 'Shopping & Catalog' },
        items: [
            {
                id: 'shopping-water-type',
                idCopy: {
                    question: 'Bagaimana cara memilih ikan air tawar, air laut, atau air payau di katalog?',
                    answer: 'Buka menu Katalog di header lalu pilih filter Tipe Air (Air Tawar, Air Laut, atau Air Payau). Setiap halaman produk juga menampilkan parameter pH, suhu air ideal, ukuran, dan tingkat perawatan ikan.',
                },
                enCopy: {
                    question: 'How do I browse freshwater, saltwater, or brackish fish in the catalog?',
                    answer: 'Open Catalog from the header and use the Water Type filter (Freshwater, Saltwater, or Brackish). Every product listing includes ideal pH, temperature range, size stage, and care level.',
                },
            },
            {
                id: 'shopping-captive-bred',
                idCopy: {
                    question: 'Apakah semua ikan di Dunia Ikan berasal dari penangkar terverifikasi?',
                    answer: 'Setiap toko penangkar yang tampil di katalog telah melalui proses verifikasi admin. Asal pembiakan seperti Captive Bred atau Farm Raised dicantumkan langsung pada detail biologis masing-masing ikan.',
                },
                enCopy: {
                    question: 'Are fish on Dunia Ikan listed by verified breeders?',
                    answer: 'Every breeder store visible in the catalog is reviewed by an admin before selling. Breeding origin such as Captive Bred or Farm Raised is listed directly in each fish biological profile.',
                },
            },
            {
                id: 'shopping-beginner',
                idCopy: {
                    question: 'Bagaimana cara tahu ikan mana yang cocok untuk pemula?',
                    answer: 'Gunakan filter Tingkat Perawatan di halaman Katalog dan pilih Pemula, atau tanyakan langsung ke Kiko mengenai ukuran akuarium dan jenis ikan yang ingin Anda pelihara.',
                },
                enCopy: {
                    question: 'How can I tell which fish are suitable for beginners?',
                    answer: 'Select Beginner under the Care Level filter on the Catalog page, or ask Kiko about your tank size and the species you plan to keep.',
                },
            },
        ],
    },
    {
        id: 'shipping',
        label: { id: 'Pengiriman & Garansi DOA', en: 'Shipping & DOA Guarantee' },
        items: [
            {
                id: 'shipping-doa',
                idCopy: {
                    question: 'Apakah garansi ikan hidup 100% berlaku di seluruh Indonesia?',
                    answer: 'Ya, setiap pengiriman ikan hias dari penangkar terverifikasi dilindungi garansi DOA (Dead on Arrival) sesuai kebijakan masing-masing toko dengan syarat melampirkan video unboxing utuh tanpa jeda saat paket diterima.',
                },
                enCopy: {
                    question: 'Does the 100% live arrival guarantee apply across Indonesia?',
                    answer: 'Yes, ornamental fish shipments from verified breeders are covered by each store DOA (Dead on Arrival) guarantee when you provide an unedited unboxing video upon delivery.',
                },
            },
            {
                id: 'shipping-packing',
                idCopy: {
                    question: 'Bagaimana standar packing agar ikan tetap aman selama pengiriman?',
                    answer: 'Penangkar menggunakan kantong oksigen ganda bertekanan, air yang sudah dikondisikan, serta boks styrofoam atau insulasi thermal sesuai jarak dan durasi perjalanan.',
                },
                enCopy: {
                    question: 'What packing standards keep fish safe during shipping?',
                    answer: 'Breeders pack fish in double pressurized oxygen bags with conditioned water inside insulated styrofoam or thermal boxes matched to transit distance.',
                },
            },
            {
                id: 'shipping-claim',
                idCopy: {
                    question: 'Bagaimana cara mengajukan klaim jika ikan tiba dalam kondisi bermasalah?',
                    answer: 'Rekam video unboxing sejak segel paket masih utuh hingga kantong ikan terlihat jelas, lalu hubungi toko terkait melalui detail pesanan Anda pada batas waktu klaim yang tertera di kebijakan DOA toko.',
                },
                enCopy: {
                    question: 'How do I submit a claim if a fish arrives unhealthy or DOA?',
                    answer: 'Record a continuous unboxing video starting before opening the seal until the fish bag is clearly visible, then reach out through your order details within the store DOA claim window.',
                },
            },
        ],
    },
    {
        id: 'payments',
        label: { id: 'Pembayaran & Pesanan', en: 'Payments & Orders' },
        items: [
            {
                id: 'payments-methods',
                idCopy: {
                    question: 'Metode pembayaran apa saja yang tersedia saat checkout?',
                    answer: 'Anda dapat membayar melalui payment gateway Midtrans, transfer bank manual, QRIS, maupun COD (bayar di tempat) sesuai metode yang didukung pada halaman Checkout.',
                },
                enCopy: {
                    question: 'Which payment methods are supported at checkout?',
                    answer: 'You can pay via Midtrans payment gateway, manual bank transfer, QRIS, or Cash on Delivery (COD) depending on the options available at checkout.',
                },
            },
            {
                id: 'payments-escrow',
                idCopy: {
                    question: 'Kapan dana pembayaran diteruskan ke toko penangkar?',
                    answer: 'Dana pembayaran ditahan terlebih dahulu oleh sistem dan baru diteruskan setelah pesanan dikonfirmasi diterima dalam kondisi baik atau melewati batas waktu konfirmasi.',
                },
                enCopy: {
                    question: 'When is payment released to the breeder store?',
                    answer: 'Payment is held by the platform first and released only after you confirm the order arrived in good condition or the confirmation window closes.',
                },
            },
            {
                id: 'payments-multi-store',
                idCopy: {
                    question: 'Bagaimana jika saya membeli ikan dari beberapa toko sekaligus?',
                    answer: 'Pesanan otomatis dipisahkan per toko agar biaya ongkir, packing oksigen, nomor resi, dan kebijakan garansi DOA setiap penangkar tercatat rapi di halaman Pesanan.',
                },
                enCopy: {
                    question: 'What happens if I buy fish from multiple stores in one checkout?',
                    answer: 'Orders are automatically split per store so shipping costs, oxygen packing, tracking numbers, and each breeder DOA policy stay clearly tracked on your Orders page.',
                },
            },
        ],
    },
    {
        id: 'sellers',
        label: { id: 'Penjual & Buka Toko', en: 'Sellers & Opening a Store' },
        items: [
            {
                id: 'sellers-register',
                idCopy: {
                    question: 'Apakah penangkar atau toko aquascape bisa berjualan di Dunia Ikan?',
                    answer: 'Bisa. Anda dapat memilih opsi Ingin Berjualan saat mendaftar akun atau mengajukan pembukaan toko melalui menu Buka Toko. Setelah disetujui admin, Anda langsung bisa mengelola katalog stok, harga, dan pesanan.',
                },
                enCopy: {
                    question: 'Can breeders or aquascape shops sell on Dunia Ikan?',
                    answer: 'Yes. Select Sell on Platform during sign-up or apply via the Open Store menu. Once approved by an admin, you can manage fish listings, inventory, pricing, and orders.',
                },
            },
            {
                id: 'sellers-requirements',
                idCopy: {
                    question: 'Informasi apa yang perlu disiapkan saat mendaftarkan toko?',
                    answer: 'Siapkan nama toko atau farm, kota domisili, nomor kontak aktif, rekening pencairan dana, serta kebijakan garansi DOA yang jelas untuk calon pembeli.',
                },
                enCopy: {
                    question: 'What information is required when registering a store?',
                    answer: 'Prepare your store or farm name, city location, active contact number, payout bank details, and a clear DOA live arrival guarantee policy for buyers.',
                },
            },
        ],
    },
    {
        id: 'assistant',
        label: { id: 'Asisten Kiko & Komunitas', en: 'Kiko AI & Community' },
        items: [
            {
                id: 'assistant-kiko',
                idCopy: {
                    question: 'Apa saja yang bisa dibantu oleh asisten Kiko?',
                    answer: 'Kiko membantu konsultasi awal perawatan akuarium, pengecekan kualitas air, gejala awal kesehatan ikan berdasarkan panduan resmi Dunia Ikan, serta rekomendasi produk yang stoknya sedang tersedia.',
                },
                enCopy: {
                    question: 'What can Kiko assistant help me with?',
                    answer: 'Kiko assists with aquarium care tips, water parameter checks, initial fish health guidance based on official Dunia Ikan guides, and in-stock product recommendations.',
                },
            },
            {
                id: 'assistant-disclaimer',
                idCopy: {
                    question: 'Apakah saran kesehatan dari Kiko menggantikan dokter hewan?',
                    answer: 'Tidak. Jawaban Kiko bersifat panduan pertolongan pertama dan evaluasi parameter air. Untuk gejala berat atau ikan yang sangat lemas, tetap konsultasikan ke ahli kesehatan ikan atau dokter hewan akuatik.',
                },
                enCopy: {
                    question: 'Does Kiko health guidance replace an aquatic veterinarian?',
                    answer: 'No. Kiko provides first-aid steps and water quality checks only. For severe symptoms or critically ill fish, consult an aquatic veterinarian or fish health specialist.',
                },
            },
        ],
    },
];

function KikoDuotoneIcon({ name }) {
    if (name === 'water') {
        return (
            <svg viewBox="0 0 256 256" aria-hidden="true" className="h-5 w-5 shrink-0">
                <g fill="currentColor">
                    <path
                        d="M208 144a80 80 0 0 1-160 0c0-72 80-128 80-128s80 56 80 128"
                        opacity="0.22"
                    />
                    <path d="M174 47.75a254.2 254.2 0 0 0-41.45-38.3a8 8 0 0 0-9.18 0A254.2 254.2 0 0 0 82 47.75C54.51 79.32 40 112.6 40 144a88 88 0 0 0 176 0c0-31.4-14.51-64.68-42-96.25M128 216a72.08 72.08 0 0 1-72-72c0-57.23 55.47-105 72-118c16.53 13 72 60.75 72 118a72.08 72.08 0 0 1-72 72m55.89-62.66a57.6 57.6 0 0 1-46.56 46.55a9 9 0 0 1-1.33.11a8 8 0 0 1-1.32-15.89c16.57-2.79 30.63-16.85 33.44-33.45a8 8 0 0 1 15.78 2.68Z" />
                </g>
            </svg>
        );
    }

    if (name === 'fish') {
        return (
            <svg viewBox="0 0 256 256" aria-hidden="true" className="h-5 w-5 shrink-0">
                <g fill="currentColor">
                    <path
                        d="M185.81 167.62c-18 13.9-44.17 23.41-81.68 24.31L80.09 248l-16-56.07L8 175.87l56.07-24c.9-37.49 10.41-63.61 24.31-81.65a44 44 0 0 0 47.82 49.58a44 44 0 0 0 49.61 47.82"
                        opacity="0.22"
                    />
                    <path d="M168 76a12 12 0 1 1-12-12a12 12 0 0 1 12 12m48.72 67.64c-19.37 34.9-55.44 53.76-107.24 56.1l-22 51.41A8 8 0 0 1 80.1 256h-.51a8 8 0 0 1-7.19-5.78l-14.8-51.83l-51.8-14.83a8 8 0 0 1-1-15.05l51.41-22c2.35-51.78 21.21-87.84 56.09-107.22c24.75-13.74 52.74-15.84 71.88-15.18c18.64.64 36 4.27 38.86 6a8 8 0 0 1 2.83 2.83c1.69 2.85 5.33 20.21 6 38.85c.68 19.1-1.41 47.1-15.15 71.85m-55.18 29a52.11 52.11 0 0 1-33.4-44.78a52.09 52.09 0 0 1-44.77-33.39q-10.45 23.79-11.3 57.59a8 8 0 0 1-4.85 7.17l-35.39 15.14l34.45 9.86a8 8 0 0 1 5.49 5.5l9.84 34.44l15.16-35.4a8 8 0 0 1 7.17-4.84q33.77-.81 57.6-11.29m50.88-129.07c-14.15-3-64.1-11-100.3 14.75a81.2 81.2 0 0 0-16 15.07a36 36 0 0 0 39.35 38.44a8 8 0 0 1 8.73 8.73a36 36 0 0 0 38.47 39.34a80.8 80.8 0 0 0 15-16c25.75-36.17 17.75-86.16 14.75-100.33" />
                </g>
            </svg>
        );
    }

    return (
        <svg viewBox="0 0 256 256" aria-hidden="true" className="h-5 w-5 shrink-0">
            <g fill="currentColor">
                <path
                    d="M208 64h-32l-16-24H96L80 64H48a16 16 0 0 0-16 16v112a16 16 0 0 0 16 16h160a16 16 0 0 0 16-16V80a16 16 0 0 0-16-16m-80 104a36 36 0 1 1 36-36a36 36 0 0 1-36 36"
                    opacity="0.22"
                />
                <path d="M208 56h-27.72l-13.63-20.44A8 8 0 0 0 160 32H96a8 8 0 0 0-6.65 3.56L75.71 56H48a24 24 0 0 0-24 24v112a24 24 0 0 0 24 24h160a24 24 0 0 0 24-24V80a24 24 0 0 0-24-24m8 136a8 8 0 0 1-8 8H48a8 8 0 0 1-8-8V80a8 8 0 0 1 8-8h32a8 8 0 0 0 6.66-3.56L100.28 48h55.43l13.63 20.44A8 8 0 0 0 176 72h32a8 8 0 0 1 8 8ZM128 88a44 44 0 1 0 44 44a44.05 44.05 0 0 0-44-44m0 72a28 28 0 1 1 28-28a28 28 0 0 1-28 28" />
            </g>
        </svg>
    );
}

export default function FaqSection() {
    const { pick, isEn } = useLanguage();
    const [activeTopic, setActiveTopic] = useState('all');
    const [searchQuery, setSearchQuery] = useState('');
    const [openId, setOpenId] = useState(FAQ_GROUPS[0].items[0].id);

    const topics = useMemo(
        () => [
            { id: 'all', label: pick('Semua Topik', 'All Topics') },
            ...FAQ_GROUPS.map((group) => ({
                id: group.id,
                label: isEn ? group.label.en : group.label.id,
            })),
        ],
        [isEn, pick],
    );

    const visibleGroups = useMemo(() => {
        const normalizedQuery = searchQuery.trim().toLowerCase();

        return FAQ_GROUPS.filter((group) => activeTopic === 'all' || group.id === activeTopic)
            .map((group) => {
                const groupLabel = isEn ? group.label.en : group.label.id;
                const filteredItems = group.items
                    .map((item) => ({
                        id: item.id,
                        ...(isEn ? item.enCopy : item.idCopy),
                    }))
                    .filter((item) => {
                        if (!normalizedQuery) {
                            return true;
                        }
                        return (
                            item.question.toLowerCase().includes(normalizedQuery) ||
                            item.answer.toLowerCase().includes(normalizedQuery) ||
                            groupLabel.toLowerCase().includes(normalizedQuery)
                        );
                    });

                return {
                    id: group.id,
                    label: groupLabel,
                    items: filteredItems,
                };
            })
            .filter((group) => group.items.length > 0);
    }, [activeTopic, searchQuery, isEn]);

    const handleSelectTopic = (topicId) => {
        setActiveTopic(topicId);
        const firstMatchingGroup = FAQ_GROUPS.find((g) => topicId === 'all' || g.id === topicId);
        if (firstMatchingGroup?.items[0]) {
            setOpenId(firstMatchingGroup.items[0].id);
        }
    };

    const handleOpenChat = () => {
        window.dispatchEvent(new CustomEvent('dunia-ikan:open-chat'));
    };

    return (
        <section
            id="faq"
            aria-labelledby="faq-heading"
            className="rounded-[24px] sm:rounded-[28px] bg-white dark:bg-[#0b1324] border border-[#005A9D]/12 dark:border-[#60C2E6]/15 px-5 sm:px-10 lg:px-14 py-10 sm:py-14 lg:py-16"
        >
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-14 items-start">
                {/* 1. LEFT SIDEBAR (sticky on desktop): Title + Search + Topics + Compact Support CTA */}
                <div className="lg:col-span-4 lg:sticky lg:top-24 space-y-6">
                    <h2
                        id="faq-heading"
                        className="text-3xl sm:text-[34px] lg:text-[36px] font-semibold tracking-[-0.03em] leading-[1.12] text-[#14335D] dark:text-white"
                    >
                        {pick('Pertanyaan yang', 'Frequently Asked')}
                        <br />
                        {pick('Sering Ditanya', 'Questions')}
                    </h2>

                    {/* Search Input */}
                    <div className="relative">
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 dark:text-slate-500"
                        />
                        <input
                            type="search"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            aria-label={pick('Cari pertanyaan FAQ', 'Search FAQ questions')}
                            placeholder={pick('Cari pertanyaan...', 'Search')}
                            className="w-full h-11 rounded-xl bg-white dark:bg-[#0f1a30] border border-slate-200/90 dark:border-slate-700/80 pl-10 pr-9 text-sm text-[#14335D] dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:border-[#005A9D] dark:focus:border-[#60C2E6] focus:ring-2 focus:ring-[#005A9D]/15 dark:focus:ring-[#60C2E6]/20 focus:outline-none transition-colors"
                        />
                        {searchQuery && (
                            <button
                                type="button"
                                onClick={() => setSearchQuery('')}
                                aria-label={pick('Hapus pencarian', 'Clear search')}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-[#14335D] dark:hover:text-white transition-colors"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        )}
                    </div>

                    {/* Topic Tabs: Horizontal scroll pills on mobile */}
                    <div
                        role="tablist"
                        aria-label={pick('Topik FAQ', 'FAQ Topics')}
                        className="flex lg:hidden items-center gap-2 overflow-x-auto pb-1 -mx-1 px-1 [&::-webkit-scrollbar]:hidden [scrollbar-width:none]"
                    >
                        {topics.map((topic) => {
                            const isActive = activeTopic === topic.id;
                            return (
                                <button
                                    key={topic.id}
                                    type="button"
                                    role="tab"
                                    aria-selected={isActive}
                                    onClick={() => handleSelectTopic(topic.id)}
                                    className={`shrink-0 min-h-[40px] rounded-full px-3.5 py-2 text-xs font-medium transition-colors whitespace-nowrap ${
                                        isActive
                                            ? 'bg-[#005A9D] text-white dark:bg-[#60C2E6] dark:text-[#0b1324] font-semibold'
                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200/70 dark:bg-[#111c33] dark:text-slate-300 dark:hover:bg-[#162542]'
                                    }`}
                                >
                                    {topic.label}
                                </button>
                            );
                        })}
                    </div>

                    {/* Topic List: Minimal vertical list with active blue left edge on desktop */}
                    <nav
                        aria-label={pick('Topik FAQ', 'FAQ Topics')}
                        className="hidden lg:block border-t border-slate-100 dark:border-slate-800/80 divide-y divide-slate-100 dark:divide-slate-800/80"
                    >
                        {topics.map((topic) => {
                            const isActive = activeTopic === topic.id;
                            return (
                                <button
                                    key={topic.id}
                                    type="button"
                                    aria-current={isActive ? 'true' : undefined}
                                    onClick={() => handleSelectTopic(topic.id)}
                                    className={`relative w-full text-left py-3 pl-3.5 pr-2 text-[13.5px] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#005A9D] dark:focus-visible:ring-[#60C2E6] rounded-r-lg ${
                                        isActive
                                            ? 'font-semibold text-[#14335D] dark:text-white'
                                            : 'font-medium text-slate-500 hover:text-[#14335D] dark:text-slate-400 dark:hover:text-slate-200'
                                    }`}
                                >
                                    {isActive && (
                                        <span
                                            aria-hidden="true"
                                            className="absolute left-0 top-2 bottom-2 w-[2.5px] rounded-full bg-[#005A9D] dark:bg-[#60C2E6]"
                                        />
                                    )}
                                    {topic.label}
                                </button>
                            );
                        })}
                    </nav>

                    {/* Compact Support CTA Card (desktop sidebar) */}
                    <div className="hidden lg:block rounded-2xl bg-[#f4f9fc] dark:bg-[#111c33] border border-[#005A9D]/10 dark:border-[#60C2E6]/15 p-5">
                        <h3 className="text-[15px] font-semibold text-[#14335D] dark:text-white">
                            {pick('Masih ada pertanyaan?', 'Still have questions?')}
                        </h3>
                        <p className="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                            {pick(
                                'Belum menemukan jawaban yang dicari? Tanyakan langsung ke asisten Kiko.',
                                "Didn't find the answer you need? Feel free to ask Kiko directly.",
                            )}
                        </p>
                        <button
                            type="button"
                            onClick={handleOpenChat}
                            className="mt-4 w-full min-h-[44px] rounded-xl border border-slate-300/90 dark:border-slate-600 bg-white dark:bg-[#14335D]/50 hover:border-[#005A9D] hover:text-[#005A9D] dark:hover:border-[#60C2E6] dark:hover:text-[#A1E1EF] px-4 py-2.5 text-xs sm:text-[13px] font-semibold text-[#14335D] dark:text-white transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#005A9D] dark:focus-visible:ring-[#60C2E6]"
                        >
                            {pick('Tanya Kiko', 'Contact Support')}
                        </button>
                    </div>
                </div>

                {/* 2. RIGHT COLUMN: Grouped Category Pills + Standalone Accordion Cards */}
                <div className="lg:col-span-8">
                    {visibleGroups.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-slate-200 dark:border-slate-700 bg-[#f8fcfe] dark:bg-[#111c33]/60 px-6 py-10 text-center">
                            <p className="text-sm font-semibold text-[#14335D] dark:text-white">
                                {pick(
                                    `Tidak ada pertanyaan yang cocok dengan "${searchQuery.trim()}"`,
                                    `No questions matched "${searchQuery.trim()}"`,
                                )}
                            </p>
                            <p className="mt-1.5 text-xs sm:text-[13px] text-slate-500 dark:text-slate-400">
                                {pick(
                                    'Coba kata kunci lain seperti garansi, packing, pembayaran, atau tanyakan langsung ke Kiko.',
                                    'Try another keyword such as guarantee, packing, payment, or ask Kiko directly.',
                                )}
                            </p>
                            <div className="mt-5 flex flex-wrap items-center justify-center gap-2.5">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSearchQuery('');
                                        setActiveTopic('all');
                                    }}
                                    className="min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-[#0f1a30] px-4 py-2 text-xs font-semibold text-[#14335D] dark:text-white hover:border-[#005A9D] dark:hover:border-[#60C2E6] transition-colors"
                                >
                                    {pick('Reset Pencarian', 'Reset Search')}
                                </button>
                                <button
                                    type="button"
                                    onClick={handleOpenChat}
                                    className="min-h-[40px] rounded-xl bg-[#005A9D] hover:bg-[#00477C] dark:bg-[#60C2E6] dark:hover:bg-[#A1E1EF] px-4 py-2 text-xs font-semibold text-white dark:text-[#0b1324] transition-colors"
                                >
                                    {pick('Tanya Kiko', 'Ask Kiko')}
                                </button>
                            </div>
                        </div>
                    ) : (
                        <div className="divide-y divide-slate-200/80 dark:divide-slate-800">
                            {visibleGroups.map((group) => (
                                <div
                                    key={group.id}
                                    className="py-7 sm:py-8 first:pt-0 last:pb-0"
                                >
                                    <span className="inline-flex items-center rounded-full bg-[#e6f4fa] dark:bg-[#14335D]/80 px-3.5 py-1 text-xs font-medium text-[#005A9D] dark:text-[#A1E1EF]">
                                        {group.label}
                                    </span>

                                    <div className="mt-4 space-y-2.5">
                                        {group.items.map((item) => {
                                            const isExpanded = openId === item.id;
                                            const panelId = `faq-panel-${item.id}`;

                                            return (
                                                <div
                                                    key={item.id}
                                                    className={`rounded-xl border transition-colors ${
                                                        isExpanded
                                                            ? 'bg-white dark:bg-[#111c33] border-[#005A9D]/30 dark:border-[#60C2E6]/35 shadow-[0_2px_12px_rgba(20,51,93,0.05)]'
                                                            : 'bg-white dark:bg-[#111c33]/75 border-slate-200/90 dark:border-slate-700/80 hover:border-[#005A9D]/35 dark:hover:border-[#60C2E6]/35'
                                                    }`}
                                                >
                                                    <button
                                                        type="button"
                                                        onClick={() => setOpenId(isExpanded ? null : item.id)}
                                                        aria-expanded={isExpanded}
                                                        aria-controls={panelId}
                                                        className="w-full min-h-[52px] text-left px-5 sm:px-6 py-4 flex items-center justify-between gap-4 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#005A9D] dark:focus-visible:ring-[#60C2E6]"
                                                    >
                                                        <span className="text-sm sm:text-[15px] font-semibold leading-snug text-[#14335D] dark:text-white">
                                                            {item.question}
                                                        </span>
                                                        <span
                                                            aria-hidden="true"
                                                            className={`shrink-0 inline-flex items-center justify-center transition-colors ${
                                                                isExpanded
                                                                    ? 'text-[#005A9D] dark:text-[#60C2E6]'
                                                                    : 'text-slate-500 dark:text-slate-400'
                                                            }`}
                                                        >
                                                            {isExpanded ? (
                                                                <Minus className="w-4 h-4" strokeWidth={1.8} />
                                                            ) : (
                                                                <Plus className="w-4 h-4" strokeWidth={1.8} />
                                                            )}
                                                        </span>
                                                    </button>

                                                    {isExpanded && (
                                                        <div
                                                            id={panelId}
                                                            className="swap-in px-5 sm:px-6 pb-5 pt-0.5 pr-10 sm:pr-12"
                                                        >
                                                            <p className="text-xs sm:text-[13.5px] leading-relaxed text-slate-600 dark:text-slate-300">
                                                                {item.answer}
                                                            </p>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {/* 3. FULL-WIDTH HORIZONTAL STANDING KIKO AI INTRO BANNER */}
            <div className="group relative mt-10 sm:mt-12 overflow-hidden rounded-[26px] bg-gradient-to-r from-[#CBEBFF] via-[#E6F5FF] to-[#D4EEFF] dark:from-[#0C1D3B] dark:via-[#0E2342] dark:to-[#132E56] border border-[#9FD7F7] dark:border-[#1F4172] px-5 sm:px-8 xl:px-10 py-7 sm:py-8">
                {/* Grounded water splash rising cleanly from the bottom-right edge (no mid-air cutoff) */}
                <img
                    src="/images/kiko/water-wave-accent.webp"
                    alt=""
                    aria-hidden="true"
                    width={640}
                    height={333}
                    loading="lazy"
                    decoding="async"
                    style={{
                        WebkitMaskImage: 'linear-gradient(to left, rgba(0,0,0,0.95) 42%, rgba(0,0,0,0) 100%)',
                        maskImage: 'linear-gradient(to left, rgba(0,0,0,0.95) 42%, rgba(0,0,0,0) 100%)',
                    }}
                    className="pointer-events-none absolute -bottom-1 -right-4 h-40 sm:h-52 md:h-[96%] xl:h-[108%] w-auto max-w-none object-contain object-bottom opacity-35 md:opacity-45 dark:opacity-15 md:dark:opacity-20 select-none"
                />

                {/* Soft translucent bubbles rising behind Kiko from the lower-left edge */}
                <img
                    src="/images/kiko/water-bubbles.webp"
                    alt=""
                    aria-hidden="true"
                    width={320}
                    height={252}
                    loading="lazy"
                    decoding="async"
                    style={{
                        WebkitMaskImage: 'radial-gradient(ellipse at 32% 62%, rgba(0,0,0,0.95) 42%, rgba(0,0,0,0) 86%)',
                        maskImage: 'radial-gradient(ellipse at 32% 62%, rgba(0,0,0,0.95) 42%, rgba(0,0,0,0) 86%)',
                    }}
                    className="pointer-events-none absolute -bottom-2 -left-2 w-40 sm:w-48 xl:w-56 h-auto object-contain opacity-45 dark:opacity-20 select-none"
                />

                <div className="relative z-10 grid grid-cols-1 md:grid-cols-[152px_minmax(0,1fr)] xl:grid-cols-[164px_minmax(0,1fr)_auto] items-center gap-6 md:gap-x-7 md:gap-y-5 xl:gap-x-8">
                    {/* Standing Kiko Mascot */}
                    <div className="relative flex flex-col items-center justify-self-center md:row-span-2 xl:row-span-1">
                        <img
                            src="/images/kiko/standing.webp"
                            alt={pick('Maskot Kiko berdiri menyapa pengguna Dunia Ikan', 'Standing Kiko mascot waving hello')}
                            width={283}
                            height={367}
                            loading="lazy"
                            decoding="async"
                            className="relative z-10 w-28 sm:w-32 md:w-36 xl:w-40 h-auto object-contain select-none motion-safe:transition-transform motion-safe:duration-300 group-hover:-translate-y-1"
                        />
                        <span
                            aria-hidden="true"
                            className="relative z-0 -mt-1.5 block h-3 w-28 rounded-full dark:opacity-90"
                            style={{
                                background:
                                    'radial-gradient(ellipse at center, rgba(20,51,93,0.22) 0%, rgba(20,51,93,0) 72%)',
                            }}
                        />
                    </div>

                    {/* Editorial Copy + 3 Cohesive Phosphor Duotone Capability Cards */}
                    <div className="min-w-0 text-center md:text-left">
                        <h3 className="font-['Montserrat',sans-serif] text-[22px] sm:text-[28px] xl:text-[32px] font-extrabold tracking-[-0.025em] leading-[1.14] text-balance text-[#14335D] dark:text-white">
                            {pick('Kenalan dengan Kiko AI', 'Meet Kiko AI')}
                        </h3>
                        <p className="mt-2 mx-auto md:mx-0 max-w-[56ch] text-[13.5px] sm:text-[15px] leading-relaxed text-[#1E3F66] dark:text-[#D6E6F7]">
                            {pick(
                                'Asisten Dunia Ikan yang siap menemani Anda memilih ikan hias, mengecek parameter air, dan membaca gejala awal kesehatan ikan.',
                                "Dunia Ikan's assistant ready to help you choose ornamental fish, check water parameters, and review early fish health signs.",
                            )}
                        </p>

                        <ul className="mt-5 mx-auto md:mx-0 max-w-sm sm:max-w-none grid grid-cols-1 sm:grid-cols-3 gap-3 text-left">
                            {[
                                {
                                    icon: 'water',
                                    text: pick('Panduan awal perawatan & kualitas air', 'Early care tips & water quality checks'),
                                },
                                {
                                    icon: 'fish',
                                    text: pick('Rekomendasi ikan sesuai stok aktif', 'In-stock ornamental fish suggestions'),
                                },
                                {
                                    icon: 'camera',
                                    text: pick('Bisa kirim foto kondisi ikan langsung', 'Send a fish photo for quick guidance'),
                                },
                            ].map(({ icon, text }) => (
                                <li
                                    key={text}
                                    className="flex items-center gap-3 rounded-2xl bg-white/80 dark:bg-[#0B1A33]/75 backdrop-blur-sm border border-white/95 dark:border-[#60C2E6]/20 px-3.5 py-2.5 shadow-[0_6px_16px_-8px_rgba(20,51,93,0.14)] dark:shadow-none"
                                >
                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#DCF3FF] to-[#BFE6FC] dark:from-[#16335E] dark:to-[#102546] text-[#005A9D] dark:text-[#60C2E6] ring-1 ring-inset ring-[#005A9D]/12 dark:ring-[#60C2E6]/25">
                                        <KikoDuotoneIcon name={icon} />
                                    </span>
                                    <span className="text-[12.5px] sm:text-[13px] font-semibold leading-snug text-[#14335D] dark:text-[#E6F2FF]">
                                        {text}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>

                    {/* Primary Chat CTA Pill */}
                    <div className="w-full md:w-auto md:col-start-2 md:justify-self-start xl:col-start-3 xl:justify-self-end">
                        <button
                            type="button"
                            onClick={handleOpenChat}
                            className="inline-flex w-full md:w-auto min-h-[48px] items-center justify-center gap-2.5 whitespace-nowrap rounded-full bg-[#14335D] hover:bg-[#0D2444] dark:bg-[#60C2E6] dark:hover:bg-[#8AD6F0] px-7 py-3 text-[13.5px] sm:text-sm font-bold text-white dark:text-[#081529] shadow-[0_10px_24px_-8px_rgba(20,51,93,0.45)] dark:shadow-[0_10px_24px_-8px_rgba(0,0,0,0.45)] transition-[background-color,transform] duration-200 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#14335D] focus-visible:ring-offset-2 focus-visible:ring-offset-[#E6F5FF] dark:focus-visible:ring-[#60C2E6] dark:focus-visible:ring-offset-[#0E2342]"
                        >
                            <span>{pick('Coba Chat dengan Kiko', 'Chat with Kiko')}</span>
                            <MessageSquare className="h-[18px] w-[18px] shrink-0" strokeWidth={2} />
                        </button>
                    </div>
                </div>
            </div>
        </section>
    );
}
