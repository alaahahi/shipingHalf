import { router, useForm } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, CircleDollarSign, CreditCard, Truck } from 'lucide-react';
import { FormEvent, useEffect } from 'react';
import { Button, Card, Field, Input, Modal, money } from './UI';
import { Vehicle } from '../types';

function todayInBaghdad() {
    const parts = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Baghdad', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
    const values = Object.fromEntries(parts.map(part => [part.type, part.value]));
    return `${values.year}-${values.month}-${values.day}`;
}

export default function VehicleSaleModal({ open, vehicle, onClose }: { open: boolean; vehicle: Vehicle | null; onClose: () => void }) {
    const saleForm = useForm({ sale_price: '', sold_at: '', buyer_name: '', buyer_phone: '', sale_notes: '' });
    const paymentForm = useForm({ amount: '', paid_at: todayInBaghdad(), note: '' });
    const collected = vehicle?.sale_payments?.reduce((sum, payment) => sum + Number(payment.amount || 0), 0) ?? 0;
    const salePrice = Number(vehicle?.sale_price || 0);
    const remaining = Math.max(0, salePrice - collected);
    const profit = salePrice - Number(vehicle?.total_cost || 0);

    useEffect(() => {
        if (!open || !vehicle) return;
        saleForm.setData({
            sale_price: vehicle.sale_price ?? '', sold_at: vehicle.sold_at?.slice(0, 10) ?? todayInBaghdad(),
            buyer_name: vehicle.buyer_name ?? '', buyer_phone: vehicle.buyer_phone ?? '', sale_notes: vehicle.sale_notes ?? '',
        });
        saleForm.clearErrors();
        paymentForm.setData({ amount: '', paid_at: todayInBaghdad(), note: '' });
        paymentForm.clearErrors();
    }, [open, vehicle?.id]);

    const saveSale = (event: FormEvent) => {
        event.preventDefault();
        if (!vehicle) return;
        saleForm.put(`/vehicles/${vehicle.id}/sale`, { preserveScroll: true, onSuccess: onClose });
    };

    const addInstallment = (event: FormEvent) => {
        event.preventDefault();
        if (!vehicle) return;
        paymentForm.post(`/vehicles/${vehicle.id}/sale-payments`, {
            preserveScroll: true,
            onSuccess: () => paymentForm.setData('amount', ''),
        });
    };

    return <Modal open={open && Boolean(vehicle)} onClose={onClose} title={`بيانات البيع والأقساط${vehicle ? ` · ${vehicle.stock_no}` : ''}`} wide>
        {vehicle && <div className="space-y-5 p-5">
            <Card className="grid gap-3 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-4 dark:bg-slate-800/60">
                <div><p className="text-xs text-slate-500">السيارة</p><b>{vehicle.make} {vehicle.model} {vehicle.year ?? ''}</b></div>
                <div><p className="text-xs text-slate-500">التكلفة مع النقل</p><b>{money(vehicle.total_cost)}</b><span className="mt-1 flex items-center gap-1 text-xs text-slate-500"><Truck size={13}/>النقل {money(vehicle.road_cost ?? 0)}</span></div>
                <div><p className="text-xs text-slate-500">المباع / المستلم</p><b>{money(salePrice)} / {money(collected)}</b></div>
                <div><p className="text-xs text-slate-500">الربح / المتبقي</p><b className={profit >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600'}>{money(profit)} / {money(remaining)}</b></div>
            </Card>

            <form onSubmit={saveSale} className="grid gap-4 rounded-2xl border border-slate-200 p-4 sm:grid-cols-2 dark:border-slate-700">
                <div className="sm:col-span-2"><h3 className="font-black">معلومات البيع</h3><p className="text-xs text-slate-500">يُحسب الربح بعد خصم التكلفة النهائية بما فيها النقل البري ومصاريف السيارة.</p></div>
                <Field label="سعر البيع بالدولار"><Input type="number" min="0.01" step="0.01" value={saleForm.data.sale_price} onChange={event => saleForm.setData('sale_price', event.target.value)} required/>{saleForm.errors.sale_price && <p className="mt-1 text-xs text-red-600">{saleForm.errors.sale_price}</p>}</Field>
                <Field label="تاريخ البيع"><Input type="date" value={saleForm.data.sold_at} onChange={event => saleForm.setData('sold_at', event.target.value)} required/>{saleForm.errors.sold_at && <p className="mt-1 text-xs text-red-600">{saleForm.errors.sold_at}</p>}</Field>
                <Field label="اسم المشتري"><Input value={saleForm.data.buyer_name} onChange={event => saleForm.setData('buyer_name', event.target.value)} maxLength={180} required placeholder="اسم الشخص أو الشركة"/>{saleForm.errors.buyer_name && <p className="mt-1 text-xs text-red-600">{saleForm.errors.buyer_name}</p>}</Field>
                <Field label="هاتف المشتري"><Input type="tel" dir="ltr" value={saleForm.data.buyer_phone} onChange={event => saleForm.setData('buyer_phone', event.target.value)} maxLength={50} placeholder="اختياري"/>{saleForm.errors.buyer_phone && <p className="mt-1 text-xs text-red-600">{saleForm.errors.buyer_phone}</p>}</Field>
                <Field label="ملاحظات البيع"><Input value={saleForm.data.sale_notes} onChange={event => saleForm.setData('sale_notes', event.target.value)} maxLength={2000} placeholder="اختياري"/></Field>
                <div className="flex items-end justify-end"><Button disabled={saleForm.processing}><span className="flex items-center gap-2"><CheckCircle2 size={16}/>{saleForm.processing ? 'جارٍ حفظ البيع...' : vehicle.status === 'sold' ? 'حفظ تعديل البيع' : 'تأكيد البيع'}</span></Button></div>
            </form>

            {vehicle.status === 'sold' && <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
                <form onSubmit={addInstallment} className="space-y-4 rounded-2xl border border-indigo-200 bg-indigo-50/50 p-4 dark:border-indigo-900 dark:bg-indigo-950/20">
                    <div><h3 className="flex items-center gap-2 font-black"><CreditCard size={17}/>تسجيل دفعة / قسط</h3><p className="text-xs text-slate-500">المتبقي للتحصيل: <b>{money(remaining)}</b></p></div>
                    <Field label="مبلغ القسط بالدولار"><Input type="number" min="0.01" max={remaining || undefined} step="0.01" value={paymentForm.data.amount} onChange={event => paymentForm.setData('amount', event.target.value)} required disabled={remaining <= 0}/>{paymentForm.errors.amount && <p className="mt-1 text-xs text-red-600">{paymentForm.errors.amount}</p>}</Field>
                    <Field label="تاريخ الاستلام"><Input type="date" value={paymentForm.data.paid_at} onChange={event => paymentForm.setData('paid_at', event.target.value)} required/></Field>
                    <Field label="ملاحظة القسط"><Input value={paymentForm.data.note} onChange={event => paymentForm.setData('note', event.target.value)} maxLength={1000} placeholder="رقم الوصل أو ملاحظة اختيارية"/></Field>
                    <Button disabled={paymentForm.processing || remaining <= 0}><span className="flex items-center gap-2"><CircleDollarSign size={16}/>{paymentForm.processing ? 'جارٍ تسجيل القسط...' : 'تسجيل القسط'}</span></Button>
                </form>
                <div className="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-700">
                    <div className="border-b bg-slate-50 p-4 font-black dark:border-slate-700 dark:bg-slate-800">سجل الأقساط ({vehicle.sale_payments?.length ?? 0})</div>
                    <div className="max-h-72 overflow-auto">{vehicle.sale_payments?.length ? <table className="w-full text-sm"><thead className="text-xs text-slate-500"><tr><th className="p-3 text-right">التاريخ</th><th className="p-3 text-right">المبلغ</th><th className="p-3 text-right">الملاحظة</th></tr></thead><tbody>{vehicle.sale_payments.map(payment => <tr key={payment.id} className="border-t dark:border-slate-700"><td className="p-3"><span className="flex items-center gap-1"><CalendarDays size={13}/>{payment.paid_at?.slice(0, 10)}</span></td><td className="p-3 font-bold">{money(payment.amount)}</td><td className="p-3 text-slate-500">{payment.note || '—'}</td></tr>)}</tbody></table> : <p className="p-8 text-center text-sm text-slate-400">لم تُسجل أقساط بعد</p>}</div>
                </div>
            </div>}
        </div>}
    </Modal>;
}
