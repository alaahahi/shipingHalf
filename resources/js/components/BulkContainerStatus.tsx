import axios from 'axios';
import { router } from '@inertiajs/react';
import { ListChecks } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Button, Modal } from './UI';

type Row = { container_no: string; status: string | null; vehicles: number };
type Preview = {
    target_status_id: number | null; target_status: string | null; statuses: { id: number; name_ar: string }[];
    will_change: Row[]; already: Row[]; missing: string[];
};

/** Upload a file (PDF / Excel / CSV) or paste text; every container number in it is moved to one status. */
export default function BulkContainerStatus() {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [statusId, setStatusId] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [done, setDone] = useState('');

    const close = () => { setOpen(false); setText(''); setFile(null); setPreview(null); setError(''); };
    const messageOf = (failure: unknown) => {
        const response = axios.isAxiosError(failure) ? failure.response : undefined;
        const errors = response?.data?.errors as Record<string, string[]> | undefined;
        return (errors ? Object.values(errors).flat()[0] : undefined) ?? (response?.data?.message as string | undefined) ?? 'تعذرت العملية. حاول مرة أخرى.';
    };

    const check = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true); setError(''); setDone('');
        try {
            const data = new FormData();
            if (file) data.append('file', file);
            if (text.trim()) data.append('text', text);
            const response = await axios.post<Preview>('/containers/bulk-status/preview', data, { headers: { Accept: 'application/json' } });
            setPreview(response.data); setStatusId(response.data.target_status_id);
        } catch (failure) { setError(messageOf(failure)); } finally { setBusy(false); }
    };

    const apply = async () => {
        if (!preview || !statusId) return;
        setBusy(true); setError('');
        try {
            const numbers = [...preview.will_change, ...preview.already].map(row => row.container_no);
            const response = await axios.post<{ updated: number; status: string }>('/containers/bulk-status', { container_status_id: statusId, container_nos: numbers }, { headers: { Accept: 'application/json' } });
            setDone(`تم تحويل ${response.data.updated} حاوية إلى «${response.data.status}».`);
            close();
            router.reload({ reset: ['containers'] });
        } catch (failure) { setError(messageOf(failure)); } finally { setBusy(false); }
    };

    const list = (rows: Row[]) => <div className="max-h-48 overflow-auto rounded-lg border">{rows.map(row => <div key={row.container_no} className="grid grid-cols-3 gap-2 border-b px-3 py-1.5 text-sm last:border-0"><b dir="ltr">{row.container_no}</b><span>{row.status ?? 'بدون حالة'}</span><span>{row.vehicles} سيارة</span></div>)}</div>;
    const total = preview ? preview.will_change.length + preview.already.length : 0;

    return <>
        <Button type="button" variant="ghost" onClick={() => setOpen(true)}><span className="flex items-center gap-2"><ListChecks size={17}/>تحديث الحالة من ملف</span></Button>
        {done && <div role="status" className="basis-full rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-bold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">{done}</div>}
        <Modal open={open} onClose={close} title="تحديث حالة الحاويات من ملف" wide>
            <div className="space-y-4 p-5">
                {!preview ? <form onSubmit={check} className="space-y-4">
                    <p className="text-sm leading-7 text-slate-600 dark:text-slate-300">ارفع ملف PDF أو Excel أو CSV فيه أرقام الحاويات، أو الصق النص هنا. سيجد النظام أرقام الحاويات تلقائياً ويعرض لك ما سيتغير قبل الحفظ.</p>
                    <input type="file" accept=".pdf,.xlsx,.csv,.txt" className="input" onChange={event => setFile(event.target.files?.[0] ?? null)} />
                    <textarea className="input min-h-28" placeholder="أو الصق هنا نصاً فيه أرقام الحاويات" value={text} onChange={event => setText(event.target.value)} />
                    {error && <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{error}</div>}
                    <div className="flex justify-end"><Button disabled={busy || (!file && !text.trim())}>{busy ? 'جارٍ القراءة...' : 'قراءة ومعاينة'}</Button></div>
                </form> : <>
                    <div className="rounded-xl bg-emerald-50 p-4 text-sm leading-7 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100">
                        وجدت <b>{total}</b> حاوية بالنظام: <b>{preview.will_change.length}</b> ستتغير حالتها، و<b>{preview.already.length}</b> بالحالة المطلوبة أصلاً.
                        <label className="mt-2 flex flex-wrap items-center gap-2">الحالة الجديدة:
                            <select className="input input-sm w-auto" value={statusId ?? ''} onChange={event => setStatusId(Number(event.target.value))}>{preview.statuses.map(status => <option key={status.id} value={status.id}>{status.name_ar}</option>)}</select>
                        </label>
                    </div>
                    {!!preview.will_change.length && <section><h3 className="mb-1 font-black">ستتغير حالتها ({preview.will_change.length})</h3>{list(preview.will_change)}</section>}
                    {!!preview.already.length && <section><h3 className="mb-1 font-black">بالحالة المطلوبة أصلاً ({preview.already.length})</h3>{list(preview.already)}</section>}
                    {!!preview.missing.length && <section><h3 className="mb-1 font-black text-amber-700">غير موجودة بالنظام، لن تتغير ({preview.missing.length})</h3><p dir="ltr" className="rounded-lg border border-amber-300 p-3 text-sm">{preview.missing.join('  ·  ')}</p></section>}
                    {error && <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{error}</div>}
                    <div className="flex justify-between gap-2 border-t pt-4"><Button type="button" variant="ghost" onClick={() => setPreview(null)}>رجوع</Button><Button type="button" disabled={busy || !total || !statusId} onClick={apply}>{busy ? 'جارٍ الحفظ...' : `تأكيد تحويل ${total} حاوية`}</Button></div>
                </>}
            </div>
        </Modal>
    </>;
}
