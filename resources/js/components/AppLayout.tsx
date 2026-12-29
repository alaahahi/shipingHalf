import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, BookOpen, Boxes, Car, ChevronDown, CircleDollarSign, Container, FileBarChart, Gauge, LogOut, MapPin, Moon, MoreHorizontal, PackageOpen, ReceiptText, Search, Settings, ShoppingCart, Sun, Truck, UserCog, Users, Warehouse, X } from 'lucide-react';
import { PropsWithChildren, useEffect, useRef, useState } from 'react';
import { clsx } from 'clsx';
import PageGuide from './PageGuide';
import { useLocale } from './Locale';

import { Activity } from 'lucide-react';

const primaryItems = [
    ['الرئيسية', '/', Gauge], ['المشتريات', '/purchases', PackageOpen], ['المبيعات', '/sales', ShoppingCart],
    ['السيارات', '/vehicles', Car], ['التجار', '/traders', Users], ['الحاويات', '/containers', Container],
] as const;
const moreItems = [
    ['الكراجات', '/garages', Warehouse], ['النقل البري', '/road-shipments', Truck], ['المصاريف والغرامات', '/expenses', ReceiptText],
    ['المحاسبة', '/accounting', CircleDollarSign], ['دفتر الحسابات', '/ledger', BookOpen],
    ['التقارير', '/reports', FileBarChart], ['نشاط التتبّع', '/tracking-activity', Activity], ['المستخدمون', '/users', UserCog], ['الإعدادات', '/settings', Settings],
] as const;
const items = [...primaryItems, ...moreItems];

// The layout is re-created on every visit; remembering the last position lets the rail pill slide.
let lastRailIndex = -1;

type Props = PropsWithChildren<{
    title: string;
    description?: string;
    action?: React.ReactNode;
    /** Wide tables: drop the side column and let the panel use the whole viewport. */
    fullWidth?: boolean;
    /** Replaces the default content of the side column. */
    aside?: React.ReactNode;
}>;

