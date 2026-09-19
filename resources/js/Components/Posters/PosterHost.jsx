import React, { useState, useEffect } from 'react';
import { AnimatePresence } from 'framer-motion';
import WelcomePopup from './WelcomePopup';

const seenKey = (poster) => `poster_seen:${poster.id}:${poster.updated_at}`;

const wasSeen = (poster) => {
    try {
        return localStorage.getItem(seenKey(poster)) !== null;
    } catch {
        return false;
    }
};

const markSeen = (poster) => {
    try {
        localStorage.setItem(seenKey(poster), '1');
    } catch {
        // storage blocked (private mode) — poster may show again next visit
    }
};

// story/snapshot renderers land in later commits; until then any non-welcome
// set falls back to the plain popup so an admin-created set is never invisible.
const RENDERERS = {
    welcome: WelcomePopup,
};

export default function PosterHost({ poster, onOpenChange }) {
    const [isOpen, setIsOpen] = useState(false);

    useEffect(() => {
        if (!poster?.slides?.length || wasSeen(poster)) return;

        // Show after a slight delay to allow the page to render fully
        const timer = setTimeout(() => {
            markSeen(poster);
            setIsOpen(true);
        }, 500);

        return () => clearTimeout(timer);
    }, [poster]);

    useEffect(() => {
        onOpenChange?.(isOpen);
    }, [isOpen, onOpenChange]);

    if (!poster) return null;

    const Renderer = RENDERERS[poster.type] ?? WelcomePopup;

    return (
        <AnimatePresence>
            {isOpen && <Renderer key={poster.id} poster={poster} onClose={() => setIsOpen(false)} />}
        </AnimatePresence>
    );
}
