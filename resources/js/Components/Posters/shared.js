import { useEffect, useState } from 'react';

// Tinted stand-in for slides without a photo — keeps the layout intact and
// follows the store's theme_color (exposed to the renderers as --store).
const ANGLES = [135, 45, -45, 135, -45, 45];
const MIX = [45, 55, 35, 40, 50, 30];

export const placeholderBackground = (index = 0) =>
    `repeating-linear-gradient(${ANGLES[index % ANGLES.length]}deg, color-mix(in srgb, var(--store) ${MIX[index % MIX.length]}%, transparent) 0 10px, transparent 10px 20px), linear-gradient(160deg,#1c1c1c,#000)`;

export const imageUrl = (slide) => (slide?.image_path ? `/storage/${slide.image_path}` : null);

export const usePrefersReducedMotion = () => {
    const [reduced, setReduced] = useState(
        () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    );

    useEffect(() => {
        const query = window.matchMedia?.('(prefers-reduced-motion: reduce)');
        if (!query) return;
        const onChange = () => setReduced(query.matches);
        query.addEventListener('change', onChange);
        return () => query.removeEventListener('change', onChange);
    }, []);

    return reduced;
};

export const isInertLink = (url) => !url || url === '#';
