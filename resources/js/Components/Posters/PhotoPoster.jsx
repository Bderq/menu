import React, { useState, useEffect } from 'react';
import { motion } from 'framer-motion';
import { X } from 'lucide-react';
import { placeholderBackground, imageUrl } from './shared';

export default function PhotoPoster({ poster, accent, onSlide, onClose }) {
    const slides = poster.slides;
    const [index, setIndex] = useState(0);
    const slide = slides[index];
    const photo = imageUrl(slide);
    const isLast = index === slides.length - 1;

    useEffect(() => {
        onSlide?.(index);
    }, [index]);

    const next = () => (isLast ? onClose('end') : setIndex((i) => i + 1));

    return (
        <motion.div
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={{ duration: 0.2 }}
            className="fixed inset-y-0 frame-x z-[201] bg-black/60 backdrop-blur-sm flex items-center justify-center p-5"
            style={{ '--store': accent }}
            role="dialog"
            aria-label={slide.title}
            onClick={() => onClose('x')}
        >
            {slides.length > 1 && (
                <div className="absolute top-0 inset-x-0 flex justify-center gap-2 pt-[max(1rem,env(safe-area-inset-top))]" aria-hidden="true">
                    {slides.map((_, i) => (
                        <span
                            key={i}
                            className={`w-2.5 h-2.5 rounded-full border border-black/30 ${i < index ? 'bg-pub-gold' : 'bg-white/70'}`}
                        />
                    ))}
                </div>
            )}

            <div
                className="relative border-4 border-pitch-black bg-pitch-black shadow-[10px_10px_0_0_#000] cursor-pointer"
                onClick={(e) => {
                    e.stopPropagation();
                    next();
                }}
            >
                {photo ? (
                    <img
                        key={index}
                        src={photo}
                        alt={slide.title}
                        className="block max-w-[calc(min(100vw,var(--frame-w))-2.5rem)] max-h-[80dvh] object-contain"
                    />
                ) : (
                    <div className="w-[calc(min(100vw,var(--frame-w))-2.5rem)] max-w-sm aspect-[4/5]" style={{ background: placeholderBackground(index) }} />
                )}

                <button
                    onClick={(e) => {
                        e.stopPropagation();
                        onClose('x');
                    }}
                    aria-label="Kapat"
                    className="absolute top-2 right-2 w-8 h-8 flex items-center justify-center bg-off-white text-pitch-black border-2 border-pitch-black shadow-[2px_2px_0_0_#000] active:translate-x-0.5 active:translate-y-0.5 active:shadow-none transition-all"
                >
                    <X size={16} strokeWidth={3} />
                </button>
            </div>
        </motion.div>
    );
}
