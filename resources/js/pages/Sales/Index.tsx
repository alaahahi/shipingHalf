import { router } from '@inertiajs/react';
import { CarFront, CircleDollarSign, CreditCard, Search, TrendingUp, Truck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import AppLayout from '../../components/AppLayout';
import VehicleSaleModal from '../../components/VehicleSaleModal';
import { Button, Card, money, Stat } from '../../components/UI';
import { Pagination, Vehicle } from '../../types';

type Props = {
    sales: Pagination<Vehicle>;
    filters: { search?: string };
    summary: { sales_count: number; revenue: number; total_cost: number; profit: number; collected: number; remaining: number };
};

const metrics = [
    { key: 'sales_count', label: 'السيارات المباعة', icon: CarFront, format: (value: number) => value.toLocaleString('ar-IQ'), tone: 0 },
    { key: 'revenue', label: 'إجمالي المبيعات', icon: CircleDollarSign, format: money, tone: 1 },
    { key: 'total_cost', label: 'تكلفة السيارات والنقل', icon: Truck, format: money, tone: 2 },
    { key: 'profit', label: 'الربح الإجمالي', icon: TrendingUp, format: money, tone: 3 },
] as const;

export default function Sales({ sales, filters, summary }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [selectedVehicle, setSelectedVehicle] = useState<Vehicle | null>(null);
    const cancelSearch = useRef<(() => void) | null>(null);
    const version = useRef(0);

    useEffect(() => {
        if (search === (filters.search ?? '')) return;
        const requestVersion = ++version.current;
        const timer = window.setTimeout(() => {
            cancelSearch.current?.();
            router.get('/sales', { search: search || undefined }, {
                only: ['sales', 'filters', 'summary'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true,
                onCancelToken: token => { cancelSearch.current = token.cancel; },
                onFinish: () => { if (version.current === requestVersion) cancelSearch.current = null; },
            });
        }, 500);
        return () => { window.clearTimeout(timer); cancelSearch.current?.(); };
    }, [search, filters.search]);

    return <AppLayout fullWidth title="المبيعات" description="تسجيل بيع السيارات، متابعة الأقساط، واحتساب الربح بعد تكلفة النقل">
        <div className="grid gap-[18px] sm:grid-cols-2 xl:grid-cols-4">
            {metrics.map(({ key, label, icon: Icon, format, tone }) => <Stat key={key} label={label} value={format(summary[key])} icon={<Icon size={19}/>} tone={tone}/>)}
        </div>
        <Card className="my-5 p-4"><div className="flex flex-wrap items-center justify-between gap-4"><div className="search max-w-lg flex-1"><Search size={18}/><input value={search} onChange={event => setSearch(event.target.value)} placeholder="ابحث بالمخزون أو VIN أو المشتري..."/></div><div className="flex flex-wrap gap-4 text-sm"><span className="pill pill-good !h-8"><CreditCard size={15}/>المحصل: <b>{money(summary.collected)}</b></span><span className="pill pill-warn !h-8">المتبقي للتحصيل: {money(summary.remaining)}</span></div></div></Card>

        <Card className="overflow-hidden"><div className="overflow-x-auto"><table className="w-full min-w-[1180px] text-sm">
            <thead><tr>{['السيارة / المخزون', 'VIN', 'المشتري', 'تاريخ البيع', 'التكلفة مع النقل', 'سعر البيع', 'الربح', 'المحصل / المتبقي', 'الأقساط'].map(label => <th key={label} className="whitespace-nowrap p-3">{label}</th>)}</tr></thead>
            <tbody>{sales.data.map(vehicle => {
                const price = Number(vehicle.sale_price || 0);
                const collected = Number(vehicle.sale_payments_sum_amount || 0);
                const profit = price - Number(vehicle.total_cost || 0);
                return <tr key={vehicle.id}>
                    <td className="p-3"><b>{vehicle.make} {vehicle.model} {vehicle.year ?? ''}</b><div className="text-xs text-slate-500">{vehicle.stock_no}{vehicle.container?.container_no ? ` · ${vehicle.container.container_no}` : ''}</div></td>
                    <td className="p-3 font-mono text-xs" dir="ltr">{vehicle.vin}</td>
                    <td className="p-3"><b>{vehicle.buyer_name || '—'}</b>{vehicle.buyer_phone && <div dir="ltr" className="text-xs text-slate-500">{vehicle.buyer_phone}</div>}</td>
                    <td className="p-3">{vehicle.sold_at?.slice(0, 10) ?? '—'}</td>
                    <td className="p-3 font-bold">{money(vehicle.total_cost)}<div className="mt-1 flex items-center gap-1 text-xs font-normal text-slate-500"><Truck size={12}/>النقل {money(vehicle.road_cost ?? 0)}</div></td>
                    <td className="p-3 font-black">{money(price)}</td>
                    <td className={`p-3 font-black ${profit >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600'}`}>{money(profit)}</td>
                    <td className="p-3"><b>{money(collected)}</b><div className="text-xs text-slate-500">المتبقي {money(Math.max(0, price - collected))}</div></td>
                    <td className="p-3"><Button type="button" variant="soft" small onClick={() => setSelectedVehicle(vehicle)}>عرض / قسط ({vehicle.sale_payments?.length ?? 0})</Button></td>
                </tr>;
            })}{!sales.data.length && <tr><td colSpan={9} className="p-12 !text-center text-slate-400">لا توجد سيارات مباعة بعد. سجّل البيع من زر «بيع» في صفحة المشتريات.</td></tr>}</tbody>
        </table></div></Card>

        {sales.last_page > 1 && <div className="mt-4 flex justify-center"><div className="tabs">{sales.links.map((link, index) => link.url ? <button key={index} type="button" role="tab" onClick={() => router.get(link.url!, {}, { preserveState: true, preserveScroll: true })} className="tab" aria-selected={link.active}>{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</button> : <span key={index} className="tab opacity-40">{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</span>)}</div></div>}
        <VehicleSaleModal open={Boolean(selectedVehicle)} vehicle={selectedVehicle} onClose={() => setSelectedVehicle(null)}/>
    </AppLayout>;
}
