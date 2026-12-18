import { PropsWithChildren } from 'react';
import { X } from 'lucide-react';
import { clsx } from 'clsx';

type ButtonVariant = 'primary' | 'soft' | 'ghost' | 'danger';

export const Button = ({ children, variant = 'primary', small = false, ...props }: PropsWithChildren<React.ButtonHTMLAttributes<HTMLButtonElement> & { variant?: ButtonVariant; small?: boolean }>) =>
    <button {...props} className={clsx('btn', `btn-${variant}`, small && 'btn-sm', props.className)}>{children}</button>;

export const Card = ({ children, className = '', style }: PropsWithChildren<{ className?: string; style?: React.CSSProperties }>) => <div style={style} className={`card ${className}`}>{children}</div>;

function todayInBaghdad(): string {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Baghdad', year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(new Date());
    const value = Object.fromEntries(parts.map(part => [part.type, part.value]));
    return `${value.year}-${value.month}-${value.day}`;
}

export const Input = (props: React.InputHTMLAttributes<HTMLInputElement>) => {
    const automaticDate = props.type === 'date' && props.value === undefined && props.defaultValue === undefined
        ? todayInBaghdad()
        : props.defaultValue;
    return <input {...props} defaultValue={automaticDate} className={clsx('input', props.className)}/>;
};
export const Select = (props: React.SelectHTMLAttributes<HTMLSelectElement>) => <select {...props} className={clsx('input', props.className)}/>;
export const Field = ({ label, children }: PropsWithChildren<{ label: string }>) => <label className="block"><span className="field-label">{label}</span>{children}</label>;

export function Modal({ open, onClose, title, children, wide = false }: PropsWithChildren<{ open: boolean; onClose: () => void; title: string; wide?: boolean }>) {
    if (!open) return null;
    return <div className="scrim" role="dialog" aria-modal="true">
        <div className={clsx('modal', wide ? 'max-w-[1500px]' : 'max-w-2xl')}>
            <div className="modal-head"><h2 className="modal-title">{title}</h2><button type="button" className="ibtn" onClick={onClose} aria-label="إغلاق النافذة"><X size={20}/></button></div>
            {children}
        </div>
    </div>;
}

const tones = ['mono-t0', 'mono-t1', 'mono-t2', 'mono-t3', 'mono-t4', 'mono-t5'];

/** Initials tile; the tone is derived from the name so a record keeps its colour. */
export function Mono({ name, round = false }: { name: string; round?: boolean }) {
    const words = name.trim().split(/\s+/);
    const initials = (words.length > 1 ? words[0][0] + words[1][0] : name.trim().slice(0, 2)).toUpperCase();
    const tone = tones[[...name].reduce((sum, char) => sum + char.charCodeAt(0), 0) % tones.length];
    return <span className={clsx('mono', tone, round && 'mono-round')} aria-hidden="true">{initials}</span>;
}

/** KPI tile: small muted label over a large figure, with a tonal icon. */
export function Stat({ label, value, icon, tone = 0 }: { label: string; value: React.ReactNode; icon?: React.ReactNode; tone?: number }) {
    return <Card className="flex items-center justify-between gap-3 p-5">
        <div className="min-w-0">
            <p className="text-xs font-medium text-slate-500 dark:text-slate-400">{label}</p>
            <p className="mt-1 truncate text-[22px] font-semibold leading-tight text-slate-900 dark:text-white">{value}</p>
        </div>
        {icon && <span className={`mono mono-t${tone}`}>{icon}</span>}
    </Card>;
}

export const money = (value: string | number) => new Intl.NumberFormat('en-US', {
    style: 'currency', currency: 'USD', minimumFractionDigits: 0, maximumFractionDigits: 2,
}).format(Number(value || 0));
export const formatDate = (value?: string | null) => {
    if (!value) return '—';
    const match = value.slice(0, 10).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return match ? `${match[3]}/${match[2]}/${match[1]}` : value;
};
export const formatPhone = (value?: string | null) => value ? value.replace(/[\s().-]+/g, '') : '—';
