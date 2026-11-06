import React, { useEffect, useState } from 'react';
import { Heart, Music, MessageSquare, Target } from 'lucide-react';
import Sheet from './Sheet';
import { useMember } from './MemberContext';

const monthYear = (iso) => new Date(iso).toLocaleDateString('tr-TR', { month: 'long', year: 'numeric' });
const dayMonth = (iso) => new Date(iso).toLocaleDateString('tr-TR', { day: 'numeric', month: 'long' });

function Stat({ icon: Icon, value, label }) {
    return (
        <div className="bg-white border-4 border-pitch-black p-2 text-center shadow-[4px_4px_0_0_#000]">
            <Icon size={16} strokeWidth={2.5} className="mx-auto mb-1" />
            <div className="font-heading text-2xl leading-none">{value ?? '–'}</div>
            <div className="font-mono text-[9px] font-bold uppercase tracking-wide mt-1">{label}</div>
        </div>
    );
}

// Dart kaydı: yalnızca biten ve en az 2 üyenin oynadığı maçlar (sunucu böyle hesaplar).
function DartRecord({ darts }) {
    const cells = [
        { value: darts.matches, label: 'Maç' },
        { value: darts.wins, label: 'Galibiyet' },
        { value: darts.avg ?? '–', label: '3 ok ortalaması' },
        { value: darts.best_checkout || '–', label: 'En yüksek çıkış' },
    ];

    return (
        <>
            <h4 className="bg-pitch-black text-pub-gold inline-flex items-center gap-1.5 px-2 py-1 -rotate-1 font-mono text-[11px] font-bold uppercase tracking-widest mb-3">
                <Target size={13} strokeWidth={3} /> Dart
            </h4>
            <div className="grid grid-cols-2 gap-2 mb-2">
                {cells.map((c) => (
                    <div key={c.label} className="bg-white border-[3px] border-pitch-black p-2">
                        <div className="font-heading text-2xl leading-none tabular-nums">{c.value}</div>
                        <div className="font-mono text-[9px] font-bold uppercase tracking-wide mt-1">{c.label}</div>
                    </div>
                ))}
            </div>
            <p className="font-mono text-[11px] text-pitch-black/70 mb-4">
                <b>180:</b> {darts.c180} · <b>double:</b> {darts.doubles} · <b>triple:</b> {darts.triples} · <b>bull:</b> {darts.bulls} · <b>ıska:</b> {darts.misses}
            </p>
            {darts.opponents.length > 0 && (
                <div className="mb-6">
                    <div className="font-mono text-[10px] font-bold uppercase tracking-widest text-pitch-black/60 mb-1">Rakip bazında (kaça kaç)</div>
                    <ul className="space-y-1.5">
                        {darts.opponents.map((o) => {
                            const total = o.won + o.lost;
                            return (
                                <li key={o.opponent} className="grid grid-cols-[1fr_auto_72px] items-center gap-2 border-b-2 border-pitch-black/10 pb-1">
                                    <span className="truncate font-mono text-xs font-bold">{o.opponent}</span>
                                    <span className="font-mono text-xs font-bold tabular-nums">{o.won} – {o.lost}</span>
                                    <span className="flex h-3 border-2 border-pitch-black" role="img" aria-label={`${o.won} galibiyet, ${o.lost} mağlubiyet`}>
                                        <i className="block bg-pitch-black" style={{ width: `${(o.won / total) * 100}%` }} />
                                        <u className="block flex-1 bg-pub-gold" />
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                    <p className="font-mono text-[10px] text-pitch-black/60 mt-1">Siyah kısım senin galibiyetin. Rakip bazlı kayıt yalnızca iki üyenin oynadığı maçlardan çıkar.</p>
                </div>
            )}
            {darts.opponents.length === 0 && <div className="mb-6" />}
        </>
    );
}

// Profilim: yalnızca sahibine görünür (kimse kimsenin profilini göremez).
// `likedProducts` bu şubenin menüsündeki beğenilen ürünler; dokununca ürün detayı açılır.
export default function ProfileSheet({ likedProducts = [], onOpenProduct }) {
    const { member, closeProfile, editNickname, logout, deleteAccount, handleMemberError } = useMember();
    const [profile, setProfile] = useState(null);
    const [failed, setFailed] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);

    useEffect(() => {
        window.axios.get('/api/member/profile')
            .then(({ data }) => setProfile(data))
            .catch((error) => {
                closeProfile();
                if (!handleMemberError(error.response?.status, error.response?.data, null)) setFailed(true);
            });
        // Rumuz değişince sayfa yeni adı göstersin.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [member?.nickname]);

    return (
        <Sheet title={member?.nickname || 'Profilim'} onClose={closeProfile}>
            {profile && (
                <p className="font-mono text-xs font-bold text-pitch-black/70 -mt-1 mb-4">
                    {monthYear(profile.member_since)}'den beri burada
                </p>
            )}
            {failed && <p className="font-mono text-xs font-bold text-red-600 mb-4">Profil yüklenemedi, bir daha dene.</p>}

            <div className="grid grid-cols-3 gap-3 mb-6">
                <Stat icon={MessageSquare} value={profile?.stats.requests} label="Ses Ver" />
                <Stat icon={Music} value={profile?.stats.played} label="Çalan" />
                <Stat icon={Heart} value={profile?.stats.likes} label="Beğeni" />
            </div>

            <h4 className="bg-pitch-black text-pub-gold inline-block px-2 py-1 -rotate-1 font-mono text-[11px] font-bold uppercase tracking-widest mb-3">
                Çalan isteklerim
            </h4>
            {profile?.played.length ? (
                <ul className="mb-6 space-y-2">
                    {profile.played.map((p, i) => (
                        <li key={i} className="flex items-baseline gap-2 border-b-2 border-dashed border-pitch-black/20 pb-1">
                            <span className="flex-1 min-w-0 truncate font-heading text-sm">🎤 {p.track}</span>
                            <span className="shrink-0 font-mono text-[10px] text-pitch-black/60">
                                {p.at && dayMonth(p.at)}{p.store ? ` · ${p.store}` : ''}
                            </span>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="font-mono text-xs text-pitch-black/60 mb-6">
                    {profile ? 'Henüz çalan isteğin yok. Ses Ver\'den bir şarkı iste!' : '…'}
                </p>
            )}

            {profile?.darts?.matches > 0 && <DartRecord darts={profile.darts} />}

            <h4 className="bg-pitch-black text-pub-gold inline-block px-2 py-1 rotate-1 font-mono text-[11px] font-bold uppercase tracking-widest mb-3">
                Beğendiklerim
            </h4>
            {likedProducts.length ? (
                <div className="grid grid-cols-3 gap-2 mb-6">
                    {likedProducts.map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => onOpenProduct(item)}
                            className="bg-white border-2 border-pitch-black text-left active:translate-y-0.5"
                        >
                            <div className="aspect-square bg-pub-gold/30 overflow-hidden">
                                {item.image && <img src={item.image} alt="" loading="lazy" className="w-full h-full object-cover" />}
                            </div>
                            <div className="p-1 font-mono text-[10px] font-bold leading-tight line-clamp-2">{item.name}</div>
                        </button>
                    ))}
                </div>
            ) : (
                <p className="font-mono text-xs text-pitch-black/60 mb-6">Menüde bir ürüne ❤️ verirsen burada durur.</p>
            )}

            <div className="border-t-4 border-pitch-black pt-4 flex flex-wrap items-center gap-x-4 gap-y-2 font-mono text-[11px] font-bold">
                <button type="button" onClick={editNickname} className="underline">Rumuzu değiştir</button>
                <button type="button" onClick={logout} className="underline">Çıkış yap</button>
                {confirmDelete ? (
                    <span className="w-full flex items-center gap-3 mt-1">
                        <span className="flex-1">Rumuzun ve hesabın silinsin mi?</span>
                        <button type="button" onClick={deleteAccount} className="bg-red-600 text-white uppercase px-3 py-1 border-2 border-pitch-black">Sil</button>
                        <button type="button" onClick={() => setConfirmDelete(false)} className="underline">Vazgeç</button>
                    </span>
                ) : (
                    <button type="button" onClick={() => setConfirmDelete(true)} className="underline text-pitch-black/50 ml-auto">Hesabımı sil</button>
                )}
            </div>
        </Sheet>
    );
}
