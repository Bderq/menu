import React from 'react';

const NOTICE = 'Tütün Mamülleri Parakende Satış Fiyatı Üzerinden Satılmaktadır.';

// Alttan sürekli akan bilgi şeridi. İçerik iki kez basılır, -50% kaydırma dikişsiz döngü verir.
export default function TobaccoNoticeBar() {
    const items = Array.from({ length: 6 });

    return (
        <div className="fixed bottom-0 inset-x-0 z-40 h-7 bg-pitch-black border-t-2 border-pub-gold overflow-hidden pointer-events-none">
            <div className="tobacco-marquee flex w-max h-full items-center whitespace-nowrap">
                {[0, 1].map((copy) => (
                    <div key={copy} className="flex shrink-0 items-center" aria-hidden={copy === 1}>
                        {items.map((_, i) => (
                            <span key={i} className="font-mono text-[11px] font-bold uppercase tracking-wide text-white px-6">
                                {NOTICE}
                                <span className="text-pub-gold pl-12">●</span>
                            </span>
                        ))}
                    </div>
                ))}
            </div>
        </div>
    );
}
