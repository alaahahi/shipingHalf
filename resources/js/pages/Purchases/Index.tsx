import { Form, InfiniteScroll, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ClipboardCheck, Clock3, Eye, EyeOff, FileImage, Info, LoaderCircle, MessageCircle, PackageOpen, Paperclip, Pencil, Plus, RotateCcw, Search, Send, Trash2 } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import AppLayout from '../../components/AppLayout';
import { VehicleSpreadsheetImport } from '../../components/SpreadsheetImport';
import { Button, Card, Field, formatDate, Input, Modal, money, Select } from '../../components/UI';
import { Pagination, Trader, Vehicle } from '../../types';
import { VehicleLocation } from '../../types';
import { useLocale } from '../../components/Locale';
import DocumentVehicleMatcher from '../../components/DocumentVehicleMatcher';

type Templates = Record<'registration' | 'erbil_arrival', Record<'ar' | 'en' | 'ckb', string>>;
type Props = { purchases: Pagination<Vehicle>; traders: Trader[]; companies: Trader[]; filters: { search?: string; deleted?: boolean }; deletedCount: number; messageTemplates: Templates; vehicleLocations: VehicleLocation[] };
type VinState = { status: 'idle' | 'checking' | 'available' | 'duplicate' | 'invalid' | 'error'; message?: string };

function todayInBaghdad() {
    const parts = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Baghdad', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
    const values = Object.fromEntries(parts.map(part => [part.type, part.value]));
    return `${values.year}-${values.month}-${values.day}`;
}

