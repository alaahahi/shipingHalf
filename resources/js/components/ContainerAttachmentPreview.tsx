import { useState } from 'react';
import { FileImage, FileText, Paperclip } from 'lucide-react';
import { Modal } from './UI';

export type ContainerAttachment = { id: number; original_name: string; mime_type: string; size: number; created_at?: string };

export default function ContainerAttachmentPreview({ containerId, attachments }: { containerId: number; attachments: ContainerAttachment[] }) {
    const [selected, setSelected] = useState<ContainerAttachment | null>(null);
    const previewUrl = selected ? `/containers/${containerId}/attachments/${selected.id}` : '';

    return <>
        <button type="button" disabled={!attachments.length} onClick={() => setSelected(attachments[0] ?? null)} className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-bold text-indigo-600 disabled:cursor-default disabled:text-slate-400 dark:text-indigo-300">
            <Paperclip size={15}/>{attachments.length ? <><span>عرض</span><span>({attachments.length})</span></> : '—'}
        </button>
        <Modal open={Boolean(selected)} onClose={() => setSelected(null)} title={selected?.original_name ?? 'معاينة المرفق'} wide>
            {selected && <div className="space-y-3 p-4">
                {attachments.length > 1 && <div className="flex flex-wrap gap-2">{attachments.map(file => <button key={file.id} type="button" onClick={() => setSelected(file)} className={`inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-bold ${selected.id === file.id ? 'border-indigo-500 bg-indigo-50 text-indigo-700 dark:bg-indigo-950' : 'border-slate-200 dark:border-slate-700'}`}>{file.mime_type === 'application/pdf' ? <FileText size={15}/> : <FileImage size={15}/>}<span className="max-w-56 truncate">{file.original_name}</span></button>)}</div>}
                {selected.mime_type === 'application/pdf' ? <iframe key={selected.id} src={previewUrl} title={selected.original_name} className="h-[72vh] w-full rounded-xl bg-slate-100 dark:bg-slate-800"/> : selected.mime_type.startsWith('video/') ? <video key={selected.id} src={previewUrl} controls playsInline className="mx-auto max-h-[72vh] max-w-full rounded-xl"/> : <div className="flex max-h-[75vh] justify-center overflow-auto"><img src={previewUrl} alt={selected.original_name} className="max-h-[72vh] max-w-full rounded-xl object-contain"/></div>}
            </div>}
        </Modal>
    </>;
}
