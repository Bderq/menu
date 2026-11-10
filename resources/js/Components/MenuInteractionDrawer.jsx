
import React, { useState, useEffect } from 'react';
import { motion, AnimatePresence } from 'framer-motion';
import { Filter, MessageSquare, Send, X, Check, Zap, AlertTriangle, Wheat, Egg, Milk, Bean, Nut, Droplets, Fish, HelpCircle, Leaf, Flame, FlaskConical, Flower, Music, ClipboardList, Target } from 'lucide-react';
import PollDrawerTab from './Polls/PollDrawerTab';
import { useSongVote, syncSongVotes, SongVoteRow } from './SongVote';
import MemberStrip from './Member/MemberStrip';
import { useMember } from './Member/MemberContext';

// Ses Ver üyelikle birlikte açılır: üyelik kapalıyken (MEMBERS_ENFORCE / test modu) sekme
// görünür kalır ama yazı alanı ve gönder butonu kilitli durur.

export default function MenuInteractionDrawer({ storeSlug, onFilterChange, venueName = "MEKAN", isOpen, onOpen, onClose, hasMusicPlaying = false, visitorId, initialTab = 'filters', reviewInteractionId = null, trackEvent, openSource = 'button', showDarts = false }) {
    const [activeTab, setActiveTab] = useState(initialTab); // 'filters' | 'feedback' | 'survey' | 'dart'

    useEffect(() => {
        if (isOpen && initialTab) {
            setActiveTab(initialTab);
        }
    }, [isOpen, initialTab]);

    // Analytics: fires once when the drawer opens (tab = whatever it opens on),
    // and again from each tab button's own click handler below — not from a
    // generic effect on `activeTab`, which would double-fire together with the
    // isOpen-driven initialTab sync effect above.
    useEffect(() => {
        if (isOpen) {
            trackEvent?.('drawer_open', null, null, { tab: initialTab || activeTab, source: openSource });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isOpen]);

    const switchTab = (tab) => {
        setActiveTab(tab);
        trackEvent?.('drawer_open', null, null, { tab, source: openSource });
    };
    const [isAllergensOpen, setIsAllergensOpen] = useState(false);
    const [filters, setFilters] = useState({
        vegan: false,
        vegetarian: false,
        glutenFree: false,
        // Allergens (Simplified)
        gluten: false,     // Gluten
        egg: false,        // Yumurta
        seafood: false,    // Deniz Ürünleri (Balık + Kabuklu + Yumuşakça)
        peanut: false,     // Yer fıstığı
        soy: false,        // Soya
        milk: false,       // Süt
        nut: false,        // Ağaç yemişleri
        celery: false,     // Kereviz
        mustard: false,    // Hardal
        sesame: false,     // Susam
        sulphite: false,   // Sülfat
        lupin: false,      // Lupin
    });

    const [feedback, setFeedback] = useState('');
    const [feedbackStatus, setFeedbackStatus] = useState('idle'); // idle, sending, success, short, limited, error
    const [isShaking, setIsShaking] = useState(false);

    const songVote = useSongVote(storeSlug);
    const { enabled: sesVerEnabled, member, requireMember, handleMemberError } = useMember();
    // Üye değilse Ses Ver formu yerine "Google ile giriş yap" butonu gelir; giriş kutusu ancak ona basınca açılır.
    const sesVerNeedsLogin = sesVerEnabled && !member?.nickname;
    const [track, setTrack] = useState(null);
    const [currentTimeMs, setCurrentTimeMs] = useState(0);

    const fetchTrack = async () => {
        if (!storeSlug) return;
        try {
            const response = await fetch(`/api/${storeSlug}/now-playing`);
            const data = await response.json();
            syncSongVotes(data);

            setTrack((prevTrack) => {
                if (!prevTrack || prevTrack.track !== data.track) {
                    // New track or first load
                    setCurrentTimeMs(data.progress_ms || 0);
                } else if (data.progress_ms) {
                    // Existing track: only sync if we've drifted by more than 15 seconds (e.g. user seeked)
                    setCurrentTimeMs((prevTime) => {
                        if (Math.abs(prevTime - data.progress_ms) > 15000) {
                            return data.progress_ms;
                        }
                        return prevTime; // Keep our smooth local timer
                    });
                }
                return data;
            });
        } catch (error) {
            console.error('Error fetching now playing:', error);
        }
    };

    useEffect(() => {
        if (!isOpen) return;
        fetchTrack();
        const interval = setInterval(fetchTrack, 10000);
        return () => clearInterval(interval);
    }, [isOpen]);

    // Internal 1s timer for counting seconds between server checks
    useEffect(() => {
        if (!isOpen || !track?.is_playing) return;

        const timer = setInterval(() => {
            setCurrentTimeMs((prev) => {
                const next = prev + 1000;
                // If it reached the end, fetch new one earlier (with a slight delay)
                if (track.duration_ms && next >= track.duration_ms) {
                    setTimeout(fetchTrack, 1000);
                    return track.duration_ms;
                }
                return next;
            });
        }, 1000);
        return () => clearInterval(timer);
    }, [isOpen, track?.track, track?.is_playing]);

    // Helper to format MS to MM:SS
    const formatTime = (ms) => {
        if (!ms || ms < 0) return '00:00';
        const totalSeconds = Math.floor(ms / 1000);
        const minutes = Math.floor(totalSeconds / 60);
        const seconds = Math.floor(totalSeconds % 60);
        return `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
    };

    const remainingTimeMs = track?.duration_ms ? Math.max(0, track.duration_ms - currentTimeMs) : 0;
    const progressPercent = track?.duration_ms ? Math.min(100, (currentTimeMs / track.duration_ms) * 100) : 0;

    const handleFilterToggle = (key) => {
        const newFilters = { ...filters, [key]: !filters[key] };
        setFilters(newFilters);
        onFilterChange(newFilters);
    };

    const handleFeedbackSubmit = (e) => {
        e.preventDefault();
        if (!sesVerEnabled) return;
        const cleanFeedback = feedback.trim();
        if (!cleanFeedback) return;

        // Client-side validation: min 10 characters
        if (cleanFeedback.length < 10) {
            setFeedbackStatus('short');
            setIsShaking(true);
            setTimeout(() => setIsShaking(false), 600);
            setTimeout(() => setFeedbackStatus('idle'), 2000);
            return;
        }

        requireMember(() => sendFeedback(feedback));
    };

    const sendFeedback = async (content) => {
        setFeedbackStatus('sending');

        try {
            const response = await fetch(`/api/${storeSlug}/message`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                },
                body: JSON.stringify({ 
                    content,
                    review_interaction_id: reviewInteractionId
                })
            });

            if (response.status === 201) {
                setFeedbackStatus('success');
                setFeedback('');
                setTimeout(() => setFeedbackStatus('idle'), 3000);
            } else if (response.status === 401 || response.status === 403) {
                setFeedbackStatus('idle');
                handleMemberError(response.status, await response.json().catch(() => null), () => sendFeedback(content));
            } else if (response.status === 429) {
                const data = await response.json();
                setFeedbackStatus('limited');
                // 3 saniye sonra butonu tekrar aktif et ama uyarıyı göstermeye devam et ya da statik bırak
                setTimeout(() => setFeedbackStatus('idle'), 5000);
            } else {
                setFeedbackStatus('error');
                setTimeout(() => setFeedbackStatus('idle'), 3000);
            }
        } catch (error) {
            console.error('Feedback error:', error);
            setFeedbackStatus('error');
            setTimeout(() => setFeedbackStatus('idle'), 3000);
        }
    };

    return (
        <>
            {/* FAB (Floating Action Button) */}
            <motion.button
                initial={{ scale: 0 }}
                animate={{ scale: 1 }}
                transition={{ duration: 0.3 }}
                whileHover={{ scale: 1.1 }}
                whileTap={{ scale: 0.9 }}
                onClick={onOpen}
                className="fixed bottom-[calc(1.5rem+var(--consent-h,0px))] right-[calc(var(--frame-gutter)+1.5rem)] z-50 w-16 h-16 bg-pub-gold border-4 border-pitch-black shadow-[8px_8px_0_0_rgba(0,0,0,1)] flex items-center justify-center rounded-none rotate-3 hover:rotate-0 transition-transform duration-300"
                aria-label="Menu Options"
            >
                <Zap className="w-8 h-8 text-pitch-black fill-current" />
            </motion.button>

            {/* Drawer Overlay */}
            <AnimatePresence>
                {isOpen && (
                    <>
                        {/* Full Screen Overlay (Backdrop) */}
                        <motion.div
                            initial={{ opacity: 0 }}
                            animate={{ opacity: 1 }}
                            exit={{ opacity: 0 }}
                            onClick={onClose}
                            className="fixed inset-0 bg-pitch-black/60 cursor-pointer"
                            style={{ zIndex: 140 }}
                        />

                        {/* Right 85% Drawer Container */}
                        <motion.div
                            initial={{ x: '100%' }}
                            animate={{ x: 0 }}
                            exit={{ x: '100%' }}
                            transition={{ type: 'spring', damping: 25, stiffness: 200 }}
                            className="fixed top-0 right-[var(--frame-gutter)] h-full w-[calc(min(100%,var(--frame-w))*0.85)] flex"
                            style={{ zIndex: 150 }}
                        >
                            <div className="relative w-full h-full filter drop-shadow-[-10px_0_20px_rgba(0,0,0,0.5)]">
                                {/* LAYER 1: The Black Ripped Border (Behind) */}
                                <div
                                    className="absolute inset-0 bg-pitch-black w-full h-full"
                                    style={{
                                        clipPath: 'polygon(2% 0, 100% 0, 100% 100%, 0% 100%, 3% 98%, 1% 95%, 4% 94%, 1% 91%, 4% 89%, 0% 86%, 4% 84%, 1% 81%, 3% 78%, 0% 77%, 4% 74%, 2% 71%, 0% 69%, 3% 66%, 1% 63%, 4% 61%, 0% 58%, 3% 55%, 1% 52%, 4% 50%, 0% 47%, 3% 44%, 1% 41%, 4% 39%, 0% 36%, 3% 33%, 1% 30%, 4% 28%, 0% 25%, 3% 23%, 1% 20%, 4% 17%, 0% 14%, 3% 11%, 1% 9%, 4% 6%, 0% 3%, 3% 0)'
                                    }}
                                />

                                {/* LAYER 2: The White Content (Front) */}
                                <div
                                    className="absolute inset-0 bg-off-white w-full h-full flex flex-col"
                                    style={{
                                        // Slightly different clip-path or inset to reveal black border
                                        clipPath: 'polygon(3% 0, 100% 0, 100% 100%, 1% 100%, 4% 98%, 2% 95%, 5% 94%, 2% 91%, 5% 89%, 1% 86%, 5% 84%, 2% 81%, 4% 78%, 1% 77%, 5% 74%, 3% 71%, 1% 69%, 4% 66%, 2% 63%, 5% 61%, 1% 58%, 4% 55%, 2% 52%, 5% 50%, 1% 47%, 4% 44%, 2% 41%, 5% 39%, 1% 36%, 4% 33%, 2% 30%, 5% 28%, 1% 25%, 4% 23%, 2% 20%, 5% 17%, 1% 14%, 4% 11%, 2% 9%, 5% 6%, 1% 3%, 4% 0)',
                                        left: '4px' // Inset to show black border
                                    }}
                                >
                                    {/* Static Noise Overlay */}
                                    <div className="absolute inset-0 pointer-events-none opacity-[0.08]"
                                        style={{ backgroundImage: `url("data:image/svg+xml,%3Csvg viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='noiseFilter'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.65' numOctaves='3' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23noiseFilter)'/%3E%3C/svg%3E")` }}
                                    />

                                    {/* Header - MTV Style Widget */}
                                    <div
                                        onClick={onClose}
                                        className="bg-pitch-black p-4 pl-5 flex flex-col relative overflow-hidden shrink-0 border-b-4 border-white rotate-1 scale-[1.02] -mx-1 -mt-1 shadow-xl z-20 cursor-pointer group hover:bg-black/95 transition-colors"
                                    >
                                        <div className="w-full flex items-center gap-3">
                                        {/* Album Art Placeholder - Ultra Compact */}
                                        <div className="w-14 h-14 shrink-0 bg-pub-gold border-4 border-white flex items-center justify-center shadow-[3px_3px_0_0_rgba(255,255,255,0.5)] overflow-hidden">
                                            {track?.image ? (
                                                <img src={track.image} alt="Art" className="w-full h-full object-cover" />
                                            ) : (
                                                <Music size={24} strokeWidth={2.5} className="text-pitch-black" />
                                            )}
                                        </div>

                                        {/* Text Info */}
                                        <div className="flex-1 min-w-0 flex flex-col justify-center h-full">
                                            <h2 className="text-pub-gold font-heading text-xl uppercase tracking-tighter leading-none mb-1 drop-shadow-[2px_2px_0_rgba(255,255,255,0.2)] break-words line-clamp-2">
                                                {track?.artist || 'VENUE RADIO'}
                                            </h2>
                                            <div className="flex w-full">
                                                <div className="bg-white text-pitch-black px-1.5 py-0.5 font-mono text-[8px] font-bold uppercase tracking-widest mb-1 transform -skew-x-6 border-b-2 border-r-2 border-gray-400 truncate max-w-full">
                                                    {track?.track || 'STAY TUNED'}
                                                </div>
                                            </div>
                                            {/* MTV Style Metadata line / Updated with Progress & Countdown */}
                                            <div className="w-full flex items-center gap-3 text-white font-mono text-[8px] mt-1">
                                                <div className="flex items-center gap-1.5 shrink-0">
                                                    <span className="border border-white/30 px-1 rounded-[1px] opacity-50">HD</span>
                                                    <span className="tracking-widest flex items-center gap-1">
                                                        {track?.is_playing && <motion.span animate={{ opacity: [1, 0.4, 1] }} transition={{ repeat: Infinity, duration: 1.5 }} className="w-1.5 h-1.5 bg-red-500 rounded-full inline-block" />}
                                                        {track?.is_playing ? 'LIVE' : 'STEREO'}
                                                    </span>
                                                </div>
                                                
                                                {/* Progress Bar */}
                                                <div className="flex-1 h-0.5 bg-white/20 relative rounded-full overflow-hidden">
                                                    <motion.div 
                                                        className="absolute left-0 top-0 h-full bg-white opacity-60"
                                                        style={{ width: `${progressPercent}%` }}
                                                        transition={{ type: 'tween', duration: 1 }}
                                                    />
                                                </div>
                                                
                                                {/* Countdown Timer */}
                                                <span className="tabular-nums opacity-80 min-w-[30px] text-right">
                                                    {formatTime(remainingTimeMs)}
                                                </span>
                                            </div>
                                        </div>

                                        </div>

                                        {/* Şarkıyı Ses Ver'den isteyen üyenin rumuzu */}
                                        {track?.is_playing && track?.requested_by && (
                                            <div className="mt-2 self-start bg-pub-gold text-pitch-black px-2 py-0.5 font-mono text-[10px] font-bold -rotate-1 border-2 border-white truncate max-w-full">
                                                🎤 {track.requested_by_me ? 'Senin isteğin çalıyor' : <>Bu şarkıyı <b>{track.requested_by}</b> istedi</>}
                                            </div>
                                        )}

                                        {/* Şarkıya 👍/👎 — başlığa dokunmak çekmeceyi kapattığı için satır tıklamayı yutar */}
                                        {track?.is_playing && track?.track_key && <SongVoteRow vote={songVote} />}

                                        {/* Close Icon (Subtle) */}
                                        <div className="absolute top-2 right-2 text-white/20 group-hover:text-white transition-colors">
                                            <X size={16} />
                                        </div>
                                    </div>

                                    {/* Tabs */}
                                    <div className="flex border-b-8 border-pitch-black shrink-0 bg-pitch-black gap-1 p-1 pl-4 sm:pl-6 overflow-hidden">
                                        <button
                                            onClick={() => switchTab('filters')}
                                            className={`flex-1 py-3 font-heading text-base sm:text-lg uppercase tracking-tight flex items-center justify-center gap-1.5 transition-all clip-path-slant
                                            ${activeTab === 'filters' ? 'bg-pub-gold text-pitch-black -rotate-1 translate-y-1' : 'bg-white text-pitch-black/50 hover:bg-gray-200 rotate-0'}`}
                                            style={{ clipPath: 'polygon(5% 0, 100% 0, 95% 100%, 0% 100%)' }}
                                        >
                                            <Filter size={20} strokeWidth={2.5} /> Filtre
                                        </button>
                                        <button
                                            onClick={() => switchTab('feedback')}
                                            className={`flex-1 py-3 font-heading text-base sm:text-lg uppercase tracking-tight flex items-center justify-center gap-1.5 transition-all clip-path-slant
                                            ${activeTab === 'feedback' ? 'bg-pub-gold text-pitch-black rotate-1 translate-y-1' : 'bg-white text-pitch-black/50 hover:bg-gray-200 rotate-0'}`}
                                            style={{ clipPath: 'polygon(5% 0, 100% 0, 95% 100%, 0% 100%)' }}
                                        >
                                            <MessageSquare size={20} strokeWidth={2.5} /> Ses Ver
                                        </button>
                                        {showDarts ? (
                                            <button
                                                onClick={() => switchTab('dart')}
                                                className={`flex-1 py-3 font-heading text-base sm:text-lg uppercase tracking-tight flex items-center justify-center gap-1.5 transition-all clip-path-slant
                                                ${activeTab === 'dart' ? 'bg-pub-gold text-pitch-black rotate-1 translate-y-1' : 'bg-white text-pitch-black/50 hover:bg-gray-200 rotate-0'}`}
                                                style={{ clipPath: 'polygon(5% 0, 100% 0, 95% 100%, 0% 100%)' }}
                                            >
                                                <Target size={18} strokeWidth={2.5} /> Dart
                                            </button>
                                        ) : (
                                            <button
                                                onClick={() => switchTab('survey')}
                                                className={`flex-1 py-3 font-heading text-base sm:text-lg uppercase tracking-tight flex items-center justify-center gap-1.5 transition-all clip-path-slant
                                                ${activeTab === 'survey' ? 'bg-pub-gold text-pitch-black rotate-1 translate-y-1' : 'bg-white text-pitch-black/50 hover:bg-gray-200 rotate-0'}`}
                                                style={{ clipPath: 'polygon(5% 0, 100% 0, 95% 100%, 0% 100%)' }}
                                            >
                                                <ClipboardList size={18} strokeWidth={2.5} /> Anket
                                            </button>
                                        )}
                                    </div>

                                    <MemberStrip />

                                    {/* Content Area */}
                                    <div className="flex-1 overflow-y-auto p-6 pl-10 relative">
                                        <AnimatePresence mode="wait">
                                            {activeTab === 'filters' ? (
                                                <motion.div
                                                    key="filters"
                                                    initial={{ opacity: 0, x: 20 }}
                                                    animate={{ opacity: 1, x: 0 }}
                                                    exit={{ opacity: 0, x: -20 }}
                                                    className="space-y-6"
                                                >
                                                    <div className="bg-black text-white p-2 -rotate-1 inline-block mb-4 font-mono text-xs uppercase tracking-widest border-2 border-pub-gold">
                                                        Diyetini Seç
                                                    </div>

                                                    {/* Filter Toggles - Brutalist Checkboxes */}
                                                    {[
                                                        { key: 'vegan', label: 'Vegan', desc: 'Sadece bitki. %100 Doğa.' },
                                                        { key: 'vegetarian', label: 'Vejetaryen', desc: 'Et yok. Lezzet var.' },
                                                        { key: 'glutenFree', label: 'Glutensiz', desc: 'Buğdaya savaş açtık.' }
                                                    ].map((item, i) => (
                                                        <div
                                                            key={item.key}
                                                            onClick={() => handleFilterToggle(item.key)}
                                                            className={`cursor-pointer group relative border-4 border-pitch-black p-5 transition-all duration-200
                                                            ${filters[item.key]
                                                                    ? 'bg-pitch-black text-pub-gold shadow-[8px_8px_0_0_var(--color-pub-gold)] -translate-y-1'
                                                                    : 'bg-white text-pitch-black shadow-[8px_8px_0_0_#000] hover:-translate-y-1 hover:shadow-[10px_10px_0_0_#000] hover:bg-gray-50'
                                                                }`}
                                                            style={{ transform: `rotate(${i % 2 === 0 ? '1deg' : '-1deg'})` }}
                                                        >
                                                            <div className="flex items-center justify-between relative z-10 w-full">
                                                                <div className="flex-1 mr-4">
                                                                    <h3 className="font-heading text-xl sm:text-2xl md:text-3xl uppercase tracking-tight leading-none break-words">
                                                                        {item.label}
                                                                    </h3>
                                                                    <p className={`font-mono text-xs mt-1 ${filters[item.key] ? 'text-white/80' : 'text-pitch-black/60'}`}>
                                                                        {item.desc}
                                                                    </p>
                                                                </div>
                                                                <div className={`w-10 h-10 border-4 flex shrink-0 items-center justify-center transition-colors
                                                                    ${filters[item.key] ? 'border-pub-gold bg-pub-gold text-pitch-black' : 'border-pitch-black bg-white'}`}>
                                                                    {filters[item.key] && <Check size={28} strokeWidth={4} />}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    ))}

                                                    {/* HAZARD ZONE - Allergens */}
                                                    <div className="mt-8 border-t-4 border-pitch-black pt-8">
                                                        <button
                                                            onClick={() => setIsAllergensOpen(!isAllergensOpen)}
                                                            className="w-full bg-[#FFD700] border-4 border-pitch-black p-4 flex items-center justify-center shadow-[8px_8px_0_0_#000] active:translate-y-1 active:shadow-none transition-all relative overflow-hidden group"
                                                        >
                                                            {/* Hazard Stripes Pattern */}
                                                            <div className="absolute inset-0 opacity-10"
                                                                style={{ backgroundImage: 'repeating-linear-gradient(45deg, #000, #000 10px, #FFD700 10px, #FFD700 20px)' }}
                                                            />

                                                            <div className="flex items-center gap-3 relative z-10 text-pitch-black">
                                                                <AlertTriangle size={32} strokeWidth={3} />
                                                                <div className="text-left leading-none">
                                                                    <div className="font-heading text-xl uppercase">ALERJEN PROTOKOLÜ</div>
                                                                </div>
                                                            </div>
                                                            <div className={`transform transition-transform duration-300 absolute right-4 z-10 ${isAllergensOpen ? 'rotate-180' : ''}`}>
                                                                <div className="bg-black text-[#FFD700] p-1">
                                                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="square" strokeLinejoin="miter"><path d="M6 9l6 6 6-6" /></svg>
                                                                </div>
                                                            </div>
                                                        </button>

                                                        <AnimatePresence>
                                                            {isAllergensOpen && (
                                                                <motion.div
                                                                    initial={{ height: 0, opacity: 0 }}
                                                                    animate={{ height: 'auto', opacity: 1 }}
                                                                    exit={{ height: 0, opacity: 0 }}
                                                                    className="overflow-hidden"
                                                                >
                                                                    <div className="pt-4 grid grid-cols-2 gap-3">
                                                                        {[
                                                                            { key: 'gluten', label: 'Gluten', Icon: Wheat },
                                                                            { key: 'egg', label: 'Yumurta', Icon: Egg },
                                                                            { key: 'seafood', label: 'Deniz Ürün.', Icon: Fish },
                                                                            { key: 'peanut', label: 'Yer Fıstığı', Icon: Nut },
                                                                            { key: 'soy', label: 'Soya', Icon: Bean },
                                                                            { key: 'milk', label: 'Süt', Icon: Milk },
                                                                            { key: 'nut', label: 'Kuruyemiş', Icon: Nut },
                                                                            { key: 'celery', label: 'Kereviz', Icon: Leaf },
                                                                            { key: 'mustard', label: 'Hardal', Icon: Flame },
                                                                            { key: 'sesame', label: 'Susam', Icon: Droplets },
                                                                            { key: 'sulphite', label: 'Sülfat', Icon: FlaskConical },
                                                                            { key: 'lupin', label: 'Lupin', Icon: Flower }
                                                                        ].map((allergen) => (
                                                                            <div
                                                                                key={allergen.key}
                                                                                onClick={() => handleFilterToggle(allergen.key)}
                                                                                className={`border-4 border-pitch-black p-3 cursor-pointer flex flex-col justify-center items-center transition-all aspect-square
                                                                                ${filters[allergen.key] ? 'bg-red-600 text-white' : 'bg-white text-pitch-black hover:bg-gray-100'}`}
                                                                            >
                                                                                <div className="flex flex-col items-center text-center gap-2">
                                                                                    <allergen.Icon size={36} strokeWidth={2} className="opacity-100" />
                                                                                    <span className="font-heading uppercase text-lg leading-none">{allergen.label}</span>
                                                                                </div>
                                                                            </div>
                                                                        ))}
                                                                    </div>
                                                                </motion.div>
                                                            )}
                                                        </AnimatePresence>
                                                    </div>

                                                </motion.div>
                                            ) : activeTab === 'dart' && showDarts ? (
                                                <motion.div
                                                    key="dart"
                                                    initial={{ opacity: 0, x: 20 }}
                                                    animate={{ opacity: 1, x: 0 }}
                                                    exit={{ opacity: 0, x: -20 }}
                                                    className="space-y-6"
                                                >
                                                    <div className="bg-white border-4 border-pitch-black p-6 shadow-[8px_8px_0_0_#ffb000] -rotate-1">
                                                        <h3 className="font-heading text-3xl uppercase mb-2 leading-none">Dart</h3>
                                                        <p className="font-mono text-xs text-pitch-black/70 font-bold leading-relaxed">
                                                            Oda kur, kodu arkadaşlarına ver. Herkes kendi telefonundan okunu girer, skoru ve istatistiği biz tutarız.
                                                        </p>
                                                    </div>
                                                    <a
                                                        href={`/${storeSlug}/dart`}
                                                        className="block text-center bg-pub-gold border-4 border-pitch-black shadow-[5px_5px_0_0_#000] py-5 font-heading text-2xl uppercase text-pitch-black active:translate-x-[3px] active:translate-y-[3px] active:shadow-none"
                                                    >
                                                        Dart oyna
                                                    </a>
                                                </motion.div>
                                            ) : activeTab === 'survey' ? (
                                                <motion.div
                                                    key="survey"
                                                    initial={{ opacity: 0, x: 20 }}
                                                    animate={{ opacity: 1, x: 0 }}
                                                    exit={{ opacity: 0, x: -20 }}
                                                >
                                                    <PollDrawerTab 
                                                        storeSlug={storeSlug} 
                                                        visitorId={visitorId} 
                                                    />
                                                </motion.div>
                                            ) : (
                                                <motion.div
                                                    key="feedback"
                                                    initial={{ opacity: 0, x: 20 }}
                                                    animate={{ opacity: 1, x: 0 }}
                                                    exit={{ opacity: 0, x: -20 }}
                                                    className="h-full flex flex-col"
                                                >
                                                    <div className="bg-white border-4 border-pitch-black p-6 shadow-[8px_8px_0_0_#ff0000] mb-8 rotate-1">
                                                        <h3 className="font-heading text-3xl uppercase mb-2 leading-none">Ses Ver</h3>
                                                        <p className="font-mono text-xs text-pitch-black/70 font-bold">
                                                            Müzik, Ortam, Yemek? Yüksek sesle söyle.
                                                        </p>
                                                    </div>

                                                    {!sesVerEnabled && (
                                                        <div role="status" className="bg-pitch-black text-pub-gold border-4 border-pub-gold p-3 mb-6 -rotate-1 flex items-center gap-3 shadow-[4px_4px_0_0_#000]">
                                                            <AlertTriangle size={22} strokeWidth={2.5} className="shrink-0" />
                                                            <p className="font-mono text-xs font-bold leading-snug">
                                                                Yakında daha iyi çalışacak. Biraz güncelleme yapmamız gerekiyor.
                                                            </p>
                                                        </div>
                                                    )}

                                                    {sesVerNeedsLogin ? (
                                                        <div className="flex flex-col gap-4">
                                                            <p className="font-mono text-sm font-bold leading-snug">
                                                                Ses vermek için bir kere giriş yapman yeterli. Burada herkes seni seçtiğin rumuzla tanır.
                                                            </p>
                                                            <button
                                                                type="button"
                                                                onClick={() => requireMember()}
                                                                className="w-full py-5 font-heading text-2xl uppercase border-4 border-pitch-black shadow-[8px_8px_0_0_#000] bg-pub-gold text-pitch-black flex items-center justify-center gap-3 active:translate-y-2 active:shadow-none"
                                                            >
                                                                <svg width="24" height="24" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.7 1.2 9.2 3.6l6.9-6.9C35.9 2.4 30.4 0 24 0 14.6 0 6.6 5.4 2.7 13.3l8 6.2C12.6 13.6 17.8 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.7 6c4.5-4.2 6.9-10.3 6.9-17.7z"/><path fill="#FBBC05" d="M10.7 28.5c-.5-1.4-.8-2.9-.8-4.5s.3-3.1.8-4.5l-8-6.2C1 16.6 0 20.2 0 24s1 7.4 2.7 10.7l8-6.2z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.7-6c-2.1 1.4-4.9 2.3-8.2 2.3-6.2 0-11.4-4.1-13.3-9.8l-8 6.2C6.6 42.6 14.6 48 24 48z"/></svg>
                                                                Google ile giriş yap
                                                            </button>
                                                        </div>
                                                    ) : (
                                                    <form onSubmit={handleFeedbackSubmit} className="flex flex-col gap-6 flex-1">
                                                        <motion.div 
                                                            className="relative"
                                                            animate={isShaking ? { x: [-8, 8, -8, 8, -6, 6, 0] } : { x: 0 }}
                                                            transition={{ duration: 0.5 }}
                                                        >
                                                            <div className="absolute top-0 left-0 w-full h-full bg-pitch-black translate-x-2 translate-y-2"></div>
                                                            <textarea
                                                                value={feedback}
                                                                onChange={(e) => setFeedback(e.target.value)}
                                                                placeholder={sesVerEnabled ? 'Haykır buraya...' : 'Şimdilik kapalı...'}
                                                                disabled={!sesVerEnabled}
                                                                className="w-full h-48 bg-white border-4 border-pitch-black p-4 font-mono text-lg focus:outline-none relative z-10 placeholder:text-gray-400 focus:bg-yellow-50 disabled:bg-gray-200 disabled:cursor-not-allowed"
                                                                required
                                                            />
                                                        </motion.div>

                                                        <button
                                                            type="submit"
                                                            disabled={!sesVerEnabled || feedbackStatus !== 'idle'}
                                                            className={`w-full py-5 font-heading text-2xl uppercase border-4 border-pitch-black shadow-[8px_8px_0_0_#000] flex items-center justify-center gap-3 transition-all active:translate-y-2 active:shadow-none hover:-translate-y-1 hover:shadow-[10px_10px_0_0_#000]
                                                            ${feedbackStatus === 'success' ? 'bg-green-500 text-white' : 
                                                              feedbackStatus === 'short' ? 'bg-red-500 text-white' :
                                                              feedbackStatus === 'limited' ? 'bg-orange-500 text-white' :
                                                              feedbackStatus === 'error' ? 'bg-red-500 text-white' :
                                                              !sesVerEnabled ? 'bg-gray-300 text-pitch-black/50 cursor-not-allowed' :
                                                              'bg-pub-gold text-pitch-black'}`}
                                                         >
                                                            {feedbackStatus === 'idle' && (sesVerEnabled
                                                                ? <><Send size={24} strokeWidth={3} /> Yolla Gelsin</>
                                                                : 'Şimdilik kapalı')}
                                                            {feedbackStatus === 'sending' && "..."}
                                                            {feedbackStatus === 'short' && <><AlertTriangle size={24} /> EN AZ 10 HARF YAZ!</>}
                                                            {feedbackStatus === 'success' && <><Check size={24} /> İletildi!</>}
                                                            {feedbackStatus === 'limited' && "LİMİTİN DOLDU"}
                                                            {feedbackStatus === 'error' && "HATA OLUŞTU"}
                                                        </button>
                                                    </form>
                                                    )}
                                                </motion.div>
                                            )}
                                        </AnimatePresence>
                                    </div>
                                </div>
                            </div>
                        </motion.div>
                    </>
                )}
            </AnimatePresence>
        </>
    );
}
