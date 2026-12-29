import axios from 'axios';
import { useEffect, useState } from 'react';
import { Activity, Users, CalendarDays, Shield, Download, RefreshCw, History } from 'lucide-react';
import AppLayout from '../../components/AppLayout';
import { Button, Card, Modal } from '../../components/UI';

function size(bytes:number) {
    const unit = Math.min(4, Math.floor(Math.log(Math.max(1,bytes))/Math.log(1024)));
    return (bytes / 1024 ** unit).toLocaleString('en-US',{maximumFractionDigits:2}) + ' ' + ['B','KB','MB','GB','TB'][unit];
}
type Row = { bytes:number; phone:string; name:string; action:string; time:string; admin:boolean; active:boolean; today:boolean };
type Entry = Row & {details:Record<string,string|number|null>};
const labels:Record<string,string> = {
    vin:'الشاصي', vehicle_id:'رقم السيارة', attachment_id:'رقم المرفق', file:'الملف', query:'البحث',
    results:'النتائج', status:'الحالة', location:'الموقع', watched:'المشاهدة بالثواني', position:'موضع الفيديو بالثواني',
};
const stamp = (time:string) => time.slice(0,19).replace('T',' ');
const digits = (term:string) => term.replace(/[٠-٩۰-۹]/g, c => String(c.charCodeAt(0) % 16)).replace(/[^0-9]/g,'').replace(/^00/,'').replace(/^0/,'');
const scopes = ['الكل','آخر 5 دقائق','اليوم','الإدارة','العملاء'];

