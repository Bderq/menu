import React, { createContext, useCallback, useContext, useRef, useState } from 'react';
import LoginSheet from './LoginSheet';
import NicknameStep from './NicknameStep';

const MemberContext = createContext({
    enabled: false,
    member: null,
    requireMember: (action) => action?.(),
    handleMemberError: () => false,
    editNickname: () => {},
    logout: () => {},
    deleteAccount: () => {},
    profileOpen: false,
    openProfile: () => {},
    closeProfile: () => {},
});

export const useMember = () => useContext(MemberContext);

// Üyelik akışı: kapalı bir özelliğe dokunulunca giriş (Google) → gerekirse rumuz →
// bekleyen işlem kendiliğinden çalışır. `enabled` false iken requireMember işlemi doğrudan çalıştırır.
export function MemberProvider({ enabled, googleClientId, initialMember, children }) {
    const [member, setMember] = useState(initialMember);
    const [step, setStep] = useState(null); // null | 'login' | 'nickname' | 'edit'
    // Profil sayfasını menü sayfası çizer (beğenilen ürünler ve ürün detayı orada).
    const [profileOpen, setProfileOpen] = useState(false);
    const pending = useRef(null);

    const finish = (nextMember) => {
        setMember(nextMember);
        setStep(null);
        const action = pending.current;
        pending.current = null;
        action?.();
    };

    const requireMember = useCallback((action) => {
        if (!enabled || member?.nickname) {
            action?.();
            return;
        }
        pending.current = action;
        setStep(member ? 'nickname' : 'login');
    }, [enabled, member]);

    // Sunucu 401/403 döndüyse (eski sekme, başka cihazdan çıkış) aynı akışı aç.
    const handleMemberError = useCallback((status, data, retry) => {
        if (status === 401 && data?.requires_member) {
            setMember(null);
            pending.current = retry;
            setStep('login');
            return true;
        }
        if (status === 403 && data?.requires_nickname) {
            pending.current = retry;
            setStep('nickname');
            return true;
        }
        return false;
    }, []);

    const logout = useCallback(async () => {
        await window.axios.post('/api/member/logout').catch(() => {});
        setMember(null);
        setProfileOpen(false);
    }, []);

    const deleteAccount = async () => {
        await window.axios.delete('/api/member');
        setMember(null);
        setStep(null);
        setProfileOpen(false);
    };

    const cancel = () => {
        pending.current = null;
        setStep(null);
    };

    const value = {
        enabled,
        member,
        requireMember,
        handleMemberError,
        editNickname: () => {
            pending.current = null;
            setStep('edit');
        },
        logout,
        deleteAccount,
        profileOpen,
        openProfile: () => setProfileOpen(true),
        closeProfile: () => setProfileOpen(false),
    };

    return (
        <MemberContext.Provider value={value}>
            {children}
            {step === 'login' && (
                <LoginSheet
                    clientId={googleClientId}
                    onCancel={cancel}
                    onLoggedIn={({ member: m, needs_nickname }) => {
                        if (needs_nickname) {
                            setMember(m);
                            setStep('nickname');
                        } else {
                            finish(m);
                        }
                    }}
                />
            )}
            {(step === 'nickname' || step === 'edit') && (
                <NicknameStep
                    current={step === 'edit' ? member?.nickname : null}
                    onCancel={cancel}
                    onSaved={finish}
                />
            )}
        </MemberContext.Provider>
    );
}
