import { Form, InfiniteScroll, router } from '@inertiajs/react';
import { LoaderCircle, MessageCircle, PackageOpen, Plus, Search, Send } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../components/AppLayout';
import SpreadsheetImport from '../../components/SpreadsheetImport';
import { Button, Card, Field, formatDate, Input, Modal, money, Select } from '../../components/UI';
import { Pagination, Trader, Vehicle } from '../../types';

type Templates = Record<'registration' | 'erbil_arrival', Record<'ar' | 'en' | 'ckb', string>>;
type Props = { purchases: Pagination<Vehicle>; traders: Trader[]; filters: { search?: string }; messageTemplates: Templates };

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

export default function Purchases({ purchases, traders, filters, messageTemplates }: Props) {
    const [open, setOpen] = useState(false);
    const [messageVehicle, setMessageVehicle] = useState<Vehicle | null>(null);
    const [sendVehicle, setSendVehicle] = useState<Vehicle | null>(null);
    const [sendType, setSendType] = useState<'registration' | 'erbil_arrival'>('registration');
    const [sendLocale, setSendLocale] = useState<'ar' | 'en' | 'ckb' | 'all'>('ar');
    const preview = !sendVehicle ? '' : sendLocale === 'all'
        ? (['ar', 'ckb', 'en'] as const).map(locale => fillMessage(messageTemplates[sendType][locale], sendVehicle)).join('\n\n━━━━━━━━━━━━\n\n')
        : fillMessage(messageTemplates[sendType][sendLocale], sendVehicle);

    return <AppLayout title="المشتريات" description={`${purchases.total} سيارة مشتراة`} action={<div className="flex flex-wrap gap-2">
        <SpreadsheetImport endpoint="/vehicles/import" title="استيراد المشتريات من Excel" columns="رقم المخزون، VIN، رقم اللوت، الماركة، الموديل، السنة، اللون، تاريخ الشراء، التاجر، هاتف التاجر، سعر الشراء"/>
        <Button onClick={() => setOpen(true)}><span className="flex items-center gap-2"><Plus size={17}/>إضافة عملية شراء</span></Button>
    </div>}>
        <Card className="mb-5 p-4"><form onSubmit={event => { event.preventDefault(); const search = new FormData(event.currentTarget).get('search'); router.get('/purchases', { search }, { preserveState: true }); }} className="relative max-w-lg"><Input name="search" defaultValue={filters.search} placeholder="بحث بـ VIN أو المخزون أو اللوت أو التاجر..." className="pr-10"/><Search className="absolute right-3 top-3 text-slate-400" size={18}/></form></Card>

        <InfiniteScroll data="purchases" onlyNext preserveUrl={false} buffer={300} loading={<div className="flex items-center justify-center gap-2 py-6 text-sm font-bold text-indigo-600"><LoaderCircle className="animate-spin" size={20}/>جارٍ تحميل المزيد...</div>}>
            <Card className="overflow-hidden"><div className="overflow-x-auto"><table className="w-full min-w-[1150px] text-sm">
                <thead className="bg-slate-50 text-slate-500 dark:bg-slate-900/60"><tr>{['تاريخ الشراء', 'المخزون', 'رقم اللوت', 'VIN', 'السيارة', 'التاجر', 'رقم الهاتف', 'سعر الشراء', 'التكلفة الحالية', 'الرسائل'].map(header => <th key={header} className="p-3 text-right">{header}</th>)}</tr></thead>
                <tbody>{purchases.data.map(vehicle => <tr key={vehicle.id} className="border-t border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50">
                    <td className="p-3">{formatDate(vehicle.purchased_at)}</td><td className="p-3 font-black text-indigo-600 dark:text-indigo-400">{vehicle.stock_no}</td><td className="p-3">{vehicle.lot_no ?? '—'}</td><td className="p-3 font-mono text-xs" dir="ltr">{vehicle.vin}</td>
                    <td className="p-3"><b>{vehicle.make} {vehicle.model}</b><div className="text-xs text-slate-400">{vehicle.year ?? '—'} · {vehicle.color ?? '—'}</div></td><td className="p-3 font-bold">{vehicle.trader?.name ?? 'غير محدد'}</td><td className="p-3 font-mono" dir="ltr">{vehicle.trader?.phone ?? '—'}</td><td className="p-3">{money(vehicle.purchase_price)}</td><td className="p-3 font-black">{money(vehicle.total_cost)}</td><td className="p-3"><div className="flex items-center gap-1"><button type="button" onClick={() => setSendVehicle(vehicle)} disabled={!vehicle.trader?.phone} title="إرسال واتساب" className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-2 font-bold text-white disabled:cursor-not-allowed disabled:opacity-40"><Send size={15}/>إرسال</button><button type="button" onClick={() => setMessageVehicle(vehicle)} title="سجل الرسائل" className="inline-flex items-center gap-1 rounded-lg px-3 py-2 font-bold text-emerald-700 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950"><MessageCircle size={16}/>{vehicle.message_logs?.length ?? 0}</button></div></td>
                </tr>)}{!purchases.data.length && <tr><td colSpan={10} className="p-12 text-center text-slate-400"><PackageOpen className="mx-auto mb-3" size={40}/>لا توجد مشتريات</td></tr>}</tbody>
            </table></div></Card>
        </InfiniteScroll>

        <Modal open={open} onClose={() => setOpen(false)} title="إضافة عملية شراء">
            <Form action="/vehicles" method="post" onSuccess={() => setOpen(false)} className="grid gap-4 p-5 sm:grid-cols-2">{({ processing, errors }) => <>
                <Field label="تاريخ الشراء"><Input name="purchased_at" type="date"/></Field><Field label="التاجر"><Select name="trader_id" required><option value="">اختر التاجر</option>{traders.map(trader => <option key={trader.id} value={trader.id}>{trader.name}{trader.phone ? ` — ${trader.phone}` : ''}</option>)}</Select></Field>
                <Field label="رقم المخزون"><Input name="stock_no" required/>{errors.stock_no && <p className="mt-1 text-xs text-red-600">{errors.stock_no}</p>}</Field><Field label="رقم اللوت"><Input name="lot_no"/></Field>
                <Field label="VIN"><Input name="vin" minLength={11} maxLength={17} className="font-mono uppercase" dir="ltr" required/>{errors.vin && <p className="mt-1 text-xs text-red-600">{errors.vin}</p>}</Field><Field label="سعر الشراء"><Input name="purchase_price" type="number" step="0.01" min="0" defaultValue="0" required/></Field>
                <Field label="الماركة"><Input name="make" required/></Field><Field label="الموديل"><Input name="model" required/></Field><Field label="السنة"><Input name="year" type="number" min="1900" max="2100"/></Field><Field label="اللون"><Input name="color"/></Field>
                {Object.keys(errors).length > 0 && <div className="col-span-full rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">يرجى مراجعة بيانات عملية الشراء.</div>}
                <div className="col-span-full flex justify-end border-t pt-4"><Button disabled={processing}>{processing ? 'جارٍ الحفظ...' : 'حفظ عملية الشراء'}</Button></div>
            </>}</Form>
        </Modal>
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
