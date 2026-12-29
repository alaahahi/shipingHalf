import { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Car, Container, DollarSign, PackageOpen, Plus, Search, Users, Warehouse } from 'lucide-react';
import AppLayout, { TrackReminder } from '../components/AppLayout';
import { Card, Mono, money, Stat } from '../components/UI';
import { Vehicle } from '../types';

type Stats = { vehicles: number; containers: number; traders: number; inventoryCost: number };
type GarageStats = { garages: { id: number; name: string; enabled: boolean; count: number }[]; unassigned: number; total: number };
type Result = Pick<Vehicle, 'id' | 'stock_no' | 'vin' | 'make' | 'model' | 'year' | 'status' | 'trader' | 'location'>;

export default function Dashboard({ stats, recentVehicles, garageStats }: { stats: Stats; recentVehicles: Vehicle[]; garageStats: GarageStats }) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Result[]>([]);
    const [loading, setLoading] = useState(false);
    const searchRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (new URLSearchParams(window.location.search).has('search')) searchRef.current?.focus();
    }, []);

    useEffect(() => {
        if (query.trim().length < 2) { setResults([]); setLoading(false); return; }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setLoading(true);
            try {
                const response = await fetch(`/api/dashboard/search?q=${encodeURIComponent(query.trim())}`, { signal: controller.signal, headers: { Accept: 'application/json' } });
                const payload = await response.json();
                setResults(payload.vehicles ?? []);
            } catch (error) {
                if ((error as Error).name !== 'AbortError') setResults([]);
            } finally { setLoading(false); }
        }, 220);
        return () => { window.clearTimeout(timer); controller.abort(); };
    }, [query]);

    const chart = [...recentVehicles].reverse();
    const highest = Math.max(1, ...chart.map(vehicle => Number(vehicle.total_cost || 0)));
    const traders = [...new Map(recentVehicles.filter(v => v.trader).map(v => [v.trader!.id, v.trader!])).values()].slice(0, 5);

    const aside = <>
        <div className="side-head"><div><h2 className="side-title">التجار</h2><p className="side-sub">أصحاب أحدث السيارات</p></div><Link href="/traders" className="link">عرض الكل</Link></div>
        <div className="mt-2.5 flex flex-col gap-0.5">
            {traders.map(trader => <Link key={trader.id} href={`/purchases?search=${encodeURIComponent(trader.name)}`} className="person">
                <Mono name={trader.name} round/>
                <span className="min-w-0"><b className="truncate">{trader.name}</b><small dir="ltr">{trader.phone || '—'}</small></span>
            </Link>)}
            {!traders.length && <p className="side-sub">لا يوجد تجار بعد</p>}
        </div>
        <TrackReminder/>
    </>;

    return <AppLayout title="الرئيسية" description="نظرة سريعة على حركة السيارات والشحن والحسابات" aside={aside}
        action={<Link href="/purchases" className="btn btn-primary"><Plus size={18}/>إضافة عملية شراء</Link>}>
        <div className="relative z-10 mb-[18px]">
            <div className="search">
                <Search size={18}/>
                <input ref={searchRef} value={query} onChange={event => setQuery(event.target.value)} placeholder="بحث ذكي بالـ VIN أو المخزون أو السيارة أو التاجر أو الموقع..." className="!h-12 !border-[var(--line)] !bg-[var(--card)]"/>
            </div>
            {query.trim().length >= 2 && <div className="pop !start-0 max-h-96 overflow-auto">
                {loading ? <div className="p-3 text-sm text-slate-500">جارٍ البحث...</div> : results.length ? results.map(vehicle => <Link key={vehicle.id} href={`/purchases?search=${encodeURIComponent(vehicle.vin || vehicle.stock_no)}`} className="menu-item">
                    <Mono name={vehicle.make}/>
                    <span className="min-w-0 flex-1">
                        <span className="flex flex-wrap justify-between gap-2"><b>{vehicle.make} {vehicle.model} {vehicle.year ?? ''}</b><span className="pill pill-accent">{vehicle.stock_no}</span></span>
                        <span className="mt-1 flex flex-wrap gap-x-4 text-xs text-slate-500 dark:text-slate-400"><span dir="ltr">VIN: {vehicle.vin}</span><span>{vehicle.trader?.name ?? 'بدون تاجر'}</span><span>{vehicle.location?.name_ar ?? 'موقع غير محدد'}</span></span>
                    </span>
                </Link>) : <div className="p-3 text-sm text-slate-500">لا توجد نتائج مطابقة</div>}
            </div>}
        </div>

        <div className="grid gap-[18px] sm:grid-cols-2 xl:grid-cols-4">
            <Stat label="إجمالي السيارات" value={stats.vehicles} icon={<Car size={19}/>} tone={0}/>
            <Stat label="الحاويات المفتوحة" value={stats.containers} icon={<Container size={19}/>} tone={2}/>
            <Stat label="التجار" value={stats.traders} icon={<Users size={19}/>} tone={1}/>
            <Stat label="تكلفة المخزون" value={money(stats.inventoryCost)} icon={<DollarSign size={19}/>} tone={3}/>
        </div>

        <Card className="mt-[18px] p-5">
            <header className="mb-3 flex items-start justify-between gap-3">
                <div><h2 className="card-title">الكراجات</h2><p className="card-sub">عدد السيارات الواصلة في كل كراج</p></div>
                <Link href="/garages" className="link">عرض الكل</Link>
            </header>
            {garageStats.garages.length ? <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                {[
                    ...garageStats.garages.filter(garage => garage.enabled || garage.count > 0).map(garage => ({ key: String(garage.id), name: garage.name, count: garage.count })),
                    { key: 'none', name: 'بدون كراج', count: garageStats.unassigned },
                ].map(garage => <Link key={garage.key} href={`/garages?garage=${garage.key}`} className="rounded-xl bg-[var(--soft)] p-4">
                    <div className="truncate text-sm font-bold">{garage.name}</div>
                    <div className="text-3xl font-black">{garage.count}</div>
                </Link>)}
            </div> : <div className="empty"><Warehouse size={30}/><Link href="/settings" className="link">أضف الكراجات من الإعدادات</Link></div>}
        </Card>

        <div className="mt-[18px] grid gap-[18px] xl:grid-cols-5">
            <Card className="p-5 xl:col-span-3">
                <header className="mb-2 flex items-start justify-between gap-3">
                    <div><h2 className="card-title">أحدث السيارات</h2><p className="card-sub">آخر السيارات المسجلة وتكلفتها الحالية</p></div>
                    <Link href="/vehicles" className="link">عرض الكل</Link>
                </header>
                {recentVehicles.map(vehicle => <Link key={vehicle.id} href={`/purchases?search=${encodeURIComponent(vehicle.vin || vehicle.stock_no)}`} className="flex items-center gap-3 border-b py-2 last:border-0">
                    <Mono name={vehicle.make}/>
                    <span className="min-w-0 flex-1">
                        <b className="block truncate text-[13.5px]">{vehicle.make} {vehicle.model} {vehicle.year ?? ''}</b>
                        <small className="block truncate text-xs text-slate-500 dark:text-slate-400">{[vehicle.stock_no, vehicle.trader?.name].filter(Boolean).join(' · ') || '—'}</small>
                    </span>
                    <span className="whitespace-nowrap text-[13.5px] font-semibold">{money(vehicle.total_cost)}</span>
                </Link>)}
                {!recentVehicles.length && <div className="empty"><PackageOpen size={30}/>لا توجد سيارات بعد</div>}
            </Card>

            <Card className="flex flex-col p-5 xl:col-span-2">
                <header className="mb-3"><h2 className="card-title">تكلفة أحدث السيارات</h2><p className="card-sub">التكلفة الحالية لكل سيارة</p></header>
                {chart.some(vehicle => Number(vehicle.total_cost || 0) > 0) ? <div className="grid min-h-52 flex-1 auto-cols-fr grid-flow-col gap-2">
                    {chart.map((vehicle, index) => <div key={vehicle.id} className="flex min-w-0 flex-col items-center gap-1.5" title={`${vehicle.stock_no} · ${money(vehicle.total_cost)}`}>
                        <div className="flex w-full max-w-[34px] flex-1 items-end overflow-hidden rounded-[9px] bg-[var(--soft)]">
                            <span className="block w-full rounded-[9px]" style={{ height: `${Math.max(4, Number(vehicle.total_cost || 0) / highest * 100)}%`, background: 'var(--accent)', opacity: index === chart.length - 1 ? 1 : 0.45 }}/>
                        </div>
                        <span className="w-full truncate text-center text-[11px] text-slate-500 dark:text-slate-400" dir="ltr">{vehicle.stock_no}</span>
                    </div>)}
                </div> : <div className="empty flex-1 justify-center"><DollarSign size={30}/>لا توجد تكاليف مسجلة بعد</div>}
            </Card>
        </div>
    </AppLayout>;
}
