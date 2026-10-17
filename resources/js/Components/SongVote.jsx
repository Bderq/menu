import React, { useSyncExternalStore } from 'react';
import axios from 'axios';
import { motion, AnimatePresence } from 'framer-motion';
import { ThumbsUp, ThumbsDown } from 'lucide-react';

// Sayaçlar herkese görünsün mü? false: müşteri yalnızca kendi oyunu görür.
const SHOW_COUNTS = true;

// ---------------------------------------------------------------------------
// Tek paylaşılan durum. Peek kartı ve çekmece aynı şarkıyı ayrı ayrı poll'luyor;
// oy ikisinde de aynı görünsün diye durum modül seviyesinde tutuluyor.
// ---------------------------------------------------------------------------
let state = { trackKey: null, likes: 0, dislikes: 0, myVote: 0, flash: null };
let lastCastAt = 0;
let flashTimer = null;
const listeners = new Set();

const emit = (patch) => {
    state = { ...state, ...patch };
    listeners.forEach((l) => l());
};
const subscribe = (l) => {
    listeners.add(l);
    return () => listeners.delete(l);
};
const getState = () => state;

const flash = (text) => {
    clearTimeout(flashTimer);
    emit({ flash: text });
    flashTimer = setTimeout(() => emit({ flash: null }), 1400);
};

// Sunucudaki now-playing yanıtını duruma işler. Kullanıcı az önce oy verdiyse,
// yolda olan eski bir poll iyimser güncellemeyi ezmesin diye kısa süre yok sayılır.
export const syncSongVotes = (data) => {
    if (!data?.track_key) {
        if (state.trackKey) emit({ trackKey: null, likes: 0, dislikes: 0, myVote: 0 });
        return;
    }
    if (data.track_key === state.trackKey && Date.now() - lastCastAt < 3000) return;
    emit({
        trackKey: data.track_key,
        likes: data.likes ?? 0,
        dislikes: data.dislikes ?? 0,
        myVote: data.my_vote ?? 0,
    });
};

const castVote = async (storeSlug, kind, onCast) => {
    const { trackKey, myVote, likes, dislikes } = state;
    if (!storeSlug || !trackKey) return;

    // Aynı butona tekrar basmak oyu geri alır.
    const next = myVote === kind ? 0 : kind;
    const before = { likes, dislikes, myVote };

    lastCastAt = Date.now();
    emit({
        myVote: next,
        likes: likes - (myVote === 1 ? 1 : 0) + (next === 1 ? 1 : 0),
        dislikes: dislikes - (myVote === -1 ? 1 : 0) + (next === -1 ? 1 : 0),
    });
    flash(next === 0 ? 'Geri alındı' : 'Oy alındı!');
    onCast?.(next);

    try {
        const { data } = await axios.post(`/api/${storeSlug}/song-vote`, { track_key: trackKey, vote: next });
        if (data.track_key === state.trackKey) {
            emit({ likes: data.likes, dislikes: data.dislikes, myVote: data.my_vote });
        }
    } catch (error) {
        if (error.response?.status === 409) {
            // Tam o an şarkı değişti: yeni şarkının durumunu göster, oyu sayma.
            lastCastAt = 0;
            const d = error.response.data;
            emit({ trackKey: d.track_key, likes: d.likes ?? 0, dislikes: d.dislikes ?? 0, myVote: d.my_vote ?? 0 });
            flash('Şarkı değişti');
        } else {
            lastCastAt = 0;
            emit(before);
            clearTimeout(flashTimer);
            emit({ flash: null });
        }
    }
};

export function useSongVote(storeSlug, onCast) {
    const s = useSyncExternalStore(subscribe, getState, getState);
    return {
        ...s,
        cast: (kind) => castVote(storeSlug, kind, onCast),
    };
}

// ---------------------------------------------------------------------------
// UI
// ---------------------------------------------------------------------------
const btnBase = 'flex items-center justify-center border-2 border-pitch-black bg-white transition-all active:shadow-none active:translate-x-0.5 active:translate-y-0.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-acid-blue';

const upClass = (on) => (on ? 'bg-pub-gold text-pitch-black' : 'text-pitch-black/60');
const downClass = (on) => (on ? 'bg-red-600 text-white' : 'text-pitch-black/60');

