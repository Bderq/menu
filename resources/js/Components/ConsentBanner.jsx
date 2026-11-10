import React, { useState, useRef, useLayoutEffect } from 'react';
import axios from 'axios';

const CONSENT_COOKIE = 'qr_consent';
const SIX_MONTHS = 60 * 60 * 24 * 180;

export const CONSENT_EVENT = 'qr:consent-granted';

export const hasAnalyticsConsent = () =>
    document.cookie.split('; ').some((c) => c === `${CONSENT_COOKIE}=1`);

// Kabul kalıcıdır (6 ay). Reddet kaydedilmez: banner bir sonraki sayfa yüklemesinde yeniden sorar.
// Sunucu izni çerezden okur. Sayfayı yenilemek yerine çerezi yazıp mağaza rotasına küçük bir
// istek atarız: TrackVisitor çerezi görür ve ziyareti kimlikli ziyaretçi adına açar (masa/utm
// sorgusu aynen iletilir). Mağaza bilinmiyorsa eski yola, yenilemeye düşer.
export default function ConsentBanner({ storeSlug = null }) {
    const [visible, setVisible] = useState(() => !hasAnalyticsConsent());
    const ref = useRef(null);

    // Banner açıkken yüksekliğini --consent-h olarak yayınla; yüzen düğmeler ve popup'lar
    // bu kadar yukarı kalkar, böylece banner çekmece düğmesini kapatmaz.
    useLayoutEffect(() => {
        const root = document.documentElement;
        if (!visible || !ref.current) {
            root.style.removeProperty('--consent-h');
            return;
        }
        const el = ref.current;
        const update = () => root.style.setProperty('--consent-h', `${el.offsetHeight}px`);
        update();
        const ro = new ResizeObserver(update);
        ro.observe(el);
        return () => { ro.disconnect(); root.style.removeProperty('--consent-h'); };
    }, [visible]);

    if (!visible) return null;

    const accept = () => {
        document.cookie = `${CONSENT_COOKIE}=1; max-age=${SIX_MONTHS}; path=/; SameSite=Lax`;
        if (!storeSlug) {
            window.location.reload();
            return;
        }
        setVisible(false);
        axios.post(`/api/${encodeURIComponent(storeSlug)}/consent${window.location.search}`)
            .then(() => window.dispatchEvent(new Event(CONSENT_EVENT)))
            .catch(() => {});
    };

    return (
        <div
            ref={ref}
            role="dialog"
            aria-label="Çerez tercihi"
            className="fixed bottom-0 frame-x z-[60] bg-pitch-black border-t-2 border-pub-gold px-4 py-3 text-white"
        >
            <p className="font-mono text-[12px] leading-snug">
                Menünün tüm özelliklerinden faydalanmak için çerezleri kabul edin.{' '}
                <a href="/gizlilik" className="underline text-pub-gold">Detaylar</a>
            </p>
            <div className="mt-3 grid grid-cols-2 gap-3">
                <button
                    type="button"
                    onClick={() => setVisible(false)}
                    className="font-mono text-[12px] font-bold uppercase tracking-wide border-2 border-white py-2"
                >
                    Reddet
                </button>
                <button
                    type="button"
                    onClick={accept}
                    className="font-mono text-[12px] font-bold uppercase tracking-wide border-2 border-white py-2"
                >
                    Kabul Et
                </button>
            </div>
        </div>
    );
}
