import InputError from '@/Components/InputError';
import { useLanguage } from '@/lib/i18n';
import { getEmailValidationError, getPhoneValidationError } from '@/lib/validation';
import { Transition } from '@headlessui/react';
import { Link, useForm, usePage } from '@inertiajs/react';

export default function UpdateProfileInformation({
    mustVerifyEmail,
    status,
    roleLabel,
    joinedAt,
}) {
    const { pick } = useLanguage();
    const user = usePage().props.auth.user;

    const { data, setData, setDefaults, patch, errors, processing, recentlySuccessful, isDirty } =
        useForm({
            name: user.name,
            email: user.email,
            phone: user.phone || '',
        });

    const emailError = getEmailValidationError(data.email, errors.email, pick);
    const phoneError = getPhoneValidationError(data.phone, errors.phone, pick);
    const hasClientError =
        Boolean(getEmailValidationError(data.email, '', pick)) ||
        Boolean(getPhoneValidationError(data.phone, '', pick));

    const submit = (e) => {
        e.preventDefault();
        if (hasClientError) {
            return;
        }
        patch(route('profile.update'), {
            preserveScroll: true,
            onSuccess: () => setDefaults(),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="rounded-2xl bg-white dark:bg-[#0e1424] border border-slate-200/80 dark:border-neutral-800 overflow-hidden"
        >
            <div className="px-6 py-4 border-b border-slate-100 dark:border-neutral-800 flex items-center justify-between gap-4">
                <div>
                    <h2 className="text-sm font-semibold text-slate-900 dark:text-white">
                        {pick('Detail Pribadi', 'Personal Details')}
                    </h2>
                    <p className="text-[11px] text-slate-500 dark:text-neutral-400 mt-0.5">
                        {pick(
                            'Ubah nama lengkap, email, atau nomor HP lalu klik Simpan.',
                            'Edit your full name, email, or phone number, then click Save.',
                        )}
                    </p>
                </div>

                <div className="flex items-center gap-3">
                    <Transition
                        show={recentlySuccessful}
                        enter="transition ease-in-out"
                        enterFrom="opacity-0"
                        leave="transition ease-in-out"
                        leaveTo="opacity-0"
                    >
                        <span className="text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                            {pick('Tersimpan', 'Saved')}
                        </span>
                    </Transition>

                    <button
                        type="submit"
                        disabled={processing || !isDirty || hasClientError}
                        className="px-4 py-2 rounded-xl bg-[#14335D] hover:bg-[#005A9D] dark:bg-[#60C2E6] dark:text-[#0b1324] dark:hover:bg-[#82D2EE] text-white text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed transition"
                    >
                        {processing ? pick('Menyimpan...', 'Saving...') : pick('Simpan', 'Save')}
                    </button>
                </div>
            </div>

            <div className="divide-y divide-dashed divide-slate-200/80 dark:divide-neutral-800">
                <div className="px-6 py-3.5 flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-6">
                    <label
                        htmlFor="name"
                        className="sm:w-44 shrink-0 text-xs sm:text-[13px] font-medium text-slate-500 dark:text-neutral-400"
                    >
                        {pick('Nama lengkap:', 'Full name:')}
                    </label>
                    <div className="flex-1 min-w-0">
                        <input
                            id="name"
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            required
                            autoComplete="name"
                            placeholder={pick('Masukkan nama lengkap', 'Enter full name')}
                            className="w-full rounded-xl border border-slate-200/90 dark:border-neutral-700 bg-slate-50/70 dark:bg-slate-900/60 px-3.5 py-2 text-xs sm:text-[13px] font-medium text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-neutral-500 hover:border-slate-300 dark:hover:border-neutral-600 focus:bg-white dark:focus:bg-[#0e1424] focus:border-[#005A9D] dark:focus:border-[#60C2E6] focus:ring-2 focus:ring-[#005A9D]/15 dark:focus:ring-[#60C2E6]/20 transition"
                        />
                        <InputError className="mt-1" message={errors.name} />
                    </div>
                </div>

                <div className="px-6 py-3.5 flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-6">
                    <label
                        htmlFor="email"
                        className="sm:w-44 shrink-0 text-xs sm:text-[13px] font-medium text-slate-500 dark:text-neutral-400"
                    >
                        Email:
                    </label>
                    <div className="flex-1 min-w-0">
                        <input
                            id="email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            required
                            autoComplete="username"
                            autoCapitalize="none"
                            autoCorrect="off"
                            spellCheck={false}
                            placeholder="nama@email.com"
                            className="w-full rounded-xl border border-slate-200/90 dark:border-neutral-700 bg-slate-50/70 dark:bg-slate-900/60 px-3.5 py-2 text-xs sm:text-[13px] font-medium text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-neutral-500 hover:border-slate-300 dark:hover:border-neutral-600 focus:bg-white dark:focus:bg-[#0e1424] focus:border-[#005A9D] dark:focus:border-[#60C2E6] focus:ring-2 focus:ring-[#005A9D]/15 dark:focus:ring-[#60C2E6]/20 transition"
                        />
                        <InputError className="mt-1" message={emailError} />
                    </div>
                </div>

                <div className="px-6 py-3.5 flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-6">
                    <label
                        htmlFor="phone"
                        className="sm:w-44 shrink-0 text-xs sm:text-[13px] font-medium text-slate-500 dark:text-neutral-400"
                    >
                        {pick('Nomor HP / WhatsApp:', 'Phone / WhatsApp:')}
                    </label>
                    <div className="flex-1 min-w-0">
                        <input
                            id="phone"
                            type="tel"
                            inputMode="tel"
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                            placeholder={pick('081234567890 (opsional)', '081234567890 (optional)')}
                            autoComplete="tel"
                            className="w-full rounded-xl border border-slate-200/90 dark:border-neutral-700 bg-slate-50/70 dark:bg-slate-900/60 px-3.5 py-2 text-xs sm:text-[13px] font-medium text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-neutral-500 hover:border-slate-300 dark:hover:border-neutral-600 focus:bg-white dark:focus:bg-[#0e1424] focus:border-[#005A9D] dark:focus:border-[#60C2E6] focus:ring-2 focus:ring-[#005A9D]/15 dark:focus:ring-[#60C2E6]/20 transition"
                        />
                        <InputError className="mt-1" message={phoneError} />
                    </div>
                </div>

                <div className="px-6 py-3.5 flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-6">
                    <span className="sm:w-44 shrink-0 text-xs sm:text-[13px] text-slate-400 dark:text-neutral-500">
                        {pick('Peran akun:', 'Account role:')}
                    </span>
                    <span className="flex-1 text-xs sm:text-[13px] font-medium text-slate-900 dark:text-white">
                        {roleLabel}
                    </span>
                </div>

                <div className="px-6 py-3.5 flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-6">
                    <span className="sm:w-44 shrink-0 text-xs sm:text-[13px] text-slate-400 dark:text-neutral-500">
                        {pick('Bergabung sejak:', 'Member since:')}
                    </span>
                    <span className="flex-1 text-xs sm:text-[13px] font-medium text-slate-900 dark:text-white">
                        {joinedAt || '-'}
                    </span>
                </div>

                <div className="px-6 py-3.5 flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-6">
                    <span className="sm:w-44 shrink-0 text-xs sm:text-[13px] text-slate-400 dark:text-neutral-500">
                        {pick('Alamat pengiriman:', 'Shipping address:')}
                    </span>
                    <div className="flex-1">
                        <Link
                            href="/addresses"
                            className="text-xs sm:text-[13px] font-medium text-slate-900 dark:text-white underline underline-offset-4 decoration-slate-300 dark:decoration-neutral-700 hover:decoration-slate-900 dark:hover:decoration-white transition"
                        >
                            {pick('Kelola buku alamat', 'Manage address book')}
                        </Link>
                    </div>
                </div>

                {mustVerifyEmail && user.email_verified_at === null && (
                    <div className="px-6 py-3.5 bg-slate-50/70 dark:bg-slate-900/40 text-xs text-slate-600 dark:text-neutral-400">
                        {pick('Email belum terverifikasi.', 'Email not verified yet.')}{' '}
                        <Link
                            href={route('verification.send')}
                            method="post"
                            as="button"
                            className="font-semibold text-slate-900 dark:text-white underline underline-offset-2"
                        >
                            {pick('Kirim ulang tautan verifikasi', 'Resend verification link')}
                        </Link>
                        {status === 'verification-link-sent' && (
                            <span className="ml-2 text-slate-700 dark:text-neutral-300 font-medium">
                                {pick('(Tautan baru telah dikirim)', '(New link sent)')}
                            </span>
                        )}
                    </div>
                )}
            </div>
        </form>
    );
}
