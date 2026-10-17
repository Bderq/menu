import React, { useEffect, useRef, useState } from 'react';
import Sheet from './Sheet';

const GSI_SRC = 'https://accounts.google.com/gsi/client';

// Instagram/Facebook/TikTok gibi uygulama içi tarayıcılarda Google girişi engelliyor.
const isInAppBrowser = () => /Instagram|FBAN|FBAV|FB_IAB|Line\/|TikTok|musical_ly|Snapchat|Twitter|; wv\)/i.test(navigator.userAgent);

let gsiPromise = null;
const loadGsi = () => {
    if (window.google?.accounts?.id) return Promise.resolve();
    gsiPromise ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = GSI_SRC;
        script.async = true;
        script.onload = resolve;
        script.onerror = () => {
            gsiPromise = null;
            reject(new Error('gsi'));
        };
        document.head.appendChild(script);
    });
    return gsiPromise;
};

export default function LoginSheet({ clientId, onLoggedIn, onCancel }) {
    const buttonRef = useRef(null);
    const [status, setStatus] = useState(isInAppBrowser() ? 'in_app' : 'loading'); // loading | ready | sending | error | in_app
    const [copied, setCopied] = useState(false);
    // KVKK md. 10: giriş, "Aydınlatma Metni'ni okudum" işaretlenmeden açılmaz (onay değil, okundu beyanı).
    const [noticeAccepted, setNoticeAccepted] = useState(false);
    const [nudge, setNudge] = useState(false);

    useEffect(() => {
        if (status === 'in_app') return;
        let cancelled = false;

        const onCredential = async ({ credential }) => {
            setStatus('sending');
            try {
                const { data } = await window.axios.post('/api/member/google', { credential, notice_accepted: true });
                if (!cancelled) onLoggedIn(data);
            } catch {
                if (!cancelled) setStatus('error');
            }
        };

        loadGsi()
            .then(() => {
                if (cancelled) return;
                window.google.accounts.id.initialize({
                    client_id: clientId,
                    callback: onCredential,
                    context: 'use',
                    ux_mode: 'popup',
                    itp_support: true,
                    use_fedcm_for_prompt: true,
                    cancel_on_tap_outside: false,
                });
                window.google.accounts.id.renderButton(buttonRef.current, {
                    type: 'standard',
                    theme: 'filled_black',
                    size: 'large',
                    shape: 'rectangular',
                    text: 'continue_with',
                    logo_alignment: 'left',
                    width: Math.min(320, buttonRef.current?.offsetWidth || 320),
                    locale: 'tr',
                });
                setStatus('ready');
            })
            .catch(() => !cancelled && setStatus('error'));

        return () => {
            cancelled = true;
            window.google?.accounts?.id?.cancel();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // One Tap ("___ olarak devam et") ancak kutucuk işaretlenince açılır.
    useEffect(() => {
        if (noticeAccepted && status === 'ready') window.google?.accounts?.id?.prompt();
    }, [noticeAccepted, status]);

    const copyLink = async () => {
        try {
            await navigator.clipboard.writeText(window.location.href);
            setCopied(true);
        } catch {
            /* clipboard yoksa kullanıcı adres çubuğundan kopyalar */
        }
    };

    return (
        <Sheet title="Önce kendini tanıt" onClose={onCancel}>
            <p className="font-mono text-xs font-bold text-pitch-black/80 leading-snug mb-4">
                Ses vermek, beğenmek ve ankete katılmak için bir kere giriş yapman yeterli.
            </p>

            {status === 'in_app' ? (
                <div className="bg-pitch-black text-pub-gold border-4 border-pub-gold p-3 -rotate-1">
                    <p className="font-mono text-xs font-bold leading-snug">
                        Bu uygulamanın içinden Google ile giriş yapılamıyor. Sağ üstteki menüden
                        <span className="text-white"> “Tarayıcıda aç”</span> de ya da linki kopyalayıp tarayıcına yapıştır.
                    </p>
                    <button type="button" onClick={copyLink} className="mt-3 w-full font-mono text-xs font-bold uppercase border-2 border-pub-gold py-2">
                        {copied ? 'Kopyalandı ✓' : 'Linki kopyala'}
                    </button>
                </div>
            ) : (
                <>
                    <label className={`flex items-start gap-3 mb-4 p-2 border-2 cursor-pointer transition-colors ${nudge && !noticeAccepted ? 'border-red-600 bg-red-50' : 'border-transparent'}`}>
                        <input
                            type="checkbox"
                            checked={noticeAccepted}
                            onChange={(e) => { setNoticeAccepted(e.target.checked); setNudge(false); }}
                            className="mt-0.5 w-5 h-5 shrink-0 accent-pitch-black"
                        />
                        <span className="font-mono text-xs font-bold leading-snug">
                            <a href="/gizlilik#uyelik" target="_blank" rel="noopener" className="underline">Aydınlatma Metni</a>'ni okudum.
                        </span>
                    </label>
                    <div className="relative">
                        <div
                            ref={buttonRef}
                            aria-disabled={!noticeAccepted}
                            className={`w-full min-h-[44px] flex justify-center transition-opacity ${noticeAccepted ? '' : 'opacity-40 pointer-events-none'}`}
                        />
                        {!noticeAccepted && (
                            <button type="button" aria-label="Önce kutucuğu işaretle" onClick={() => setNudge(true)} className="absolute inset-0" />
                        )}
                    </div>
                    {status === 'loading' && <p className="font-mono text-xs text-center mt-2">Google yükleniyor…</p>}
                    {status === 'sending' && <p className="font-mono text-xs text-center mt-2">Giriş yapılıyor…</p>}
                    {status === 'error' && (
                        <p className="font-mono text-xs font-bold text-red-600 text-center mt-2">Giriş olmadı, bir daha dene.</p>
                    )}
                </>
            )}
        </Sheet>
    );
}
