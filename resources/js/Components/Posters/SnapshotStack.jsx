import React, { useState, useEffect } from 'react';
import { motion } from 'framer-motion';
import { X, ArrowRight } from 'lucide-react';
import { placeholderBackground, imageUrl, usePrefersReducedMotion, isInertLink } from './shared';

const FLING_MS = 380;

export default function SnapshotStack({ poster, accent, onSlide, onClose }) {
    const slides = poster.slides;
    const [current, setCurrent] = useState(0);
    const reduced = usePrefersReducedMotion();

    const advance = () => setCurrent((c) => Math.min(c + 1, slides.length));

    useEffect(() => {
        if (current < slides.length) onSlide?.(current);
    }, [current]);

    useEffect(() => {
        if (current < slides.length) return;
        const timer = setTimeout(() => onClose('end'), reduced ? 0 : FLING_MS);
        return () => clearTimeout(timer);
    }, [current]);

    return (
        <motion.div
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={{ duration: 0.2 }}
            className="fixed inset-y-0 frame-x z-[201] bg-black/60 backdrop-blur-sm overflow-hidden"
            style={{ '--store': accent }}
            role="dialog"
            aria-label={poster.title}
        >
            <div
                className="absolute top-0 inset-x-0 z-50 flex justify-center gap-2 pt-[max(1rem,env(safe-area-inset-top))]"
                aria-hidden="true"
            >
                {slides.map((_, i) => (
                    <span
                        key={i}
                        className={`w-2.5 h-2.5 rounded-full border border-black/30 ${i < current ? 'bg-pub-gold' : 'bg-white/70'}`}
                    />
                ))}
            </div>

            <div
                className="absolute inset-0 pt-12 pb-6 px-5 cursor-pointer"
                onClick={advance}
            >
                <div className="relative w-full h-full">
                    {slides.map((slide, i) => {
                        const d = i - current;
                        const gone = d < 0;
                        const rot = d === 0 ? -2 : i % 2 === 0 ? 2 : -1.5;
                        const photo = imageUrl(slide);

                        return (
                            <motion.article
                                key={slide.id ?? i}
                                aria-hidden={d !== 0}
                                initial={false}
                                animate={
                                    gone
                                        ? { x: '160%', rotate: 22, opacity: 0 }
                                        : { x: 0, y: d * 9, scale: 1 - d * 0.045, rotate: rot, opacity: 1 }
                                }
                                transition={reduced ? { duration: 0 } : { duration: FLING_MS / 1000, ease: [0.32, 0.72, 0.35, 1] }}
                                style={{ zIndex: gone ? 0 : slides.length - d }}
                                className="absolute inset-0 flex flex-col bg-off-white text-pitch-black border border-black/10 shadow-[6px_6px_0_0_rgba(0,0,0,0.9)] p-2.5 pb-0"
                            >
                                <span className="absolute -top-2 left-4 z-30 w-9 h-3.5 bg-white/50 border border-black/15 -rotate-12" aria-hidden="true" />
                                <span className="absolute -top-2 right-5 z-30 w-9 h-3.5 bg-white/50 border border-black/15 rotate-[10deg]" aria-hidden="true" />

                                <div
                                    className="relative flex-1 min-h-0 overflow-hidden"
                                    style={photo ? undefined : { background: placeholderBackground(i) }}
                                >
                                    {photo && <img src={photo} alt="" className="absolute inset-0 w-full h-full object-cover" />}
                                    <span className="absolute top-2 left-2.5 z-10 font-mono text-[8px] tracking-widest text-white/60 uppercase">
                                        {String(i + 1).padStart(2, '0')}/{String(slides.length).padStart(2, '0')}
                                    </span>
                                    {d === 0 && (
                                        <button
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                onClose('x');
                                            }}
                                            aria-label="Kapat"
                                            className="absolute top-1.5 right-1.5 z-20 w-7 h-7 flex items-center justify-center bg-off-white text-pitch-black border-2 border-pitch-black shadow-[2px_2px_0_0_#000] active:translate-x-0.5 active:translate-y-0.5 active:shadow-none transition-all"
                                        >
                                            <X size={14} strokeWidth={3} />
                                        </button>
                                    )}
                                </div>

                                <div className="px-1.5 pt-3 pb-4 flex flex-col">
                                    {slide.caption && (
                                        <span className="font-script text-base -rotate-1 mb-1.5" style={{ color: 'var(--store)' }}>
                                            {slide.caption}
                                        </span>
                                    )}
                                    {slide.badge_text && (
                                        <span className="self-start mb-2 font-mono text-[9px] font-bold uppercase tracking-[0.12em] px-2 py-1 text-white" style={{ background: 'var(--store)' }}>
                                            {slide.badge_text}
                                        </span>
                                    )}
                                    {slide.title && (
                                        <h2 className="font-heading text-2xl sm:text-3xl uppercase leading-[0.92] mb-1.5">{slide.title}</h2>
                                    )}
                                    {slide.body && <p className="text-xs leading-snug text-black/70 max-w-[32ch]">{slide.body}</p>}
                                    {slide.cta_text && d === 0 && (
                                        <a
                                            href={slide.cta_url || '#'}
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                if (isInertLink(slide.cta_url)) e.preventDefault();
                                                onClose('cta');
                                            }}
                                            className="self-start mt-3 inline-flex items-center gap-2 font-mono text-[11px] uppercase tracking-wider border-b-2 border-pub-gold pb-0.5"
                                        >
                                            {slide.cta_text}
                                            <ArrowRight size={14} />
                                        </a>
                                    )}
                                </div>
                            </motion.article>
                        );
                    })}
                </div>
            </div>
        </motion.div>
    );
}
