import React, { useState, useEffect } from 'react';
import { motion } from 'framer-motion';
import { X, ArrowRight } from 'lucide-react';
import { placeholderBackground, imageUrl, usePrefersReducedMotion, isInertLink } from './shared';

const SLIDE_MS = 3400;

export default function StoryPoster({ poster, accent, onSlide, onClose }) {
    const slides = poster.slides;
    const [index, setIndex] = useState(0);
    const reduced = usePrefersReducedMotion();
    const slide = slides[index];
    const isLast = index === slides.length - 1;

    const next = () => (isLast ? onClose('end') : setIndex((i) => i + 1));
    const prev = () => setIndex((i) => Math.max(0, i - 1));

    useEffect(() => {
        onSlide?.(index);
    }, [index]);

    useEffect(() => {
        if (reduced) return;
        const timer = setTimeout(next, SLIDE_MS);
        return () => clearTimeout(timer);
    }, [index, reduced]);

    const photo = imageUrl(slide);

    return (
        <motion.div
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={{ duration: 0.2 }}
            className="fixed inset-y-0 frame-x z-[201] bg-pitch-black text-white overflow-hidden"
            style={{ '--store': accent }}
            role="dialog"
            aria-label={slide.title}
        >
            <div
                key={index}
                className="absolute inset-0"
                style={photo ? undefined : { background: placeholderBackground(index) }}
            >
                {photo && <img src={photo} alt="" className="absolute inset-0 w-full h-full object-cover" />}
                <div className={`absolute inset-0 bg-gradient-to-t from-black ${photo ? 'via-black/60 to-black/10' : 'via-black/30 to-transparent'}`} />
            </div>

            <div className="absolute top-0 inset-x-0 z-20 flex gap-1 px-3 pt-[max(0.75rem,env(safe-area-inset-top))]" aria-hidden="true">
                {slides.map((_, i) => (
                    <div key={i} className="flex-1 h-1 bg-white/25 relative overflow-hidden">
                        {i < index && <div className="absolute inset-0 bg-pub-gold" />}
                        {i === index && (
                            <motion.div
                                key={`fill-${index}`}
                                className="absolute inset-y-0 left-0 bg-pub-gold"
                                initial={{ width: reduced ? '100%' : '0%' }}
                                animate={{ width: '100%' }}
                                transition={{ duration: reduced ? 0 : SLIDE_MS / 1000, ease: 'linear' }}
                            />
                        )}
                    </div>
                ))}
            </div>

            <div className="absolute inset-0 z-10 flex" aria-hidden="true">
                <div className="flex-1" onClick={prev} />
                <div className="flex-1" onClick={next} />
            </div>

            <button
                onClick={() => onClose('x')}
                aria-label="Kapat"
                className="absolute top-[max(1.75rem,calc(env(safe-area-inset-top)+1rem))] right-3 z-30 w-9 h-9 flex items-center justify-center bg-white text-pitch-black border-2 border-pitch-black shadow-[3px_3px_0_0_#000] active:translate-x-[3px] active:translate-y-[3px] active:shadow-none transition-all"
            >
                <X size={18} strokeWidth={3} />
            </button>

            <div className="absolute inset-x-0 bottom-0 z-20 p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pointer-events-none">
                {slide.badge_text && (
                    <span className="inline-block mb-3 font-mono text-[10px] font-bold uppercase tracking-[0.2em] px-2 py-1 text-white" style={{ background: 'var(--store)' }}>
                        {slide.badge_text}
                    </span>
                )}
                <h2 className="font-heading text-5xl sm:text-6xl uppercase leading-[0.88] tracking-tighter mb-3 [text-shadow:3px_3px_0_rgba(0,0,0,0.6)]">
                    {slide.title}
                </h2>
                {slide.body && <p className="text-sm leading-relaxed text-white/75 max-w-[30ch] mb-5">{slide.body}</p>}
                {slide.cta_text && (
                    <a
                        href={slide.cta_url || '#'}
                        onClick={(e) => {
                            if (isInertLink(slide.cta_url)) e.preventDefault();
                            onClose('cta');
                        }}
                        className="pointer-events-auto relative z-30 inline-flex items-center gap-3 p-4 bg-pub-gold text-pitch-black border-2 border-pitch-black font-bold uppercase tracking-tight shadow-[4px_4px_0_0_#000] hover:shadow-none hover:translate-x-1 hover:translate-y-1 transition-all"
                    >
                        {slide.cta_text}
                        <ArrowRight size={20} />
                    </a>
                )}
            </div>
        </motion.div>
    );
}