// Peek kartı: sağ kenarda üst üste iki kare buton.
export function SongVoteStack({ vote }) {
    const { myVote, likes, dislikes, cast } = vote;

    return (
        <div className="flex flex-col gap-1 pr-2.5 z-10 shrink-0">
            <button
                type="button"
                aria-label="Beğendim"
                aria-pressed={myVote === 1}
                onClick={(e) => { e.stopPropagation(); cast(1); }}
                className={`${btnBase} ${upClass(myVote === 1)} w-10 h-8 flex-col gap-px shadow-[2px_2px_0_0_rgba(255,255,255,0.3)]`}
            >
                <ThumbsUp size={13} strokeWidth={2.5} className={myVote === 1 ? 'fill-current' : ''} />
                {SHOW_COUNTS && <span className="font-mono text-[8px] font-bold leading-none tabular-nums">{likes}</span>}
            </button>
            <button
                type="button"
                aria-label="Beğenmedim"
                aria-pressed={myVote === -1}
                onClick={(e) => { e.stopPropagation(); cast(-1); }}
                className={`${btnBase} ${downClass(myVote === -1)} w-10 h-8 flex-col gap-px shadow-[2px_2px_0_0_rgba(255,255,255,0.3)]`}
            >
                <ThumbsDown size={13} strokeWidth={2.5} className={myVote === -1 ? 'fill-current' : ''} />
                {SHOW_COUNTS && <span className="font-mono text-[8px] font-bold leading-none tabular-nums">{dislikes}</span>}
            </button>
        </div>
    );
}

// Çekmece başlığı: tam genişlikte iki buton, yalnızca ikon.
export function SongVoteRow({ vote }) {
    const { myVote, likes, dislikes, cast, flash: message } = vote;

    return (
        // Başlığa dokunmak çekmeceyi kapatır; oy butonları bu tıklamayı yutmalı.
        <div
            onClick={(e) => e.stopPropagation()}
            className="relative w-full mt-3 pt-3 border-t border-dashed border-white/25 flex gap-2"
        >
            <SongVoteFlash message={message} className="-top-3 right-1" />
            <button
                type="button"
                aria-label="Beğendim"
                aria-pressed={myVote === 1}
                onClick={() => cast(1)}
                className={`${btnBase} ${upClass(myVote === 1)} flex-1 h-[34px] gap-1.5 shadow-[2px_2px_0_0_rgba(255,255,255,0.3)]`}
            >
                <ThumbsUp size={16} strokeWidth={2.5} className={myVote === 1 ? 'fill-current' : ''} />
                {SHOW_COUNTS && <span className="font-mono text-[11px] font-bold tabular-nums">{likes}</span>}
            </button>
            <button
                type="button"
                aria-label="Beğenmedim"
                aria-pressed={myVote === -1}
                onClick={() => cast(-1)}
                className={`${btnBase} ${downClass(myVote === -1)} flex-1 h-[34px] gap-1.5 shadow-[2px_2px_0_0_rgba(255,255,255,0.3)]`}
            >
                <ThumbsDown size={16} strokeWidth={2.5} className={myVote === -1 ? 'fill-current' : ''} />
                {SHOW_COUNTS && <span className="font-mono text-[11px] font-bold tabular-nums">{dislikes}</span>}
            </button>
        </div>
    );
}

// "Oy alındı!" etiketi: mevcut sticker-tag diliyle eğik altın çıkartma.
export function SongVoteFlash({ message, className = '' }) {
    return (
        <AnimatePresence>
            {message && (
                <motion.div
                    role="status"
                    initial={{ opacity: 0, scale: 0.6, rotate: -3 }}
                    animate={{ opacity: 1, scale: 1, rotate: -3 }}
                    exit={{ opacity: 0, scale: 0.8 }}
                    transition={{ type: 'spring', stiffness: 400, damping: 18 }}
                    className={`absolute z-20 pointer-events-none bg-pub-gold text-pitch-black font-heading text-[10px] uppercase px-2 py-0.5 shadow-[2px_2px_0_0_#000] whitespace-nowrap ${className}`}
                >
                    {message}
                </motion.div>
            )}
        </AnimatePresence>
    );
}
