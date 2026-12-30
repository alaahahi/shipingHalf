import axios from 'axios';
import { Building2, FileSpreadsheet } from 'lucide-react';
import { useState } from 'react';
import { Button, Modal } from './UI';

const columns = {vin:'VIN',match:'المطابقة',company:'الشركة المستلمة',phones:'هاتف الشركة',trader:'الزبون / التاجر',traderPhones:'هاتف التاجر',vehicle:'السيارة',container:'الحاوية',bl:'BL',crossing:'المعبر',location:'الموقع'};
type Row = Record<keyof typeof columns, string|null>;

export default function VehicleCompanyReport() {
    const [open,setOpen] = useState(false);
    const [file,setFile] = useState<File|null>(null);
    const [text,setText] = useState('');
    const [rows,setRows] = useState<Row[]>([]);
    const [busy,setBusy] = useState(false);
    const [error,setError] = useState('');
    const [filter,setFilter] = useState('');
    const [search,setSearch] = useState('');
    const groups = new Map<string,number>();
    for (const row of rows) {
        const key = row.company || row.match!;
        groups.set(key,(groups.get(key) ?? 0)+1);
    }
    const shown = rows.filter(row => (!filter || (row.company || row.match)===filter) &&
        Object.values(row).join(' ').toLowerCase().includes(search.trim().toLowerCase()));
    function reset() {
        setRows([]); setFilter(''); setSearch(''); setError(''); setFile(null); setText('');
    }
    async function run(exporting:boolean) {
        setBusy(true); setError('');
        try {
            const body = new FormData();
            if (file) body.append('file',file);
            body.append('text',text);
            if (exporting) body.append('export','1');
            const response = await axios.post('/vehicles/company-report',body,{headers:{Accept:'application/json'},responseType:exporting?'blob':'json'});
            if (!exporting) {
                if (!Array.isArray(response.data)) throw new Error();
                setRows(response.data);
            } else {
                if (!response.headers['content-disposition']) throw new Error();
                const link = document.createElement('a');
                link.href = URL.createObjectURL(response.data);
                link.download = 'companies-' + new Date().toISOString().slice(0,10) + '.xlsx';
                link.click();
                setTimeout(()=>URL.revokeObjectURL(link.href),3000);
            }
        } catch (reason) {
            const data = axios.isAxiosError(reason) ? reason.response?.data : null;
            setError(data?.errors?.file?.[0] || data?.errors?.text?.[0] || 'تعذر تجهيز الكشف، حاول مجددًا.');
        } finally {setBusy(false);}
    }
    return <>
        <Button type="button" variant="ghost" onClick={()=>setOpen(true)}><Building2 size={17}/> كشف الشركات من ملف</Button>
        <Modal open={open} wide title="كشف الشركات حسب الشاصي" onClose={()=>{if(!busy){reset();setOpen(false);}}}>
            <div className="space-y-4 p-5">
                {!rows.length ? <form className="space-y-4" onSubmit={e=>{e.preventDefault();run(false);}}>
                    <p className="text-sm">ارفع ملفًا أو الصق أرقام الشواصي. يعرض الكشف كل شاصي مرة واحدة حسب ترتيب الملف، من دون تعديل بيانات السيارات.</p>
                    <input type="file" disabled={busy} aria-label="ملف الشواصي" accept=".pdf,.xlsx,.csv,.txt" onChange={e=>setFile(e.target.files?.[0] ?? null)} className="block w-full rounded-xl border p-4"/>
                    <p className="text-xs text-slate-500">PDF · XLSX · CSV · TXT حتى 10 MB</p>
                    <textarea value={text} disabled={busy} onChange={e=>setText(e.target.value)} dir="auto" rows={5} placeholder="الصق الشواصي هنا" className="w-full rounded-xl border bg-transparent p-3"/>
                    <Button disabled={busy || (!file && !text.trim())}>{busy?'جارٍ البحث…':'عرض الشركات'}</Button>
                </form> : <>
                    <div className="flex flex-wrap items-center gap-3">
                        <b>{rows.length} شاصي · {new Set(rows.map(r=>r.company).filter(Boolean)).size} شركة مستلمة</b>
                        <span>بدون شركة · {rows.filter(r=>r.match==='بدون شركة').length}</span>
                        <span>غير موجود · {rows.filter(r=>r.match==='غير موجود').length}</span>
                        <Button variant="soft" disabled={busy} onClick={reset}>ملف جديد</Button>
                        <Button disabled={busy} onClick={()=>run(true)}><FileSpreadsheet size={17}/>{busy?'جارٍ التصدير…':'تصدير الكل إلى Excel'}</Button>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <input type="search" className="input min-w-48 flex-1" value={search} onChange={e=>setSearch(e.target.value)} placeholder="بحث بالشاصي أو الشركة أو التاجر أو الهاتف"/>
                        <select aria-label="الشركة المستلمة" className="input max-w-xs" value={filter} onChange={e=>setFilter(e.target.value)}>
                            <option value="">كل النتائج</option>
                            {[...groups].sort((a,b)=>b[1]-a[1]).map(([name,count])=><option key={name} value={name}>{name} ({count})</option>)}
                        </select>
                        <span>{shown.length} نتيجة</span>
                    </div>
                    <div className="max-h-[50vh] overflow-auto rounded-xl border">
                        <table className="w-full whitespace-nowrap text-start text-sm">
                            <thead className="sticky top-0 bg-[var(--panel)]"><tr>{Object.values(columns).map(label=><th className="p-3 text-start" key={label}>{label}</th>)}</tr></thead>
                            <tbody>{shown.map(row=><tr key={row.vin} className="border-t">{(Object.keys(columns) as (keyof Row)[]).map(key=><td key={key} className="p-3"><bdi>{row[key] || '—'}</bdi></td>)}</tr>)}</tbody>
                        </table>
                        {!shown.length && <p className="p-4 text-center">لا توجد نتائج مطابقة</p>}
                    </div>
                </>}
                {error && <p role="alert" className="text-red-600">{error}</p>}
            </div>
        </Modal>
    </>;
}
