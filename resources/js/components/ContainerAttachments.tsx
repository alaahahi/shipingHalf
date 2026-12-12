import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FileImage, FileText, Paperclip, Trash2 } from 'lucide-react';
import { Button, Card, formatDate, Modal } from './UI';

const MEDIA_MIME = /^(image\/(jpeg|png|webp|gif)|video\/(mp4|webm|quicktime))$/;

async function uploadMediaDirectly(file: File, containerId: number) {
    const authResponse = await fetch('/api/imagekit/upload-auth', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const auth = await authResponse.json();
    if (!authResponse.ok) throw new Error(auth.message ?? 'تعذر تجهيز رفع ImageKit.');
    const payload = new FormData();
    payload.append('file', file); payload.append('fileName', file.name); payload.append('publicKey', auth.publicKey); payload.append('token', auth.token); payload.append('expire', String(auth.expire)); payload.append('signature', auth.signature); payload.append('folder', `/haulf-logistics/containers/${containerId}`);
    const response = await fetch('https://upload.imagekit.io/api/v1/files/upload', { method: 'POST', body: payload });
    const uploaded = await response.json();
    if (!response.ok) throw new Error(uploaded.message ?? 'فشل رفع الملف إلى ImageKit.');
    await new Promise<void>((resolve, reject) => router.post(`/containers/${containerId}/attachments`, { file_id: uploaded.fileId, url: uploaded.url, file_name: file.name, mime_type: file.type, size: file.size }, { preserveScroll: true, onSuccess: () => resolve(), onError: errors => reject(new Error(Object.values(errors)[0] ?? 'تم رفع الملف لكن تعذر ربطه بالحاوية.')) }));
}

async function uploadLocalFile(file: File, containerId: number) {
    await new Promise<void>((resolve, reject) =>
        router.post(`/containers/${containerId}/attachments/file`, { file } as any, {
            preserveScroll: true,
            onSuccess: () => resolve(),
            onError: errors => reject(new Error((Object.values(errors)[0] as string) ?? 'تعذر رفع الملف.')),
        })
    );
}

type Attachment = { id: number; original_name: string; mime_type: string; size: number; created_at: string };

export default function ContainerAttachments({ containerId, attachments }: { containerId: number; attachments: Attachment[] }) {
    const [selected, setSelected] = useState<Attachment | null>(null);
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const previewUrl = selected ? `/containers/${containerId}/attachments/${selected.id}` : '';

    return <Card className="mt-5 overflow-hidden">
        <div className="flex flex-wrap items-center justify-between gap-4 border-b p-5 dark:border-slate-700">
            <div><h2 className="font-black">مرفقات الحاوية</h2><p className="text-xs text-slate-500">صور وفيديو (ImageKit) · PDF وملفات وثائق (تخزين محلي) — حتى 100 MB</p></div>
            <div className="flex flex-wrap items-center gap-2"><label className="cursor-pointer rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold dark:border-slate-700 dark:bg-slate-900"><span className="flex items-center gap-2"><Paperclip size={17}/>{file?.name ?? 'اختيار ملف أو صورة أو فيديو'}</span><input type="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,application/pdf,.doc,.docx,.xls,.xlsx" onChange={event => { setFile(event.target.files?.[0] ?? null); setError(''); }} className="sr-only"/></label><Button disabled={!file || busy} onClick={async () => { if (!file) return; setBusy(true); setError(''); try { if (MEDIA_MIME.test(file.type)) { await uploadMediaDirectly(file, containerId); router.reload({ only: ['container'], onFinish: () => { setBusy(false); setFile(null); } }); } else { await uploadLocalFile(file, containerId); setBusy(false); setFile(null); } } catch (reason) { setError((reason as Error).message); setBusy(false); }}}>{busy ? 'جارٍ الرفع...' : 'رفع وإرفاق'}</Button></div>
            {error && <div className="w-full text-xs font-bold text-red-600">{error}</div>}
        </div>
        <div className="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">
            {attachments.map(att => <div key={att.id} className="group flex items-center rounded-xl border border-slate-200 dark:border-slate-700">
                <button type="button" onClick={() => setSelected(att)} className="flex flex-1 items-center gap-3 overflow-hidden p-3 text-right transition hover:bg-indigo-50/50 dark:hover:bg-slate-800">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">{att.mime_type === 'application/pdf' ? <FileText size={20}/> : <FileImage size={20}/>}</span>
                    <span className="min-w-0"><b className="block truncate text-sm">{att.original_name}</b><span className="text-xs text-slate-500">{formatDate(att.created_at)} · {(att.size / 1024 / 1024).toFixed(2)} MB</span></span>
                </button>
                <button type="button" onClick={() => confirm('حذف هذا المرفق نهائياً؟') && router.delete(`/containers/${containerId}/attachments/${att.id}`, { preserveScroll: true })} className="px-3 py-2 text-slate-300 transition hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950 opacity-0 group-hover:opacity-100">
                    <Trash2 size={15}/>
                </button>
            </div>)}
            {!attachments.length && <div className="col-span-full rounded-xl border border-dashed p-8 text-center text-sm text-slate-400">لا توجد مرفقات بعد</div>}
        </div>
        <Modal open={Boolean(selected)} onClose={() => setSelected(null)} title={selected?.original_name ?? 'معاينة المرفق'} wide>
            {selected && <div className="p-4">{selected.mime_type === 'application/pdf' ? <iframe key={selected.id} src={previewUrl} title={selected.original_name} className="h-[75vh] w-full rounded-xl bg-slate-100 dark:bg-slate-800"/> : selected.mime_type.startsWith('video/') ? <video key={selected.id} src={previewUrl} controls className="mx-auto max-h-[75vh] max-w-full rounded-xl"/> : selected.mime_type.startsWith('image/') ? <div className="flex max-h-[78vh] justify-center overflow-auto"><img src={previewUrl} alt={selected.original_name} className="max-h-[75vh] max-w-full rounded-xl object-contain"/></div> : <div className="flex flex-col items-center gap-5 py-14"><FileText size={56} className="text-slate-300"/><p className="font-bold text-slate-500">{selected.original_name}</p><a href={previewUrl} download={selected.original_name} className="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">تنزيل الملف</a></div>}</div>}
        </Modal>
    </Card>;
}
