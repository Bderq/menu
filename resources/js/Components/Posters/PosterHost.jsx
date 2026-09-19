import React, { useState, useEffect, useRef, useCallback } from 'react';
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

export default function PosterHost({ poster, accent = '#ffb000', onOpenChange, trackEvent, trackEventBeacon }) {
    const [isOpen, setIsOpen] = useState(false);
    const slideRef = useRef(0);
    const closedRef = useRef(false);
    const viewedRef = useRef(false);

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

    // The renderer's first onSlide call fires before any effect here, so the
    // view event is sent from inside it to keep view → slide → close in order.
    const handleSlide = useCallback((index) => {
        if (!viewedRef.current) {
            viewedRef.current = true;
            trackEvent?.('poster_view', 'Poster', poster.id, { type: poster.type, slides: poster.slides.length });
        }
        slideRef.current = index;
        trackEvent?.('poster_slide', 'Poster', poster.id, { index });
    }, [poster?.id, poster?.type, poster?.slides?.length, trackEvent]);

    // A CTA may navigate away, so it goes out via sendBeacon; everything else
    // is a normal request.
    const handleClose = useCallback((via = 'x') => {
        if (closedRef.current) return;
        closedRef.current = true;
        const send = via === 'cta' ? trackEventBeacon : trackEvent;
        send?.('poster_close', 'Poster', poster.id, { at: slideRef.current, via });
        setIsOpen(false);
    }, [poster?.id, trackEvent, trackEventBeacon]);

    if (!poster) return null;

    const Renderer = RENDERERS[poster.type] ?? WelcomePopup;

    return (
        <AnimatePresence>
            {isOpen && <Renderer key={poster.id} poster={poster} accent={accent} onSlide={handleSlide} onClose={handleClose} />}
        </AnimatePresence>
    );
}
