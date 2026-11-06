import React from 'react';

// Menünün sert-kontur dili: kalın siyah çerçeve, blur'suz gölge, altın/siyah.
export function Box({ className = '', children, ...rest }) {
    return (
        <div className={`bg-white border-4 border-pitch-black shadow-[6px_6px_0_0_#000] p-4 flex flex-col gap-3 min-w-0 ${className}`} {...rest}>
            {children}
        </div>
    );
}

export function Title({ children, className = '' }) {
    return <h2 className={`font-heading uppercase leading-none tracking-tight text-[22px] ${className}`}>{children}</h2>;
}

export function Label({ children, className = '' }) {
    return <div className={`font-mono text-[11px] font-bold uppercase tracking-widest text-pitch-black/60 ${className}`}>{children}</div>;
}

export function Note({ children, className = '' }) {
    return <p className={`font-mono text-xs leading-relaxed text-pitch-black/70 ${className}`}>{children}</p>;
}

export function Btn({ variant = 'gold', size = 'md', className = '', ...rest }) {
    const tone = variant === 'gold' ? 'bg-pub-gold' : 'bg-white';
    const pad = size === 'big' ? 'py-5 text-2xl w-full' : size === 'sm' ? 'py-3 px-4 text-[15px]' : 'py-4 px-4 text-lg';
    const shadow = size === 'sm' ? 'shadow-[3px_3px_0_0_#000]' : 'shadow-[5px_5px_0_0_#000]';
    return (
        <button
            type="button"
            className={`border-4 border-pitch-black ${tone} ${shadow} ${pad} font-heading uppercase text-pitch-black active:translate-x-[3px] active:translate-y-[3px] active:shadow-none disabled:opacity-40 disabled:cursor-not-allowed disabled:active:translate-x-0 disabled:active:translate-y-0 disabled:active:shadow-[5px_5px_0_0_#000] focus-visible:outline focus-visible:outline-4 focus-visible:outline-offset-2 focus-visible:outline-pub-gold ${className}`}
            {...rest}
        />
    );
}

export function Badge({ member, dark = false }) {
    const tone = member
        ? (dark ? 'bg-pitch-black text-pub-gold border-pitch-black' : 'bg-pub-gold border-pitch-black')
        : 'bg-white text-pitch-black/60 border-pitch-black/50';
    return (
        <span className={`font-mono text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 border-2 whitespace-nowrap ${tone}`}>
            {member ? 'Üye' : 'Misafir'}
        </span>
    );
}

export function TextInput({ className = '', ...rest }) {
    return (
        <input
            className={`w-full border-[3px] border-pitch-black bg-white p-3 font-mono font-bold text-base focus-visible:outline focus-visible:outline-4 focus-visible:outline-offset-2 focus-visible:outline-pub-gold ${className}`}
            {...rest}
        />
    );
}

export function Seg({ options, value, onChange, disabled = false }) {
    return (
        <div className="flex gap-1.5">
            {options.map((o) => (
                <button
                    key={String(o.value)}
                    type="button"
                    disabled={disabled}
                    aria-pressed={value === o.value}
                    onClick={() => onChange(o.value)}
                    className={`flex-1 py-3 border-[3px] border-pitch-black font-heading text-lg uppercase disabled:opacity-60 ${value === o.value ? 'bg-pitch-black text-pub-gold' : 'bg-white text-pitch-black'}`}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

export function ErrorLine({ children }) {
    if (!children) return <div className="min-h-4" />;
    return <div role="status" className="font-mono text-xs font-bold text-red-600">{children}</div>;
}
