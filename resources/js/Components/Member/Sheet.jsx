import React from 'react';
import { motion } from 'framer-motion';
import { X } from 'lucide-react';

// Alt kenardan açılan sert köşeli kart; çekmecenin (z 150) ve popup'ların üstünde durur.
export default function Sheet({ title, onClose, children }) {
    return (
        <div className="fixed inset-0 flex items-end justify-center" style={{ zIndex: 300 }} role="dialog" aria-modal="true" aria-label={title}>
            <motion.div
                initial={{ opacity: 0 }}
                animate={{ opacity: 1 }}
                className="absolute inset-0 bg-pitch-black/70"
                onClick={onClose}
            />
            <motion.div
                initial={{ y: '100%' }}
                animate={{ y: 0 }}
                transition={{ type: 'spring', damping: 26, stiffness: 260 }}
                className="relative w-full max-w-md max-h-[88vh] overflow-y-auto bg-off-white text-pitch-black border-t-4 border-x-4 border-pitch-black p-5 pb-8 shadow-[0_-8px_0_0_#ffb000]"
                style={{ paddingBottom: 'calc(2rem + env(safe-area-inset-bottom, 0px))' }}
            >
                <button
                    type="button"
                    onClick={onClose}
                    aria-label="Kapat"
                    className="absolute top-3 right-3 bg-white border-2 border-pitch-black p-1 shadow-[3px_3px_0_0_#000] active:translate-x-0.5 active:translate-y-0.5 active:shadow-none"
                >
                    <X size={18} />
                </button>
                <h3 className="font-heading text-2xl uppercase leading-none mb-3 pr-10">{title}</h3>
                {children}
            </motion.div>
        </div>
    );
}
