import axios from 'axios';
import { router } from '@inertiajs/react';
import { CheckCircle2, FileSearch, LoaderCircle, ScanSearch, Upload } from 'lucide-react';
import { ChangeEvent, useState } from 'react';
import { Button, Card, Modal } from './UI';

type MatchVehicle = { id: number; vin: string; stock_no: string; make: string; model: string; year?: number; trader?: { id: number; name: string } };
type ScanResult = { traders: Array<{ id: number; name: string; phone?: string }>; documents: Array<{ name: string; companies: Array<{ detected: string; match?: { id: number; name: string; phone?: string; score: number } }>; vins: Array<{ vin: string; status: 'exact' | 'similar' | 'missing'; distance?: number; similarity?: number; vehicle?: MatchVehicle }> }> };

async function imageCanvas(file: File) {
    const url = URL.createObjectURL(file);
    try {
        const image = new Image();
        await new Promise<void>((resolve, reject) => { image.onload = () => resolve(); image.onerror = () => reject(new Error('تعذر فتح الصورة.')); image.src = url; });
        const scale = Math.max(1, Math.min(2.5, 4000 / Math.max(image.naturalWidth, image.naturalHeight)));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.naturalWidth * scale); canvas.height = Math.round(image.naturalHeight * scale);
        const context = canvas.getContext('2d');
        if (!context) throw new Error('تعذر تجهيز الصورة للقراءة.');
        context.imageSmoothingEnabled = true; context.imageSmoothingQuality = 'high';
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        return canvas;
    } finally {
        URL.revokeObjectURL(url);
    }
}

