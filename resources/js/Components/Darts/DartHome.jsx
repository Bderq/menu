import React, { useState } from 'react';
import { useMember } from '../Member/MemberContext';
import { Box, Title, Note, Btn, TextInput, ErrorLine } from './ui';

// Oda kur / odaya katıl. Dart üyelere açıktır (Ses Ver gibi): girişsiz biri bir düğmeye dokununca
// Google girişi + rumuz adımı açılır, bitince işlem kendiliğinden çalışır.
// Üyelik kapalıyken (geri alma durumu) giriş yoktur; herkes misafir olarak bir ad yazar.
export default function DartHome({ dart, membership, prefillCode }) {
    const { member, requireMember } = useMember();
    const membersOnly = !!membership.enabled;
    const loggedIn = membersOnly && !!member?.nickname;
    const [name, setName] = useState('');
    const [joinCode, setJoinCode] = useState(prefillCode || '');
    const needsName = !membersOnly;

    const go = (action) => (membersOnly ? requireMember(action) : action());
    const nameOk = !needsName || name.trim().length >= 2;

    return (
        <>
            {membersOnly && (
                <Note>
                    {loggedIn
                        ? <>Oynayan: <b className="text-pitch-black">{member.nickname}</b></>
                        : 'Dart oynamak için giriş yapman gerekir. Bir düğmeye dokununca Google girişi açılır; biten maçların profiline işlenir.'}
                </Note>
            )}

            {needsName && (
                <TextInput
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder="Adın"
                    maxLength={20}
                    aria-label="Adın"
                    autoComplete="off"
                />
            )}

            <Box>
                <Title>Oda kur</Title>
                <Note>
                    Oyunu sen ayarlarsın, oda kodunu arkadaşlarına verirsin. Telefonu kimse paylaşmaz, herkes kendi okunu kendi telefonundan yazar.
                </Note>
                <Btn size="big" disabled={dart.busy || !nameOk} onClick={() => go(() => dart.create(needsName ? name : undefined))}>
                    Oda kur
                </Btn>
            </Box>

            <Box>
                <Title>Odaya katıl</Title>
                <TextInput
                    value={joinCode}
                    onChange={(e) => setJoinCode(e.target.value.replace(/\D/g, '').slice(0, 4))}
                    placeholder="4 haneli oda kodu"
                    inputMode="numeric"
                    maxLength={4}
                    aria-label="Oda kodu"
                    autoComplete="off"
                />
                <Btn disabled={dart.busy || joinCode.length !== 4 || !nameOk} onClick={() => go(() => dart.join(joinCode, needsName ? name : undefined))}>
                    Katıl
                </Btn>
            </Box>

            <ErrorLine>{dart.error}</ErrorLine>
        </>
    );
}
