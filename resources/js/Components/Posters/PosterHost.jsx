import React, { useState, useEffect, useRef, useCallback } from 'react';
import { AnimatePresence } from 'framer-motion';
import WelcomePopup from './WelcomePopup';
import StoryPoster from './StoryPoster';
import SnapshotStack from './SnapshotStack';
import PhotoPoster from './PhotoPoster';

const HOUR = 60 * 60 * 1000;
// Rolling windows since the poster was last shown on this device. 'always' (and
// anything unknown) has no window: the poster shows on every entry.
const WINDOWS = {
    hourly: HOUR,
    daily: 24 * HOUR,
    weekly: 7 * 24 * HOUR,
    monthly: 30 * 24 * HOUR,
};

const shownKey = (poster) => `poster_shown:${poster.id}`;

const shouldShow = (poster) => {
    const windowMs = WINDOWS[poster.frequency];
    if (!windowMs) return true;

    try {
        const last = JSON.parse(localStorage.getItem(shownKey(poster)));
        if (!last) return true;
        // Edited since it was last shown → show again regardless of the window.
        if (last.v !== poster.updated_at) return true;
        return Date.now() - last.t >= windowMs;
    } catch {
        return true;
    }
};

const markShown = (poster) => {
    if (!WINDOWS[poster.frequency]) return;

    try {
        localStorage.setItem(shownKey(poster), JSON.stringify({ t: Date.now(), v: poster.updated_at }));
    } catch {
        // storage blocked (private mode) — poster shows on every entry
    }
};

const RENDERERS = {
    welcome: WelcomePopup,
    story: StoryPoster,
    snapshot: SnapshotStack,
    photo: PhotoPoster,
};

export default function PosterHost({ poster, accent = '#ffb000', onOpenChange, trackEvent, trackEventBeacon }) {
    const [isOpen, setIsOpen] = useState(false);
    const slideRef = useRef(0);
    const closedRef = useRef(false);
    const viewedRef = useRef(false);
    const openedRef = useRef(false);

    useEffect(() => {
        // Once per page load: with frequency 'always' a re-render must not reopen a closed poster.
        if (openedRef.current || !poster?.slides?.length || !shouldShow(poster)) return;

        // Show after a slight delay to allow the page to render fully
        const timer = setTimeout(() => {
            openedRef.current = true;
            markShown(poster);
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
