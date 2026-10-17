import React, { useEffect, useRef, useState } from 'react';
import { Dices } from 'lucide-react';
import Sheet from './Sheet';

// İlk girişten sonra rumuz seçimi (hazır öneriyle) ya da mevcut rumuzu değiştirme (`current`).
export default function NicknameStep({ current = null, onSaved, onCancel }) {
    const [value, setValue] = useState(current ?? '');
    const [check, setCheck] = useState({ available: null, reason: null });
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);
    const timer = useRef(null);

    const suggest = async () => {
        try {
            const { data } = await window.axios.get('/api/member/nickname/suggest');
            setValue(data.nickname);
            setCheck({ available: true, reason: null });
            setError(null);
        } catch {
            /* öneri gelmezse kutu boş kalır, kullanıcı yazar */
        }
    };

    useEffect(() => {
        if (!current) suggest();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const onChange = (next) => {
        setValue(next);
        setError(null);
        setCheck({ available: null, reason: null });
        clearTimeout(timer.current);
        if (next.trim().length < 3) return;
        timer.current = setTimeout(async () => {
            try {
                const { data } = await window.axios.get('/api/member/nickname/check', { params: { n: next } });
                setCheck(data);
            } catch {
                /* kontrol düşerse kaydetme sırasında sunucu yine söyler */
            }
        }, 400);
    };

    const save = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            const { data } = await window.axios.post('/api/member/nickname', { nickname: value });
            onSaved(data.member);
        } catch (err) {
            setError(err.response?.data?.message || 'Kaydedilemedi, bir daha dene.');
        } finally {
            setSaving(false);
        }
    };

    const unchanged = current && value.trim() === current;

    return (
        <Sheet title={current ? 'Rumuzunu değiştir' : 'Kendine bir rumuz seç'} onClose={onCancel}>
            <p className="font-mono text-xs font-bold text-pitch-black/80 leading-snug mb-4">
                Burada herkes seni bu isimle tanıyacak. Beğenmezsen değiştir, istersen emoji koy.
            </p>
            <form onSubmit={save} className="flex flex-col gap-3">
                <div className="flex gap-2">
                    <input
                        value={value}
                        onChange={(e) => onChange(e.target.value)}
                        maxLength={40}
                        autoComplete="off"
                        autoCapitalize="words"
                        aria-label="Rumuz"
                        className="flex-1 min-w-0 bg-white border-4 border-pitch-black px-3 py-3 font-heading text-xl focus:outline-none focus:bg-yellow-50"
                    />
                    {!current && (
                        <button
                            type="button"
                            onClick={suggest}
                            aria-label="Başka öner"
                            className="shrink-0 bg-white border-4 border-pitch-black px-3 shadow-[4px_4px_0_0_#000] active:translate-x-1 active:translate-y-1 active:shadow-none"
                        >
                            <Dices size={22} />
                        </button>
                    )}
                </div>
                <p className={`font-mono text-[11px] font-bold min-h-[16px] ${error || check.available === false ? 'text-red-600' : 'text-green-700'}`}>
                    {error || (check.available === false ? check.reason : check.available ? 'Müsait ✓' : '')}
                </p>
                <button
                    type="submit"
                    disabled={saving || unchanged || check.available === false || value.trim().length < 3}
                    className="w-full py-4 font-heading text-xl uppercase border-4 border-pitch-black shadow-[6px_6px_0_0_#000] bg-pub-gold text-pitch-black disabled:bg-gray-300 disabled:text-pitch-black/50 active:translate-y-1 active:shadow-none"
                >
                    {saving ? '…' : current ? 'Kaydet' : 'Bu benim'}
                </button>
            </form>
        </Sheet>
    );
}
