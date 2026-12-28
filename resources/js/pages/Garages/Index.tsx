import { Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { clsx } from 'clsx';
import AppLayout from '../../components/AppLayout';
import GarageSelect, { GarageChoice } from '../../components/GarageSelect';
import { Card } from '../../components/UI';

type Garage = GarageChoice & { count: number };
type Car = { id: number; vin: string; stock_no: string | null; make: string; model: string; year?: number; color?: string; garage_id: number | null; location: { name_ar: string; has_garage: boolean } | null; trader: string | null; consignee: string | null; container_no: string | null; arrived_at: string | null };
type Props = { garages: Garage[]; unassigned: number; total: number; selected: string; vehicles: Car[] };

export default function Garages({ garages, unassigned, total, selected, vehicles }: Props) {
    const [search, setSearch] = useState('');
    const [checked, setChecked] = useState<number[]>([]);
    const term = search.trim().toLowerCase();
    const shown = vehicles.filter(car => !term || [car.vin, car.stock_no, car.make, car.model, car.trader, car.consignee, car.container_no].some(value => value?.toLowerCase().includes(term)));
    const chosen = checked.filter(id => shown.some(car => car.id === id));
    const stats = [
        { key: '', name: 'كل السيارات', count: total },
        ...garages.filter(garage => garage.enabled || garage.count > 0).map(garage => ({ key: String(garage.id), name: garage.name, count: garage.count })),
        { key: 'none', name: 'بدون كراج', count: unassigned },
    ];

    const assign = (garage: string) => router.put('/garages/assign', { vehicle_ids: chosen, garage_id: garage === 'none' ? null : garage }, { preserveScroll: true, onSuccess: () => setChecked([]) });

    return <AppLayout fullWidth title="الكراجات" description="السيارات الواصلة إلى أربيل، موزعة على الكراجات">
        <div className="mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
            {stats.map(stat => <Link key={stat.key} href={stat.key ? `/garages?garage=${stat.key}` : '/garages'} preserveScroll onClick={() => setChecked([])}
                className={clsx('card p-4 transition', selected === stat.key && '!bg-[var(--accent)] !text-[var(--on-accent)]')} aria-current={selected === stat.key ? 'page' : undefined}>
                <div className="text-sm font-bold">{stat.name}</div>
                <div className="text-3xl font-black">{stat.count}</div>
            </Link>)}
        </div>

        {!garages.length && <Card className="mb-4 p-4 text-sm">لم تُضف أي كراج بعد. <Link href="/settings" className="font-bold underline">أضف الكراجات من الإعدادات</Link></Card>}

        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 border-b p-4">
                <div className="search min-w-52 flex-1"><Search size={18}/><input value={search} onChange={event => setSearch(event.target.value)} placeholder="بحث بـ VIN أو التاجر أو الحاوية..."/></div>
                {chosen.length > 0 && <>
                    <b className="text-sm">تم تحديد {chosen.length} سيارة</b>
                    <select aria-label="نقل المحدد إلى كراج" value="" onChange={event => event.target.value && assign(event.target.value)} className="input !w-auto">
                        <option value="">نقل المحدد إلى...</option>
                        {garages.filter(garage => garage.enabled).map(garage => <option key={garage.id} value={garage.id}>{garage.name}</option>)}
                        <option value="none">بدون كراج</option>
                    </select>
                </>}
            </div>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[800px] text-sm">
                    <thead><tr>
                        <th className="p-3"><input type="checkbox" aria-label="تحديد الكل" checked={shown.length > 0 && chosen.length === shown.length} onChange={event => setChecked(event.target.checked ? shown.map(car => car.id) : [])}/></th>
                        {['VIN', 'السيارة', 'التاجر', 'الشركة المستلمة', 'الحاوية', 'تاريخ الوصول', 'الكراج'].map(title => <th key={title} className="p-3 text-start">{title}</th>)}
                    </tr></thead>
                    <tbody>
                        {shown.map(car => <tr key={car.id} className="border-t">
                            <td className="p-3"><input type="checkbox" aria-label={car.vin} checked={checked.includes(car.id)} onChange={event => setChecked(event.target.checked ? [...checked, car.id] : checked.filter(id => id !== car.id))}/></td>
                            <td className="p-3 font-mono text-xs">{car.vin}</td>
                            <td className="p-3"><b>{car.make} {car.model}</b><div className="text-xs text-slate-400">{car.year ?? '—'} · {car.color ?? '—'}</div></td>
                            <td className="p-3">{car.trader ?? '—'}</td>
                            <td className="p-3">{car.consignee ?? '—'}</td>
                            <td className="p-3">{car.container_no ?? '—'}</td>
                            <td className="p-3">{car.arrived_at ?? '—'}</td>
                            <td className="p-3"><GarageSelect vehicle={car} garages={garages}/></td>
                        </tr>)}
                        {!shown.length && <tr><td colSpan={8} className="p-8 text-center text-slate-500">لا توجد سيارات</td></tr>}
                    </tbody>
                </table>
            </div>
        </Card>
    </AppLayout>;
}
