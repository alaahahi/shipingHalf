import axios from 'axios';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { FileSpreadsheet, Upload, Truck } from 'lucide-react';
import { Button, Card, Field, Input, Modal } from './UI';
import { readManifest } from './roadPdf';

export type Batch = {id:number;name:string;created_at:string};
type Car = {vehicle:string;vin:string;bl:string;container:string;crosser:string;company?:string;issue?:string};
type Group = {color:string;rows:Car[];ready:boolean;crossing?:string;shipment?:number};
type Report = {id?:number;name:string;groups:Group[]};

export default function RoadBatches({batches}:{batches:Batch[]}) {
    const [open,setOpen] = useState(false);
    const [source,setSource] = useState<{name:string;groups:Group[]}|null>(null);
    const [report,setReport] = useState<Report|null>(null);
    const [busy,setBusy] = useState(false);
    const [error,setError] = useState('');
    const [selected,setSelected] = useState(0);
    const [position,setPosition] = useState(0);
    function close() {
        if (busy) return;
        setOpen(false);setReport(null);setSource(null);setPosition(0);setError('');
    }
    async function perform(task:()=>Promise<void>) {
        setBusy(true);setError('');setOpen(true);
        try { await task(); }
        catch(e) {setError(axios.isAxiosError(e) ? e.response?.data?.message || 'تعذّر تجهيز الدفعة. أعد المحاولة.' : (e as Error).message);}
        finally {setBusy(false);}
    }
    async function preview(file:File) {
        if (file.size>10*1024*1024) throw Error('الحد الأقصى 10 MB.');
        const pdfjs = await import('pdfjs-dist');
        const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
        const pdf = await pdfjs.getDocument({data:new Uint8Array(await file.arrayBuffer())}).promise;
        try {
            const groups = await readManifest(pdf,document.createElement('canvas'));
            const input = {name:file.name,groups};
            setSource(input);
            setReport((await axios.post('/road-batches/report',{...input,action:'preview'})).data);
        } finally {await pdf.destroy();}
    }
    async function show(id:number) {
        setReport((await axios.post('/road-batches/report',{batch_id:id,action:'preview'})).data);
    }
    async function save() {
        const {data} = await axios.post('/road-batches/report',{...source,action:'save'});
        setReport(data);setSelected(data.id);
        router.reload({only:['batches']});
    }
    async function excel() {
        const payload = report?.id ? {batch_id:report.id} : source;
        const res = await axios.post('/road-batches/report',{...payload,action:'excel'},{responseType:'blob'});
        if(!res.headers['content-disposition']) throw Error('تعذّر تنزيل الملف.');
        const a=document.createElement('a');
        a.href=URL.createObjectURL(res.data);
        a.download=(report?.name.replace(/\.pdf$/i,'') || 'road')+' - الشركات.xlsx';
        a.click();setTimeout(()=>URL.revokeObjectURL(a.href),3000);
    }
    const rows = report?.groups.flatMap(g=>g.rows) ?? [];
    const group = report?.groups[position-1];
    return <>
        <Card className="mb-5 flex flex-wrap items-center gap-3 p-4">
            <div className="min-w-48 flex-1"><h2 className="font-bold">دفعات النقل البري</h2><p className="text-xs text-slate-500">كل نقلة 6 سيارات حسب ترتيب الملف</p></div>
            {!!batches.length && <><select aria-label="الدفعات المحفوظة" className="input max-w-xs" value={selected} onChange={e=>setSelected(Number(e.target.value))}>
                <option value={0}>اختر دفعة محفوظة</option>
                {batches.map(b=><option key={b.id} value={b.id}>#{b.id} · {b.name} · {b.created_at.slice(0,10)}</option>)}
            </select><Button variant="soft" disabled={!selected || busy} onClick={()=>perform(()=>show(selected))}>فتح الدفعة</Button></>}
            <Button onClick={()=>setOpen(true)}><Upload size={17}/>استيراد دفعة PDF</Button>
        </Card>
        <Modal open={open} wide title={report ? (report.id?'دفعة رقم '+report.id:'معاينة الدفعة')+' · '+report.name : 'استيراد دفعة نقل بري'} onClose={close}>
            <div className="space-y-4 p-5">
                {!report ? <div className="rounded-xl border border-dashed p-6">
                    <p className="mb-4">اختر كشف PDF نصّي بأعمدة السيارة والشاصي وBL والحاوية والمعبر. يمكنك تنزيل Excel قبل حفظ الدفعة.</p>
                    <input type="file" accept=".pdf" disabled={busy} onChange={e=>{const f=e.target.files?.[0];e.target.value='';if(f)perform(()=>preview(f));}}/>
                </div> : <>
                    <div className="flex flex-wrap items-center gap-3">
                        <b>{rows.length} سيارة</b><span>{rows.filter(r=>r.company).length} مع شركة مستلمة</span>
                        <span>{report.groups.filter(g=>g.ready).length} نقلة جاهزة</span>
                        <Button disabled={busy} variant="soft" onClick={()=>perform(excel)}><FileSpreadsheet size={16}/>تنزيل Excel</Button>
                        {report.id ? <Button disabled={busy} onClick={()=>perform(()=>show(report.id!))}>إعادة المطابقة</Button> :
                            <Button disabled={busy} onClick={()=>perform(save)}>حفظ الدفعة دون تحميل</Button>}
                    </div>
                    <p className="text-sm">الأصفر · حاج عمران، الأخضر · إبراهيم خليل، الأحمر · متبقيات. المعبر الأصلي محفوظ في الكشف. التحميل متاح بعد حفظ الدفعة واكتمال مطابقة الست سيارات واعتماد تكاليف حاوياتها.</p>
                    <div className="max-h-[54vh] space-y-4 overflow-auto">
                        {report.groups.map((g,i)=><section key={i} className="rounded-xl border">
                            <div className={'flex flex-wrap items-center gap-3 p-3 text-sm font-bold '+(g.color==='yellow'?'bg-yellow-100 text-yellow-950':g.color==='green'?'bg-green-100 text-green-950':'bg-red-100 text-red-950')}>
                                {g.color==='red'?'متبقيات · Yerde kalıyor':'نقلة '+(i+1)+' · '+(g.crossing || 'لون غير معروف')} · {g.rows.length} سيارات
                                {g.shipment ? <Link className="underline" href={'/road-shipments/'+g.shipment}>فتح النقلة</Link> : g.ready ? report.id && <Button small disabled={busy} onClick={()=>setPosition(i+1)}><Truck size={15}/>تحميل النقلة</Button> : '· غير محمّلة'}
                            </div>
                            <div className="overflow-auto"><table className="w-full whitespace-nowrap text-sm">
                                <thead><tr>{['#','السيارة','VIN','BL','الحاوية','المعبر بالملف','الشركة المستلمة','المطابقة'].map(h=><th className="p-2 text-start" key={h}>{h}</th>)}</tr></thead>
                                <tbody>{g.rows.map((r,j)=><tr key={j} className="border-t">{[j+1,r.vehicle,r.vin,r.bl,r.container,r.crosser,r.company || 'غير محددة',r.issue || 'مطابق'].map((v,k)=><td key={k} className={'p-2 '+(k===7&&r.issue?'text-red-600':'')}><bdi>{v || '—'}</bdi></td>)}</tr>)}</tbody>
                            </table></div>
                        </section>)}
                    </div>
                </>}
                {busy && <p>جارٍ التجهيز…</p>}
                {error && !position && <p role="alert" className="text-red-600">{error}</p>}
            </div>
        </Modal>
        {group && <Modal open title={'تحميل النقلة '+position+' · '+group.crossing} onClose={()=>{if(!busy)setPosition(0);}}>
            <form className="grid gap-4 p-5 sm:grid-cols-2" onSubmit={e=>{
                e.preventDefault();
                const fields=Object.fromEntries(new FormData(e.currentTarget));
                perform(async()=>{
                    await axios.post('/road-batches/'+report!.id+'/load',{...fields,position});
                    setPosition(0);router.reload({only:['shipments']});await show(report!.id!);
                });
            }}>
                <p className="col-span-full">سيتم ربط السيارات الست بنقلة جديدة وتحديث موقعها إلى «في الطريق {group.crossing}» إذا كان الموقع معرّفًا ومتقدمًا عن موقعها الحالي.</p>
                <Field label="اسم السائق"><Input name="driver_name" required/></Field>
                <Field label="هاتف السائق"><Input name="driver_phone" required/></Field>
                <Field label="الناقلة"><Input name="carrier_name"/></Field>
                <Field label="اللوحة"><Input name="truck_plate"/></Field>
                {error && <p className="col-span-full text-red-600">{error}</p>}
                <Button disabled={busy}>تأكيد تحميل السيارات الست</Button>
            </form>
        </Modal>}
    </>;
}