export default function AppLayout({ children, title, description, action, fullWidth = false, aside }: Props) {
    const { url, props } = usePage<{ flash?: { success?: string }; branding?: { app_name?: string; logo_url?: string | null }; auth?: { user: { name: string; email: string } | null } }>();
    const appName = props.branding?.app_name || 'هاف أوتو';
    const user = props.auth?.user;
    const [menu, setMenu] = useState<'me' | 'more' | null>(null);
    const [dark, setDark] = useState(() => typeof document !== 'undefined' && document.documentElement.classList.contains('dark'));
    const [toast, setToast] = useState(props.flash?.success ?? '');
    const meRef = useRef<HTMLDivElement>(null);
    const { locale, setLocale } = useLocale();

    const path = url.split('?')[0];
    const active = (href: string) => href === '/' ? path === '/' : path.startsWith(href);
    const activeIndex = items.findIndex(([, href]) => active(href));
    const [railIndex, setRailIndex] = useState(lastRailIndex < 0 ? activeIndex : lastRailIndex);

    useEffect(() => setMenu(null), [path]);

    useEffect(() => {
        lastRailIndex = activeIndex;
        const frame = requestAnimationFrame(() => setRailIndex(activeIndex));
        return () => cancelAnimationFrame(frame);
    }, [activeIndex]);

    useEffect(() => {
        const close = (event: MouseEvent) => !meRef.current?.contains(event.target as Node) && setMenu(current => current === 'me' ? null : current);
        document.addEventListener('mousedown', close);
        return () => document.removeEventListener('mousedown', close);
    }, []);

    useEffect(() => {
        setToast(props.flash?.success ?? '');
        if (!props.flash?.success) return;
        const timer = window.setTimeout(() => setToast(''), 6000);
        return () => window.clearTimeout(timer);
    }, [props.flash]);

    const toggleDark = () => {
        const next = !dark;
        setDark(next);
        document.documentElement.classList.toggle('dark', next);
        localStorage.setItem('theme', next ? 'dark' : 'light');
    };

    return <><Head title={`${title} - ${appName}`}/>
        <div className={clsx('stage', fullWidth && 'stage-wide')}>
            <div className={clsx('panel', !fullWidth && 'panel-split')}>
                <header className="tools">
                    <div className="tools-lead">
                        <Link href="/" className="brand">
                            <span className="brand-mark">{props.branding?.logo_url ? <img src={props.branding.logo_url} alt={`شعار ${appName}`}/> : <Boxes size={20}/>}</span>
                            <span className="truncate">{appName}</span>
                        </Link>
                        <span className="crumb">{items[activeIndex]?.[0] ?? title}</span>
                    </div>
                    <div className="tools-row">
                        <Link href="/?search=1" className="tool tools-search" title="بحث"><Search size={18}/></Link>
                        <button type="button" onClick={() => setLocale(locale === 'ar' ? 'en' : 'ar')} className="tool" title={locale === 'ar' ? 'English' : 'العربية'}>{locale === 'ar' ? 'EN' : 'AR'}</button>
                        <button type="button" onClick={toggleDark} title={dark ? 'الوضع النهاري' : 'الوضع الليلي'} className="tool">{dark ? <Sun size={18}/> : <Moon size={18}/>}</button>
                        <Link href="/settings" className="tool" title="الإعدادات" aria-current={active('/settings') ? 'page' : undefined}><Settings size={18}/></Link>
                        {user && <div ref={meRef} className="relative">
                            <button type="button" className="me" onClick={() => setMenu(menu === 'me' ? null : 'me')} aria-expanded={menu === 'me'} aria-label={user.name}>
                                <span className="me-av">{user.name.charAt(0)}</span><ChevronDown size={15}/>
                            </button>
                            {menu === 'me' && <div className="pop">
                                <div className="border-b px-2.5 pb-2.5 pt-1.5"><div className="font-bold">{user.name}</div><div className="text-xs text-slate-500 dark:text-slate-400">{user.email}</div></div>
                                <Link href="/users" className="menu-item mt-1"><UserCog size={18}/>المستخدمون</Link>
                                <button type="button" onClick={() => router.post('/logout')} className="menu-item menu-item-danger"><LogOut size={18}/>خروج</button>
                            </div>}
                        </div>}
                    </div>
                </header>

                <main className="main" scroll-region="">
                    {/* keyed by path so the entrance only replays on real navigation */}
                    <div key={path} className="page-enter">
                        <div className="page-head">
                            <div className="min-w-0 flex-[1_1_320px]"><h1 className="page-title">{title}</h1>{description && <p className="page-sub">{description}</p>}</div>
                            {action}
                        </div>
                        {children}
                    </div>
                </main>

                {!fullWidth && <aside className="side">{aside ?? <DefaultAside/>}</aside>}
            </div>

            <nav className="rail" aria-label="القائمة">
                <div className="rail-list">
                    {railIndex >= 0 && <span className="rail-pill" style={{ translate: `0 calc(${railIndex} * (var(--rail-size, 44px) + var(--rail-gap, 4px)))` }}/>}
                    {items.map(([label, href, Icon]) => <Link key={href} href={href} className="rail-item" aria-current={active(href) ? 'page' : undefined} aria-label={label}>
                        <Icon size={20} strokeWidth={1.8}/><span className="rail-tip">{label}</span>
                    </Link>)}
                </div>
            </nav>
        </div>

        <nav className="tabbar">
            {primaryItems.slice(0, 4).map(([label, href, Icon]) => <Link key={href} href={href} className="tabbar-item" aria-current={active(href) ? 'page' : undefined}><Icon size={19}/><span>{label}</span></Link>)}
            <button type="button" className="tabbar-item" onClick={() => setMenu('more')} aria-current={activeIndex >= 4 ? 'page' : undefined}><MoreHorizontal size={19}/><span>المزيد</span></button>
        </nav>

        {menu === 'more' && <div className="scrim" onClick={() => setMenu(null)}>
            <div className="modal max-w-md p-3 pb-6" onClick={event => event.stopPropagation()}>
                <div className="flex items-center justify-between px-2 py-2"><h2 className="modal-title">المزيد</h2><button type="button" className="ibtn" onClick={() => setMenu(null)} aria-label="إغلاق النافذة"><X size={20}/></button></div>
                {items.slice(4).map(([label, href, Icon]) => <Link key={href} href={href} className="menu-item" aria-current={active(href) ? 'page' : undefined}><Icon size={18}/>{label}</Link>)}
            </div>
        </div>}

        {toast && <div className="toast" role="status"><span className="flex-1">{toast}</span><button type="button" onClick={() => setToast('')} aria-label="إغلاق"><X size={16}/></button></div>}
        <PageGuide url={url}/>
    </>;
}

const shortcuts = [
    ['المشتريات', 'إضافة ومتابعة عمليات الشراء', '/purchases', PackageOpen, 1],
    ['الحاويات', 'الحالات والمصاريف', '/containers', Container, 2],
    ['النقل البري', 'النقلات والسائقين', '/road-shipments', Truck, 3],
    ['التجار', 'الزبائن والشركات', '/traders', Users, 0],
    ['المبيعات', 'الأقساط والأرباح', '/sales', ShoppingCart, 4],
] as const;

function DefaultAside() {
    return <>
        <div className="side-head"><div><h2 className="side-title">اختصارات</h2><p className="side-sub">وصول سريع لأقسام النظام</p></div></div>
        <div className="mt-2.5 flex flex-col gap-0.5">
            {shortcuts.map(([label, hint, href, Icon, tone]) => <Link key={href} href={href} className="person">
                <span className={`mono mono-round mono-t${tone}`}><Icon size={18}/></span>
                <span className="min-w-0"><b>{label}</b><small>{hint}</small></span>
            </Link>)}
        </div>
        <TrackReminder/>
    </>;
}

/** Gradient card pointing at the public tracking page. */
export function TrackReminder() {
    return <a href="/track" target="_blank" rel="noreferrer" className="remind">
        <span className="remind-ico"><MapPin size={18}/></span>
        <b>تتبع السيارات</b>
        <small>صفحة عامة يرى فيها الزبون موقع سياراته</small>
        <span className="remind-cta">افتح صفحة التتبع</span>
        <span className="remind-go"><ArrowLeft size={19} className="ltr:rotate-180"/></span>
    </a>;
}
