import LocationMessage from '../../components/LocationMessage';
import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ChevronDown, ClipboardCheck, LoaderCircle, Plus, Search } from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import AppLayout from '../../components/AppLayout';
import { VehicleSpreadsheetImport } from '../../components/SpreadsheetImport';
import VehicleOwnerButton from '../../components/VehicleOwnerButton';
import { useLocale } from '../../components/Locale';
import { Button, Card, Field, Input, Modal, Select, money } from '../../components/UI';
import { Pagination, Trader, Vehicle } from '../../types';

type VinState = { status: 'idle' | 'checking' | 'available' | 'duplicate' | 'invalid' | 'error'; message?: string; existing?: { stock_no?: string; make?: string; model?: string; year?: number } };
const vehicleColumns = [
    ['stock_no', 'المخزون'], ['vin', 'VIN'], ['vehicle', 'السيارة'], ['source', 'مصدر السيارة'], ['trader', 'الزبون / الشركة'],
    ['consignee', 'الشركة المستلمة'], ['approval', 'موافقة التسليم'], ['container', 'الحاوية / BL'],
    ['crossing', 'المعبر والإفراج'], ['destination', 'الوجهة'], ['dates', 'التنزيل / الوصول'], ['transport', 'النقل الداخلي'],
    ['road_cost', 'تكلفة النقل'], ['total_cost', 'التكلفة النهائية'],
    ['lot_no', 'رقم اللوت'], ['status', 'الحالة'], ['created_at', 'تاريخ الإدخال'],
] as const;
type VehicleColumn = typeof vehicleColumns[number][0];
const defaultColumns: VehicleColumn[] = ['stock_no', 'vin', 'vehicle', 'source', 'trader', 'container', 'crossing', 'destination', 'consignee', 'dates', 'approval', 'status', 'transport', 'road_cost', 'total_cost'];

