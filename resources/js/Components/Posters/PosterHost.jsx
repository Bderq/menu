import React, { useState, useEffect } from 'react';
import { AnimatePresence } from 'framer-motion';
import WelcomePopup from './WelcomePopup';
import StoryPoster from './StoryPoster';
import SnapshotStack from './SnapshotStack';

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

const RENDERERS = {
    welcome: WelcomePopup,
    story: StoryPoster,
    snapshot: SnapshotStack,
};

export default function PosterHost({ poster, accent = '#ffb000', onOpenChange }) {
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
            {isOpen && <Renderer key={poster.id} poster={poster} accent={accent} onClose={() => setIsOpen(false)} />}
        </AnimatePresence>
    );
}
