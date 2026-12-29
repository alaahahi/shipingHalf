import GarageSelect, { GarageChoice } from '../../components/GarageSelect';
import LocationMessage, { CrossingField } from '../../components/LocationMessage';
import { Form, InfiniteScroll, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ClipboardCheck, Clock3, Eye, EyeOff, FileImage, FileSpreadsheet, Info, LoaderCircle, MessageCircle, PackageOpen, Paperclip, Pencil, Plus, Receipt, RotateCcw, Search, Send, ShoppingCart, SlidersHorizontal, Trash2, X } from 'lucide-react';
import { clsx } from 'clsx';
import { FormEvent, useEffect, useRef, useState } from 'react';
import AppLayout from '../../components/AppLayout';
import BulkVehicleLocation from '../../components/BulkVehicleLocation';
import LocationChangeDateFilter from '../../components/LocationChangeDateFilter';
import { VehicleSpreadsheetImport } from '../../components/SpreadsheetImport';
import { Button, Card, Field, formatDate, Input, Modal, money, Select } from '../../components/UI';
import { Pagination, Trader, Vehicle } from '../../types';

const vehicleStatusLabels: Record<string, string> = { port_arrived: 'وصلت الميناء', road_transport: 'نقل بري', allocated: 'تم توزيع التكلفة', sold: 'مباعة' };

const MEDIA_MIME = /^(image\/(jpeg|png|webp|gif)|video\/(mp4|webm|quicktime))$/;

async function uploadLocalFile(file: File, vehicleId: number) {
    await new Promise<void>((resolve, reject) =>
        router.post(`/vehicles/${vehicleId}/attachments/file`, { file } as any, {
            preserveScroll: true,
            onSuccess: () => resolve(),
            onError: errors => reject(new Error((Object.values(errors)[0] as string) ?? 'تعذر رفع الملف.')),
        })
    );
}

async function uploadMediaDirectly(file: File, endpoint: string, owner: string) {
    const authResponse = await fetch('/api/imagekit/upload-auth', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const auth = await authResponse.json();
    if (!authResponse.ok) throw new Error(auth.message ?? 'تعذر تجهيز رفع ImageKit.');
    const payload = new FormData();
    payload.append('file', file);
    payload.append('fileName', file.name);
    payload.append('publicKey', auth.publicKey);
    payload.append('token', auth.token);
    payload.append('expire', String(auth.expire));
    payload.append('signature', auth.signature);
    payload.append('folder', `/haulf-logistics/${owner}`);
    const uploadResponse = await fetch('https://upload.imagekit.io/api/v1/files/upload', { method: 'POST', body: payload });
    const uploaded = await uploadResponse.json();
    if (!uploadResponse.ok) throw new Error(uploaded.message ?? 'فشل رفع الملف إلى ImageKit.');
    await new Promise<void>((resolve, reject) => router.post(endpoint, { file_id: uploaded.fileId, url: uploaded.url, file_name: file.name, mime_type: file.type, size: file.size }, { preserveScroll: true, onSuccess: () => resolve(), onError: errors => reject(new Error(Object.values(errors)[0] ?? 'تم رفع الملف لكن تعذر ربطه بالسجل.')) }));
}
import { VehicleLocation } from '../../types';
import { useLocale } from '../../components/Locale';
import DocumentVehicleMatcher from '../../components/DocumentVehicleMatcher';
import VehicleSaleModal from '../../components/VehicleSaleModal';

type Templates = Record<'registration' | 'erbil_arrival', Record<'ar' | 'en' | 'ckb', string>>;
type Props = { garages?: GarageChoice[]; purchases: Pagination<Vehicle>; traders: Trader[]; companies: Trader[]; filters: { search?: string; deleted?: boolean; location?:string; source?:string; approval?:string; consignee?:string; moved_from?:string; moved_to?:string }; deletedCount: number; messageTemplates: Templates; vehicleLocations: VehicleLocation[]; sources:string[]; deliveries?: Vehicle[] | null };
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
        <Field label="رقم المخزون"><Input value={form.data.stock_no} onChange={event => form.setData('stock_no', event.target.value)} required={!vehicle}/>{form.errors.stock_no && <p className="mt-1 text-xs text-red-600">{form.errors.stock_no}</p>}</Field>
        <Field label="VIN"><div className="relative"><Input value={form.data.vin} onChange={event => updateVin(event.target.value)} minLength={11} maxLength={17} className="pl-10 font-mono uppercase" dir="ltr" required/>{vinState.status === 'checking' && <LoaderCircle className="absolute left-3 top-3 animate-spin text-indigo-500" size={18}/>} {vinState.status === 'available' && <CheckCircle2 className="absolute left-3 top-3 text-emerald-600" size={18}/>} {['duplicate', 'invalid', 'error'].includes(vinState.status) && <AlertTriangle className="absolute left-3 top-3 text-red-600" size={18}/>}</div>{form.errors.vin && <p className="mt-1 text-xs text-red-600">{form.errors.vin}</p>}</Field>
        {vinState.status !== 'idle' && <div className={`col-span-full rounded-xl border p-3 text-sm font-bold ${vinState.status === 'available' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : vinState.status === 'checking' ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-red-200 bg-red-50 text-red-800'}`}>{vinState.message}</div>}
        <Field label="الماركة"><Input value={form.data.make} onChange={event => form.setData('make', event.target.value)} required/></Field><Field label="الموديل"><Input value={form.data.model} onChange={event => form.setData('model', event.target.value)} required/></Field><Field label="السنة"><Input value={form.data.year} onChange={event => form.setData('year', event.target.value)} type="number" min="1900" max="2100"/></Field><Field label="اللون"><Input value={form.data.color} onChange={event => form.setData('color', event.target.value)}/></Field><Field label="مصدر السيارة"><Input value={form.data.source} onChange={event => form.setData('source', event.target.value)} placeholder="مثال: Excel النجوم، إدخال يدوي، معرض..." maxLength={150}/></Field>
        {Object.keys(form.errors).length > 0 && <div className="col-span-full rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700">يرجى مراجعة بيانات عملية الشراء.</div>}
        <div className="col-span-full flex justify-end border-t pt-4"><Button disabled={form.processing || ['checking', 'duplicate', 'invalid'].includes(vinState.status)}>{form.processing ? 'جارٍ الحفظ...' : vehicle ? 'حفظ التعديلات' : 'حفظ عملية الشراء'}</Button></div>
    </form>;
}