export default function DocumentVehicleMatcher() {
    const [open, setOpen] = useState(false);
    const [files, setFiles] = useState<File[]>([]);
    const [scanning, setScanning] = useState(false);
    const [progress, setProgress] = useState(0);
    const [status, setStatus] = useState('');
    const [error, setError] = useState('');
    const [result, setResult] = useState<ScanResult | null>(null);
    const [selected, setSelected] = useState<Record<string, boolean>>({});
    const [vinEdits, setVinEdits] = useState<Record<string, string>>({});
    const [companyMode, setCompanyMode] = useState('new');
    const [companyName, setCompanyName] = useState('');
    const [importing, setImporting] = useState(false);
    const [importSummary, setImportSummary] = useState<{created:number; attached:number; skipped:number} | null>(null);
    const [confirmed, setConfirmed] = useState(false);

    const submitDocuments = async (mode: 'attach' | 'confirm', items: {vin:string; vehicle_id?:number; document_index:number}[]) => {
        const payload = new FormData();
        payload.append('mode', mode);
        if (mode === 'confirm') {
            if (companyMode === 'new') payload.append('company_name', companyName.trim());
            else payload.append('trader_id', companyMode);
        }
        items.forEach((item, index) => {
            payload.append(`items[${index}][vin]`, item.vin);
            payload.append(`items[${index}][document_index]`, String(item.document_index));
            if (item.vehicle_id) payload.append(`items[${index}][vehicle_id]`, String(item.vehicle_id));
        });
        new Set(items.map(item => item.document_index)).forEach(index => payload.append(`source_files[${index}]`, files[index]));
        const { data } = await axios.post('/api/documents/import', payload);
        setImportSummary(prev => ({
            created: data.created,
            attached: (prev?.attached ?? 0) + data.attached,
            skipped: (prev?.skipped ?? 0) + data.skipped,
        }));
        router.reload({ only: ['purchases', 'traders', 'deletedCount'] });
    };

    const selectFiles = (event: ChangeEvent<HTMLInputElement>) => {
        setFiles(Array.from(event.target.files ?? []).slice(0, 20));
        setResult(null);
        setImportSummary(null);
        setError('');
    };

    const scan = async () => {
        if (!files.length) return;
        setScanning(true); setProgress(0); setError(''); setResult(null); setImportSummary(null); setConfirmed(false);
        let worker: Awaited<ReturnType<typeof import('tesseract.js')['createWorker']>> | null = null;
        try {
            const Tesseract = await import('tesseract.js');
            const { createWorker } = Tesseract;
            worker = await createWorker('eng', 1, { logger: message => {
                if (message.status === 'recognizing text') setProgress(Math.round(message.progress * 100));
            } });
            const recognize = async (source: HTMLCanvasElement) => {
                const normal = (await worker!.recognize(source)).data.text;
                await worker!.setParameters({ tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', tessedit_pageseg_mode: Tesseract.PSM.SPARSE_TEXT });
                const vinFocused = (await worker!.recognize(source)).data.text;
                await worker!.setParameters({ tessedit_char_whitelist: '', tessedit_pageseg_mode: Tesseract.PSM.AUTO });
                return `${normal}\n${vinFocused}`;
            };
            const documents: Array<{ name: string; text: string }> = [];
            for (let fileIndex = 0; fileIndex < files.length; fileIndex++) {
                const file = files[fileIndex];
                setStatus(`قراءة ${file.name} (${fileIndex + 1}/${files.length})`);
                let text = '';
                if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                    const pdfjs = await import('pdfjs-dist');
                    const workerUrl = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
                    pdfjs.GlobalWorkerOptions.workerSrc = workerUrl.default;
                    const pdf = await pdfjs.getDocument({ data: new Uint8Array(await file.arrayBuffer()) }).promise;
                    for (let pageNumber = 1; pageNumber <= pdf.numPages; pageNumber++) {
                        setStatus(`قراءة ${file.name} — صفحة ${pageNumber}/${pdf.numPages}`);
                        const page = await pdf.getPage(pageNumber);
                        const textContent = await page.getTextContent();
                        const embeddedText = textContent.items.map(item => 'str' in item ? item.str : '').join('\n');
                        const viewport = page.getViewport({ scale: 3 });
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.ceil(viewport.width); canvas.height = Math.ceil(viewport.height);
                        const context = canvas.getContext('2d');
                        if (!context) throw new Error('تعذر تجهيز صفحة PDF للقراءة.');
                        await page.render({ canvas, canvasContext: context, viewport }).promise;
                        text += `\n${embeddedText}\n${await recognize(canvas)}`;
                    }
                } else {
                    text = await recognize(await imageCanvas(file));
                }
                documents.push({ name: file.name, text });
            }
            setStatus('مطابقة النتائج مع سيارات النظام...');
            const response = await axios.post<ScanResult>('/api/documents/scan', { documents });
            const matches = response.data.documents.flatMap((doc, document_index) =>
                doc.vins.flatMap(item => item.status === 'exact' && item.vehicle
                    ? [{ vin: item.vin, vehicle_id: item.vehicle.id, document_index }] : []));
            if (matches.length) {
                setStatus('إرفاق الملفات بالسيارات المطابقة...');
                await submitDocuments('attach', matches);
            }
            setResult(response.data);
            const nextSelected: Record<string, boolean> = {};
            const nextVins: Record<string, string> = {};
            response.data.documents.forEach((document, documentIndex) => document.vins.forEach((item, vinIndex) => {
                const key = `${documentIndex}:${vinIndex}`;
                if (item.status === 'exact') return;
                nextSelected[key] = false;
                nextVins[key] = item.vin;
            }));
            setSelected(nextSelected); setVinEdits(nextVins);
            const detectedCompany = response.data.documents.flatMap(document => document.companies)[0];
            if (detectedCompany?.match) {
                setCompanyMode(String(detectedCompany.match.id));
                setCompanyName(detectedCompany.detected);
            } else {
                setCompanyMode('new');
                setCompanyName(detectedCompany?.detected ?? '');
            }
        } catch (exception) {
            setError(axios.isAxiosError(exception) ? (exception.response?.data?.message ?? exception.message) : (exception as Error).message);
        } finally {
            await worker?.terminate();
            setScanning(false); setStatus('');
        }
    };

    const importSelected = async () => {
        if (!result) return;
        const items = result.documents.flatMap((document, documentIndex) => document.vins.flatMap((item, vinIndex) => {
            const key = `${documentIndex}:${vinIndex}`;
            if (item.status === 'exact' || !selected[key]) return [];
            return [{ vin: (vinEdits[key] ?? item.vin).toUpperCase(), document_index: documentIndex }];
        }));
        if (!items.length) { setError('اختر سيارة واحدة على الأقل.'); return; }
        if (companyMode === 'new' && !companyName.trim()) { setError('أدخل اسم الشركة أو اختر شركة موجودة.'); return; }
        setImporting(true); setError('');
        try {
            await submitDocuments('confirm', items);
            setConfirmed(true);

        } catch (exception) {
            const errors = axios.isAxiosError(exception) ? exception.response?.data?.errors : null;
            setError(errors ? Object.values(errors).flat().join(' ') : axios.isAxiosError(exception) ? (exception.response?.data?.message ?? exception.message) : (exception as Error).message);
        } finally {
            setImporting(false);
        }
    };

    return <>
        <Button variant="soft" onClick={() => setOpen(true)}><span className="flex items-center gap-2"><ScanSearch size={17}/>فحص صورة أو PDF</span></Button>
        <Modal wide open={open} onClose={() => !scanning && !importing && setOpen(false)} title="قراءة VIN والشركة من المستند">
            <div className="space-y-4 p-5">
                <label className="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-sky-300 bg-sky-50 p-7 text-center transition hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/30">
                    <Upload className="mb-2 text-sky-600" size={32}/><b>اختر صورة، عدة صور، أو PDF</b><span className="mt-1 text-xs text-slate-500">حتى 20 ملفاً في العملية الواحدة</span>
                    <input type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" onChange={selectFiles} disabled={scanning || importing} className="sr-only"/>
                </label>
                {!!files.length && <div className="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800"><b>{files.length} ملف:</b> {files.map(file => file.name).join('، ')}</div>}
                {scanning && <div className="space-y-2 rounded-xl border border-sky-200 p-4 dark:border-sky-900"><div className="flex items-center gap-2 text-sm font-bold text-sky-700 dark:text-sky-300"><LoaderCircle className="animate-spin" size={18}/>{status}</div><div className="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"><div className="h-full bg-[var(--accent)] transition-all" style={{ width: `${progress}%` }}/></div><p className="text-xs text-slate-500">لا تغلق النافذة حتى يكتمل الفحص.</p></div>}
                {error && <div className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{error}</div>}
                {result?.documents.map((document, documentIndex) => <Card key={`${documentIndex}:${document.name}`} className="overflow-hidden"><div className="border-b p-4 dark:border-slate-700"><div className="flex items-center gap-2"><FileSearch size={18} className="text-sky-600"/><b>{document.name}</b></div></div><div className="space-y-4 p-4">
                    <div><div className="mb-2 text-xs font-black text-slate-500">الشركة المكتشفة</div>{document.companies.map((company, index) => <div key={index} className="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800"><b>{company.detected}</b>{company.match ? <div className="mt-1 text-emerald-600">تطابق مع: {company.match.name} ({company.match.score}%)</div> : <div className="mt-1 text-amber-600">لا يوجد اسم شركة قريب بشكل كافٍ</div>}</div>)}{!document.companies.length && <div className="text-sm text-slate-400">لم يتم التعرف على اسم شركة.</div>}</div>
                    <div><div className="mb-2 text-xs font-black text-slate-500">أرقام VIN ({document.vins.length})</div><div className="grid gap-2 lg:grid-cols-2">{document.vins.map((item, vinIndex) => { const key = `${documentIndex}:${vinIndex}`; return <label key={key} className={`flex cursor-pointer gap-3 rounded-xl border p-3 ${selected[key] ? 'ring-2 ring-sky-500' : ''} ${item.status === 'exact' ? 'border-emerald-200 bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950/30' : item.status === 'similar' ? 'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/30' : 'border-red-200 bg-red-50 dark:border-red-900 dark:bg-red-950/30'}`}><input type="checkbox" disabled={item.status === 'exact' || importing || confirmed} checked={Boolean(selected[key])} onChange={event => setSelected(current => ({ ...current, [key]: event.target.checked }))} className="mt-1 size-5 accent-sky-600"/><div className="min-w-0 flex-1"><div className="flex flex-wrap items-center justify-between gap-2"><input readOnly={item.status === 'exact' || importing || confirmed} value={vinEdits[key] ?? item.vin} onChange={event => setVinEdits(current => ({ ...current, [key]: event.target.value.toUpperCase().replace(/[^A-HJ-NPR-Z0-9]/g, '').slice(0, 17) }))} onClick={event => event.stopPropagation()} className="h-9 w-52 max-w-full rounded-lg border border-slate-300 bg-white px-2 font-mono text-sm uppercase dark:border-slate-600 dark:bg-slate-900" dir="ltr"/><span className="text-xs font-black">{item.status === 'exact' ? 'مطابق · الملف مرفق' : item.status === 'similar' ? 'رقم قريب' : 'غير موجود'}</span></div>{item.vehicle && <div className="mt-2 text-sm"><b>{item.vehicle.stock_no} · {item.vehicle.make} {item.vehicle.model} {item.vehicle.year ?? ''}</b><div className="text-xs text-slate-500">{item.status !== 'exact' ? `أقرب رقم في النظام (${item.similarity ?? 0}%): ` : 'السيارة الموجودة: '}<span dir="ltr" className="font-mono">{item.vehicle.vin}</span> · الشركة الحالية: {item.vehicle.trader?.name ?? 'غير محدد'}</div></div>}</div></label>; })}{!document.vins.length && <div className="text-sm text-slate-400">لم يتم التعرف على أرقام VIN في هذا الملف.</div>}</div></div>
                </div></Card>)}
                {result && !confirmed && Object.keys(vinEdits).length > 0 && <Card className="p-5"><div className="grid gap-4 lg:grid-cols-[1fr_1fr_auto]"><label className="block"><span className="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">شركة السيارات الجديدة فقط</span><select value={companyMode} onChange={event => setCompanyMode(event.target.value)} className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="new">إنشاء شركة جديدة بالاسم المكتشف</option>{result.traders.map(trader => <option key={trader.id} value={trader.id}>{trader.name}</option>)}</select></label>{companyMode === 'new' ? <label className="block"><span className="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">اسم الشركة المعتمد</span><input value={companyName} onChange={event => setCompanyName(event.target.value)} className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm font-bold dark:border-slate-600 dark:bg-slate-800"/></label> : <div className="flex items-end text-sm text-slate-500">سيتم ربط السيارات بالشركة الموجودة المختارة.</div>}<div className="flex items-end"><Button onClick={importSelected} disabled={importing || !Object.values(selected).some(Boolean)}>{importing ? 'جارٍ الاعتماد...' : 'تأكيد إضافة المحدد'}</Button></div></div><div className="mt-3 flex flex-wrap gap-2"><button type="button" onClick={() => setSelected(Object.fromEntries(Object.keys(vinEdits).map(key => [key, true])))} className="text-xs font-bold text-sky-700">تحديد الكل</button><button type="button" onClick={() => setSelected({})} className="text-xs font-bold text-slate-500">إلغاء التحديد</button></div><Button variant="ghost" disabled={importing} onClick={() => { setSelected({}); setOpen(false); setResult(null); setFiles([]); setImportSummary(null); }}>إغلاق بدون إضافة سيارات</Button></Card>}
                {importSummary && <div className="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300"><CheckCircle2/><div><b>نتيجة الإرفاق</b><div className="text-sm">سيارات جديدة: {importSummary.created} · مرفقات جديدة: {importSummary.attached} · مرفقة سابقاً: {importSummary.skipped}</div></div></div>}
                <p className="text-sm">عند الفحص يُرفق الملف تلقائياً بالشاصي المطابق دون تغيير بيانات السيارة. راجع الأرقام الأخرى وحدد ما تريد إضافته ثم أكّد.</p>
                <div className="flex justify-end"><Button variant="ghost" onClick={scan} disabled={scanning || importing || !files.length}>{scanning ? 'جارٍ الفحص...' : result ? 'إعادة الفحص' : 'فحص وإرفاق للمطابق'}</Button></div>
            </div>
        </Modal>
    </>;
}
