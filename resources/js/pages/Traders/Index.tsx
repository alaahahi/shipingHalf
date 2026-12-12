import { Form, InfiniteScroll, router } from '@inertiajs/react';
import { GitMerge, MessageCircle, Pencil, Plus, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLayout from '../../components/AppLayout';
import { Button, Card, Field, Input, Modal, money } from '../../components/UI';
import { Pagination, Trader } from '../../types';

type TraderFormProps = { trader?: Trader; onSuccess: () => void };

function TraderForm({ trader, onSuccess }: TraderFormProps) {
    return <Form action={trader ? `/traders/${trader.id}` : '/traders'} method={trader ? 'put' : 'post'} onSuccess={onSuccess} className="grid gap-4 p-5 sm:grid-cols-2">
        {({ processing, errors }) => <>
            <Field label="نوع السجل"><select name="type" defaultValue={trader?.type ?? 'trader'} className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="trader">تاجر / زبون</option><option value="company">شركة مستلمة</option></select>{errors.type && <p className="mt-1 text-xs text-red-600">{errors.type}</p>}</Field>
            <Field label="اسم التاجر أو الشركة"><Input name="name" defaultValue={trader?.name} required />{errors.name && <p className="mt-1 text-xs text-red-600">{errors.name}</p>}</Field>
            <Field label="رقم الهاتف (اختياري للشركة)"><Input name="phone" defaultValue={trader?.phone} placeholder="9647500000000" inputMode="tel" dir="ltr" />{errors.phone && <p className="mt-1 text-xs text-red-600">{errors.phone}</p>}</Field>
            <Field label="البريد الإلكتروني"><Input name="email" defaultValue={trader?.email} type="email" dir="ltr" />{errors.email && <p className="mt-1 text-xs text-red-600">{errors.email}</p>}</Field>
            <Field label="الرصيد الافتتاحي"><Input name="opening_balance" type="number" step="0.01" defaultValue={trader?.opening_balance ?? '0'} dir="ltr" />{errors.opening_balance && <p className="mt-1 text-xs text-red-600">{errors.opening_balance}</p>}</Field>
            <p className="col-span-full text-xs text-slate-500">استخدم رمز الدولة مع رقم الهاتف ليكون جاهزاً لإرسال رسائل واتساب.</p>
            <div className="col-span-full flex justify-end border-t pt-4"><Button disabled={processing}>{trader ? 'حفظ التعديلات' : 'حفظ التاجر'}</Button></div>
        </>}
    </Form>;
}

export default function Traders({ traders, mergeTargets, filters }: { traders: Pagination<Trader>; mergeTargets: Pick<Trader, 'id' | 'name' | 'type'>[]; filters: { search?: string } }) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<Trader | null>(null);
    const [merging, setMerging] = useState<Trader | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');

    useEffect(() => { setSearch(filters.search ?? ''); }, [filters.search]);
    useEffect(() => {
        const currentSearch = filters.search ?? '';
        if (search === currentSearch) return;
        const timer = window.setTimeout(() => router.get('/traders', { search: search || undefined }, { only: ['traders', 'filters'], preserveState: true, preserveScroll: true, preserveUrl: true, replace: true }), 300);
        return () => window.clearTimeout(timer);
    }, [search, filters.search]);

    return <AppLayout title="التجار" description={`${traders.total} تاجر`} action={<Button onClick={() => setAdding(true)}><span className="flex items-center gap-2"><Plus size={17} />إضافة تاجر</span></Button>}>
        <Card className="mb-5 p-4"><div className="relative max-w-lg"><Input value={search} onChange={event => setSearch(event.target.value)} placeholder="ابحث بالاسم أو الهاتف أو البريد..." className="pr-10"/><Search className="absolute right-3 top-3 text-slate-400" size={18}/></div></Card>
        <InfiniteScroll data="traders" onlyNext preserveUrl={false} buffer={300} loading={<div className="flex items-center justify-center gap-2 py-6 text-sm font-bold text-indigo-600"><svg className="animate-spin" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>جارٍ تحميل المزيد...</div>}>
            <Card className="overflow-hidden"><div className="overflow-x-auto"><table className="w-full min-w-[820px] text-sm">
            <thead className="bg-slate-50 text-slate-500 dark:bg-slate-900/60"><tr>{['النوع', 'الاسم', 'الهاتف', 'البريد', 'سيارات الزبون', 'سيارات الشركة المستلمة', 'الرصيد الافتتاحي', 'الإجراءات'].map(header => <th key={header} className="p-3 text-right">{header}</th>)}</tr></thead>
            <tbody>{traders.data.map(trader => <tr key={trader.id} className="border-t border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50">
                <td className="p-3"><span className={`rounded-full px-2.5 py-1 text-xs font-black ${trader.type === 'company' ? 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300' : 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-300'}`}>{trader.type === 'company' ? 'شركة مستلمة' : 'تاجر / زبون'}</span></td><td className="p-3 font-black">{trader.name}</td>
                <td className="p-3" dir="ltr">{trader.phone ? <span className="inline-flex items-center gap-2 font-mono"><MessageCircle size={15} className="text-emerald-600" />{trader.phone}</span> : '—'}</td>
                <td className="p-3" dir="ltr">{trader.email ?? '—'}</td><td className="p-3">{trader.vehicles_count}</td><td className="p-3">{trader.consignee_vehicles_count}</td><td className="p-3">{money(trader.opening_balance ?? 0)}</td>
                <td className="p-3"><div className="flex items-center gap-1"><button type="button" onClick={() => setEditing(trader)} className="inline-flex items-center gap-1 rounded-lg px-3 py-2 font-bold text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950"><Pencil size={15} /> تعديل</button><button type="button" onClick={() => setMerging(trader)} className="inline-flex items-center gap-1 rounded-lg px-3 py-2 font-bold text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-amber-950"><GitMerge size={15}/> دمج</button></div></td>
            </tr>)}</tbody>
        </table></div></Card>
        </InfiniteScroll>
        <Modal open={adding} onClose={() => setAdding(false)} title="إضافة تاجر"><TraderForm onSuccess={() => setAdding(false)} /></Modal>
        <Modal open={Boolean(editing)} onClose={() => setEditing(null)} title="تعديل التاجر">{editing && <TraderForm trader={editing} onSuccess={() => setEditing(null)} />}</Modal>
        <Modal open={Boolean(merging)} onClose={() => setMerging(null)} title={`دمج التاجر ${merging?.name ?? ''}`}>
            {merging && <Form action={`/traders/${merging.id}/merge`} method="post" onSuccess={() => setMerging(null)} className="space-y-4 p-5">{({ processing, errors }) => <>
                <p className="rounded-xl bg-amber-50 p-3 text-sm leading-6 text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">اختر السجل الذي سيبقى. ستُنقل إليه سيارات التاجر والشركة المستلمة وسجل الرسائل، ويُجمع الرصيد الافتتاحي. بعدها يُحذف السجل المكرر نهائيًا. يجب أن يكون السجلان من النوع نفسه.</p>
                <Field label="السجل الذي سيبقى"><select name="target_id" required defaultValue="" className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="" disabled>اختر التاجر الأساسي</option>{mergeTargets.filter(target => target.type === merging.type && target.id !== merging.id).map(target => <option key={target.id} value={target.id}>{target.name}</option>)}</select>{errors.target_id && <p className="mt-1 text-xs text-red-600">{errors.target_id}</p>}</Field>
                <div className="flex justify-end border-t pt-4"><Button disabled={processing || !mergeTargets.some(target => target.type === merging.type && target.id !== merging.id)}>{processing ? 'جارٍ الدمج...' : 'دمج وحذف المكرر'}</Button></div>
            </>}</Form>}
        </Modal>
    </AppLayout>;
}
