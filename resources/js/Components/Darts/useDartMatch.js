import { useCallback, useEffect, useRef, useState } from 'react';
import axios from 'axios';

const POLL_MS = 2000;
const CLOSED_STATUSES = ['finished', 'abandoned', 'cancelled'];

// Sunucu otoriterdir: bu kanca yalnızca "oku, gönder, çiz" yapar. Skor, bust ve sıra kuralları
// istemcide YOK; her şey sunucudan gelen duruma göre çizilir (bkz. docs/PLAN-darts.md).
export function useDartMatch(slug, initialCode = null, onMemberError = null) {
    const base = `/api/${slug}/dart/matches`;
    const [code, setCode] = useState(initialCode);
    const [data, setData] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const versionRef = useRef(0);
    const busyRef = useRef(false);
    const inflightRef = useRef(false);

    const reset = useCallback((message = '') => {
        versionRef.current = 0;
        setCode(null);
        setData(null);
        setError(message);
    }, []);

    // Eski bir yoklama yanıtı, daha yeni bir işlem yanıtını ezmesin.
    const apply = useCallback((next) => {
        if (!next || next.changed === false) return;
        if (typeof next.version === 'number' && next.version < versionRef.current) return;
        versionRef.current = next.version ?? versionRef.current;
        setData(next);
        if (next.match?.code) setCode(next.match.code);
    }, []);

    // Bir işlem: kilitle, gönder, yanıtı hemen çiz. 409/403 yanıtları güncel durumu da taşır.
    const call = useCallback(async (method, path, body) => {
        if (busyRef.current) return null;
        busyRef.current = true;
        setBusy(true);
        setError('');
        try {
            const res = await axios({ method, url: `${base}${path}`, data: body, headers: { Accept: 'application/json' } });
            if (res.data?.left) {
                reset();
            } else {
                apply(res.data);
            }
            return res.data;
        } catch (e) {
            const status = e.response?.status;
            const payload = e.response?.data || {};
            // Oturum düşmüş ya da rumuz yok: giriş akışı açılır, bitince işlem kendiliğinden yinelenir.
            if (onMemberError?.(status, payload, () => call(method, path, body))) {
                return null;
            }
            if (status === 404 && path !== '' && path !== '/join') {
                reset('Maç kapandı.');
            } else {
                if (payload.players) apply(payload);
                if (payload.resume_code) setCode(payload.resume_code);
                const errors = payload.errors ? Object.values(payload.errors).flat() : [];
                setError(errors[0] || payload.message || 'Bir şey ters gitti, tekrar dene.');
            }
            return null;
        } finally {
            busyRef.current = false;
            setBusy(false);
        }
    }, [base, apply, reset, onMemberError]);

    // Yoklama: sekme görünürken 2 sn'de bir; maç kapanınca durur.
    const status = data?.match?.status;
    useEffect(() => {
        if (!code || (status && CLOSED_STATUSES.includes(status))) return undefined;
        let stopped = false;
        let timer = null;

        const tick = async () => {
            if (stopped) return;
            if (document.visibilityState === 'visible' && !busyRef.current && !inflightRef.current) {
                inflightRef.current = true;
                try {
                    const res = await axios.get(`${base}/${code}`, { params: { since: versionRef.current || undefined }, headers: { Accept: 'application/json' } });
                    if (!stopped) apply(res.data);
                } catch (e) {
                    if (e.response?.status === 404 && !stopped) reset('Maç kapandı.');
                    // Ağ koptuysa sessizce yeniden dene.
                } finally {
                    inflightRef.current = false;
                }
            }
            if (!stopped) timer = setTimeout(tick, POLL_MS);
        };

        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                clearTimeout(timer);
                tick();
            }
        };

        tick();
        document.addEventListener('visibilitychange', onVisible);
        return () => {
            stopped = true;
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [code, status, base, apply, reset]);

    // Maç sürerken ekran kapanmasın; desteklenmezse ya da reddedilirse sessizce geç.
    useEffect(() => {
        if (status !== 'playing' || !('wakeLock' in navigator)) return undefined;
        let lock = null;
        let released = false;
        const acquire = async () => {
            try {
                lock = await navigator.wakeLock.request('screen');
            } catch (e) { /* sessizce geç */ }
        };
        const onVisible = () => {
            if (document.visibilityState === 'visible' && !released) acquire();
        };
        acquire();
        document.addEventListener('visibilitychange', onVisible);
        return () => {
            released = true;
            document.removeEventListener('visibilitychange', onVisible);
            lock?.release?.().catch(() => {});
        };
    }, [status]);

    return {
        code,
        data,
        busy,
        error,
        setError,
        reset,
        create: (name) => call('post', '', { name }),
        join: (joinCode, name) => call('post', '/join', { code: joinCode, name }),
        settings: (patch) => call('patch', `/${code}/settings`, patch),
        start: () => call('post', `/${code}/start`),
        leave: () => call('post', `/${code}/leave`),
        withdraw: () => call('post', `/${code}/withdraw`),
        end: () => call('post', `/${code}/end`),
        undo: () => call('post', `/${code}/undo`),
        throwDart: (segment, multiplier) => call('post', `/${code}/throw`, { segment, multiplier, throw_count: data?.throw_count ?? 0 }),
    };
}

// Yalnızca görüntü etiketi (kural değil): "T20", "D16", "BULL", "Iska".
export function dartLabel(segment, multiplier) {
    if (segment === 0) return 'Iska';
    if (segment === 25) return multiplier === 2 ? 'BULL' : '25';
    return (multiplier === 2 ? 'D' : multiplier === 3 ? 'T' : '') + segment;
}