function PurchaseForm({ vehicle, traders, onSuccess }: { vehicle?: Vehicle; traders: Trader[]; onSuccess: () => void }) {
    const form = useForm({
        purchased_at: vehicle?.purchased_at?.slice(0, 10) ?? '', entry_date: vehicle?.entry_date?.slice(0, 10) ?? todayInBaghdad(),
        container_opened_date: vehicle?.container_opened_date?.slice(0, 10) ?? '', border_arrival_date: vehicle?.border_arrival_date?.slice(0, 10) ?? '',
        arrival_date: vehicle?.arrival_date?.slice(0, 10) ?? '', trader_id: String(vehicle?.trader?.id ?? ''),
        stock_no: vehicle?.stock_no ?? '', lot_no: vehicle?.lot_no ?? '', vin: vehicle?.vin ?? '',
        purchase_price: vehicle?.purchase_price ?? '0', make: vehicle?.make ?? '', model: vehicle?.model ?? '', source: vehicle ? vehicle.source ?? '' : 'إدخال يدوي',
        year: vehicle?.year ? String(vehicle.year) : '', color: vehicle?.color ?? '',
    });
    const [vinState, setVinState] = useState<VinState>({ status: 'idle' });
    const [vinEdited, setVinEdited] = useState(false);

    useEffect(() => {
        if (!vinEdited) return;
        const vin = form.data.vin;
        if (vin.length < 11) { setVinState({ status: 'idle' }); return; }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setVinState({ status: 'checking', message: 'جارٍ فحص رقم VIN...' });
            try {
                const query = vehicle ? `?exclude_id=${vehicle.id}` : '';
                const response = await fetch(`/api/vehicles/vin/${encodeURIComponent(vin)}${query}`, { signal: controller.signal, headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (result.exists) { setVinState({ status: 'duplicate', message: result.message }); return; }
                if (!response.ok || !result.valid) { setVinState({ status: 'invalid', message: result.message ?? 'رقم VIN غير صالح.' }); return; }
                setVinState({ status: 'available', message: result.message });
                if (result.vehicle?.make) form.setData('make', result.vehicle.make);
                if (result.vehicle?.model) form.setData('model', result.vehicle.model);
                if (result.vehicle?.year) form.setData('year', String(result.vehicle.year));
            } catch (error) {
                if ((error as Error).name !== 'AbortError') setVinState({ status: 'error', message: 'تعذر فحص VIN الآن. حاول مرة أخرى.' });
            }
        }, 500);
        return () => { window.clearTimeout(timer); controller.abort(); };
    }, [form.data.vin, vehicle?.id, vinEdited]);

    const updateVin = (value: string) => { setVinEdited(true); form.setData('vin', value.toUpperCase().replace(/[^A-HJ-NPR-Z0-9]/g, '').slice(0, 17)); };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (['checking', 'duplicate', 'invalid'].includes(vinState.status)) return;
        const options = { onSuccess };
        if (vehicle) form.put(`/vehicles/${vehicle.id}`, options); else form.post('/vehicles', options);
    };

    return <form onSubmit={submit} className="grid gap-4 p-5 sm:grid-cols-2">
        <Field label="الزبون / الشركة"><Select value={form.data.trader_id} onChange={event => form.setData('trader_id', event.target.value)} required><option value="">اختر الزبون / الشركة</option>{traders.map(trader => <option key={trader.id} value={trader.id}>{trader.name}{trader.phone ? ` — ${trader.phone}` : ''}</option>)}</Select></Field><Field label="تاريخ الشراء"><Input value={form.data.purchased_at} onChange={event => form.setData('purchased_at', event.target.value)} type="date"/></Field>
        <Field label="تاريخ الإدخال"><Input value={form.data.entry_date} onChange={event => form.setData('entry_date', event.target.value)} type="date"/></Field><Field label="تاريخ فتح الحاوية"><Input value={form.data.container_opened_date} onChange={event => form.setData('container_opened_date', event.target.value)} type="date"/></Field>
        <Field label="تاريخ الوصول إلى المعبر"><Input value={form.data.border_arrival_date} onChange={event => form.setData('border_arrival_date', event.target.value)} type="date"/></Field><Field label="تاريخ الوصول"><Input value={form.data.arrival_date} onChange={event => form.setData('arrival_date', event.target.value)} type="date"/></Field>
        <Field label="رقم المخزون"><Input value={form.data.stock_no} onChange={event => form.setData('stock_no', event.target.value)} required/>{form.errors.stock_no && <p className="mt-1 text-xs text-red-600">{form.errors.stock_no}</p>}</Field><Field label="رقم اللوت"><Input value={form.data.lot_no} onChange={event => form.setData('lot_no', event.target.value)}/></Field>
        <Field label="VIN"><div className="relative"><Input value={form.data.vin} onChange={event => updateVin(event.target.value)} minLength={11} maxLength={17} className="pl-10 font-mono uppercase" dir="ltr" required/>{vinState.status === 'checking' && <LoaderCircle className="absolute left-3 top-3 animate-spin text-indigo-500" size={18}/>} {vinState.status === 'available' && <CheckCircle2 className="absolute left-3 top-3 text-emerald-600" size={18}/>} {['duplicate', 'invalid', 'error'].includes(vinState.status) && <AlertTriangle className="absolute left-3 top-3 text-red-600" size={18}/>}</div>{form.errors.vin && <p className="mt-1 text-xs text-red-600">{form.errors.vin}</p>}</Field>
        {vinState.status !== 'idle' && <div className={`col-span-full rounded-xl border p-3 text-sm font-bold ${vinState.status === 'available' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : vinState.status === 'checking' ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-red-200 bg-red-50 text-red-800'}`}>{vinState.message}</div>}
        <Field label="الماركة"><Input value={form.data.make} onChange={event => form.setData('make', event.target.value)} required/></Field><Field label="الموديل"><Input value={form.data.model} onChange={event => form.setData('model', event.target.value)} required/></Field><Field label="السنة"><Input value={form.data.year} onChange={event => form.setData('year', event.target.value)} type="number" min="1900" max="2100"/></Field><Field label="اللون"><Input value={form.data.color} onChange={event => form.setData('color', event.target.value)}/></Field><Field label="مصدر السيارة"><Input value={form.data.source} onChange={event => form.setData('source', event.target.value)} placeholder="مثال: Excel النجوم، إدخال يدوي، معرض..." maxLength={150}/></Field>
        {Object.keys(form.errors).length > 0 && <div className="col-span-full rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700">يرجى مراجعة بيانات عملية الشراء.</div>}
        <div className="col-span-full flex justify-end border-t pt-4"><Button disabled={form.processing || ['checking', 'duplicate', 'invalid'].includes(vinState.status)}>{form.processing ? 'جارٍ الحفظ...' : vehicle ? 'حفظ التعديلات' : 'حفظ عملية الشراء'}</Button></div>
    </form>;
}

