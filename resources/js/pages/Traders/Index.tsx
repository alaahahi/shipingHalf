import { Form } from '@inertiajs/react';
import { MessageCircle, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../components/AppLayout';
import { Button, Card, Field, Input, Modal, money } from '../../components/UI';
import { Pagination, Trader } from '../../types';

type TraderFormProps = { trader?: Trader; onSuccess: () => void };

function TraderForm({ trader, onSuccess }: TraderFormProps) {
    return <Form action={trader ? `/traders/${trader.id}` : '/traders'} method={trader ? 'put' : 'post'} onSuccess={onSuccess} className="grid gap-4 p-5 sm:grid-cols-2">
        {({ processing, errors }) => <>
            <Field label="اسم التاجر"><Input name="name" defaultValue={trader?.name} required />{errors.name && <p className="mt-1 text-xs text-red-600">{errors.name}</p>}</Field>
            <Field label="رقم الهاتف"><Input name="phone" defaultValue={trader?.phone} placeholder="9647500000000" inputMode="tel" dir="ltr" required />{errors.phone && <p className="mt-1 text-xs text-red-600">{errors.phone}</p>}</Field>
            <Field label="البريد الإلكتروني"><Input name="email" defaultValue={trader?.email} type="email" dir="ltr" />{errors.email && <p className="mt-1 text-xs text-red-600">{errors.email}</p>}</Field>
            <Field label="الرصيد الافتتاحي"><Input name="opening_balance" type="number" step="0.01" defaultValue={trader?.opening_balance ?? '0'} dir="ltr" />{errors.opening_balance && <p className="mt-1 text-xs text-red-600">{errors.opening_balance}</p>}</Field>
            <p className="col-span-full text-xs text-slate-500">استخدم رمز الدولة مع رقم الهاتف ليكون جاهزاً لإرسال رسائل واتساب.</p>
            <div className="col-span-full flex justify-end border-t pt-4"><Button disabled={processing}>{trader ? 'حفظ التعديلات' : 'حفظ التاجر'}</Button></div>
        </>}
    </Form>;
}

export default function Traders({ traders }: { traders: Pagination<Trader> }) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<Trader | null>(null);

    return <AppLayout title="التجار" description={`${traders.total} تاجر`} action={<Button onClick={() => setAdding(true)}><span className="flex items-center gap-2"><Plus size={17} />إضافة تاجر</span></Button>}>
        <Card className="overflow-hidden"><div className="overflow-x-auto"><table className="w-full min-w-[760px] text-sm">
            <thead className="bg-slate-50 text-slate-500 dark:bg-slate-900/60"><tr>{['الاسم', 'الهاتف', 'البريد', 'عدد السيارات', 'الرصيد الافتتاحي', 'الإجراءات'].map(header => <th key={header} className="p-3 text-right">{header}</th>)}</tr></thead>
            <tbody>{traders.data.map(trader => <tr key={trader.id} className="border-t border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50">
                <td className="p-3 font-black">{trader.name}</td>
                <td className="p-3" dir="ltr">{trader.phone ? <span className="inline-flex items-center gap-2 font-mono"><MessageCircle size={15} className="text-emerald-600" />{trader.phone}</span> : '—'}</td>
                <td className="p-3" dir="ltr">{trader.email ?? '—'}</td><td className="p-3">{trader.vehicles_count}</td><td className="p-3">{money(trader.opening_balance ?? 0)}</td>
                <td className="p-3"><button type="button" onClick={() => setEditing(trader)} className="inline-flex items-center gap-1 rounded-lg px-3 py-2 font-bold text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950"><Pencil size={15} /> تعديل</button></td>
            </tr>)}</tbody>
        </table></div></Card>
        <Modal open={adding} onClose={() => setAdding(false)} title="إضافة تاجر"><TraderForm onSuccess={() => setAdding(false)} /></Modal>
        <Modal open={Boolean(editing)} onClose={() => setEditing(null)} title="تعديل التاجر">{editing && <TraderForm trader={editing} onSuccess={() => setEditing(null)} />}</Modal>
    </AppLayout>;
}
