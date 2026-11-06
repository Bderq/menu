import React, { useState } from 'react';
import { Box, Label, Btn, Badge, ErrorLine } from './ui';
import { dartLabel } from './useDartMatch';

const NUMBERS = Array.from({ length: 20 }, (_, i) => i + 1);
const MULTS = [{ m: 1, name: 'Tek' }, { m: 2, name: 'Double' }, { m: 3, name: 'Triple' }];

function PlayerCard({ p, isMe, current, mode }) {
    const stat = `ort. ${p.avg ?? '–'} · double ${p.doubles} · triple ${p.triples} · bull ${p.bulls} · ıska ${p.misses}`;
    return (
        <div className={`border-4 border-pitch-black p-3 grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 items-end min-w-0 ${current ? 'bg-pub-gold shadow-[6px_6px_0_0_#000]' : 'bg-white'} ${p.left ? 'opacity-50' : ''}`}>
            <div className="font-mono font-bold flex items-center gap-1.5 min-w-0">
                <span className="truncate">{p.name}{isMe ? ' (sen)' : ''}</span>
                <Badge member={p.member} dark={current} />
                {p.left && <span className="font-mono text-[10px] font-bold uppercase">çekildi</span>}
            </div>
            <div className="font-heading text-[56px] leading-[0.9] row-span-2 tabular-nums" aria-label={`Kalan ${p.remaining}`}>{p.remaining}</div>
            <div className={`font-mono text-[11px] tabular-nums ${current ? 'text-pitch-black' : 'text-pitch-black/60'}`}>{stat}</div>
        </div>
    );
}

// Sayı → Tek/Double/Triple. Puanı gösteren çarpım yalnızca bir ipucu; asıl hesap sunucuda.
function EntryPanel({ dart }) {
    const [sel, setSel] = useState(null);
    const lock = dart.busy;

    const send = async (segment, multiplier) => {
        setSel(null);
        await dart.throwDart(segment, multiplier);
    };

    const pickNumber = (n) => {
        if (lock) return;
        if (n === 0) return send(0, 1);
        setSel(sel === n ? null : n);
    };

    return (
        <Box>
            {sel !== null && (
                <div className="grid gap-2 border-[3px] border-pitch-black bg-pub-gold p-2.5">
                    <div className="font-mono text-[11px] font-bold uppercase tracking-widest">{sel === 25 ? 'Bull' : sel} · nasıl girdi?</div>
                    <div className="grid grid-cols-3 gap-1.5">
                        {MULTS.map(({ m, name }) => (
                            <button
                                key={m}
                                type="button"
                                disabled={lock || (sel === 25 && m === 3)}
                                onClick={() => send(sel, m)}
                                className="flex flex-col items-center gap-0.5 py-3.5 border-[3px] border-pitch-black bg-white font-heading text-base disabled:opacity-30 disabled:cursor-not-allowed active:bg-pub-gold"
                            >
                                {name}
                                <small className="font-mono text-xs font-bold">{sel * m}</small>
                            </button>
                        ))}
                    </div>
                    <button type="button" onClick={() => setSel(null)} className="font-mono font-bold underline p-1">Vazgeç</button>
                </div>
            )}
            <div className="grid grid-cols-5 gap-1.5">
                {NUMBERS.map((n) => (
                    <button
                        key={n}
                        type="button"
                        disabled={lock}
                        aria-pressed={sel === n}
                        onClick={() => pickNumber(n)}
                        className={`py-3.5 border-[3px] border-pitch-black font-heading text-lg min-w-0 disabled:opacity-60 ${sel === n ? 'bg-pitch-black text-pub-gold' : 'bg-white active:bg-pub-gold'}`}
                    >
                        {n}
                    </button>
                ))}
            </div>
            <div className="grid grid-cols-2 gap-1.5">
                <button type="button" disabled={lock} aria-pressed={sel === 25} onClick={() => pickNumber(25)}
                    className={`py-3.5 border-[3px] border-pitch-black font-heading text-sm disabled:opacity-60 ${sel === 25 ? 'bg-pitch-black text-pub-gold' : 'bg-white active:bg-pub-gold'}`}>Bull</button>
                <button type="button" disabled={lock} onClick={() => pickNumber(0)}
                    className="py-3.5 border-[3px] border-pitch-black bg-white font-heading text-sm disabled:opacity-60 active:bg-pub-gold">Iska</button>
            </div>
            <Label>Önce okun girdiği sayıyı seç, sonra Tek / Double / Triple. Çarpımı biz yaparız.</Label>
        </Box>
    );
}

