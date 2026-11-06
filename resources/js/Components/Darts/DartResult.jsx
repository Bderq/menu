import React from 'react';
import { Box, Title, Label, Note, Btn, Badge } from './ui';

const REASONS = {
    host_ended: 'Kurucu maçı bitirdi.',
    all_left: 'Oyuncuların çoğu çekildi.',
    stale: 'Maç uzun süre hareketsiz kaldı.',
};

// Biten maç (kazanan + tablo) ya da yarım/iptal (kayda geçmedi).
export default function DartResult({ dart, onClose }) {
    const { match, players, winner_id: winnerId } = dart.data;
    const finished = match.status === 'finished';
    const winner = players.find((p) => p.id === winnerId);

    if (!finished) {
        return (
            <>
                <Box className="text-center items-center">
                    <Label>{match.status === 'cancelled' ? 'Oda kapandı' : 'Maç yarım kaldı'}</Label>
                    <Title className="text-[30px]">{match.status === 'cancelled' ? 'Oda kapandı' : 'Yarım kaldı'}</Title>
                    <Note>{REASONS[match.end_reason] ?? ''} Bitmeyen maç kayda geçmez: galibiyet, ortalama ve rakip sayaçları değişmedi.</Note>
                </Box>
                <Btn size="big" onClick={onClose}>Ana ekrana dön</Btn>
            </>
        );
    }

    const totalDarts = players.reduce((n, p) => n + p.darts, 0);
    const members = players.filter((p) => p.member).length;

    return (
        <>
            <Box className="text-center">
                <Label>Maç bitti</Label>
                <Title className="text-[34px]">{winner?.name ?? '?'} kazandı</Title>
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse tabular-nums font-mono text-sm">
                        <thead>
                            <tr className="text-[10px] uppercase tracking-wider text-pitch-black/60 border-b-[3px] border-pitch-black">
                                <th className="text-left py-1.5 pr-1.5">Oyuncu</th>
                                <th className="text-right py-1.5 px-1">Ort.</th>
                                <th className="text-right py-1.5 px-1">Dbl</th>
                                <th className="text-right py-1.5 px-1">Trp</th>
                                <th className="text-right py-1.5 px-1">Bull</th>
                                <th className="text-right py-1.5 px-1">Iska</th>
                                <th className="text-right py-1.5 pl-1">Çıkış</th>
                            </tr>
                        </thead>
                        <tbody>
                            {players.map((p) => (
                                <tr key={p.id} className="border-b-2 border-gray-200 font-bold">
                                    <td className="text-left py-2 pr-1.5"><span className="flex items-center gap-1.5"><span className="truncate max-w-[110px]">{p.name}</span><Badge member={p.member} /></span></td>
                                    <td className="text-right px-1">{p.avg ?? '–'}</td>
                                    <td className="text-right px-1">{p.doubles}</td>
                                    <td className="text-right px-1">{p.triples}</td>
                                    <td className="text-right px-1">{p.bulls}</td>
                                    <td className="text-right px-1">{p.misses}</td>
                                    <td className="text-right pl-1">{p.max_checkout || '–'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Note>Bu maçta {totalDarts} ok tek tek kaydedildi. Ort. = 3 okun ortalama puanı.</Note>
                <div className="text-left bg-pitch-black text-white p-3 font-mono text-xs leading-relaxed border-l-[6px] border-pub-gold">
                    {match.counted
                        ? <>Maç <b className="text-pub-gold">kayda geçti</b>. {members} üyenin profiline işlendi{members < players.length ? '; misafirler istatistik dışı' : ''}.</>
                        : <>Odada 2&apos;den az üye var: maç <b className="text-pub-gold">kayda geçmez</b>.</>}
                </div>
            </Box>
            <Btn size="big" onClick={onClose}>Odayı kapat</Btn>
        </>
    );
}
