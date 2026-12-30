import axios from 'axios';
import { router } from '@inertiajs/react';
import { MapPinned } from 'lucide-react';
import VehicleCompanyReport from './VehicleCompanyReport';
import { FormEvent, useState } from 'react';
import { Button, Modal } from './UI';

type Move = { id: number; vin: string; vehicle: string; trader: string | null; trader_has_phone: boolean; crossing: string | null; from: string | null; to: string | null; reason: string | null; note: string | null; location_changes: boolean };
type Preview = { will_move: Move[]; already: Move[]; skipped: Move[]; missing: string[] };
type TraderGroup = { trader_id: number | null; name: string; phone: string | null; has_phone: boolean; vehicles: { id: number; vin: string; vehicle: string; location: string }[] };
type Sent = 'sending' | 'sent' | string;

/** A file (PDF / Excel / CSV) or pasted text lists the cars; each goes to "في الطريق <معبر>", then one WhatsApp per trader. */
export default function BulkVehicleLocation() {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [groups, setGroups] = useState<TraderGroup[] | null>(null);
    const [sent, setSent] = useState<Record<number, Sent>>({});
    const [forced, setForced] = useState('');
    const [updated, setUpdated] = useState(0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [phoneInputs, setPhoneInputs] = useState<Record<number, string>>({});
    const [phoneErrors, setPhoneErrors] = useState<Record<number, string>>({});

    const close = () => {
        const moved = groups !== null;
        setOpen(false); setText(''); setFile(null); setForced(''); setUpdated(0); setPreview(null); setGroups(null); setSent({}); setError(''); setPhoneInputs({}); setPhoneErrors({});
        if (moved) router.reload();
    };
    const messageOf = (failure: unknown) => {
        const response = axios.isAxiosError(failure) ? failure.response : undefined;
        const errors = response?.data?.errors as Record<string, string[]> | undefined;
        return (errors ? Object.values(errors).flat()[0] : undefined) ?? (response?.data?.message as string | undefined) ?? 'تعذرت العملية. حاول مرة أخرى.';
    };

    const check = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true); setError('');
        try {
            const data = new FormData();
            if (file) data.append('file', file);
            if (text.trim()) data.append('text', text);
            if (forced) data.append('forced_crossing', forced);
            setPreview((await axios.post<Preview>('/vehicles/bulk-location/preview', data, { headers: { Accept: 'application/json' } })).data);
        } catch (failure) { setError(messageOf(failure)); } finally { setBusy(false); }
    };

    const apply = async () => {
        if (!preview) return;
        setBusy(true); setError('');
        try {
            const response = await axios.post<{ moved: number; updated: number; traders: TraderGroup[] }>('/vehicles/bulk-location', { vehicle_ids: preview.will_move.map(move => move.id), forced_crossing: forced || undefined }, { headers: { Accept: 'application/json' } });
            setUpdated(response.data.updated);
            setGroups(response.data.traders);
        } catch (failure) { setError(messageOf(failure)); } finally { setBusy(false); }
    };

    const savePhone = async (group: TraderGroup) => {
        const id = group.trader_id as number;
        setPhoneErrors(state => ({ ...state, [id]: '' }));
        try {
            const response = await axios.put<{ phone: string }>('/traders/' + id + '/phone', { phone: phoneInputs[id] ?? '' }, { headers: { Accept: 'application/json' } });
            setGroups(list => (list ?? []).map(item => item.trader_id === id ? { ...item, phone: response.data.phone, has_phone: true } : item));
            setPhoneInputs(state => { const next = { ...state }; delete next[id]; return next; });
        } catch (failure) { setPhoneErrors(state => ({ ...state, [id]: messageOf(failure) })); }
    };
    const notify = async (group: TraderGroup) => {
        if (group.trader_id === null) return;
        setSent(state => ({ ...state, [group.trader_id as number]: 'sending' }));
        try {
            await axios.post('/vehicles/bulk-location/notify', { trader_id: group.trader_id, vehicle_ids: group.vehicles.map(vehicle => vehicle.id) }, { headers: { Accept: 'application/json' } });
            setSent(state => ({ ...state, [group.trader_id as number]: 'sent' }));
        } catch (failure) { setSent(state => ({ ...state, [group.trader_id as number]: messageOf(failure) })); }
    };
    const sendAll = async () => { for (const group of groups ?? []) if (group.has_phone && sent[group.trader_id as number] !== 'sent') await notify(group); };

    const cars = (rows: Move[], withReason = false) => <div className="max-h-52 overflow-auto rounded-lg border">{rows.map(row => <div key={row.id} className="grid gap-1 border-b px-3 py-2 text-sm last:border-0 sm:grid-cols-4">
        <b dir="ltr">{row.vin}</b><span>{row.vehicle}<br/><small className="text-slate-500">{row.trader ?? 'بدون تاجر'}{row.trader && !row.trader_has_phone ? ' · لا يوجد هاتف' : ''}</small></span>
        <span>المعبر: {row.crossing ?? '—'}</span>
        <span>{withReason ? row.reason : row.location_changes ? <>{row.from ?? '—'} ← <b>{row.to}</b></> : <>{row.from} (بدون تغيير)</>}{row.note && <small className="mt-1 block font-bold text-amber-700 dark:text-amber-300">ملاحظة: {row.note}</small>}</span></div>)}</div>;

    return <>
        <Button type="button" variant="ghost" onClick={() => setOpen(true)}><span className="flex items-center gap-2"><MapPinned size={17}/>تحديث الموقع من ملف</span></Button>
        <VehicleCompanyReport/>
        <Modal open={open} onClose={close} title={groups ? 'رسائل واتساب للتجار' : 'تحديث موقع السيارات من ملف'} wide>
            <div className="space-y-4 p-5">
                {groups ? <>
                    <div className="rounded-xl bg-emerald-50 p-4 text-sm leading-7 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100">تم تحديث <b>{updated}</b> سيارة، منها <b>{groups.reduce((sum, group) => sum + group.vehicles.length, 0)}</b> انتقلت لموقع جديد. {groups.length ? 'رسالة واحدة لكل تاجر فيها كل سياراته.' : 'لا توجد رسائل لأن الموقع لم يتغير.'}</div>
                    {groups.map(group => <div key={group.trader_id ?? 'none'} className="rounded-xl border p-3">
                        <div className="flex flex-wrap items-center justify-between gap-2"><div><b>{group.name}</b> {group.trader_id !== null && (group.has_phone && phoneInputs[group.trader_id] === undefined ? <><span dir="ltr" className="text-sm text-slate-500">{group.phone}</span> <button type="button" className="text-xs font-bold text-sky-700 underline" onClick={() => setPhoneInputs(state => ({ ...state, [group.trader_id as number]: group.phone ?? '' }))}>تعديل الرقم</button></> : <span className="inline-flex flex-wrap items-center gap-2"><input dir="ltr" inputMode="tel" autoFocus={group.has_phone} aria-label={'هاتف ' + group.name} className="input input-sm w-44" placeholder="مثال: 07501234567" value={phoneInputs[group.trader_id] ?? ''} onChange={event => setPhoneInputs(state => ({ ...state, [group.trader_id as number]: event.target.value }))} onKeyDown={event => { if (event.key === 'Enter') { event.preventDefault(); savePhone(group); } }} /><Button type="button" variant="soft" onClick={() => savePhone(group)}>حفظ الرقم</Button></span>)}{!!phoneErrors[group.trader_id ?? -1] && <p role="alert" className="text-sm font-bold text-red-700">{phoneErrors[group.trader_id ?? -1]}</p>}</div>
                            {group.has_phone ? <Button type="button" variant={sent[group.trader_id as number] === 'sent' ? 'soft' : undefined} disabled={sent[group.trader_id as number] === 'sending' || sent[group.trader_id as number] === 'sent'} onClick={() => notify(group)}>{sent[group.trader_id as number] === 'sent' ? 'تم الإرسال ✓' : sent[group.trader_id as number] === 'sending' ? 'جارٍ الإرسال...' : 'إرسال واتساب'}</Button> : <span className="text-sm font-bold text-amber-700">أدخل رقم الهاتف ثم احفظه</span>}</div>
                        {!['sent', 'sending', undefined].includes(sent[group.trader_id as number]) && <p role="alert" className="mt-2 text-sm font-bold text-red-700">{sent[group.trader_id as number]}</p>}
                        <ul className="mt-2 space-y-1 text-sm">{group.vehicles.map(vehicle => <li key={vehicle.id}>{vehicle.vehicle} · <span dir="ltr">{vehicle.vin}</span> ← <b>{vehicle.location}</b></li>)}</ul>
                    </div>)}
                    <div className="flex justify-between gap-2 border-t pt-4"><Button type="button" variant="ghost" onClick={close}>إغلاق</Button><Button type="button" disabled={!groups.some(group => group.has_phone && sent[group.trader_id as number] !== 'sent')} onClick={sendAll}>إرسال للجميع</Button></div>
                </> : !preview ? <form onSubmit={check} className="space-y-4">
                    <p className="text-sm leading-7 text-slate-600 dark:text-slate-300">ارفع ملف PDF أو Excel أو CSV فيه أرقام VIN (أو الصق النص). السيارة اللي معبرها «ابراهيم خليل» تصير «في الطريق ابراهيم خليل»، و«بازركان» تصير «في الطريق بازركان». ما بيتغير شي قبل التأكيد، ولا بترجع سيارة لموقع أقدم من موقعها.</p>
                    <label className="block space-y-1 text-sm font-bold">المعبر
                        <select className="input" value={forced} onChange={event => setForced(event.target.value)}>
                            <option value="">حسب معبر كل سيارة المسجّل بالنظام</option>
                            <option value="ابراهيم خليل">فرض الكل على: ابراهيم خليل</option>
                            <option value="بازركان">فرض الكل على: بازركان</option>
                        </select>
                        {forced && <span className="block text-xs font-normal text-slate-500">كل السيارات بالملف تصير «في الطريق {forced}». إذا معبر السيارة بالنظام مختلف بنغيّره لـ {forced} وبنكتب ملاحظة عليها (بتظهر بالقوائم). إذا نفسه ما بنكتب شي.</span>}
                    </label>
                    <input type="file" accept=".pdf,.xlsx,.csv,.txt" className="input" onChange={event => setFile(event.target.files?.[0] ?? null)} />
                    <textarea className="input min-h-28" placeholder="أو الصق هنا نصاً فيه أرقام VIN" value={text} onChange={event => setText(event.target.value)} />
                    {error && <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{error}</div>}
                    <div className="flex justify-end"><Button disabled={busy || (!file && !text.trim())}>{busy ? 'جارٍ القراءة...' : 'قراءة ومعاينة'}</Button></div>
                </form> : <>
                    <div className="rounded-xl bg-emerald-50 p-4 text-sm leading-7 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100"><b>{preview.will_move.length}</b> سيارة ستتغير، و<b>{preview.already.length}</b> بالموقع المطلوب أصلاً، و<b>{preview.skipped.length}</b> لن تتغير، و<b>{preview.missing.length}</b> غير موجودة بالنظام.</div>
                    {!!preview.will_move.length && <section><h3 className="mb-1 font-black">ستتغير ({preview.will_move.length})</h3>{cars(preview.will_move)}</section>}
                    {!!preview.skipped.length && <section><h3 className="mb-1 font-black text-amber-700">لن تتغير ({preview.skipped.length})</h3>{cars(preview.skipped, true)}</section>}
                    {!!preview.already.length && <section><h3 className="mb-1 font-black">بالموقع المطلوب أصلاً ({preview.already.length})</h3>{cars(preview.already)}</section>}
                    {!!preview.missing.length && <section><h3 className="mb-1 font-black text-amber-700">VIN غير موجود بالنظام ({preview.missing.length})</h3><p dir="ltr" className="rounded-lg border border-amber-300 p-3 text-sm">{preview.missing.join('  ·  ')}</p></section>}
                    {error && <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{error}</div>}
                    <div className="flex justify-between gap-2 border-t pt-4"><Button type="button" variant="ghost" onClick={() => setPreview(null)}>رجوع</Button><Button type="button" disabled={busy || !preview.will_move.length} onClick={apply}>{busy ? 'جارٍ الحفظ...' : `تأكيد نقل ${preview.will_move.length} سيارة`}</Button></div>
                </>}
            </div>
        </Modal>
    </>;
}