export default function Index() {
    const [rows,setRows] = useState<Row[]>([]);
    const [selected,setSelected] = useState<Row|null>(null);
    const [largest,setLargest] = useState(false);
    const [target,setTarget] = useState<Row|null>(null);
    const [busy,setBusy] = useState(false);
    const [notice,setNotice] = useState('');
    const [scope,setScope] = useState(0);
    const [term,setTerm] = useState('');
    const [page,setPage] = useState(1);
    const [error,setError] = useState('');
    const [failed,setFailed] = useState(false);
    const [updated,setUpdated] = useState('');
    const [revision,refresh] = useState(0);
    useEffect(() => {
        const controller = new AbortController();
        let busy = false;
        async function load() {
            if (document.hidden || busy) return;
            busy = true;
            try {
                const {data} = await axios.get<Row[]>('/settings/tracking-activity?all=1',{signal:controller.signal});
                if (!Array.isArray(data)) throw new Error();
                setRows(data);
                setUpdated(new Date().toLocaleTimeString('en-GB',{timeZone:'Asia/Baghdad'}));
                setFailed(false);
            } catch { if (!controller.signal.aborted) setFailed(true); }
            finally {busy = false;}
        }
        load();
        const timer = setInterval(load,15000);
        document.addEventListener('visibilitychange',load);
        return () => {controller.abort();clearInterval(timer);document.removeEventListener('visibilitychange',load);};
    },[revision]);
    async function download(number: string) {
        setError('');
        try {
            const response = await axios.post('/settings/tracking-activity/download', { phone: number }, { responseType: 'blob' });
            if (!response.headers['content-disposition']) throw new Error();
            const link = document.createElement('a');
            link.href = URL.createObjectURL(response.data);
            link.download = 'tracking-' + number.replace(/[^0-9٠-٩۰-۹]/g,'') + '.txt';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 3000);
        } catch { setError('تعذر تنزيل السجل. تأكد من الرقم ووجود نشاط سابق.'); }
    }

    async function resetLog(row:Row) {
        setBusy(true);
        setError('');
        try {
            const response = await axios.delete('/tracking-activity/log',{data:{phone:row.phone,bytes:row.bytes}});
            if (response.status !== 204) throw new Error();
            setRows(old=>old.filter(r=>r.phone!==row.phone));
            setNotice('تم تفريغ سجل ' + row.name + ' (' + row.phone + '). سيظهر مجدداً عند أول تفاعل جديد.');
            setTarget(null);
        } catch (e) {
            setError(axios.isAxiosError(e) && e.response?.status===409
                ? 'تغيّر حجم السجل منذ فتح النافذة. أغلقها وراجع الحجم الجديد قبل التفريغ.'
                : 'تعذر تفريغ السجل. أعد المحاولة.');
        } finally { setBusy(false); refresh(v=>v+1); }
    }
    const summary = [
        {label:'كل الأرقام',icon:Users,value:rows.length},
        {label:'نشط خلال 5 دقائق',icon:Activity,value:rows.filter(r=>r.active).length},
        {label:'تفاعل اليوم',icon:CalendarDays,value:rows.filter(r=>r.today).length},
        {label:'أرقام الإدارة',icon:Shield,value:rows.filter(r=>r.admin).length},
    ];
    const q = term.trim().toLowerCase();
    const number = digits(q);
    const filtered = rows.filter(r => [true,r.active,r.today,r.admin,!r.admin][scope] &&
        (!q || (number && r.phone.includes(number)) || (r.name+' '+r.action).toLowerCase().includes(q)));
    if (largest) filtered.sort((a,b)=>b.bytes-a.bytes);
    const pages = Math.max(1,Math.ceil(filtered.length/25));
    const current = Math.min(page,pages);
    function choose(index:number) {setScope(index);setPage(1);}
    return <AppLayout title="نشاط التتبّع" description="آخر تفاعل لكل رقم · توقيت بغداد" action={<Button variant="soft" onClick={()=>refresh(v=>v+1)}><RefreshCw size={16}/> تحديث</Button>}>
        <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            {summary.map(({label,icon:Icon,value},index)=><button key={label} aria-pressed={scope===index} onClick={()=>choose(index)}
                className={'card flex items-center justify-between gap-2 p-4 text-start '+(scope===index?'ring-2 ring-teal-500':'')}>
                <div><div className="text-xs font-bold text-slate-500">{label}</div><b className="text-2xl tabular-nums">{updated?value:'—'}</b></div>
                <Icon className="text-teal-600" size={24}/>
            </button>)}
        </div>
        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 p-4">
                <input type="search" className="input min-w-48 flex-1" placeholder="بحث بالاسم أو رقم الهاتف أو آخر تفاعل" value={term} onChange={e=>{setTerm(e.target.value);setPage(1);}}/>
                <select className="input max-w-44" aria-label="عرض النشاط" value={scope} onChange={e=>choose(Number(e.target.value))}>{scopes.map((s,i)=><option key={s} value={i}>{s}</option>)}</select>
                <select aria-label="ترتيب السجلات" className="input max-w-48" value={largest?'size':'time'} onChange={e=>{setLargest(e.target.value==='size');setPage(1);}}>
                    <option value="time">الأحدث نشاطاً</option><option value="size">الأكبر حجماً أولاً</option>
                </select>
                <span className="text-xs text-slate-500">تحديث كل 15 ثانية · {updated || '…'}</span>
            </div>
            {notice && <p role="status" className="p-4 text-teal-600">{notice}</p>}
            {(failed || error) && <p role="alert" className="p-4 text-red-600">{error || 'تعذر تحديث القائمة. البيانات الظاهرة قديمة.'}</p>}
            <div className="overflow-x-auto"><table className="w-full min-w-[780px] text-start text-sm">
                <thead className="bg-[var(--soft)]"><tr>{['الاسم والرقم','الصلاحية','النشاط','آخر تفاعل','التاريخ والوقت','حجم الملف','السجل'].map(label=><th key={label} className="p-4 text-start">{label}</th>)}</tr></thead>
                <tbody>{filtered.slice((current-1)*25,current*25).map(row=><tr key={row.phone} className="border-t">
                    <td className="p-4"><button className="text-start font-bold" onClick={()=>setSelected(row)}>{row.name}<div className="font-mono text-xs text-slate-500" dir="ltr">+{row.phone}</div></button></td>
                    <td className="p-4">{row.admin?'إدارة':'عميل'}</td>
                    <td className="p-4">{row.active?<span className="rounded-full bg-emerald-100 px-3 py-1 font-bold text-emerald-800">نشط</span>:<span className="text-slate-500">غير نشط</span>}</td>
                    <td className="p-4">{row.action}</td><td className="p-4"><bdi dir="ltr">{stamp(row.time)}</bdi></td>
                    <td className="p-4 whitespace-nowrap font-mono"><bdi dir="ltr">{size(row.bytes)}</bdi></td>
                    <td className="p-4"><div className="flex gap-2"><Button small variant="soft" onClick={()=>setSelected(row)}><History size={15}/> التفاصيل</Button><Button small variant="ghost" onClick={()=>download('+'+row.phone)}><Download size={15}/> TXT</Button>
                        <Button small variant="danger" onClick={()=>{setTarget(row);setError('');setNotice('');}}>تفريغ</Button>
                    </div></td>
                </tr>)}</tbody>
            </table></div>
            {!filtered.length && !failed && <p className="p-10 text-center text-slate-500">{!updated?'جارٍ تحميل النشاط…':rows.length?'لا توجد أرقام مطابقة':'لم يُسجّل أي تفاعل بعد'}</p>}
            <div className="flex items-center justify-between border-t p-4 text-sm">
                <span>{filtered.length} رقم · <bdi dir="ltr">{size(filtered.reduce((sum,r)=>sum+r.bytes,0))}</bdi></span>
                <div className="flex items-center gap-3"><Button small variant="soft" disabled={current===1} onClick={()=>setPage(current-1)}>السابق</Button>{current} / {pages}<Button small variant="soft" disabled={current===pages} onClick={()=>setPage(current+1)}>التالي</Button></div>
            </div>
        </Card>
        {target && <Modal open title="تفريغ سجل التتبّع" onClose={()=>{if (!busy) setTarget(null);}}>
            <div className="space-y-4 p-5">
                <div className="rounded-xl bg-[var(--soft)] p-4"><b>{target.name}</b> · <bdi dir="ltr">+{target.phone}</bdi> · <bdi dir="ltr">{size(target.bytes)}</bdi></div>
                <p>سيُحذف كل نشاط هذا الرقم نهائيًا من ملف المتابعة. تبقى بيانات التاجر والسيارات محفوظة.</p>
                {error && <p role="alert" className="text-red-600">{error}</p>}
                <div className="flex flex-wrap gap-2">
                    <Button disabled={busy} variant="soft" onClick={()=>download('+'+target.phone)}>تنزيل نسخة TXT</Button>
                    <Button disabled={busy} variant="ghost" onClick={()=>setTarget(null)}>إلغاء</Button>
                    <Button disabled={busy} variant="danger" onClick={()=>resetLog(target)}>{busy?'جارٍ التفريغ…':'تأكيد التفريغ'}</Button>
                </div>
            </div>
        </Modal>}
        {selected && <ActivityHistory row={selected} close={()=>setSelected(null)}/>}
    </AppLayout>;
}