export default function DartLive({ dart }) {
    const d = dart.data;
    const { match, players, turn } = d;
    const [confirm, setConfirm] = useState(null); // 'withdraw' | 'end' | null
    const byId = Object.fromEntries(players.map((p) => [p.id, p]));
    const me = byId[match.me];
    const current = turn ? byId[turn.player_id] : null;
    const last = d.last_throw;
    const lastThrower = last ? byId[last.player_id] : null;

    const slots = [0, 1, 2].map((i) => turn?.darts?.[i] || null);

    return (
        <>
            <div className="grid gap-2.5">
                {players.map((p) => (
                    <PlayerCard key={p.id} p={p} isMe={p.id === match.me} current={turn?.player_id === p.id} mode={match.mode} />
                ))}
            </div>

            <Box>
                <Label>
                    {d.can_throw ? 'Sıra sende' : `Sıra ${current?.name ?? '…'} oyuncusunda`}
                    {turn ? ` · tur ${turn.points} · kalan ${current?.remaining ?? ''}` : ''}
                </Label>
                <div className="grid grid-cols-3 gap-1.5">
                    {slots.map((s, i) => s ? (
                        <div key={i} className="border-[3px] border-pitch-black min-h-[62px] flex flex-col items-center justify-center font-heading text-[22px]">
                            {dartLabel(s.segment, s.multiplier)}
                            <small className="font-mono text-[11px] font-bold text-pitch-black/60">{s.score}</small>
                        </div>
                    ) : (
                        <div key={i} className="border-[3px] border-dashed border-pitch-black min-h-[62px] flex items-center justify-center font-heading text-[22px] text-pitch-black/25">{i + 1}. ok</div>
                    ))}
                </div>
                <div role="status" className="font-mono text-xs font-bold min-h-4 text-red-600">
                    {last?.bust ? `${lastThrower?.name ?? ''}: bust, bu turun puanı geçersiz.` : ''}
                </div>
            </Box>

            {d.can_throw && <EntryPanel dart={dart} />}
            {!d.can_throw && !me?.left && current && (
                <p className="font-mono text-xs leading-relaxed text-pitch-black/70">
                    {current.name} okları kendi telefonundan giriyor, buradan canlı izliyorsun.
                </p>
            )}
            {me?.left && <p className="font-mono text-xs font-bold">Maçtan çekildin, buradan izleyebilirsin.</p>}

            {d.can_undo && (
                <Btn variant="white" size="sm" disabled={dart.busy} onClick={dart.undo}>
                    Son oku geri al ({lastThrower?.name} · {last?.label})
                </Btn>
            )}

            <Box>
                <Label>Anlar</Label>
                <ul className="grid gap-1.5 list-none m-0 p-0">
                    {d.events.length === 0 && (
                        <li className="border-l-[6px] border-pub-gold bg-white px-2.5 py-2 font-mono text-xs font-bold">Henüz bir şey yok. İlk ok atılınca burada görünür.</li>
                    )}
                    {d.events.map((e, i) => (
                        <li key={`${d.version}-${i}`} className={`border-l-[6px] px-2.5 py-2 font-mono text-xs font-bold ${i === 0 ? 'bg-pub-gold border-pitch-black' : 'bg-white border-pub-gold'}`}>{e}</li>
                    ))}
                </ul>
            </Box>

            <div className="flex flex-wrap gap-1.5" aria-label="Ok geçmişi">
                {d.history.map((h, i) => (
                    <span key={i} title={byId[h.player_id]?.name}
                        className={`border-2 px-1.5 py-0.5 font-mono text-xs font-bold tabular-nums ${h.bust ? 'bg-red-600 text-white border-red-600 line-through' : 'border-pitch-black'}`}>
                        {(byId[h.player_id]?.name ?? '').slice(0, 3)} {h.label}
                    </span>
                ))}
            </div>

            <ErrorLine>{dart.error}</ErrorLine>

            <div className="grid gap-2">
                {confirm ? (
                    <Box>
                        <Label>{confirm === 'end' ? 'Maç yarım kalacak ve kayda geçmeyecek. Emin misin?' : 'Maçtan çekilirsen diğerleri devam eder. Emin misin?'}</Label>
                        <div className="grid grid-cols-2 gap-2">
                            <Btn size="sm" disabled={dart.busy} onClick={async () => { const c = confirm; setConfirm(null); await (c === 'end' ? dart.end() : dart.withdraw()); }}>Evet</Btn>
                            <Btn variant="white" size="sm" onClick={() => setConfirm(null)}>Vazgeç</Btn>
                        </div>
                    </Box>
                ) : (
                    <div className="grid grid-cols-2 gap-2">
                        {!me?.left && <Btn variant="white" size="sm" onClick={() => setConfirm('withdraw')}>Çekil</Btn>}
                        {match.is_host && <Btn variant="white" size="sm" onClick={() => setConfirm('end')}>Maçı bitir</Btn>}
                    </div>
                )}
            </div>
        </>
    );
}
