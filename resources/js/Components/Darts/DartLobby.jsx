import React, { useState } from 'react';
import { Box, Title, Label, Note, Btn, Badge, Seg, ErrorLine } from './ui';

export default function DartLobby({ dart, slug }) {
    const { match, players } = dart.data;
    const host = match.is_host;
    const [copied, setCopied] = useState(false);
    const link = `${window.location.origin}/${slug}/dart?oda=${match.code}`;

    const share = async () => {
        try {
            if (navigator.share) {
                await navigator.share({ title: 'Dart odası', text: `Dart odam: ${match.code}`, url: link });
                return;
            }
            await navigator.clipboard.writeText(link);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch (e) { /* paylaşım iptal edildi */ }
    };

    return (
        <>
            <Box>
                <Label>Oda kodu</Label>
                <div className="font-heading text-[64px] leading-none tracking-[0.12em] text-center bg-pitch-black text-pub-gold pt-3 pb-2" aria-label={`Oda kodu ${match.code.split('').join(' ')}`}>
                    {match.code}
                </div>
                <Note>Arkadaşların Odaya katıl ekranına bu kodu yazsın ya da linki açsın.</Note>
                <Btn variant="white" size="sm" onClick={share}>{copied ? 'Link kopyalandı' : 'Paylaş'}</Btn>
            </Box>

            <Box>
                <Title>Oyun</Title>
                <Seg
                    disabled={!host || dart.busy}
                    value={match.mode}
                    onChange={(mode) => dart.settings({ mode })}
                    options={[{ value: 301, label: '301' }, { value: 501, label: '501' }]}
                />
                <Seg
                    disabled={!host || dart.busy}
                    value={match.double_out}
                    onChange={(double_out) => dart.settings({ double_out })}
                    options={[{ value: true, label: 'Çift çıkış' }, { value: false, label: 'Düz çıkış' }]}
                />
                <Label>{host ? 'Ayarları sen seçersin' : 'Ayarları oda kurucusu seçer'} · tek leg</Label>
            </Box>

            <Box>
                <Title>Odadakiler ({players.length}/{match.max_players})</Title>
                <div className="grid gap-2">
                    {players.map((p) => (
                        <div key={p.id} className="flex items-center gap-2.5 border-[3px] border-pitch-black p-2.5 min-w-0">
                            <span className="flex-1 min-w-0 truncate font-mono font-bold">
                                {p.name}{p.id === match.me ? ' (bu telefon)' : ''}
                            </span>
                            {p.host && <span className="font-mono text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 border-2 border-pitch-black/50 text-pitch-black/60">Kurucu</span>}
                            <Badge member={p.member} />
                        </div>
                    ))}
                </div>
            </Box>

            {host ? (
                <>
                    <Btn size="big" disabled={dart.busy || players.length < 2} onClick={dart.start}>Maçı başlat</Btn>
                    {players.length < 2 && <div className="font-mono text-xs font-bold text-red-600">En az 2 oyuncu gerekir.</div>}
                </>
            ) : (
                <div className="bg-pitch-black text-white p-3 font-mono text-xs leading-relaxed border-l-[6px] border-pub-gold">
                    Kurucu maçı başlatınca ekranın otomatik olarak maça geçer.
                </div>
            )}

            <ErrorLine>{dart.error}</ErrorLine>
            <Btn variant="white" size="sm" disabled={dart.busy} onClick={dart.leave}>
                {host ? 'Odayı kapat' : 'Odadan çık'}
            </Btn>
        </>
    );
}