function ActivityHistory({row,close}:{row:Row;close:()=>void}) {
    const [filters,setFilters] = useState({date:'',query:'',kind:'',page:1});
    const [entries,setEntries] = useState<Entry[]>([]);
    const [more,setMore] = useState(false);
    const [state,setState] = useState('loading');
    const [revision,refresh] = useState(0);
    function update(key:'date'|'query'|'kind', value:string) {
        setFilters(old=>({...old,[key]:value,page:1}));
    }
    useEffect(()=>{
        const controller = new AbortController();
        setState('loading');
        const timer = setTimeout(async()=>{
            try {
                const {data} = await axios.post('/tracking-activity/history',{...filters,phone:'+'+row.phone},{signal:controller.signal});
                if (!Array.isArray(data.rows)) throw new Error();
                setEntries(data.rows);setMore(data.more);setState('ready');
            } catch { if (!controller.signal.aborted) setState('error'); }
        },250);
        return ()=>{clearTimeout(timer);controller.abort();};
    },[filters,row.phone,revision]);
    return <Modal open title={'سجل النشاط · '+row.name} onClose={close}>
        <div className="space-y-3 p-4">
            <div className="flex items-center justify-between"><bdi dir="ltr">+{row.phone}</bdi>
                <Button small variant="soft" onClick={()=>refresh(v=>v+1)}>تحديث السجل</Button>
            </div>
            <input type="search" className="input" value={filters.query} maxLength={100} onChange={e=>update('query',e.target.value)} placeholder="بحث بالشاصي أو اسم الملف أو نص البحث"/>
            <div className="grid gap-2 sm:grid-cols-2">
                <input className="input" type="date" aria-label="تاريخ التفاعل" value={filters.date} onChange={e=>update('date',e.target.value)}/>
                <select className="input" aria-label="نوع التفاعل" value={filters.kind} onChange={e=>update('kind',e.target.value)}>
                    <option value="">جميع التفاعلات</option><option value="search">البحث والفلاتر</option><option value="video">الفيديو</option><option value="image">الصور</option><option value="location">المواقع والخريطة</option>
                </select>
            </div>
            <div key={filters.page} className="max-h-[45vh] overflow-y-auto">
                {state!=='ready' || !entries.length ? <p className="p-6 text-center">{state==='loading'?'جارٍ التحميل…':state==='error'?'تعذر تحميل السجل':'لا توجد تفاعلات مطابقة'}</p> :
                entries.map((entry,i)=><div key={i} className="border-t py-3">
                    <div className="flex flex-wrap justify-between gap-2 text-sm"><b>{entry.action}</b><time className="text-xs tabular-nums text-slate-500" dir="ltr">{stamp(entry.time)}</time></div>
                    <div className="mt-2 flex flex-wrap gap-2">{Object.entries(entry.details).filter(([,value])=>value!=null && value!=='').map(([key,value])=>
                        <span className="break-all rounded-lg bg-[var(--soft)] px-2 py-1 text-xs" key={key}>{labels[key] || key} · <bdi>{value}</bdi></span>)}</div>
                </div>)}
            </div>
            <div className="flex items-center justify-between">
                <Button small variant="soft" disabled={state!=='ready'||filters.page===1} onClick={()=>setFilters({...filters,page:filters.page-1})}>الأحدث</Button>
                <span className="text-xs">صفحة {filters.page} · توقيت بغداد</span>
                <Button small variant="soft" disabled={state!=='ready'||!more} onClick={()=>setFilters({...filters,page:filters.page+1})}>الأقدم</Button>
            </div>
        </div>
    </Modal>;
}
