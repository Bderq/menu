import React from 'react';
import { ChevronRight, UserRound } from 'lucide-react';
import { useMember } from './MemberContext';

// Çekmecede giriş yapmış kişiye "Merhaba ___"; dokununca Profilim açılır.
// Giriş yoksa hiçbir şey göstermez (davet, ısrar yok).
export default function MemberStrip() {
    const { member, openProfile } = useMember();

    if (!member?.nickname) return null;

    return (
        <button
            type="button"
            onClick={openProfile}
            className="shrink-0 w-full bg-pub-gold border-b-4 border-pitch-black pl-8 pr-3 py-2 flex items-center gap-2 font-mono text-[11px] text-left"
        >
            <UserRound size={16} strokeWidth={2.5} className="shrink-0" />
            <span className="flex-1 min-w-0 truncate">
                Merhaba <b className="font-heading text-sm normal-case">{member.nickname}</b>
            </span>
            <span className="shrink-0 font-bold underline">Profilim</span>
            <ChevronRight size={14} strokeWidth={3} className="shrink-0" />
        </button>
    );
}