function fillMessage(template: string, vehicle: Vehicle) {
    const values = { stock_no: vehicle.stock_no ?? '—', vin: vehicle.vin, lot_no: vehicle.lot_no ?? '—', year: vehicle.year ?? '—', make: vehicle.make, model: vehicle.model, color: vehicle.color ?? '—', trader: vehicle.trader?.name ?? '—' };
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

export default function Purchases({ garages = [], purchases, traders, companies, filters, deletedCount, messageTemplates, vehicleLocations, sources, deliveries: propDeliveries }: Props) {
    const { locale } = useLocale();
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Vehicle | null>(null);
    const [messageVehicle, setMessageVehicle] = useState<Vehicle | null>(null);
    const [sendVehicle, setSendVehicle] = useState<Vehicle | null>(null);
    const [historyVehicle, setHistoryVehicle] = useState<Vehicle | null>(null);
    const [attachmentVehicle, setAttachmentVehicle] = useState<Vehicle | null>(null);
    const [attachmentFile, setAttachmentFile] = useState<File | null>(null);
    const [attachmentBusy, setAttachmentBusy] = useState(false);
    const [attachmentError, setAttachmentError] = useState('');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [bulkLocation, setBulkLocation] = useState('');
    const [detailsVehicle, setDetailsVehicle] = useState<Vehicle | null>(null);
    const [approvalVehicle, setApprovalVehicle] = useState<Vehicle | null>(null);
    const [receiptVehicle, setReceiptVehicle] = useState<Vehicle | null>(null);
    const [saleVehicle, setSaleVehicle] = useState<Vehicle | null>(null);
    const [showImportFields, setShowImportFields] = useState(false);
    const [searchQuery, setSearchQuery] = useState(filters.search ?? '');
    const [multiLineSearch, setMultiLineSearch] = useState(() => (filters.search ?? '').includes('\n'));
    const toggleMultiLineSearch = (multiLine: boolean) => {
        setMultiLineSearch(multiLine);
        setSearchQuery(query => {
            const words = query.split(/[\s,،;]+/).filter(Boolean);
            if (! multiLine) return query.split(/\s*[\r\n]+\s*/).join(' ').trim();
            // Only a pasted list of VINs or stock numbers is split; a name such as "Toyota Camry" stays on one line.
            return words.length > 1 && words.every(word => /^(?=.*\d)[A-Za-z0-9]{6,}$/.test(word)) ? words.join('\n') : query;
        });
    };
    const searchCancel = useRef<(() => void) | null>(null);
    const searchVersion = useRef(0);
    const approvalForm = useForm({ delivery_approved_at: '', delivery_approval_note: '' });
    const [filtersOpen, setFiltersOpen] = useState(!!(filters.location || filters.source || filters.approval || filters.consignee || filters.moved_from || filters.moved_to));
    const [activeTab, setActiveTab] = useState<'purchases' | 'delivery'>('purchases');
    const [deliveriesLoading, setDeliveriesLoading] = useState(false);
    const activeFilterCount = [filters.location, filters.source, filters.approval, filters.consignee, filters.moved_from || filters.moved_to].filter(Boolean).length;
    const deliveryParams = () => ({ search: searchQuery || undefined, deleted: filters.deleted ? 1 : undefined, location: filters.location || undefined, source: filters.source || undefined, approval: filters.approval || undefined, consignee: filters.consignee || undefined, moved_from: filters.moved_from || undefined, moved_to: filters.moved_to || undefined });
    const exportUrl = '/purchases/export?' + new URLSearchParams(Object.entries({ tab: activeTab === 'delivery' ? 'delivery' : undefined, search: searchQuery.trim() || undefined, deleted: filters.deleted && activeTab !== 'delivery' ? '1' : undefined, location: filters.location, source: filters.source, approval: filters.approval, consignee: filters.consignee, moved_from: filters.moved_from, moved_to: filters.moved_to }).filter((entry): entry is [string, string] => Boolean(entry[1]))).toString();
    const switchToDelivery = () => { setActiveTab('delivery'); setDeliveriesLoading(true); router.get('/purchases', deliveryParams(), { only: ['deliveries'], preserveState: true, preserveScroll: false, replace: true, onFinish: () => setDeliveriesLoading(false) }); };
    const [crossing,setCrossing] = useState('');
    const [sendType, setSendType] = useState<'registration' | 'erbil_arrival'>('registration');
    const [sendLocale, setSendLocale] = useState<'ar' | 'en' | 'ckb' | 'all'>('ar');
    useEffect(() => {
        const currentSearch = filters.search ?? '';
        // The server trims what it echoes back, so a trailing new line is not a new search.
        if (searchQuery.trim() === currentSearch) return;
        const version = ++searchVersion.current;
        const timer = window.setTimeout(() => {
            searchCancel.current?.();
            const params = { ...filters, search: searchQuery || undefined, deleted: filters.deleted ? 1 : undefined };
            if (activeTab === 'delivery') {
                router.get('/purchases', params, { only: ['deliveries', 'filters'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true, onCancelToken: token => { searchCancel.current = token.cancel; }, onFinish: () => { if (searchVersion.current === version) searchCancel.current = null; } });
            } else {
                router.get('/purchases', params, { only: ['purchases', 'filters'], reset: ['purchases'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true, onCancelToken: token => { searchCancel.current = token.cancel; }, onFinish: () => { if (searchVersion.current === version) searchCancel.current = null; } });
            }
        }, 500);
        return () => { window.clearTimeout(timer); searchCancel.current?.(); };
    }, [searchQuery, filters.search, filters.deleted, filters.location, filters.source, filters.approval, filters.consignee, filters.moved_from, filters.moved_to, activeTab]);
    const applyFilters = (next: Record<string, string | undefined>) => {
        const params = { ...filters, ...next, search: searchQuery || undefined, deleted: filters.deleted ? 1 : undefined };
        if (activeTab === 'delivery') {
            router.get('/purchases', params, { only: ['deliveries', 'filters'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true });
        } else {
            router.get('/purchases', params, { only: ['purchases', 'filters'], reset: ['purchases'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true });
        }
    };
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
        <Button variant="ghost" onClick={() => router.get('/purchases', filters.deleted ? {} : { deleted: 1 })}>{filters.deleted ? 'عرض السيارات' : `المحذوفات (${deletedCount})`}</Button>
        <BulkVehicleLocation/><VehicleSpreadsheetImport/>
        <Button onClick={() => setOpen(true)}><span className="flex items-center gap-2"><Plus size={17}/>إضافة عملية شراء</span></Button>
    </div>}>
        <Card className="mb-4 p-4"><div className={clsx('flex flex-wrap gap-3', multiLineSearch ? 'items-start' : 'items-center')}>{multiLineSearch ? <div className="relative min-w-52 flex-1"><textarea name="search" rows={6} dir="auto" className="input pe-10" value={searchQuery} onChange={event => setSearchQuery(event.target.value)} placeholder="رقم شاصي بكل سطر..."/>{searchQuery && <button type="button" onClick={() => setSearchQuery('')} className="ibtn absolute end-1.5 top-1.5" aria-label="مسح"><X size={16}/></button>}</div> : <div className="search min-w-52 flex-1"><Search size={18}/><input name="search" value={searchQuery} onChange={event => setSearchQuery(event.target.value)} onPaste={event => { const pasted = event.clipboardData.getData('text'); if (!/[\r\n]/.test(pasted)) return; event.preventDefault(); const field = event.currentTarget; const next = field.value.slice(0, field.selectionStart ?? 0) + pasted.trim().split(/\s*[\r\n]+\s*/).join(' ') + field.value.slice(field.selectionEnd ?? 0); setSearchQuery(next); }} placeholder="بحث بـ VIN أو المخزون أو التاجر..."/>{searchQuery && <button type="button" onClick={() => setSearchQuery('')} className="ibtn absolute end-1.5" aria-label="مسح"><X size={16}/></button>}</div>}<label className="flex h-[42px] cursor-pointer items-center gap-2 text-xs font-bold"><input type="checkbox" role="switch" className="switch" checked={multiLineSearch} onChange={event => toggleMultiLineSearch(event.target.checked)}/><span>عدة أسطر</span></label><button type="button" onClick={() => setFiltersOpen(v => !v)} className={clsx('btn', (filtersOpen || activeFilterCount > 0) ? 'btn-soft' : 'btn-ghost')}><SlidersHorizontal size={15}/>الفلاتر{activeFilterCount > 0 && <span className="grid size-5 place-items-center rounded-full bg-[var(--accent)] text-[11px] text-[var(--on-accent)]">{activeFilterCount}</span>}</button><a href={exportUrl} download className="btn btn-ghost"><FileSpreadsheet size={15}/>تصدير Excel</a><Button type="button" variant="ghost" onClick={() => setShowImportFields(v => !v)}><span className="flex items-center gap-2">{showImportFields ? <EyeOff size={16}/> : <Eye size={16}/>}{showImportFields ? 'إخفاء' : 'الاستيراد'}</span></Button></div>{filtersOpen && <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-5"><LocationChangeDateFilter from={filters.moved_from} to={filters.moved_to} onChange={applyFilters}/><Select value={filters.location ?? ''} onChange={event => applyFilters({ location: event.target.value || undefined })}><option value="">كل المواقع</option>{vehicleLocations.map(location => <option key={location.id} value={location.id}>{locale === 'en' ? location.name_en : location.name_ar}</option>)}</Select><Select value={filters.source ?? ''} onChange={event => applyFilters({ source: event.target.value || undefined })}><option value="">كل المصادر</option>{sources.map(source => <option key={source}>{source}</option>)}</Select><Select value={filters.approval ?? ''} onChange={event => applyFilters({ approval: event.target.value || undefined })}><option value="">كل الموافقات</option><option value="approved">موافق عليها</option><option value="pending">بانتظار الموافقة</option></Select><Select value={filters.consignee ?? ''} onChange={event => applyFilters({ consignee: event.target.value || undefined })}><option value="">كل الشركات المستلمة</option>{companies.map(company => <option key={company.id} value={company.id}>{company.name}</option>)}</Select>{activeFilterCount > 0 && <button type="button" onClick={() => applyFilters({ location: undefined, source: undefined, approval: undefined, consignee: undefined, moved_from: undefined, moved_to: undefined })} className="btn btn-ghost !text-[var(--bad)]">مسح الفلاتر</button>}</div>}</Card>
        <div className="mb-4 max-w-full"><div className="tabs" role="tablist"><button type="button" role="tab" aria-selected={activeTab === 'purchases'} onClick={() => setActiveTab('purchases')} className="tab">المشتريات <span className="opacity-70">({purchases.total})</span></button><button type="button" role="tab" aria-selected={activeTab === 'delivery'} onClick={switchToDelivery} className="tab">تم التسليم{propDeliveries != null && <span className="opacity-70">({propDeliveries.length})</span>}</button></div></div>
        {selectedIds.length > 0 && <Card className="mb-4 flex flex-wrap items-center gap-2 !bg-[color-mix(in_srgb,var(--accent)_10%,var(--card))] p-3"><b className="px-2 text-sm">تم تحديد {selectedIds.length} سيارة</b><Select value={bulkLocation} onChange={event => setBulkLocation(event.target.value)}><option value="">اختر موقعاً جماعياً</option>{vehicleLocations.map(location => <option key={location.id} value={location.id}>{locale === 'en' ? location.name_en : location.name_ar}</option>)}</Select><Button disabled={!bulkLocation} onClick={() => router.put('/vehicles/bulk-location', { vehicle_ids: selectedIds, vehicle_location_id: bulkLocation }, { preserveScroll: true, onSuccess: () => { setSelectedIds([]); setBulkLocation(''); } })}>تطبيق الموقع</Button><Button variant="ghost" onClick={() => setSelectedIds([])}>إلغاء التحديد</Button></Card>}

        {activeTab === 'delivery' && <Card className="overflow-hidden mb-5">{deliveriesLoading ? <div className="flex items-center justify-center gap-3 py-16 text-indigo-600"><LoaderCircle className="animate-spin" size={24}/><span className="font-bold">جارٍ تحميل بيانات التسليم...</span></div> : propDeliveries == null ? null : <div className="overflow-x-auto"><table className="w-full text-sm" dir="rtl"><thead><tr>{['المخزون','السيارة','رقم الحاوية','الشركة المستلمة','موافقة التسليم','الزبون / التاجر','موقع السيارة','المرفقات','إجراءات'].map(h => <th key={h} className="whitespace-nowrap p-3">{h}</th>)}</tr></thead><tbody>{propDeliveries.map(vehicle => <tr key={vehicle.id}><td className="p-3">{vehicle.stock_no ? <span className="pill pill-accent">{vehicle.stock_no}</span> : '—'}</td><td className="p-3"><b>{vehicle.make} {vehicle.model}</b><div className="text-xs text-slate-400">{vehicle.year ?? '—'} · {vehicle.color ?? '—'}</div></td><td className="p-3 font-mono text-xs" dir="ltr">{vehicle.container?.container_no || '—'}</td><td className="p-3 font-bold">{vehicle.consignee_trader?.name ?? <span className="text-slate-400">—</span>}</td><td className="p-3">{vehicle.delivery_approved_at ? <button type="button" onClick={() => editApproval(vehicle)} className="pill pill-good cursor-pointer"><CheckCircle2 size={14}/>{vehicle.delivery_approved_at.slice(0,10)}</button> : <button type="button" onClick={() => editApproval(vehicle)} className="pill pill-warn cursor-pointer"><ClipboardCheck size={14}/>بانتظار الموافقة</button>}{vehicle.delivery_approval_note && <div className="mt-1 max-w-40 truncate text-xs text-slate-500">{vehicle.delivery_approval_note}</div>}</td><td className="p-3">{vehicle.trader?.name ?? '—'}</td><td className="p-3"><select value={vehicle.location ? vehicle.vehicle_location_id : ''} onChange={event => router.put(`/vehicles/${vehicle.id}/location`, { vehicle_location_id: event.target.value }, { preserveScroll: true, only: ['deliveries', 'locationChanges'] })} className="input input-sm !w-auto min-w-36 !border-2 font-semibold" style={{ borderColor: vehicle.location?.color ?? '#cbd5e1', color: vehicle.location?.color ?? undefined }}><option disabled value="">اختر الموقع</option>{vehicleLocations.map(loc => <option key={loc.id} value={loc.id}>{locale === 'en' ? loc.name_en : loc.name_ar}</option>)}</select><GarageSelect vehicle={vehicle} garages={garages} only={['deliveries']} className="mt-1 block"/></td><td className="p-3"><button type="button" onClick={() => setAttachmentVehicle(vehicle)} className="ibtn ibtn-accent"><Paperclip size={15}/>{vehicle.attachments?.length ?? 0}</button></td><td className="p-3"><button type="button" onClick={() => setDetailsVehicle(vehicle)} className="ibtn ibtn-accent"><Info size={16}/></button></td></tr>)}{!propDeliveries.length && <tr><td colSpan={9} className="p-12 text-center text-slate-400"><PackageOpen className="mx-auto mb-3" size={40}/>لا توجد سيارات تم تسليمها</td></tr>}</tbody></table></div>}</Card>}
        {activeTab === 'purchases' && <InfiniteScroll data="purchases" onlyNext preserveUrl={false} buffer={300} loading={<div className="flex items-center justify-center gap-2 py-6 text-sm font-bold text-indigo-600"><LoaderCircle className="animate-spin" size={20}/>جارٍ تحميل المزيد...</div>}>
            <Card className="overflow-hidden"><div className="overflow-x-auto"><table className="w-full min-w-[1550px] text-sm [&_td]:whitespace-nowrap">
                <thead><tr><th className="p-3"><input aria-label="تحديد كل النتائج في الصفحة" type="checkbox" checked={purchases.data.length > 0 && purchases.data.every(vehicle => selectedIds.includes(vehicle.id))} onChange={event => setSelectedIds(current => event.target.checked ? [...new Set([...current, ...purchases.data.map(vehicle => vehicle.id)])] : current.filter(id => !purchases.data.some(vehicle => vehicle.id === id)))} className="size-4 accent-indigo-600"/></th>{['تسلسل', 'تاريخ الإدخال بالنظام', 'المخزون', 'VIN', 'السيارة', 'مصدر السيارة', 'المعبر', 'رقم الحاوية', ...(showImportFields ? ['رقم BL', 'الإفراج', 'الوجهة', 'تاريخ التنزيل', 'السائق', 'تاريخ الوصول إلى أربيل'] : []), 'الشركة المستلمة', 'موافقة التسليم', 'الزبون / الشركة', 'رقم الهاتف', 'موقع السيارة', 'التكلفة الحالية', 'المرفقات', 'الإجراءات'].map(header => <th key={header} className="whitespace-nowrap p-3">{header}</th>)}</tr></thead>
                <tbody>{purchases.data.map((vehicle, index) => <tr key={vehicle.id}><td className="p-3"><input aria-label={`تحديد ${vehicle.stock_no}`} type="checkbox" checked={selectedIds.includes(vehicle.id)} onChange={event => setSelectedIds(current => event.target.checked ? [...current, vehicle.id] : current.filter(id => id !== vehicle.id))} className="size-4 accent-indigo-600"/></td>
                    <td className="p-3 text-center font-black text-slate-500">{index + 1}</td><td className="p-3">{formatDate(vehicle.created_at)}</td><td className="p-3">{vehicle.stock_no ? <span className="pill pill-accent">{vehicle.stock_no}</span> : '—'}</td><td className="p-3 font-mono text-xs" dir="ltr">{vehicle.vin}</td>
                    <td className="p-3"><b>{vehicle.make} {vehicle.model}</b><div className="text-xs text-slate-400">{vehicle.year ?? '—'} · {vehicle.color ?? '—'}</div>{vehicle.status && !['purchased','in_container'].includes(vehicle.status) && <span className="pill pill-warn mt-1">{vehicleStatusLabels[vehicle.status] ?? vehicle.status}</span>}</td><td className="p-3">{vehicle.source || '—'}</td><td className="p-3 font-bold">{vehicle.crossing_point || '—'}{vehicle.notes && <div className="mt-1 max-w-48 whitespace-pre-line text-xs font-normal text-amber-700 dark:text-amber-300" title={vehicle.notes}>{vehicle.notes}</div>}</td><td className="p-3 font-mono text-xs" dir="ltr">{vehicle.container?.container_no || '—'}</td>{showImportFields && <><td className="p-3">{vehicle.bill_of_lading || vehicle.container?.bill_of_lading || '—'}</td><td className="p-3">{vehicle.release_status === 'released' ? 'مفرج عنها' : vehicle.release_status === 'not_released' ? 'غير مفرج عنها' : '—'}</td><td className="p-3">{vehicle.destination || '—'}</td><td className="p-3">{formatDate(vehicle.unloaded_at)}</td><td className="p-3">{vehicle.internal_driver_name || '—'}</td><td className="p-3">{formatDate(vehicle.arrival_date)}</td></>}<td className="p-3"><select disabled={filters.deleted} value={vehicle.consignee_trader_id ?? ''} onChange={event => router.put(`/vehicles/${vehicle.id}/consignee-trader`, { consignee_trader_id: event.target.value || null }, { preserveScroll: true })} className="input input-sm !w-auto min-w-48"><option value="">اختر الشركة</option>{vehicle.consignee_trader_id && !companies.some(c => c.id === vehicle.consignee_trader_id) && <option value={vehicle.consignee_trader_id}>{vehicle.consignee_trader?.name}</option>}{companies.map(company => <option key={company.id} value={company.id}>{company.name}{company.phone ? ` · ${company.phone}` : ''}</option>)}</select></td><td className="p-3">{vehicle.delivery_approved_at
    ? <button type="button" disabled={filters.deleted} onClick={() => editApproval(vehicle)} className="pill pill-good cursor-pointer disabled:opacity-50"><CheckCircle2 size={14}/>{vehicle.delivery_approved_at.slice(0, 10)}</button>
    : <button type="button" disabled={filters.deleted} onClick={() => editApproval(vehicle)} className="pill pill-warn cursor-pointer disabled:opacity-50"><ClipboardCheck size={14}/>بانتظار الموافقة</button>}{vehicle.delivery_approval_note && <div className="mt-1 max-w-44 truncate text-xs text-slate-500" title={vehicle.delivery_approval_note}>{vehicle.delivery_approval_note}</div>}</td><td className="p-3"><select disabled={filters.deleted} value={vehicle.trader?.id ?? ''} onChange={event => router.put(`/vehicles/${vehicle.id}/trader`, { trader_id: event.target.value }, { preserveScroll: true })} className="input input-sm !w-auto min-w-44">{traders.map(trader => <option key={trader.id} value={trader.id}>{trader.name}</option>)}</select></td><td className="p-3 font-mono" dir="ltr">{vehicle.trader?.phone ?? '—'}</td><td className="p-3"><select disabled={filters.deleted} value={vehicle.location ? vehicle.vehicle_location_id : ''} onChange={event => router.put(`/vehicles/${vehicle.id}/location`, { vehicle_location_id: event.target.value }, { preserveScroll: true })} className="input input-sm !w-auto min-w-40 !border-2 font-semibold" style={{ borderColor: vehicle.location?.color ?? '#cbd5e1', color: vehicle.location?.color ?? undefined }}><option disabled value="">اختر الموقع</option>{vehicleLocations.map(location => <option key={location.id} value={location.id}>{locale === 'en' ? location.name_en : location.name_ar}</option>)}</select>{!filters.deleted && <GarageSelect vehicle={vehicle} garages={garages} className="mt-1 block"/>}</td><td className="p-3 font-black">{money(vehicle.total_cost)}</td>
                    <td className="p-3"><button type="button" onClick={() => setAttachmentVehicle(vehicle)} className="ibtn ibtn-accent"><Paperclip size={16}/>{vehicle.attachments?.length ?? 0}</button></td>
                    <td className="p-3"><div className="flex items-center gap-1"><button type="button" onClick={() => setDetailsVehicle(vehicle)} title="معلومات السيارة" className="ibtn ibtn-accent"><Info size={17}/></button>{filters.deleted ? <button type="button" onClick={() => router.post(`/vehicles/${vehicle.id}/restore`)} title="استرجاع" className="ibtn ibtn-good"><RotateCcw size={17}/></button> : <><button type="button" onClick={() => setSaleVehicle(vehicle)} title="تسجيل البيع والأقساط" className="btn btn-soft btn-sm"><ShoppingCart size={15}/>بيع</button><button type="button" onClick={() => setReceiptVehicle(vehicle)} title="إصدار وصل دفع النقل" className="ibtn ibtn-accent"><Receipt size={17}/></button><button type="button" onClick={() => setHistoryVehicle(vehicle)} title="سجل المواقع" className="ibtn ibtn-warn"><Clock3 size={16}/></button><button type="button" onClick={() => setEditing(vehicle)} title="تعديل" className="ibtn"><Pencil size={16}/></button><button type="button" onClick={() => { setCrossing(vehicle.crossing_point ?? ''); setSendVehicle(vehicle); }} disabled={!vehicle.trader?.phone} title="إرسال واتساب" className="btn btn-primary btn-sm"><Send size={15}/>إرسال</button><button type="button" onClick={() => setMessageVehicle(vehicle)} title="سجل الرسائل" className="ibtn ibtn-good"><MessageCircle size={16}/>{vehicle.message_logs?.length ?? 0}</button><button type="button" onClick={() => window.confirm(`حذف السيارة ${vehicle.stock_no}؟ يمكن استرجاعها من المحذوفات.`) && router.delete(`/vehicles/${vehicle.id}`, { preserveScroll: true })} title="حذف" className="ibtn ibtn-bad"><Trash2 size={17}/></button></>}</div></td>
                </tr>)}{!purchases.data.length && <tr><td colSpan={showImportFields ? 23 : 17} className="p-12 text-center text-slate-400"><PackageOpen className="mx-auto mb-3" size={40}/>{filters.deleted ? 'لا توجد سيارات محذوفة' : 'لا توجد مشتريات'}</td></tr>}</tbody>
            </table></div></Card>
        </InfiniteScroll>}

        <VehicleSaleModal open={Boolean(saleVehicle)} vehicle={saleVehicle} onClose={() => setSaleVehicle(null)}/>
        <Modal open={open} onClose={() => setOpen(false)} title="إضافة عملية شراء">
            <PurchaseForm traders={traders} onSuccess={() => setOpen(false)}/>
        </Modal>
        <Modal open={Boolean(editing)} onClose={() => setEditing(null)} title="تعديل معلومات السيارة">{editing && <PurchaseForm vehicle={editing} traders={traders} onSuccess={() => setEditing(null)}/>}</Modal>
        <Modal open={Boolean(approvalVehicle)} onClose={() => setApprovalVehicle(null)} title={`${approvalVehicle?.delivery_approved_at ? 'عرض وتعديل موافقة التسليم' : 'موافقة التسليم'} ${approvalVehicle ? `· ${approvalVehicle.stock_no}` : ''}`}>
            <form onSubmit={event => { event.preventDefault(); if (!approvalVehicle) return; approvalForm.put(`/vehicles/${approvalVehicle.id}/delivery-approval`, { preserveScroll: true, onSuccess: () => { setApprovalVehicle(null); if (activeTab === 'delivery') switchToDelivery(); } }); }} className="grid gap-4 p-5">
                <Field label="تاريخ الموافقة"><Input type="date" value={approvalForm.data.delivery_approved_at} onChange={event => approvalForm.setData('delivery_approved_at', event.target.value)} required/>{approvalForm.errors.delivery_approved_at && <p className="mt-1 text-xs text-red-600">{approvalForm.errors.delivery_approved_at}</p>}</Field>
                <Field label="ملاحظة الموافقة"><textarea value={approvalForm.data.delivery_approval_note} onChange={event => approvalForm.setData('delivery_approval_note', event.target.value)} rows={4} maxLength={2000} className="input" placeholder="أدخل ملاحظة الموافقة إن وجدت"/>{approvalForm.errors.delivery_approval_note && <p className="mt-1 text-xs text-red-600">{approvalForm.errors.delivery_approval_note}</p>}</Field>
                <div className="flex justify-end border-t pt-4"><Button disabled={approvalForm.processing}>{approvalForm.processing ? 'جارٍ الحفظ...' : 'حفظ الموافقة'}</Button></div>
            </form>
        </Modal>
        <Modal open={Boolean(receiptVehicle)} onClose={() => setReceiptVehicle(null)} title={`إصدار وصل دفع النقل ${receiptVehicle ? `· ${receiptVehicle.stock_no}` : ''}`}>
            {receiptVehicle && <div className="space-y-4 p-5">
                <div className="rounded-xl bg-teal-50 p-3 text-sm leading-6 text-teal-900 dark:bg-teal-950/30 dark:text-teal-100">يُنشأ إيصال مستقل للسيارة، ويُحفظ اسم الدافع والمبلغ بالدولار وتاريخ الدفع.</div>
                <Form action={`/vehicles/${receiptVehicle.id}/transport-receipts`} method="post" className="grid gap-4 sm:grid-cols-2">{({ processing, errors }) => <>
                    <Field label="من دفع أجرة النقل"><Input name="payer_name" required maxLength={150} placeholder="اسم الشخص أو الشركة الدافعة"/>{errors.payer_name && <p className="mt-1 text-xs text-red-600">{errors.payer_name}</p>}</Field>
                    <Field label="المبلغ بالدولار الأمريكي"><Input name="amount" type="number" step="0.01" min="0.01" defaultValue={Number(receiptVehicle.road_cost ?? 0).toFixed(2)} required dir="ltr"/>{errors.amount && <p className="mt-1 text-xs text-red-600">{errors.amount}</p>}</Field>
                    <Field label="تاريخ الدفع"><Input name="paid_at" type="date" defaultValue={todayInBaghdad()} required/>{errors.paid_at && <p className="mt-1 text-xs text-red-600">{errors.paid_at}</p>}</Field>
                    <div className="flex items-end justify-end"><Button disabled={processing}>{processing ? 'جارٍ حفظ الإيصال...' : 'حفظ وفتح الإيصال'}</Button></div>
                </>}</Form>
                {!!receiptVehicle.transport_receipts?.length && <div className="border-t pt-4"><h3 className="mb-2 text-sm font-black">إيصالات سابقة</h3><div className="space-y-2">{receiptVehicle.transport_receipts.map(receipt => <Link key={receipt.id} href={`/transport-receipts/${receipt.id}`} className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm font-bold text-indigo-700 dark:bg-slate-800 dark:text-indigo-300"><span>{formatDate(receipt.paid_at)} · {receipt.payer_name}</span><span>{money(receipt.amount)} USD</span></Link>)}</div></div>}
            </div>}
        </Modal>
        <Modal open={Boolean(detailsVehicle)} onClose={() => setDetailsVehicle(null)} title="معلومات السيارة">
            {detailsVehicle && <div className="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">
                {[
                    ['تاريخ الإدخال بالنظام', formatDate(detailsVehicle.created_at)], ['تاريخ الشراء', formatDate(detailsVehicle.purchased_at)],
                    ['تاريخ الإدخال', formatDate(detailsVehicle.entry_date)], ['تاريخ فتح الحاوية', formatDate(detailsVehicle.container_opened_date)],
                    ['تاريخ الوصول إلى المعبر', formatDate(detailsVehicle.border_arrival_date)], ['تاريخ الوصول', formatDate(detailsVehicle.arrival_date)],
                    ['رقم المخزون', detailsVehicle.stock_no], ['VIN', detailsVehicle.vin],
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
                {!filters.deleted && <div className="rounded-xl border border-dashed border-indigo-300 bg-indigo-50/50 p-4 dark:border-indigo-800 dark:bg-indigo-950/20"><div className="flex flex-wrap items-center gap-2"><label className="btn btn-ghost cursor-pointer"><span className="flex items-center gap-2"><Paperclip size={17}/>{attachmentFile?.name ?? 'اختيار ملف أو صورة أو فيديو'}</span><input type="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,application/pdf,.doc,.docx,.xls,.xlsx" onChange={event => { setAttachmentFile(event.target.files?.[0] ?? null); setAttachmentError(''); }} className="sr-only"/></label><Button type="button" disabled={!attachmentFile || attachmentBusy} onClick={async () => { if (!attachmentFile || !attachmentVehicle) return; setAttachmentBusy(true); setAttachmentError(''); try { if (MEDIA_MIME.test(attachmentFile.type)) { await uploadMediaDirectly(attachmentFile, `/vehicles/${attachmentVehicle.id}/attachments`, `vehicles/${attachmentVehicle.id}`); router.get('/purchases', { ...filters, search: searchQuery || undefined, deleted: filters.deleted ? 1 : undefined }, { only: ['purchases', 'filters'], reset: ['purchases'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true, onFinish: () => { setAttachmentBusy(false); setAttachmentFile(null); } }); } else { await uploadLocalFile(attachmentFile, attachmentVehicle.id); setAttachmentBusy(false); setAttachmentFile(null); } } catch (error) { setAttachmentError((error as Error).message); setAttachmentBusy(false); }}}>{attachmentBusy ? 'جارٍ الرفع...' : 'رفع وإرفاق'}</Button></div>{attachmentError && <p className="mt-2 text-xs font-bold text-red-600">{attachmentError}</p>}<p className="mt-2 text-xs text-slate-500">صور وفيديو (حتى 100 MB) — ImageKit · PDF ووثائق — تخزين محلي.</p></div>}
                <div className="grid gap-4 sm:grid-cols-2">{attachmentVehicle.attachments?.map(file => <div key={file.id} className="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                    <a href={`/vehicles/${attachmentVehicle.id}/attachments/${file.id}`} target="_blank" rel="noreferrer" className="block bg-slate-100 dark:bg-slate-800">{file.mime_type === 'application/pdf' ? <iframe src={`/vehicles/${attachmentVehicle.id}/attachments/${file.id}#toolbar=0`} title={file.original_name} className="pointer-events-none h-48 w-full"/> : file.mime_type.startsWith('video/') ? <video src={`/vehicles/${attachmentVehicle.id}/attachments/${file.id}`} controls className="h-48 w-full object-contain"/> : file.mime_type.startsWith('image/') ? <img src={`/vehicles/${attachmentVehicle.id}/attachments/${file.id}`} alt={file.original_name} className="h-48 w-full object-contain"/> : <div className="flex h-48 flex-col items-center justify-center gap-2 text-slate-400"><FileImage size={36}/><span className="text-xs font-bold">{file.original_name}</span><span className="text-xs">انقر لتنزيل الملف</span></div>}</a>
                    <div className="flex items-center justify-between gap-2 p-3"><div className="min-w-0"><b className="block truncate text-sm">{file.original_name}</b><span className="text-xs text-slate-500">{(file.size / 1024 / 1024).toFixed(2)} MB</span></div>{!filters.deleted && <button type="button" onClick={() => window.confirm('حذف هذا المرفق؟') && router.delete(`/vehicles/${attachmentVehicle.id}/attachments/${file.id}`, { onSuccess: () => setAttachmentVehicle(null) })} className="ibtn ibtn-bad"><Trash2 size={16}/></button>}</div>
                </div>)}{!attachmentVehicle.attachments?.length && <div className="col-span-full rounded-xl border border-dashed p-8 text-center text-sm text-slate-400"><FileImage className="mx-auto mb-2"/>لا توجد مرفقات لهذه السيارة</div>}</div>
            </div>}
        </Modal>
        <Modal open={Boolean(historyVehicle)} onClose={() => setHistoryVehicle(null)} title="سجل مواقع السيارة"><div className="space-y-3 p-5">{historyVehicle?.location_history?.map(item => <div key={item.id} className="flex gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700"><span className="mt-1 size-3 shrink-0 rounded-full" style={{ backgroundColor: item.to_location.color }}/><div><b>{locale === 'en' ? item.to_location.name_en : item.to_location.name_ar}</b><div className="text-xs text-slate-500">{new Date(item.changed_at).toLocaleString()}</div>{item.from_location && <div className="text-xs text-slate-400">من: {locale === 'en' ? item.from_location.name_en : item.from_location.name_ar}</div>}{item.note && <p className="mt-1 text-sm">{item.note}</p>}</div></div>)}{!historyVehicle?.location_history?.length && <div className="py-10 text-center text-slate-400">لا توجد تغييرات مسجلة بعد.</div>}</div></Modal>
        <Modal open={Boolean(messageVehicle)} onClose={() => setMessageVehicle(null)} title="سجل رسائل السيارة">
            <div className="space-y-4 p-5">{messageVehicle?.message_logs?.map(log => <div key={log.id} className="rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2"><div><b>{log.template_type === 'registration' ? 'رسالة التسجيل قبل الحدود' : 'رسالة الوصول إلى أربيل'}</b><div className="text-xs text-slate-500">{log.locale.toUpperCase()} · {log.phone ?? 'بدون رقم'} · {log.sent_at ? new Date(log.sent_at).toLocaleString() : '—'}</div></div><span className={`pill ${log.status === 'sent' ? 'pill-good' : 'pill-bad'}`}>{log.status === 'sent' ? 'تم الإرسال' : 'فشل الإرسال'}</span></div>
                <pre className="whitespace-pre-wrap rounded-xl bg-slate-50 p-3 font-sans text-sm leading-7 dark:bg-slate-800">{log.message}</pre>
                {log.reply ? <div className="mt-3 rounded-xl border-s-4 border-indigo-500 bg-indigo-50 p-3 text-sm dark:bg-indigo-950/40"><b className="block text-xs text-indigo-700 dark:text-indigo-300">جواب التاجر</b>{log.reply}<div className="mt-1 text-[11px] text-slate-500">{log.replied_at ? new Date(log.replied_at).toLocaleString() : ''}</div></div> : <Form action={`/vehicle-message-logs/${log.id}/reply`} method="put" onSuccess={() => setMessageVehicle(null)} className="mt-3">{({ processing, errors }) => <><textarea name="reply" rows={3} required placeholder="اكتب جواب التاجر هنا..." className="input"/>{errors.reply && <p className="text-xs text-red-600">{errors.reply}</p>}<div className="mt-2 flex justify-end"><Button disabled={processing}>حفظ الجواب</Button></div></>}</Form>}
            </div>)}{!messageVehicle?.message_logs?.length && <div className="py-10 text-center text-slate-400"><MessageCircle className="mx-auto mb-3" size={40}/>لم تُرسل رسائل لهذه السيارة بعد.</div>}</div>
        </Modal>
        <Modal open={Boolean(sendVehicle)} onClose={() => setSendVehicle(null)} title="إرسال رسالة واتساب">
            {sendVehicle && <Form action={`/vehicles/${sendVehicle.id}/send-message`} method="post" onSuccess={() => setSendVehicle(null)} className="space-y-4 p-5">{({ processing, errors }) => <><div className="grid gap-4 sm:grid-cols-2"><Field label="نوع الرسالة"><Select name="template_type" value={sendType} onChange={event => setSendType(event.target.value as typeof sendType)}><option value="registration">التسجيل قبل الحدود</option><option value="erbil_arrival">الوصول إلى أربيل</option></Select></Field><Field label="لغة الرسالة"><Select name="locale" value={sendLocale} onChange={event => setSendLocale(event.target.value as typeof sendLocale)}><option value="all">اللغات الثلاث في رسالة واحدة</option><option value="ar">العربية</option><option value="ckb">کوردی</option><option value="en">English</option></Select></Field></div><div className="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800"><b>{sendVehicle.trader?.name}</b><div dir="ltr" className="font-mono text-xs text-slate-500">{sendVehicle.trader?.phone}</div></div><CrossingField value={crossing} change={setCrossing}/><pre className="max-h-80 overflow-auto whitespace-pre-wrap rounded-xl border border-slate-200 p-4 font-sans text-sm leading-7 dark:border-slate-700">{preview}{crossing.trim() && '\nالمعبر الحدودي: ' + crossing.trim()}</pre>{errors.message && <p className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700">{errors.message}</p>}<div className="flex justify-end"><Button disabled={processing}>{processing ? 'جارٍ الإرسال...' : 'إرسال عبر واتساب'}</Button></div></>}</Form>}
        </Modal>
        <LocationMessage/>
    </AppLayout>;
}
