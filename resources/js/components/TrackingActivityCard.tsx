import axios from 'axios';
import { useEffect, useState } from 'react';
import { Button, Card } from './UI';

type Row = { phone: string; name: string; admin: boolean; time: string; action: string };

export default function TrackingActivityCard() {
    const [rows, setRows] = useState<Row[]>([]);
    const [phone, setPhone] = useState('');
    const [error, setError] = useState('');
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        const controller = new AbortController();
        const refresh = async () => {
            if (document.hidden) return;
            try {
                const {data} = await axios.get<Row[]>('/settings/tracking-activity', { signal: controller.signal });
                if (!Array.isArray(data)) throw new Error();
                setRows(data);
                setFailed(false);
            } catch { if (!controller.signal.aborted) setFailed(true); }
        };
        refresh();
        const timer = window.setInterval(refresh, 15000);
        document.addEventListener('visibilitychange', refresh);
        return () => { controller.abort(); clearInterval(timer); document.removeEventListener('visibilitychange', refresh); };
    }, []);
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
    return <Card className="mt-5 space-y-4 p-5">
        <h2 className="font-black">نشاط التتبّع خلال آخر 5 دقائق · {rows.length}</h2>
        <p className="text-sm text-slate-500">تحديث كل 15 ثانية · توقيت بغداد · يظهر كل رقم مرة واحدة حسب آخر تفاعل.</p>
        {failed ? <p role="alert">تعذر تحديث النشاط</p> : !rows.length && <p>لا يوجد نشاط حديث</p>}
        {rows.map(row => <div key={row.phone} className="flex flex-wrap items-center gap-3 border-t py-3">
            <span className="size-2 rounded-full bg-emerald-500"/>
            <div className="min-w-40 flex-1"><b>{row.name} {row.admin && '· إدارة'}</b><div dir="ltr" className="text-right font-mono text-sm">+{row.phone}</div></div>
            <span>{row.action}</span><time dir="ltr">{row.time.slice(11,19)}</time>
            <Button type="button" variant="soft" onClick={() => download('+' + row.phone)}>سجل TXT</Button>
        </div>)}
        <form className="flex flex-wrap gap-3 border-t pt-4" onSubmit={e => { e.preventDefault(); download(phone); }}>
            <input className="input max-w-xs" dir="ltr" type="tel" required placeholder="رقم الهاتف للسجل السابق" value={phone} onChange={e=>setPhone(e.target.value)}/>
            <Button>تنزيل السجل الكامل</Button>
        </form>
        {error && <p role="alert">{error}</p>}
    </Card>;
}
