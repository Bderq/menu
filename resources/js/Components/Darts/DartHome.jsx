import React, { useState } from 'react';
import { useMember } from '../Member/MemberContext';
import { Box, Title, Note, Btn, TextInput, Seg, ErrorLine } from './ui';

// Oda kur / odaya katıl. Üyelik açıksa "Üyeyim / Misafirim" seçimi; giriş yapmış üye için ad sorulmaz.
export default function DartHome({ dart, membership, prefillCode }) {
    const { member, requireMember } = useMember();
    // Üyelik kapalıyken (ya da bu tarayıcı test modunda değilken) sunucu herkesi misafir sayar.
    const loggedIn = membership.enabled && !!member?.nickname;
    const [kind, setKind] = useState(loggedIn ? 'm' : 'g');
    const [name, setName] = useState('');
    const [joinCode, setJoinCode] = useState(prefillCode || '');
    const asMember = membership.enabled && (loggedIn || kind === 'm');
    const needsName = !loggedIn && !asMember;

    // Üye olarak devam: giriş gerekiyorsa önce Google girişi + rumuz adımı, sonra işlem kendiliğinden çalışır.
    const go = (action) => (asMember ? requireMember(action) : action());

    const guestNameOk = !needsName || name.trim().length >= 2;

    return (
        <>
            {membership.enabled && !loggedIn && (
                <Box>
                    <Seg
                        value={kind}
                        onChange={setKind}
                        options={[{ value: 'm', label: 'Üyeyim' }, { value: 'g', label: 'Misafirim' }]}
                    />
                    <Note>
                        {kind === 'm'
                            ? 'Giriş yapınca rumuzun otomatik gelir; biten maçların profiline işlenir.'
                            : 'Misafirin istatistiği tutulmaz. Yalnızca bir ad yazarsın.'}
                    </Note>
                </Box>
            )}
            {loggedIn && (
                <Note>Üye olarak oynuyorsun: <b className="text-pitch-black">{member.nickname}</b></Note>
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
                <Btn size="big" disabled={dart.busy || !guestNameOk} onClick={() => go(() => dart.create(needsName ? name : undefined))}>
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
                <Btn disabled={dart.busy || joinCode.length !== 4 || !guestNameOk} onClick={() => go(() => dart.join(joinCode, needsName ? name : undefined))}>
                    Katıl
                </Btn>
            </Box>

            <ErrorLine>{dart.error}</ErrorLine>
        </>
    );
}
