import { useEffect, useState } from 'react';

const CURATED_STORE_LOGOS = [
    '/images/stores/aquatic-heritage-farm.webp',
    '/images/stores/nusantara-aquascape.webp',
    '/images/stores/coral-reef-nusantara.webp',
    '/images/stores/paramastri.webp',
];

function resolveFallbackStoreLogo(store) {
    const key = `${store?.slug || ''} ${store?.name || ''}`.toLowerCase();

    if (key.includes('aquatic-heritage') || key.includes('aquatic heritage')) {
        return '/images/stores/aquatic-heritage-farm.webp';
    }
    if (key.includes('nusantara-aquascape') || key.includes('aquascape')) {
        return '/images/stores/nusantara-aquascape.webp';
    }
    if (key.includes('coral-reef') || key.includes('coral reef')) {
        return '/images/stores/coral-reef-nusantara.webp';
    }
    if (key.includes('paramastri')) {
        return '/images/stores/paramastri.webp';
    }

    const seed = Number(store?.id) || key.length;
    return CURATED_STORE_LOGOS[Math.abs(seed) % CURATED_STORE_LOGOS.length];
}

/**
 * Renders a store logo image with graceful fallback to a curated aquatic store emblem,
 * and finally a typographic initial badge if all images are unavailable.
 */
export default function StoreLogo({
    store,
    className = 'w-full h-full object-cover',
    fallbackClassName = 'w-full h-full bg-slate-50 dark:bg-[#162240] flex items-center justify-center font-extrabold text-3xl text-[#14335D] dark:text-white',
    loading = 'lazy',
}) {
    const primarySrc = store?.logo_url || null;
    const curatedSrc = resolveFallbackStoreLogo(store);
    const initial = store?.name?.charAt(0)?.toUpperCase() || 'T';
    const [stage, setStage] = useState(primarySrc ? 'primary' : 'curated');

    useEffect(() => {
        setStage(primarySrc ? 'primary' : 'curated');
    }, [primarySrc, curatedSrc]);

    const src = stage === 'primary' ? primarySrc : stage === 'curated' ? curatedSrc : null;

    if (src) {
        return (
            <img
                src={src}
                alt={store?.name || 'Toko'}
                width={96}
                height={96}
                loading={loading}
                decoding="async"
                onError={() => setStage((prev) => (prev === 'primary' ? 'curated' : 'initial'))}
                className={className}
            />
        );
    }

    return <div className={fallbackClassName}>{initial}</div>;
}
