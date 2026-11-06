import React from 'react';
import { ArrowLeft } from 'lucide-react';
import StreetLayout from '@/Layouts/StreetLayout';
import { MemberProvider, useMember } from '@/Components/Member/MemberContext';
import { useDartMatch } from '@/Components/Darts/useDartMatch';
import DartHome from '@/Components/Darts/DartHome';
import DartLobby from '@/Components/Darts/DartLobby';
import DartLive from '@/Components/Darts/DartLive';
import DartResult from '@/Components/Darts/DartResult';

function DartPage({ store, membership, resumeCode, prefillCode }) {
    const { handleMemberError } = useMember();
    const dart = useDartMatch(store.slug, resumeCode, handleMemberError);
    const status = dart.data?.match?.status;

    let screen;
    if (!dart.code || !dart.data) {
        // Oda koduyla geldiyse (resume) ilk durum yüklenirken kısa bir bekleme göster.
        screen = dart.code && !dart.error
            ? <p className="font-mono text-sm font-bold">Maç yükleniyor…</p>
            : <DartHome dart={dart} membership={membership} prefillCode={prefillCode} />;
    } else if (status === 'lobby') {
        screen = <DartLobby dart={dart} slug={store.slug} />;
    } else if (status === 'playing') {
        screen = <DartLive dart={dart} />;
    } else {
        screen = <DartResult dart={dart} onClose={() => dart.reset()} />;
    }

    return (
        <StreetLayout title={`${store.name} Dart`}>
            <div className="p-4 flex flex-col gap-4 min-w-0">
                <div className="flex items-center justify-between gap-2">
                    <h1 className="font-heading uppercase text-[26px] leading-none tracking-tight">{store.name} Dart</h1>
                    <a href={`/${store.slug}`} className="inline-flex items-center gap-1 bg-pitch-black text-pub-gold border-2 border-pub-gold px-2 py-1 font-mono text-[11px] font-bold uppercase tracking-wider -rotate-1">
                        <ArrowLeft size={14} strokeWidth={3} /> Menü
                    </a>
                </div>
                {screen}
            </div>
        </StreetLayout>
    );
}

// Menü sayfasındaki desen: üyelik bağlamı sayfayı sarar; oda kurma/katılma mevcut giriş + rumuz adımını kullanır.
export default function Index({ membership = {}, member = null, ...props }) {
    return (
        <MemberProvider enabled={!!membership.enabled} googleClientId={membership.googleClientId} initialMember={member}>
            <DartPage membership={membership} {...props} />
        </MemberProvider>
    );
}