function fillMessage(template: string, vehicle: Vehicle) {
    const values = { stock_no: vehicle.stock_no, vin: vehicle.vin, lot_no: vehicle.lot_no ?? '—', year: vehicle.year ?? '—', make: vehicle.make, model: vehicle.model, color: vehicle.color ?? '—', trader: vehicle.trader?.name ?? '—' };
    let message = Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`{${key}}`, String(value)), template)
        .replaceAll('التاجر:', 'الشركة:').replaceAll('Trader:', 'Company:').replaceAll('بازرگان:', 'کۆمپانیا:');
    message = message
        .replaceAll(`رقم VIN: ${values.vin}`, values.vin).replaceAll(`VIN: ${values.vin}`, values.vin).replaceAll(`ژمارەی VIN: ${values.vin}`, values.vin)
        .replaceAll(`السيارة: ${values.year} ${values.make} ${values.model}`, `${values.make} ${values.model} ${values.year}`)
        .replaceAll(`Vehicle: ${values.year} ${values.make} ${values.model}`, `${values.make} ${values.model} ${values.year}`)
        .replaceAll(`ئۆتۆمبێل: ${values.year} ${values.make} ${values.model}`, `${values.make} ${values.model} ${values.year}`)
        .replace(/^(?:معلومات السيارة|Vehicle information|زانیاری ئۆتۆمبێل):\s*$/gmu, '')
        .replace(/^(?:رقم المخزون|Stock number|ژمارەی کۆگا):.*$/gmu, '');
    return message.replace(/^(?:اللون|Color|ڕەنگ):\s*—\s*$/gmu, '').replace(/\n{3,}/g, '\n\n');
}

