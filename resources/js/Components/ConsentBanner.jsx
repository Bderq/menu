import React, { useState } from 'react';

const CONSENT_COOKIE = 'qr_consent';
const SIX_MONTHS = 60 * 60 * 24 * 180;

export const hasAnalyticsConsent = () =>
    document.cookie.split('; ').some((c) => c === `${CONSENT_COOKIE}=1`);

// Kabul kalıcıdır (6 ay). Reddet kaydedilmez: banner bir sonraki sayfa yüklemesinde yeniden sorar.
// Sunucu izni çerezden okur, bu yüzden kabulden sonra sayfa yenilenir ve ziyaret kimlikli açılır.
export default function ConsentBanner() {
    const [visible, setVisible] = useState(() => !hasAnalyticsConsent());

    if (!visible) return null;

    const accept = () => {
        document.cookie = `${CONSENT_COOKIE}=1; max-age=${SIX_MONTHS}; path=/; SameSite=Lax`;
        window.location.reload();
    };

    return (
        <div
            role="dialog"
            aria-label="Çerez tercihi"
            className="fixed bottom-0 inset-x-0 z-[60] bg-pitch-black border-t-2 border-pub-gold px-4 py-3 text-white"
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