export default function Vehicles({ vehicles, traders, companies, vehicleLocations, sources, filters }: { vehicles: Pagination<Vehicle>; traders: Trader[]; companies: Trader[]; vehicleLocations: { id:number; name_ar:string; name_en:string }[]; sources: string[]; filters: { search?: string; location?:string; source?:string; approval?:string; status?:string } }) {
    const { locale } = useLocale();
    const [open, setOpen] = useState(false);
    const [columnsOpen, setColumnsOpen] = useState(false);
    const [approvalVehicle, setApprovalVehicle] = useState<Vehicle | null>(null);
    const [searchQuery, setSearchQuery] = useState(filters.search ?? '');
    const searchCancel = useRef<(() => void) | null>(null);
    const searchVersion = useRef(0);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [bulkLocation, setBulkLocation] = useState('');
    const [visibleColumns, setVisibleColumns] = useState<VehicleColumn[]>(() => {
        try {
            const saved = JSON.parse(localStorage.getItem('vehicles-visible-columns-v4') ?? 'null');
            return Array.isArray(saved) ? vehicleColumns.map(([column]) => column).filter(column => saved.includes(column)) : [...defaultColumns];
        } catch { return [...defaultColumns]; }
    });
    const [vinState, setVinState] = useState<VinState>({ status: 'idle' });
    const form = useForm({ stock_no: '', vin: '', trader_id: '', make: '', model: '', year: '', color: '', source: 'إدخال يدوي', purchase_price: '0' });
    const approvalForm = useForm({ delivery_approved_at: '', delivery_approval_note: '' });

    useEffect(() => {
        const currentSearch = filters.search ?? '';
        if (searchQuery === currentSearch) return;
        const version = ++searchVersion.current;
        const timer = window.setTimeout(() => {
            searchCancel.current?.();
            router.get('/vehicles', { ...filters, search: searchQuery || undefined }, { only: ['vehicles', 'filters'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true, onCancelToken: token => { searchCancel.current = token.cancel; }, onFinish: () => { if (searchVersion.current === version) searchCancel.current = null; } });
        }, 500);
        return () => { window.clearTimeout(timer); searchCancel.current?.(); };
    }, [searchQuery, filters.search, filters.location, filters.source, filters.approval, filters.status]);

    const applyFilters = (next: Record<string, string | undefined>) => router.get('/vehicles', { ...filters, ...next, search: searchQuery || undefined }, { only: ['vehicles', 'filters'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true });

    useEffect(() => {
        if (!open) return;
        const vin = form.data.vin;
        if (vin.length < 11) { setVinState({ status: 'idle' }); return; }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setVinState({ status: 'checking', message: 'جارٍ فحص رقم VIN...' });
            try {
                const response = await fetch(`/api/vehicles/vin/${encodeURIComponent(vin)}`, { signal: controller.signal, headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (result.exists) {
                    setVinState({ status: 'duplicate', message: result.message, existing: result.vehicle });
                    return;
                }
                if (!response.ok || !result.valid) {
                    setVinState({ status: 'invalid', message: result.message ?? 'رقم VIN غير صالح.' });
                    return;
                }
                setVinState({ status: 'available', message: result.message });
                if (result.vehicle) {
                    if (!form.data.make && result.vehicle.make) form.setData('make', result.vehicle.make);
                    if (!form.data.model && result.vehicle.model) form.setData('model', result.vehicle.model);
                    if (!form.data.year && result.vehicle.year) form.setData('year', String(result.vehicle.year));
                }
            } catch (error) {
                if ((error as Error).name !== 'AbortError') setVinState({ status: 'error', message: 'تعذر فحص VIN الآن. حاول مرة أخرى.' });
            }
        }, 500);
        return () => { window.clearTimeout(timer); controller.abort(); };
    }, [open, form.data.vin]);

    const close = () => { setOpen(false); form.reset(); form.clearErrors(); setVinState({ status: 'idle' }); };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (vinState.status === 'duplicate' || vinState.status === 'checking' || vinState.status === 'invalid') return;
        form.post('/vehicles', { onSuccess: close });
    };
    const updateVin = (value: string) => form.setData('vin', value.toUpperCase().replace(/[^A-HJ-NPR-Z0-9]/g, '').slice(0, 17));
    const toggleColumn = (column: VehicleColumn) => setVisibleColumns(current => {
        const next = current.includes(column) ? current.filter(item => item !== column) : vehicleColumns.map(([item]) => item).filter(item => current.includes(item) || item === column);
        localStorage.setItem('vehicles-visible-columns-v4', JSON.stringify(next));
        return next;
    });
    const editApproval = (vehicle: Vehicle) => {
        setApprovalVehicle(vehicle);
        approvalForm.setData({ delivery_approved_at: vehicle.delivery_approved_at?.slice(0, 10) ?? '', delivery_approval_note: vehicle.delivery_approval_note ?? '' });
        approvalForm.clearErrors();
    };

    const cell = (column: VehicleColumn, vehicle: Vehicle) => {
        switch (column) {
            case 'stock_no': return <span className="font-black text-indigo-600 dark:text-indigo-400">{vehicle.stock_no || '—'}</span>;
            case 'vin': return <span className="font-mono text-xs">{vehicle.vin || '—'}</span>;
            case 'vehicle': return <><b>{vehicle.make} {vehicle.model}</b><div className="text-xs text-slate-400">{vehicle.year || '—'} · {vehicle.color || '—'}</div></>;
            case 'source': return vehicle.source || '—';
            case 'trader': return <VehicleOwnerButton vehicle={vehicle} traders={traders}/>;
            case 'container': return <><span>{vehicle.container?.container_no || '—'}</span><div className="text-xs text-slate-400">BL {vehicle.bill_of_lading || vehicle.container?.bill_of_lading || '—'}</div></>;
            case 'crossing': return <>{vehicle.crossing_point || '—'}<div className="text-xs text-slate-400">{vehicle.release_status === 'released' ? 'مفرج عنها' : vehicle.release_status === 'not_released' ? 'غير مفرج عنها' : '—'}</div></>;
            case 'destination': return vehicle.destination || '—';
            case 'consignee': return <><select aria-label="الشركة المستلمة" value={vehicle.consignee_trader_id ?? ''} onChange={event => router.put(`/vehicles/${vehicle.id}/consignee-trader`, { consignee_trader_id: event.target.value || null }, { preserveScroll: true })} className="max-w-56 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900"><option value="">{vehicle.consignee_trader?.name || 'اختر الشركة المستلمة'}</option>{companies.map(company => <option key={company.id} value={company.id}>{company.name}{company.phone ? ` · ${company.phone}` : ''}</option>)}</select>{vehicle.consignee_trader?.phone && <div className="text-xs text-slate-400" dir="ltr">{vehicle.consignee_trader.phone}</div>}<div className="text-xs text-slate-400">السائق: {vehicle.internal_driver_name || '—'}</div></>;
            case 'dates': return <>{vehicle.unloaded_at || '—'}<div className="text-xs text-slate-400">{vehicle.arrival_date || '—'}</div></>;
            case 'approval': return <><button type="button" onClick={() => editApproval(vehicle)} className="inline-flex items-center gap-1 rounded-lg border border-emerald-200 px-2.5 py-1.5 text-xs font-bold text-emerald-700 hover:bg-emerald-50 dark:border-emerald-900 dark:text-emerald-300 dark:hover:bg-emerald-950"><ClipboardCheck size={14}/>{vehicle.delivery_approved_at ? `موافق · ${vehicle.delivery_approved_at.slice(0, 10)}` : 'إدخال الموافقة'}</button>{vehicle.delivery_approval_note && <div className="max-w-52 whitespace-normal text-xs text-slate-500">{vehicle.delivery_approval_note}</div>}</>;
            case 'transport': return vehicle.road_shipment ? <Link href={`/road-shipments/${vehicle.road_shipment.id}`} className="font-bold text-teal-700 dark:text-teal-300">{vehicle.road_shipment.carrier_name || vehicle.road_shipment.reference}<div className="text-xs font-normal">{vehicle.road_shipment.driver_name}</div></Link> : vehicle.location ? (locale === 'en' ? vehicle.location.name_en : vehicle.location.name_ar) : '—';
            case 'road_cost': return <span className="font-bold">{money(vehicle.road_cost ?? 0)}</span>;
            case 'total_cost': return <span className="font-black">{money(vehicle.total_cost)}</span>;
            case 'lot_no': return vehicle.lot_no || '—';
            case 'status': return <><div>{vehicle.status}</div><Select aria-label="موقع السيارة" value={vehicle.vehicle_location_id ?? ''} onChange={event => router.put('/vehicles/' + vehicle.id + '/location', {vehicle_location_id:event.target.value}, {preserveScroll:true})}>
                <option disabled value="">اختر الموقع</option>{vehicleLocations.map(loc => <option key={loc.id} value={loc.id}>{loc.name_ar}</option>)}
            </Select></>;
            case 'created_at': return vehicle.created_at || '—';
        }
    };

    return <AppLayout title="السيارات" description={`${vehicles.total} سيارة مسجلة`} action={<div className="flex flex-wrap gap-2"><VehicleSpreadsheetImport/><Button onClick={() => setOpen(true)}><span className="flex items-center gap-2"><Plus size={17}/>إضافة سيارة</span></Button></div>}>
        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                <div className="relative max-w-md flex-1">
                    <Input name="search" value={searchQuery} onChange={event => setSearchQuery(event.target.value)} placeholder="بحث برقم VIN أو المخزون أو الماركة..." className="pr-10"/><Search className="absolute right-3 top-3 text-slate-400" size={18}/>
                </div>
                <details open={columnsOpen} onToggle={event => setColumnsOpen(event.currentTarget.open)} className="relative">
                    <summary className="flex cursor-pointer list-none items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700">الأعمدة الظاهرة <ChevronDown size={16}/></summary>
                    <div className="absolute left-0 z-20 mt-2 max-h-80 w-64 overflow-auto rounded-xl border border-slate-200 bg-white p-3 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                        {vehicleColumns.map(([key, label]) => <label key={key} className="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><input type="checkbox" checked={visibleColumns.includes(key)} onChange={() => toggleColumn(key)} className="size-4 accent-indigo-600"/>{label}</label>)}
                        <button type="button" onClick={() => { setVisibleColumns([...defaultColumns]); localStorage.setItem('vehicles-visible-columns-v4', JSON.stringify(defaultColumns)); }} className="mt-2 w-full rounded-lg border px-3 py-2 text-xs font-bold dark:border-slate-700">إعادة الأعمدة الافتراضية</button>
                    </div>
                </details>
            </div>
            <div className="flex flex-wrap items-center gap-2 border-b p-4"><Select value={filters.location ?? ''} onChange={event => applyFilters({ location: event.target.value || undefined })}><option value="">كل المواقع</option>{vehicleLocations.map(location => <option key={location.id} value={location.id}>{locale === 'en' ? location.name_en : location.name_ar}</option>)}</Select><Select value={filters.source ?? ''} onChange={event => applyFilters({ source: event.target.value || undefined })}><option value="">كل المصادر</option>{sources.map(source => <option key={source}>{source}</option>)}</Select><Select value={filters.approval ?? ''} onChange={event => applyFilters({ approval: event.target.value || undefined })}><option value="">كل الموافقات</option><option value="approved">موافق عليها</option><option value="pending">بانتظار الموافقة</option></Select><Select value={filters.status ?? ''} onChange={event => applyFilters({ status: event.target.value || undefined })}><option value="">كل الحالات</option>{['purchased','in_container','port_arrived','road_transport','delivered'].map(status => <option key={status} value={status}>{status}</option>)}</Select></div>
            {selectedIds.length > 0 && <div className="flex flex-wrap items-center gap-2 border-b bg-indigo-50 p-3 dark:bg-indigo-950/30"><b className="px-2 text-sm">تم تحديد {selectedIds.length} سيارة</b><Select value={bulkLocation} onChange={event => setBulkLocation(event.target.value)}><option value="">اختر موقعاً جماعياً</option>{vehicleLocations.map(location => <option key={location.id} value={location.id}>{locale === 'en' ? location.name_en : location.name_ar}</option>)}</Select><Button disabled={!bulkLocation} onClick={() => router.put('/vehicles/bulk-location', { vehicle_ids: selectedIds, vehicle_location_id: bulkLocation }, { preserveScroll: true, onSuccess: () => { setSelectedIds([]); setBulkLocation(''); } })}>تطبيق الموقع</Button><Button className="bg-slate-600" onClick={() => setSelectedIds([])}>إلغاء التحديد</Button></div>}
            <div className="overflow-x-auto"><table className="w-full min-w-[1100px] text-sm"><thead className="bg-slate-50 text-slate-500"><tr><th className="p-3"><input aria-label="تحديد كل النتائج في الصفحة" type="checkbox" checked={vehicles.data.length > 0 && vehicles.data.every(vehicle => selectedIds.includes(vehicle.id))} onChange={event => setSelectedIds(current => event.target.checked ? [...new Set([...current, ...vehicles.data.map(vehicle => vehicle.id)])] : current.filter(id => !vehicles.data.some(vehicle => vehicle.id === id)))} className="size-4 accent-indigo-600"/></th>{vehicleColumns.filter(([key]) => visibleColumns.includes(key)).map(([key, label]) => <th key={key} className="whitespace-nowrap p-3 text-right">{label}</th>)}</tr></thead><tbody>{vehicles.data.map(vehicle => <tr key={vehicle.id} className="border-t hover:bg-slate-50"><td className="p-3"><input aria-label={`تحديد ${vehicle.stock_no}`} type="checkbox" checked={selectedIds.includes(vehicle.id)} onChange={event => setSelectedIds(current => event.target.checked ? [...current, vehicle.id] : current.filter(id => id !== vehicle.id))} className="size-4 accent-indigo-600"/></td>{vehicleColumns.filter(([key]) => visibleColumns.includes(key)).map(([key]) => <td key={key} className="whitespace-nowrap p-3">{cell(key, vehicle)}</td>)}</tr>)}{!vehicles.data.length && <tr><td colSpan={visibleColumns.length+1} className="p-12 text-center text-slate-400">لا توجد نتائج</td></tr>}</tbody></table></div>
        </Card>
        <Modal open={open} onClose={close} title="إضافة سيارة جديدة"><form onSubmit={submit} className="grid gap-4 p-5 sm:grid-cols-2">
            <Field label="رقم المخزون"><Input value={form.data.stock_no} onChange={event => form.setData('stock_no', event.target.value)} required/>{form.errors.stock_no && <p className="mt-1 text-xs text-red-600">{form.errors.stock_no}</p>}</Field>
            <Field label="VIN"><div className="relative"><Input value={form.data.vin} onChange={event => updateVin(event.target.value)} className="pl-10 font-mono uppercase" dir="ltr" required/>{vinState.status === 'checking' && <LoaderCircle className="absolute left-3 top-3 animate-spin text-indigo-500" size={18}/>} {vinState.status === 'available' && <CheckCircle2 className="absolute left-3 top-3 text-emerald-600" size={18}/>} {(vinState.status === 'duplicate' || vinState.status === 'invalid' || vinState.status === 'error') && <AlertTriangle className="absolute left-3 top-3 text-red-600" size={18}/>}</div><div className="mt-1 flex justify-between text-[11px] text-slate-400"><span>{form.data.vin.length} / 17</span><span>لا تستخدم I أو O أو Q</span></div></Field>
            {vinState.status !== 'idle' && <div className={`col-span-full rounded-xl border p-3 text-sm font-bold ${vinState.status === 'available' ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300' : vinState.status === 'checking' ? 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300'}`}>
                {vinState.message}{vinState.existing && <div className="mt-1 text-xs font-medium">السيارة الموجودة: {vinState.existing.stock_no} — {vinState.existing.make} {vinState.existing.model} {vinState.existing.year}</div>}
            </div>}
            <Field label="الماركة"><Input value={form.data.make} onChange={event => form.setData('make', event.target.value)} required/></Field><Field label="الموديل"><Input value={form.data.model} onChange={event => form.setData('model', event.target.value)} required/></Field><Field label="السنة"><Input value={form.data.year} onChange={event => form.setData('year', event.target.value)} type="number"/></Field><Field label="اللون"><Input value={form.data.color} onChange={event => form.setData('color', event.target.value)}/></Field><Field label="مصدر السيارة"><Input value={form.data.source} onChange={event => form.setData('source', event.target.value)} placeholder="مثال: Excel النجوم، إدخال يدوي، معرض..." maxLength={150}/></Field><Field label="التاجر"><Select value={form.data.trader_id} onChange={event => form.setData('trader_id', event.target.value)}><option value="">بدون تاجر</option>{traders.map(trader => <option key={trader.id} value={trader.id}>{trader.name}</option>)}</Select></Field>
            {Object.keys(form.errors).length > 0 && <div className="col-span-full rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">يرجى مراجعة الحقول المطلوبة والقيم المكررة.</div>}
            <div className="col-span-full flex justify-end border-t pt-4"><Button type="submit" disabled={form.processing || vinState.status === 'checking' || vinState.status === 'duplicate' || vinState.status === 'invalid'}>{form.processing ? 'جارٍ الحفظ...' : 'حفظ السيارة'}</Button></div>
        </form></Modal>
        <Modal open={Boolean(approvalVehicle)} onClose={() => setApprovalVehicle(null)} title={`موافقة التسليم ${approvalVehicle ? `· ${approvalVehicle.stock_no}` : ''}`}>
            <form onSubmit={event => { event.preventDefault(); if (!approvalVehicle) return; approvalForm.put(`/vehicles/${approvalVehicle.id}/delivery-approval`, { preserveScroll: true, onSuccess: () => setApprovalVehicle(null) }); }} className="grid gap-4 p-5">
                <Field label="تاريخ الموافقة"><Input type="date" value={approvalForm.data.delivery_approved_at} onChange={event => approvalForm.setData('delivery_approved_at', event.target.value)} required/>{approvalForm.errors.delivery_approved_at && <p className="mt-1 text-xs text-red-600">{approvalForm.errors.delivery_approved_at}</p>}</Field>
                <Field label="ملاحظة الموافقة"><textarea value={approvalForm.data.delivery_approval_note} onChange={event => approvalForm.setData('delivery_approval_note', event.target.value)} rows={4} maxLength={2000} className="w-full rounded-xl border border-slate-300 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-900" placeholder="أدخل ملاحظة الموافقة إن وجدت"/>{approvalForm.errors.delivery_approval_note && <p className="mt-1 text-xs text-red-600">{approvalForm.errors.delivery_approval_note}</p>}</Field>
                <div className="flex justify-end border-t pt-4"><Button disabled={approvalForm.processing}>{approvalForm.processing ? 'جارٍ الحفظ...' : 'حفظ الموافقة'}</Button></div>
            </form>
        </Modal>
        <LocationMessage/>
    </AppLayout>;
}