export default function Purchases({ purchases, traders, companies, filters, deletedCount, messageTemplates, vehicleLocations }: Props) {
    const { locale } = useLocale();
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Vehicle | null>(null);
    const [messageVehicle, setMessageVehicle] = useState<Vehicle | null>(null);
    const [sendVehicle, setSendVehicle] = useState<Vehicle | null>(null);
    const [historyVehicle, setHistoryVehicle] = useState<Vehicle | null>(null);
    const [attachmentVehicle, setAttachmentVehicle] = useState<Vehicle | null>(null);
    const [detailsVehicle, setDetailsVehicle] = useState<Vehicle | null>(null);
    const [approvalVehicle, setApprovalVehicle] = useState<Vehicle | null>(null);
    const [showImportFields, setShowImportFields] = useState(false);
    const [searchQuery, setSearchQuery] = useState(filters.search ?? '');
    const approvalForm = useForm({ delivery_approved_at: '', delivery_approval_note: '' });
    const [sendType, setSendType] = useState<'registration' | 'erbil_arrival'>('registration');
    const [sendLocale, setSendLocale] = useState<'ar' | 'en' | 'ckb' | 'all'>('ar');
    useEffect(() => { setSearchQuery(filters.search ?? ''); }, [filters.search]);
    useEffect(() => {
        const currentSearch = filters.search ?? '';
        if (searchQuery === currentSearch) return;
        const timer = window.setTimeout(() => {
            router.get('/purchases', { search: searchQuery || undefined, deleted: filters.deleted ? 1 : undefined }, { preserveState: true, preserveScroll: true, replace: true });
        }, 350);
        return () => window.clearTimeout(timer);
    }, [searchQuery, filters.search, filters.deleted]);
    const editApproval = (vehicle: Vehicle) => {
        setApprovalVehicle(vehicle);
        approvalForm.setData({ delivery_approved_at: vehicle.delivery_approved_at?.slice(0, 10) ?? '', delivery_approval_note: vehicle.delivery_approval_note ?? '' });
        approvalForm.clearErrors();
    };
    const preview = !sendVehicle ? '' : sendLocale === 'all'
        ? (['ar', 'ckb', 'en'] as const).map(locale => fillMessage(messageTemplates[sendType][locale], sendVehicle)).join('\n\n━━━━━━━━━━━━\n\n')
        : fillMessage(messageTemplates[sendType][sendLocale], sendVehicle);

    return <AppLayout fullWidth title="المشتريات" description={`${purchases.total} سيارة مشتراة`} action={<div className="flex flex-wrap gap-2">
        <DocumentVehicleMatcher/>
        <Button className="bg-slate-700 hover:bg-slate-800" onClick={() => router.get('/purchases', filters.deleted ? {} : { deleted: 1 })}>{filters.deleted ? 'عرض السيارات' : `المحذوفات (${deletedCount})`}</Button>
        <VehicleSpreadsheetImport/>
        <Button onClick={() => setOpen(true)}><span className="flex items-center gap-2"><Plus size={17}/>إضافة عملية شراء</span></Button>
    </div>}>
        <Card className="mb-5 flex flex-wrap items-center justify-between gap-3 p-4"><div className="relative max-w-lg flex-1"><Input name="search" value={searchQuery} onChange={event => setSearchQuery(event.target.value)} placeholder="بحث بـ VIN أو المخزون أو اللوت أو التاجر..." className="pr-10"/><Search className="absolute right-3 top-3 text-slate-400" size={18}/></div><Button type="button" className="bg-slate-700 hover:bg-slate-800" onClick={() => setShowImportFields(value => !value)}><span className="flex items-center gap-2">{showImportFields ? <EyeOff size={16}/> : <Eye size={16}/>} {showImportFields ? 'إخفاء بيانات الاستيراد' : 'عرض بيانات الاستيراد'}</span></Button></Card>

        <InfiniteScroll data="purchases" onlyNext preserveUrl={false} buffer={300} loading={<div className="flex items-center justify-center gap-2 py-6 text-sm font-bold text-indigo-600"><LoaderCircle className="animate-spin" size={20}/>جارٍ تحميل المزيد...</div>}>
            <Card className="overflow-hidden"><div className="overflow-x-auto"><table className="w-full min-w-[1550px] text-sm">
                <thead className="bg-slate-50 text-slate-500 dark:bg-slate-900/60"><tr>{['تسلسل', 'تاريخ الإدخال بالنظام', 'المخزون', 'رقم اللوت', 'VIN', 'السيارة', 'مصدر السيارة', 'المعبر', ...(showImportFields ? ['رقم الحاوية', 'رقم BL', 'الإفراج', 'الوجهة', 'تاريخ التنزيل', 'السائق', 'تاريخ الوصول إلى أربيل'] : []), 'الشركة المستلمة', 'موافقة التسليم', 'الزبون / الشركة', 'رقم الهاتف', 'موقع السيارة', 'التكلفة الحالية', 'المرفقات', 'الإجراءات'].map(header => <th key={header} className="whitespace-nowrap p-3 text-right">{header}</th>)}</tr></thead>
                <tbody>{purchases.data.map((vehicle, index) => <tr key={vehicle.id} className="border-t border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50">
                    <td className="p-3 text-center font-black text-slate-500">{index + 1}</td><td className="p-3">{formatDate(vehicle.created_at)}</td><td className="p-3 font-black text-indigo-600 dark:text-indigo-400">{vehicle.stock_no}</td><td className="p-3">{vehicle.lot_no ?? '—'}</td><td className="p-3 font-mono text-xs" dir="ltr">{vehicle.vin}</td>
                    <td className="p-3"><b>{vehicle.make} {vehicle.model}</b><div className="text-xs text-slate-400">{vehicle.year ?? '—'} · {vehicle.color ?? '—'}</div></td><td className="p-3">{vehicle.source || '—'}</td><td className="p-3 font-bold">{vehicle.crossing_point || '—'}</td>{showImportFields && <><td className="p-3">{vehicle.container?.container_no || '—'}</td><td className="p-3">{vehicle.bill_of_lading || vehicle.container?.bill_of_lading || '—'}</td><td className="p-3">{vehicle.release_status === 'released' ? 'مفرج عنها' : vehicle.release_status === 'not_released' ? 'غير مفرج عنها' : '—'}</td><td className="p-3">{vehicle.destination || '—'}</td><td className="p-3">{formatDate(vehicle.unloaded_at)}</td><td className="p-3">{vehicle.internal_driver_name || '—'}</td><td className="p-3">{formatDate(vehicle.arrival_date)}</td></>}<td className="p-3"><select disabled={filters.deleted} value={vehicle.consignee_trader_id ?? ''} onChange={event => router.put(`/vehicles/${vehicle.id}/consignee-trader`, { consignee_trader_id: event.target.value || null }, { preserveScroll: true })} className="h-10 min-w-48 rounded-xl border border-slate-300 bg-white px-2 text-sm font-bold dark:border-slate-600 dark:bg-slate-800"><option value="">{vehicle.consignee_trader?.name ?? 'اختر الشركة'}</option>{companies.map(company => <option key={company.id} value={company.id}>{company.name}{company.phone ? ` · ${company.phone}` : ''}</option>)}</select></td><td className="p-3">{vehicle.delivery_approved_at ? <button type="button" disabled={filters.deleted} onClick={() => editApproval(vehicle)} className="inline-flex items-center gap-1 rounded-lg border border-emerald-200 px-2 py-1 text-xs font-bold text-emerald-700 disabled:opacity-50"><Eye size={13}/>{vehicle.delivery_approved_at.slice(0, 10)}</button> : <button type="button" disabled={filters.deleted} onClick={() => editApproval(vehicle)} className="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2 py-1 text-xs font-bold text-slate-600 disabled:opacity-50"><ClipboardCheck size={13}/>إدخال الموافقة</button>}{vehicle.delivery_approval_note && <div className="max-w-48 whitespace-normal text-xs text-slate-500">{vehicle.delivery_approval_note}</div>}</td><td className="p-3"><select disabled={filters.deleted} value={vehicle.trader?.id ?? ''} onChange={event => router.put(`/vehicles/${vehicle.id}/trader`, { trader_id: event.target.value }, { preserveScroll: true })} className="h-10 min-w-44 rounded-xl border border-slate-300 bg-white px-2 text-sm font-bold dark:border-slate-600 dark:bg-slate-800">{traders.map(trader => <option key={trader.id} value={trader.id}>{trader.name}</option>)}</select></td><td className="p-3 font-mono" dir="ltr">{vehicle.trader?.phone ?? '—'}</td><td className="p-3"><select disabled={filters.deleted} value={vehicle.vehicle_location_id ?? ''} onChange={event => router.put(`/vehicles/${vehicle.id}/location`, { vehicle_location_id: event.target.value }, { preserveScroll: true })} className="h-10 min-w-40 rounded-xl border-2 bg-white px-2 text-sm font-bold dark:bg-slate-800" style={{ borderColor: vehicle.location?.color ?? '#cbd5e1', color: vehicle.location?.color ?? undefined }}>{vehicleLocations.map(location => <option key={location.id} value={location.id}>{locale === 'en' ? location.name_en : location.name_ar}</option>)}</select></td><td className="p-3 font-black">{money(vehicle.total_cost)}</td>
                    <td className="p-3"><button type="button" onClick={() => setAttachmentVehicle(vehicle)} className="inline-flex items-center gap-1 rounded-lg px-3 py-2 font-bold text-indigo-700 hover:bg-indigo-50 dark:text-indigo-300"><Paperclip size={16}/>{vehicle.attachments?.length ?? 0}</button></td>
                    <td className="p-3"><div className="flex items-center gap-1"><button type="button" onClick={() => setDetailsVehicle(vehicle)} title="معلومات السيارة" className="rounded-lg p-2 text-sky-600 hover:bg-sky-50"><Info size={17}/></button>{filters.deleted ? <button type="button" onClick={() => router.post(`/vehicles/${vehicle.id}/restore`)} title="استرجاع" className="rounded-lg p-2 text-emerald-600 hover:bg-emerald-50"><RotateCcw size={17}/></button> : <><button type="button" onClick={() => setHistoryVehicle(vehicle)} title="سجل المواقع" className="rounded-lg p-2 text-amber-600 hover:bg-amber-50"><Clock3 size={16}/></button><button type="button" onClick={() => setEditing(vehicle)} title="تعديل" className="rounded-lg p-2 text-indigo-600 hover:bg-indigo-50"><Pencil size={16}/></button><button type="button" onClick={() => setSendVehicle(vehicle)} disabled={!vehicle.trader?.phone} title="إرسال واتساب" className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-2 font-bold text-white disabled:cursor-not-allowed disabled:opacity-40"><Send size={15}/>إرسال</button><button type="button" onClick={() => setMessageVehicle(vehicle)} title="سجل الرسائل" className="inline-flex items-center gap-1 rounded-lg px-3 py-2 font-bold text-emerald-700 hover:bg-emerald-50 dark:text-emerald-400"><MessageCircle size={16}/>{vehicle.message_logs?.length ?? 0}</button><button type="button" onClick={() => window.confirm(`حذف السيارة ${vehicle.stock_no}؟ يمكن استرجاعها من المحذوفات.`) && router.delete(`/vehicles/${vehicle.id}`, { preserveScroll: true })} title="حذف" className="rounded-lg p-2 text-red-600 hover:bg-red-50"><Trash2 size={17}/></button></>}</div></td>
                </tr>)}{!purchases.data.length && <tr><td colSpan={showImportFields ? 23 : 16} className="p-12 text-center text-slate-400"><PackageOpen className="mx-auto mb-3" size={40}/>{filters.deleted ? 'لا توجد سيارات محذوفة' : 'لا توجد مشتريات'}</td></tr>}</tbody>
            </table></div></Card>
        </InfiniteScroll>

        <Modal open={open} onClose={() => setOpen(false)} title="إضافة عملية شراء">
            <PurchaseForm traders={traders} onSuccess={() => setOpen(false)}/>
        </Modal>
        <Modal open={Boolean(editing)} onClose={() => setEditing(null)} title="تعديل معلومات السيارة">{editing && <PurchaseForm vehicle={editing} traders={traders} onSuccess={() => setEditing(null)}/>}</Modal>
        <Modal open={Boolean(approvalVehicle)} onClose={() => setApprovalVehicle(null)} title={`${approvalVehicle?.delivery_approved_at ? 'عرض وتعديل موافقة التسليم' : 'موافقة التسليم'} ${approvalVehicle ? `· ${approvalVehicle.stock_no}` : ''}`}>
            <form onSubmit={event => { event.preventDefault(); if (!approvalVehicle) return; approvalForm.put(`/vehicles/${approvalVehicle.id}/delivery-approval`, { preserveScroll: true, onSuccess: () => setApprovalVehicle(null) }); }} className="grid gap-4 p-5">
                <Field label="تاريخ الموافقة"><Input type="date" value={approvalForm.data.delivery_approved_at} onChange={event => approvalForm.setData('delivery_approved_at', event.target.value)} required/>{approvalForm.errors.delivery_approved_at && <p className="mt-1 text-xs text-red-600">{approvalForm.errors.delivery_approved_at}</p>}</Field>
                <Field label="ملاحظة الموافقة"><textarea value={approvalForm.data.delivery_approval_note} onChange={event => approvalForm.setData('delivery_approval_note', event.target.value)} rows={4} maxLength={2000} className="w-full rounded-xl border border-slate-300 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-900" placeholder="أدخل ملاحظة الموافقة إن وجدت"/>{approvalForm.errors.delivery_approval_note && <p className="mt-1 text-xs text-red-600">{approvalForm.errors.delivery_approval_note}</p>}</Field>
                <div className="flex justify-end border-t pt-4"><Button disabled={approvalForm.processing}>{approvalForm.processing ? 'جارٍ الحفظ...' : 'حفظ الموافقة'}</Button></div>
            </form>
        </Modal>
        <Modal open={Boolean(detailsVehicle)} onClose={() => setDetailsVehicle(null)} title="معلومات السيارة">
            {detailsVehicle && <div className="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">
                {[
                    ['تاريخ الإدخال بالنظام', formatDate(detailsVehicle.created_at)], ['تاريخ الشراء', formatDate(detailsVehicle.purchased_at)],
                    ['تاريخ الإدخال', formatDate(detailsVehicle.entry_date)], ['تاريخ فتح الحاوية', formatDate(detailsVehicle.container_opened_date)],
                    ['تاريخ الوصول إلى المعبر', formatDate(detailsVehicle.border_arrival_date)], ['تاريخ الوصول', formatDate(detailsVehicle.arrival_date)],
                    ['رقم المخزون', detailsVehicle.stock_no], ['رقم اللوت', detailsVehicle.lot_no ?? '—'], ['VIN', detailsVehicle.vin],
                    ['السيارة', `${detailsVehicle.make} ${detailsVehicle.model} ${detailsVehicle.year ?? ''}`], ['اللون', detailsVehicle.color ?? '—'], ['مصدر السيارة', detailsVehicle.source ?? 'غير مسجل'],
                    ['الشركة المصدرة', detailsVehicle.trader?.name ?? '—'], ['رقم الهاتف', detailsVehicle.trader?.phone ?? '—'],
                    ['رقم الحاوية', detailsVehicle.container?.container_no ?? '—'], ['رقم BL', detailsVehicle.bill_of_lading ?? detailsVehicle.container?.bill_of_lading ?? '—'],
                    ['الإفراج', detailsVehicle.release_status === 'released' ? 'مفرج عنها' : detailsVehicle.release_status === 'not_released' ? 'غير مفرج عنها' : '—'],
                    ['المعبر', detailsVehicle.crossing_point ?? '—'], ['الشركة المستلمة', detailsVehicle.consignee_trader?.name ?? detailsVehicle.consignee_name ?? '—'],
                    ['الوجهة', detailsVehicle.destination ?? '—'], ['تاريخ التنزيل', formatDate(detailsVehicle.unloaded_at)],
                    ['السائق', detailsVehicle.internal_driver_name ?? '—'], ['تاريخ الوصول إلى أربيل', formatDate(detailsVehicle.arrival_date)],
                    ['موقع السيارة', detailsVehicle.location ? (locale === 'en' ? detailsVehicle.location.name_en : detailsVehicle.location.name_ar) : '—'],
                    ['التكلفة الحالية', money(detailsVehicle.total_cost)],
                ].map(([label, value]) => <div key={label} className="rounded-xl bg-slate-50 p-3 dark:bg-slate-800"><div className="text-xs font-bold text-slate-500">{label}</div><div className="mt-1 break-words font-black" dir={label === 'VIN' || label === 'رقم الهاتف' ? 'ltr' : undefined}>{value}</div></div>)}
            </div>}
        </Modal>
        <Modal open={Boolean(attachmentVehicle)} onClose={() => setAttachmentVehicle(null)} title={`مرفقات السيارة ${attachmentVehicle?.stock_no ?? ''}`}>
            {attachmentVehicle && <div className="space-y-4 p-5">
                {!filters.deleted && <Form action={`/vehicles/${attachmentVehicle.id}/attachments`} method="post" encType="multipart/form-data" resetOnSuccess onSuccess={() => setAttachmentVehicle(null)} className="rounded-xl border border-dashed border-indigo-300 bg-indigo-50/50 p-4 dark:border-indigo-800 dark:bg-indigo-950/20">{({ processing, errors }) => <><div className="flex flex-wrap items-center gap-2"><label className="cursor-pointer rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold dark:border-slate-700 dark:bg-slate-900"><span className="flex items-center gap-2"><Paperclip size={17}/>اختيار صورة أو PDF</span><input name="file" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required className="sr-only"/></label><Button disabled={processing}>{processing ? 'جارٍ الرفع...' : 'إرفاق الملف'}</Button></div>{errors.file && <p className="mt-2 text-xs font-bold text-red-600">{errors.file}</p>}<p className="mt-2 text-xs text-slate-500">الحد الأقصى 10 MB للملف.</p></>}</Form>}
                <div className="grid gap-4 sm:grid-cols-2">{attachmentVehicle.attachments?.map(file => <div key={file.id} className="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                    <a href={`/vehicles/${attachmentVehicle.id}/attachments/${file.id}`} target="_blank" rel="noreferrer" className="block bg-slate-100 dark:bg-slate-800">{file.mime_type === 'application/pdf' ? <iframe src={`/vehicles/${attachmentVehicle.id}/attachments/${file.id}#toolbar=0`} title={file.original_name} className="pointer-events-none h-48 w-full"/> : <img src={`/vehicles/${attachmentVehicle.id}/attachments/${file.id}`} alt={file.original_name} className="h-48 w-full object-contain"/>}</a>
                    <div className="flex items-center justify-between gap-2 p-3"><div className="min-w-0"><b className="block truncate text-sm">{file.original_name}</b><span className="text-xs text-slate-500">{(file.size / 1024 / 1024).toFixed(2)} MB</span></div>{!filters.deleted && <button type="button" onClick={() => window.confirm('حذف هذا المرفق؟') && router.delete(`/vehicles/${attachmentVehicle.id}/attachments/${file.id}`, { onSuccess: () => setAttachmentVehicle(null) })} className="rounded-lg p-2 text-red-600 hover:bg-red-50"><Trash2 size={16}/></button>}</div>
                </div>)}{!attachmentVehicle.attachments?.length && <div className="col-span-full rounded-xl border border-dashed p-8 text-center text-sm text-slate-400"><FileImage className="mx-auto mb-2"/>لا توجد مرفقات لهذه السيارة</div>}</div>
            </div>}
        </Modal>
        <Modal open={Boolean(historyVehicle)} onClose={() => setHistoryVehicle(null)} title="سجل مواقع السيارة"><div className="space-y-3 p-5">{historyVehicle?.location_history?.map(item => <div key={item.id} className="flex gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700"><span className="mt-1 size-3 shrink-0 rounded-full" style={{ backgroundColor: item.to_location.color }}/><div><b>{locale === 'en' ? item.to_location.name_en : item.to_location.name_ar}</b><div className="text-xs text-slate-500">{new Date(item.changed_at).toLocaleString()}</div>{item.from_location && <div className="text-xs text-slate-400">من: {locale === 'en' ? item.from_location.name_en : item.from_location.name_ar}</div>}{item.note && <p className="mt-1 text-sm">{item.note}</p>}</div></div>)}{!historyVehicle?.location_history?.length && <div className="py-10 text-center text-slate-400">لا توجد تغييرات مسجلة بعد.</div>}</div></Modal>
        <Modal open={Boolean(messageVehicle)} onClose={() => setMessageVehicle(null)} title="سجل رسائل السيارة">
            <div className="space-y-4 p-5">{messageVehicle?.message_logs?.map(log => <div key={log.id} className="rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2"><div><b>{log.template_type === 'registration' ? 'رسالة التسجيل قبل الحدود' : 'رسالة الوصول إلى أربيل'}</b><div className="text-xs text-slate-500">{log.locale.toUpperCase()} · {log.phone ?? 'بدون رقم'} · {log.sent_at ? new Date(log.sent_at).toLocaleString() : '—'}</div></div><span className={`rounded-full px-2.5 py-1 text-xs font-bold ${log.status === 'sent' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'}`}>{log.status === 'sent' ? 'تم الإرسال' : 'فشل الإرسال'}</span></div>
                <pre className="whitespace-pre-wrap rounded-xl bg-slate-50 p-3 font-sans text-sm leading-7 dark:bg-slate-800">{log.message}</pre>
                {log.reply ? <div className="mt-3 rounded-xl border-s-4 border-indigo-500 bg-indigo-50 p-3 text-sm dark:bg-indigo-950/40"><b className="block text-xs text-indigo-700 dark:text-indigo-300">جواب التاجر</b>{log.reply}<div className="mt-1 text-[11px] text-slate-500">{log.replied_at ? new Date(log.replied_at).toLocaleString() : ''}</div></div> : <Form action={`/vehicle-message-logs/${log.id}/reply`} method="put" onSuccess={() => setMessageVehicle(null)} className="mt-3">{({ processing, errors }) => <><textarea name="reply" rows={3} required placeholder="اكتب جواب التاجر هنا..." className="w-full rounded-xl border border-slate-300 bg-white p-3 text-sm dark:border-slate-600 dark:bg-slate-800"/>{errors.reply && <p className="text-xs text-red-600">{errors.reply}</p>}<div className="mt-2 flex justify-end"><Button disabled={processing}>حفظ الجواب</Button></div></>}</Form>}
            </div>)}{!messageVehicle?.message_logs?.length && <div className="py-10 text-center text-slate-400"><MessageCircle className="mx-auto mb-3" size={40}/>لم تُرسل رسائل لهذه السيارة بعد.</div>}</div>
        </Modal>
        <Modal open={Boolean(sendVehicle)} onClose={() => setSendVehicle(null)} title="إرسال رسالة واتساب">
            {sendVehicle && <Form action={`/vehicles/${sendVehicle.id}/send-message`} method="post" onSuccess={() => setSendVehicle(null)} className="space-y-4 p-5">{({ processing, errors }) => <><div className="grid gap-4 sm:grid-cols-2"><Field label="نوع الرسالة"><Select name="template_type" value={sendType} onChange={event => setSendType(event.target.value as typeof sendType)}><option value="registration">التسجيل قبل الحدود</option><option value="erbil_arrival">الوصول إلى أربيل</option></Select></Field><Field label="لغة الرسالة"><Select name="locale" value={sendLocale} onChange={event => setSendLocale(event.target.value as typeof sendLocale)}><option value="all">اللغات الثلاث في رسالة واحدة</option><option value="ar">العربية</option><option value="ckb">کوردی</option><option value="en">English</option></Select></Field></div><div className="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800"><b>{sendVehicle.trader?.name}</b><div dir="ltr" className="font-mono text-xs text-slate-500">{sendVehicle.trader?.phone}</div></div><pre className="max-h-80 overflow-auto whitespace-pre-wrap rounded-xl border border-slate-200 p-4 font-sans text-sm leading-7 dark:border-slate-700">{preview}</pre>{errors.message && <p className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700">{errors.message}</p>}<div className="flex justify-end"><Button disabled={processing}>{processing ? 'جارٍ الإرسال...' : 'إرسال عبر واتساب'}</Button></div></>}</Form>}
        </Modal>
    </AppLayout>;
}
