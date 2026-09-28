import { useEffect, useCallback, useRef } from 'react';
import axios from 'axios';
import { hasAnalyticsConsent } from '@/Components/ConsentBanner';

/**
 * Custom Hook for Anonymous Visitor & Interaction Tracking
 */
export const useTracking = (activeCategory, activeProduct) => {
    const heartbeatInterval = useRef(null);
    const lastCategory = useRef(null);

    // Simple Canvas Fingerprint
    const generateFingerprint = useCallback(() => {
        try {
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            ctx.textBaseline = "top";
            ctx.font = "14px 'Arial'";
            ctx.fillText("QR-Menu-v1", 2, 2);
            const canvasHash = canvas.toDataURL();

            // Add other entropy for better recognition in strict browsers (Firefox RFP)
            const entropy = [
                canvasHash,
                navigator.userAgent,
                navigator.language,
                screen.width + "x" + screen.height,
                new Date().getTimezoneOffset(),
                navigator.hardwareConcurrency || 0
            ].join('|');

            // Simple hash of entropy string
            let hash = 0;
            for (let i = 0; i < entropy.length; i++) {
                hash = ((hash << 5) - hash) + entropy.charCodeAt(i);
                hash |= 0;
            }
            return Math.abs(hash).toString(16);
        } catch (e) {
            return 'unknown';
        }
    }, []);

    // Generic event logger — every interaction (click, view, heartbeat, and the
    // model-less events like tab/filter/drawer_open) goes through this.
    // model/id are omitted for events with no target; meta is only kept
    // server-side for types with a whitelist (config('analytics.interaction_meta')).
    const trackEvent = useCallback((type, model = null, id = null, meta = null, duration = null) => {
        const payload = { type };
        if (model) payload.model = model;
        if (id) payload.id = id;
        if (meta) payload.meta = meta;
        if (duration !== null) payload.duration = duration;

        axios.post('/tracking/hit', payload).catch(() => {});
    }, []);

    // Same event, but fired via sendBeacon — used when the page is being
    // unloaded (pagehide) and a normal axios request could be cancelled
    // before it reaches the server. sendBeacon can't set custom headers, so
    // the CSRF token travels as a form field instead of the X-XSRF-TOKEN
    // header axios normally sends, and nested meta keys use PHP's bracket
    // notation so Laravel parses them back into an array.
    const trackEventBeacon = useCallback((type, model = null, id = null, meta = null) => {
        if (!navigator.sendBeacon) return;

        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!token) return;

        const params = new URLSearchParams();
        params.set('_token', token);
        params.set('type', type);
        if (model) params.set('model', model);
        if (id) params.set('id', id);
        if (meta) {
            Object.entries(meta).forEach(([key, value]) => params.set(`meta[${key}]`, value));
        }

        navigator.sendBeacon('/tracking/hit', params);
    }, []);

    // Send Heartbeat / Continuous view log
    const sendHeartbeat = useCallback((category) => {
        if (!category) return;

        trackEvent('heartbeat', 'Category', category, null, 10);
    }, [trackEvent]);

    // Log individual interaction
    const trackClick = useCallback((model, id) => {
        trackEvent('click', model, id);
    }, [trackEvent]);

    useEffect(() => {
        // 1. Initial Fingerprint Sync — only with analytics consent; without it
        // the fingerprint is neither computed nor sent (the server ignores it too).
        const consented = hasAnalyticsConsent();
        const hash = consented ? generateFingerprint() : null;
        const visitorId = document.cookie.match(/qr_menu_visitor_id=([^;]+)/)?.[1];

        // Wait a bit for the middleware to set the cookie if it's the first visit
        const fingerprintTimer = consented && setTimeout(() => {
            axios.post('/tracking/fingerprint', {
                hash: hash,
                tracking_uuid: visitorId // Helper for backend
            }).then(response => {
                if (response.data.status === 'recovered' && response.data.uuid) {
                    // If identity restored, we should ideally refresh or update local state
                    // but for now, the cookie update from backend is enough
                }
            }).catch(() => {});
        }, 1000);

        // 2. Setup Heartbeat
        heartbeatInterval.current = setInterval(() => {
            if (lastCategory.current && document.visibilityState === 'visible') {
                sendHeartbeat(lastCategory.current);
            }
        }, 10000);

        const handleVisibilityChange = () => {
            // Optional: and immediate heartbeat when returning to help consistency
            if (document.visibilityState === 'visible' && lastCategory.current) {
                sendHeartbeat(lastCategory.current);
            }
        };
        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            if (fingerprintTimer) clearTimeout(fingerprintTimer);
            if (heartbeatInterval.current) clearInterval(heartbeatInterval.current);
            document.removeEventListener('visibilitychange', handleVisibilityChange);
        };
    }, []);

    // Track Category View Changes with Delay
    useEffect(() => {
        if (!activeCategory) {
            lastCategory.current = null; // Clear memory to stop heartbeat
            return;
        }
        
        if (activeCategory === lastCategory.current) return;

        // Use a timeout to avoid logging immediate/accidental views (e.g., on page load/scroll)
        // Only log if the user stays on the category for at least 2.5 seconds
        const timer = setTimeout(() => {
            lastCategory.current = activeCategory;

            trackEvent('view', 'Category', activeCategory);
        }, 2500);

        return () => clearTimeout(timer);
    }, [activeCategory, trackEvent]);

    // Toggle Product Vote (Like)
    const toggleVote = useCallback((productId) => {
        return axios.post('/tracking/vote', {
            product_id: productId
        });
    }, []);

    return { trackClick, trackEvent, trackEventBeacon, toggleVote };
};
