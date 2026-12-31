import axios from 'axios';
import { router } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Upload, X } from 'lucide-react';
import { ChangeEvent, FormEvent, useEffect, useRef, useState } from 'react';
import { Button, Modal } from './UI';
import GoogleSheetSyncReportModal, { GoogleSheetSyncReport } from './GoogleSheetSyncReportModal';

type Preview = { resolvedOwners?: Record<string,number>; changedOwners?: Record<string,string>; changedConsignees?: Record<string,{old:string;new:string}>; changedCrossings?: Record<string,{system:string;sheet:string;kept:boolean}>; owners: Record<string,string>; assigned: Record<string,number>; traders: {id:number;name:string;phone?:string}[]; token: string; type: string; name: string; headers: string[]; rows: string[][]; total: number; documents: number; duplicates?: number; duplicate_details?: {identifier:string; first:number; skipped:number[]}[]; duplicate_label?: string; existing_matches?: number; existing_match_label?: string; comparison?: {new:number;changed:number;removed:number;unchanged:number;details:{kind:string;key:string;changes:{field:string;old:string;new:string}[]}[]} };
export default function SpreadsheetImport({ endpoint, title, columns, pdfAttachment = false, buttonLabel = 'استيراد Excel', googleSheet = false, googleSheetName = 'Discharge' }: { endpoint: string; title: string; columns: string; pdfAttachment?: boolean; buttonLabel?: string; googleSheet?: boolean; googleSheetName?: string }) {
    const [choices, setChoices] = useState<Record<string,string>>({});
    const [vinFilter, setVinFilter] = useState('');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [open, setOpen] = useState(false);
    const [previewProcessing, setPreviewProcessing] = useState(false);
    const [previewError, setPreviewError] = useState('');
    const [importProcessing, setImportProcessing] = useState(false);
    const [importError, setImportError] = useState('');
    const [importSuccess, setImportSuccess] = useState('');
    const [syncReport, setSyncReport] = useState<GoogleSheetSyncReport | null>(null);
    const [pdfs, setPdfs] = useState<File[]>([]);
    const [previews, setPreviews] = useState<string[]>([]);
    const [sheetFileName, setSheetFileName] = useState('');
    const [googleSource, setGoogleSource] = useState(false);
    const [sheetFile, setSheetFile] = useState<File | null>(null);
    const [fileKey, setFileKey] = useState(0);
    const pdfInput = useRef<HTMLInputElement>(null);
    useEffect(() => {
        const urls = pdfs.map(file => URL.createObjectURL(file));
        setPreviews(urls);
        return () => urls.forEach(url => URL.revokeObjectURL(url));
    }, [pdfs]);
    const submitPreview = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setPreviewProcessing(true);
        setPreviewError('');
        try {
            const data = new FormData(event.currentTarget);
            const selectedFile = data.get('file');
            const selectedPdfs = data.getAll('documents[]').filter((file): file is File => file instanceof File);
            const response = await axios.post<{ preview: Preview }>(`${endpoint}/preview`, data, { headers: { Accept: 'application/json' } });
            setChoices({}); setVinFilter(''); setPreview(response.data.preview);
            setOpen(true);
            setSheetFile(selectedFile instanceof File ? selectedFile : null);
            setPdfs(selectedPdfs);
        } catch (error) {
            const response = axios.isAxiosError(error) ? error.response : undefined;
            const errors = response?.data?.errors as Record<string, string[] | string> | undefined;
            const firstError = errors ? Object.values(errors).flatMap(value => Array.isArray(value) ? value : [value])[0] : undefined;
            setPreviewError(firstError ?? (response?.data?.message as string | undefined) ?? 'تعذرت معاينة الملف. حاول مرة أخرى.');
        } finally {
            setPreviewProcessing(false);
        }
    };
    const submitGooglePreview = async () => {
        setPreviewProcessing(true);
        setPreviewError('');
        try {
            const response = await axios.post<{ preview: Preview }>(`${endpoint}/google-preview`, {}, { headers: { Accept: 'application/json' } });
            setChoices({}); setVinFilter(''); setPreview(response.data.preview);
            setSheetFile(null);
            setPdfs([]);
        } catch (error) {
            const response = axios.isAxiosError(error) ? error.response : undefined;
            const errors = response?.data?.errors as Record<string, string[] | string> | undefined;
            const firstError = errors ? Object.values(errors).flatMap(value => Array.isArray(value) ? value : [value])[0] : undefined;
            setPreviewError(firstError ?? (response?.data?.message as string | undefined) ?? 'تعذرت قراءة Google Sheet. تحقق من إعدادات الاتصال.');
        } finally {
            setPreviewProcessing(false);
        }
    };
    const submitImport = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setImportProcessing(true);
        setImportError('');
        setImportSuccess('');
        try {
            const data = new FormData();
            if (sheetFile) data.append('file', sheetFile);
            pdfs.forEach(file => data.append('documents[]', file));
            Object.entries(choices).forEach(([vin,id]) => { if (id) data.append('owners[' + vin + ']', id); });
            data.append('preview_token', preview?.token ?? '');
            const response = await axios.post<{ message: string; report?: GoogleSheetSyncReport | null }>(endpoint, data, { headers: { Accept: 'application/json' } });
            setImportSuccess(response.data.message);
            if (response.data.report) setSyncReport(response.data.report);
            reset();
            router.reload({ reset: ['vehicles', 'purchases', 'containers'] });
        } catch (error) {
            const response = axios.isAxiosError(error) ? error.response : undefined;
            const errors = response?.data?.errors as Record<string, string[] | string> | undefined;
            const firstError = errors ? Object.values(errors).flatMap(value => Array.isArray(value) ? value : [value])[0] : undefined;
            setImportError(firstError ?? (response?.data?.message as string | undefined) ?? 'تعذر إكمال الاستيراد. حاول مرة أخرى.');
        } finally {
            setImportProcessing(false);
        }
    };
    const updatePdfs = (event: ChangeEvent<HTMLInputElement>) => {
        const selected = Array.from(event.target.files ?? []).slice(0, 20);
        const transfer = new DataTransfer();
        selected.forEach(file => transfer.items.add(file));
        event.target.files = transfer.files;
        setPdfs(selected);
    };
    const removePdf = (index: number) => {
        const remaining = pdfs.filter((_, itemIndex) => itemIndex !== index);
        const transfer = new DataTransfer();
        remaining.forEach(file => transfer.items.add(file));
        if (pdfInput.current) pdfInput.current.files = transfer.files;
        setPdfs(remaining);
    };
    const reset = () => { setOpen(false); setPreview(null); setPreviewError(''); setImportError(''); setPreviewProcessing(false); setPdfs([]); setSheetFile(null); setSheetFileName(''); setGoogleSource(false); setFileKey(value => value + 1); if (pdfInput.current) pdfInput.current.value = ''; };
    return <>
        <Button type="button" onClick={() => { setGoogleSource(false); setOpen(true); }} variant="soft"><span className="flex items-center gap-2"><FileSpreadsheet size={17}/>{buttonLabel}</span></Button>
        {googleSheet && <Button type="button" onClick={() => { setGoogleSource(true); setPreview(null); setPreviewError(''); setOpen(true); }} variant="ghost"><span className="flex items-center gap-2"><FileSpreadsheet size={17}/>قراءة مباشرة من Google Drive</span></Button>}
        {importSuccess && <div role="status" className="basis-full rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-bold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">{importSuccess}</div>}
        <Modal open={open} onClose={reset} title={preview ? `معاينة استيراد ${preview.name}` : title} wide>
            {preview ? <div className="space-y-4 p-5">
                {!!Object.keys(preview.owners ?? {}).length && <details className="rounded-xl border p-3">
                    <summary className="cursor-pointer font-bold">تعديل التاجر لكل سيارة · {Object.keys(preview.changedOwners ?? {}).length ? Object.keys(preview.changedOwners ?? {}).length + ' سيارة سيتغير تاجرها حسب الشيت' : 'نحتفظ بالتاجر الحالي ما لم يتغيّر اسمه بالشيت'}</summary>
                    <input placeholder="بحث بالشانصي" className="input my-2 max-w-xs" value={vinFilter} onChange={event => setVinFilter(event.target.value)} />
                    <div className="max-h-64 overflow-auto">{Object.entries(preview.owners).filter(([vin]) => vin.includes(vinFilter.trim().toUpperCase())).map(([vin,name]) =>
                        <div key={vin} className="grid gap-2 border-t py-2 sm:grid-cols-3"><b dir="ltr">{vin}</b><span>بالملف · {name || 'غير محدد'}</span>
                            <select aria-label={'تاجر ' + vin} className="input input-sm" value={choices[vin] ?? ''} onChange={event => setChoices({...choices,[vin]:event.target.value})}>
                                <option value="">{preview.changedOwners?.[vin] ? 'سيتغير من ' + preview.changedOwners[vin] + ' ← ' + (preview.resolvedOwners?.[vin] ? preview.traders.find(t => t.id === preview.resolvedOwners?.[vin])?.name : name) : preview.assigned[vin] ? 'الحالي · ' + preview.traders.find(t => t.id === preview.assigned[vin])?.name : preview.resolvedOwners?.[vin] ? 'بعد الدمج · ' + preview.traders.find(t => t.id === preview.resolvedOwners?.[vin])?.name : 'من الملف'}</option>
                                {preview.traders.map(t => <option key={t.id} value={t.id}>{t.name} · {t.phone} #{t.id}</option>)}
                            </select>
                        </div>)}</div>
                </details>}
                {!!Object.keys(preview.changedConsignees ?? {}).length && <details className="rounded-xl border border-amber-300 p-3" open><summary className="cursor-pointer font-bold">{Object.keys(preview.changedConsignees ?? {}).length} سيارة ستتغير شركتها المستلمة حسب الشيت</summary><div className="max-h-48 overflow-auto">{Object.entries(preview.changedConsignees ?? {}).map(([vin, change]) => <div key={vin} className="grid gap-2 border-t py-2 text-sm sm:grid-cols-3"><b dir="ltr">{vin}</b><span className="text-red-700">{change.old}</span><span className="text-emerald-700">← {change.new}</span></div>)}</div></details>}
                {!!Object.keys(preview.changedCrossings ?? {}).length && <details className="rounded-xl border border-amber-300 p-3" open><summary className="cursor-pointer font-bold">{Object.keys(preview.changedCrossings ?? {}).length} سيارة معبرها بالنظام يختلف عن الشيت</summary>
                    <p className="mt-1 text-xs text-slate-500">«سيبقى» يعني المعبر اللي حددته من الملف ما رح يتغير لأن الشيت لسا مكتوب فيه نفس القيمة القديمة. «سيتغير» يعني الشيت صار فيه معبر جديد فبيتحدّث.</p>
                    <div className="mt-2 max-h-56 overflow-auto"><table className="min-w-full text-start text-xs"><thead><tr className="text-slate-500"><th className="p-2 text-start">VIN</th><th className="p-2 text-start">بالنظام</th><th className="p-2 text-start">بالشيت</th><th className="p-2 text-start">النتيجة</th></tr></thead>
                        <tbody>{Object.entries(preview.changedCrossings ?? {}).map(([vin, change]) => <tr key={vin} className="border-t"><td className="p-2 font-mono" dir="ltr">{vin}</td><td className="p-2 font-bold">{change.system}</td><td className="p-2">{change.sheet}</td><td className={'p-2 font-bold ' + (change.kept ? 'text-emerald-700' : 'text-red-700')}>{change.kept ? 'سيبقى ' + change.system : 'سيتغير إلى ' + change.sheet}</td></tr>)}</tbody></table></div></details>}
                <div className="rounded-xl bg-emerald-50 p-4 text-sm leading-7 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100"><b className="block">{preview.name}</b>{preview.total} صفًا في الملف{preview.documents ? ` · ${preview.documents} ملف PDF` : ''}. المعاينة تعرض أول {preview.rows.length} صفوف فقط.{!!preview.duplicates && <div className="mt-1 font-bold text-amber-700">يوجد {preview.duplicates} تكرار لـ {preview.duplicate_label ?? "المعرّف"} داخل الملف؛ سيتم تجاوز الصفوف المكررة.</div>}{!!preview.existing_matches && <div className="mt-1 font-bold text-sky-800">يوجد {preview.existing_matches} {preview.existing_match_label ?? "سجل"} مسبقًا؛ سيحدّث النظام السجل المطابق أو يتجاوز السجل المقفل/المحذوف، دون إنشاء نسخة مكررة.</div>}</div>
                {!!preview.duplicate_details?.length && (
                    <details open className="rounded-xl border border-amber-300 p-3 text-sm">
                        <summary className="cursor-pointer font-bold">أماكن التكرار في الملف الكامل ({preview.duplicate_details.length} معرّف مكرر)</summary>
                        <div className="mt-3 max-h-64 overflow-auto">
                            <table className="w-full text-start">
                                <thead className="sticky top-0 bg-amber-50 text-amber-950">
                                    <tr><th className="p-2">{preview.duplicate_label}</th><th>أول صف</th><th>الصفوف التي سيتم تجاوزها</th></tr>
                                </thead>
                                <tbody>{preview.duplicate_details.map(item => (
                                    <tr key={item.identifier} className="border-t text-center">
                                        <td dir="ltr" className="p-2 font-mono">{item.identifier}</td>
                                        <td>{item.first}</td>
                                        <td className="p-2">{item.skipped.map(num => <span key={num} className="m-1 inline-block rounded bg-amber-100 px-2 text-amber-950">{num}</span>)}</td>
                                    </tr>
                                ))}</tbody>
                            </table>
                        </div>
                    </details>
                )}
                {preview.comparison && <section className="space-y-3 rounded-xl border border-indigo-200 p-4 dark:border-indigo-900"><h3 className="font-black">مقارنة مع آخر استيراد لهذا الملف</h3><div className="flex flex-wrap gap-2 text-xs"><Badge label="جديد" value={preview.comparison.new} color="text-emerald-700"/><Badge label="تغيّر" value={preview.comparison.changed} color="text-amber-700"/><Badge label="اختفى من الملف" value={preview.comparison.removed} color="text-red-700"/><Badge label="بلا تغيير" value={preview.comparison.unchanged} color="text-slate-600"/></div><p className="text-xs text-slate-500">تعرض المقارنة فروق النسخة الحالية عن آخر نسخة مستوردة. الخانات الفارغة لا تمسح البيانات الموجودة، والصفوف المختفية للمراجعة فقط ولن تُحذف سجلاتها تلقائيًا.</p><div className="max-h-64 space-y-2 overflow-auto">{preview.comparison.details.map((item,index)=><div key={`${item.key}:${index}`} className="rounded-lg bg-slate-50 p-3 text-xs dark:bg-slate-800"><b>{item.kind==='new'?'جديد':item.kind==='changed'?'تعديل':'غير موجود في النسخة الجديدة'} · {item.key}</b>{item.changes.map(change=><div key={change.field} className="mt-1"><span className="font-bold">{fieldLabel(change.field)}</span>: <span className="text-red-700">{change.old||'فارغ'}</span> ← <span className="text-emerald-700">{change.new||'فارغ'}</span></div>)}</div>)}{preview.comparison.details.length>100&&<p>يعرض حتى 100 صف تغيير.</p>}</div></section>}
                <div className="max-h-[55vh] overflow-auto rounded-xl border border-slate-200 dark:border-slate-700"><table className="min-w-full text-start text-xs"><thead className="sticky top-0 bg-slate-100 dark:bg-slate-800"><tr>{preview.headers.map((header, index) => <th key={`${header}:${index}`} className="whitespace-nowrap px-3 py-2 font-black">{fieldLabel(header) || `عمود ${index + 1}`}</th>)}</tr></thead><tbody>{preview.rows.map((row, rowIndex) => <tr key={rowIndex} className="border-t border-slate-200 dark:border-slate-700">{preview.headers.map((_, columnIndex) => <td key={columnIndex} className="max-w-64 whitespace-nowrap px-3 py-2">{row[columnIndex] || '—'}</td>)}</tr>)}</tbody></table></div>
                {importError && <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{importError}</div>}
                <div className="flex justify-between gap-2 border-t pt-4"><Button type="button" variant="ghost" onClick={reset}>إلغاء</Button><form onSubmit={submitImport}><input type="hidden" name="preview_token" value={preview.token}/><Button type="submit" disabled={importProcessing}>{importProcessing ? 'جارٍ الاستيراد...' : 'تأكيد الاستيراد'}</Button></form></div>
            </div> : googleSource ? <div className="space-y-4 p-5"><div className="rounded-xl bg-sky-50 p-4 text-sm leading-7 text-sky-950 dark:bg-sky-950/30 dark:text-sky-100"><b className="block">قراءة مباشرة من Google Sheets</b>سيقرأ النظام {googleSheetName} المحددة في إعدادات النظام ويجهز مقارنة التغييرات. لن تُحفظ أي بيانات قبل تأكيدك.</div>{previewError && <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{previewError}</div>}<div className="flex justify-end border-t pt-4"><Button type="button" onClick={submitGooglePreview} disabled={previewProcessing}>{previewProcessing ? 'جارٍ قراءة Drive وتجهيز المعاينة...' : 'قراءة الشيت ومعاينة التغييرات'}</Button></div></div> : <form key={fileKey} onSubmit={submitPreview} encType="multipart/form-data" className="space-y-4 p-5">
                <div className="rounded-xl bg-slate-50 p-4 text-sm leading-7 dark:bg-slate-800"><b className="block">أعمدة الملف:</b>{columns}<div className="mt-1 text-xs text-slate-500">يدعم XLSX وCSV حتى 10 MB. ستظهر معاينة للصفوف قبل حفظ أي بيانات.</div></div>
                <label className="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 p-8 text-center transition hover:border-indigo-500 dark:border-slate-700"><Upload className="mb-3 text-indigo-600"/><b>{sheetFileName || 'اختر ملف التفريغ'}</b><span className="mt-1 text-xs text-slate-500">XLSX أو CSV · حتى 10 MB</span><input name="file" type="file" accept=".xlsx,.csv" required onChange={event => { const file = event.target.files?.[0] ?? null; setSheetFile(file); setSheetFileName(file?.name ?? ''); }} className="sr-only"/></label>
                {previewError && <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{previewError}</div>}
                {pdfAttachment && <div className="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700"><div><b className="flex items-center gap-2"><FileText size={17} className="text-red-600"/>مرفقات PDF للحاويات</b><p className="mt-1 text-xs text-slate-500">اختر ملفات PDF لمعاينتها. يربط النظام الملف بالحاوية عند تطابق اسمه مع رقم الحاوية أو الحجز.</p></div><label className="btn btn-ghost cursor-pointer"><Upload size={16}/>اختيار ملفات PDF<input ref={pdfInput} type="file" name="documents[]" accept="application/pdf,.pdf" multiple onChange={updatePdfs} className="sr-only"/></label>{!!pdfs.length && <div className="grid gap-3 md:grid-cols-2">{pdfs.map((pdf, index) => <div key={`${pdf.name}:${index}`} className="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700"><div className="flex items-center justify-between gap-2 p-2"><span className="truncate text-xs font-bold">{pdf.name}</span><button type="button" onClick={() => removePdf(index)} className="rounded-lg p-1 text-red-600" aria-label="إزالة الملف"><X size={15}/></button></div><iframe title={pdf.name} src={previews[index]} className="h-72 w-full bg-slate-100 dark:bg-slate-800"/><div className="px-3 py-2 text-[11px] text-slate-500">{(pdf.size / 1024 / 1024).toFixed(2)} MB · معاينة</div></div>)}</div>}</div>}
                <div className="flex justify-end border-t pt-4"><Button type="submit" disabled={previewProcessing}>{previewProcessing ? 'جارٍ تجهيز المعاينة...' : 'معاينة الملف'}</Button></div>
            </form>}
        </Modal>
        <GoogleSheetSyncReportModal report={syncReport} onClose={() => setSyncReport(null)}/>
    </>;
}

export function VehicleSpreadsheetImport() {
    return <SpreadsheetImport
        endpoint="/vehicles/import"
        title="استيراد ملف تفريغ السيارات من Excel"
        buttonLabel="استيراد ملف التفريغ"
        columns="COMPANY NAME، VEHICLS، VIN، BL، KONTEYNER NO، Release، Crosser، Company Name، Destination، Unloading Date، Driver، Date of arrival in Erbil، موافقة التسليم / Approval"
        googleSheet
    />;
}

function Badge({label,value,color}:{label:string;value:number;color:string}) { return <span className={`rounded-full bg-slate-100 px-3 py-1 font-bold dark:bg-slate-700 ${color}`}>{label}: {value}</span>; }
function fieldLabel(field:string) { const labels:Record<string,string>={companyname:'الشركة المصدرة',companyname2:'الشركة المستلمة',vehicls:'وصف السيارة',vin:'رقم VIN',رقمvin:'رقم VIN',bl:'رقم BL',konteynerno:'رقم الحاوية',realese:'الإفراج',release:'الإفراج',crosser:'المعبر',destination:'الوجهة',unloadingdate:'تاريخ التنزيل',driver:'السائق',dateofarrivalinerbil:'تاريخ الوصول إلى أربيل',approval:'موافقة التسليم',deliveryapproval:'موافقة التسليم',deliveryapproved:'موافقة التسليم',bookingnumber:'رقم الحجز',containernumber:'رقم الحاوية',consignee:'المستلم',blstatus:'حالة BL',billofladingfilelinks:'روابط مستندات BL',eta:'تاريخ الوصول المتوقع',nejoumremarks:'ملاحظات الشيت'}; return labels[field]||field; }
