import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Printer } from 'lucide-react';
import { Button } from '../../components/UI';
import { Vehicle } from '../../types';

type Receipt = { id: number; payer_name: string; amount: string; currency: string; paid_at: string; vehicle: Vehicle & { road_shipment?: { reference: string; carrier_name?: string; driver_name?: string } } };

export default function TransportReceiptShow({ receipt }: { receipt: Receipt }) {
    const { props } = usePage<{ branding?: { app_name?: string } }>();
    const appName = props.branding?.app_name || 'هاف أوتو';
    const vehicle = receipt.vehicle;
    const date = receipt.paid_at.slice(0, 10);

    return <>
        <Head title={`إيصال نقل ${vehicle.stock_no} - ${appName}`} />
        <main dir="rtl" className="min-h-screen px-4 py-8 text-slate-900 print:bg-white print:p-0">
            <div className="mx-auto mb-4 flex max-w-3xl items-center justify-between rounded-[20px] bg-[var(--card)] p-2.5 shadow-[var(--shadow)] print:hidden">
                <Link href="/purchases" className="btn btn-ghost"><ArrowRight size={17} className="ltr:rotate-180"/>العودة للمشتريات</Link>
                <Button type="button" onClick={() => window.print()} className="inline-flex items-center gap-2"><Printer size={17}/>طباعة الإيصال</Button>
            </div>
            <article className="mx-auto max-w-3xl overflow-hidden rounded-3xl bg-white shadow-xl print:rounded-none print:shadow-none">
                <header className="relative overflow-hidden bg-[#12686e] px-8 py-9 text-white [print-color-adjust:exact] sm:px-12 [&_h1]:text-white">
                    <div className="absolute -left-12 -top-20 size-64 rounded-full border-[32px] border-white/10"/>
                    <div className="relative flex flex-wrap items-start justify-between gap-6">
                        <div><div className="mb-3 inline-flex rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-bold text-white/85">إيصال استلام</div><h1 className="text-3xl font-black sm:text-4xl">دفع أجرة النقل</h1><p className="mt-2 text-sm text-slate-300">إيصال نقل داخلي لسيارة</p></div>
                        <div className="text-left" dir="ltr"><div className="text-xs font-bold uppercase tracking-widest text-slate-400">Receipt No.</div><div className="mt-1 font-mono text-lg font-black">TR-{String(receipt.id).padStart(7, '0')}</div><div className="mt-3 text-xs text-slate-300">{date}</div></div>
                    </div>
                </header>
                <section className="grid gap-6 p-8 sm:grid-cols-2 sm:p-12">
                    <Info label="استلمنا من" value={receipt.payer_name}/>
                    <Info label="الشركة / السائق الناقل" value={[vehicle.road_shipment?.carrier_name, vehicle.road_shipment?.driver_name].filter(Boolean).join(' · ') || '—'}/>
                    <Info label="السيارة" value={`${vehicle.make} ${vehicle.model}${vehicle.year ? ` · ${vehicle.year}` : ''}`}/>
                    <Info label="رقم المخزون" value={vehicle.stock_no}/>
                    <Info label="رقم VIN" value={vehicle.vin} mono/>
                    <Info label="مرجع النقلة" value={vehicle.road_shipment?.reference || '—'}/>
                </section>
                <section className="mx-8 mb-8 rounded-2xl border border-indigo-100 bg-indigo-50/70 p-6 sm:mx-12 sm:p-8">
                    <div className="text-sm font-bold text-indigo-900">المبلغ المستلم</div>
                    <div className="mt-2 flex flex-wrap items-baseline gap-2 text-indigo-950"><span className="text-4xl font-black tabular-nums">{Number(receipt.amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span><span className="text-lg font-black">دولار أمريكي</span><span className="text-sm font-bold text-indigo-600" dir="ltr">USD</span></div>
                    <div className="mt-4 border-t border-indigo-200 pt-4"><div className="text-xs font-bold text-indigo-700">المبلغ كتابةً</div><p className="mt-1 text-base font-black leading-8 text-indigo-950">{amountInArabic(receipt.amount)} لا غير</p></div>
                </section>
                <footer className="flex flex-wrap items-end justify-between gap-8 border-t border-dashed border-slate-300 px-8 py-8 sm:px-12">
                    <p className="max-w-sm text-xs leading-6 text-slate-500">تم إصدار هذا الإيصال إلكترونيًا لإثبات استلام أجرة نقل السيارة الموضحة أعلاه.</p>
                    <div className="min-w-48 text-center"><div className="mb-10 text-sm font-black">توقيع المستلم</div><div className="border-t border-slate-400 pt-2 text-xs text-slate-500">الاسم والتوقيع</div></div>
                </footer>
            </article>
        </main>
    </>;
}

function Info({ label, value, mono = false }: { label: string; value: string; mono?: boolean }) {
    return <div className="min-w-0 border-b border-slate-100 pb-3"><div className="text-xs font-bold text-slate-500">{label}</div><div className={`mt-1 break-words text-base font-black ${mono ? 'font-mono' : ''}`} dir={mono ? 'ltr' : undefined}>{value || '—'}</div></div>;
}

function amountInArabic(value: string) {
    const total = Math.round(Number(value) * 100);
    const dollars = Math.floor(total / 100);
    const cents = total % 100;
    const dollarWords = `${numberWords(dollars)} دولار أمريكي`;
    return cents ? `${dollarWords} و${numberWords(cents)} سنتًا` : dollarWords;
}

function numberWords(value: number): string {
    if (value === 0) return 'صفر';
    const ones = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة'];
    const teens = ['عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
    const tens = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
    const hundreds = ['', 'مئة', 'مئتان', 'ثلاثمئة', 'أربعمئة', 'خمسمئة', 'ستمئة', 'سبعمئة', 'ثمانمئة', 'تسعمئة'];
    const underThousand = (n: number) => {
        const parts: string[] = [];
        const h = Math.floor(n / 100);
        const rest = n % 100;
        if (h) parts.push(hundreds[h]);
        if (rest >= 10 && rest < 20) parts.push(teens[rest - 10]);
        else if (rest >= 20) parts.push(...(rest % 10 ? [ones[rest % 10], 'و', tens[Math.floor(rest / 10)]] : [tens[Math.floor(rest / 10)]]));
        else if (rest > 0) parts.push(ones[rest]);
        return parts.filter(Boolean).join(' ');
    };
    const groups: [number, string, string, string][] = [[1_000_000, 'مليون', 'مليونان', 'ملايين'], [1000, 'ألف', 'ألفان', 'آلاف']];
    const parts: string[] = [];
    let remaining = value;
    for (const [size, one, two, many] of groups) {
        const count = Math.floor(remaining / size);
        remaining %= size;
        if (count === 1) parts.push(one);
        else if (count === 2) parts.push(two);
        else if (count >= 3 && count <= 10) parts.push(`${underThousand(count)} ${many}`);
        else if (count > 10) parts.push(`${underThousand(count)} ${one}`);
    }
    if (remaining) parts.push(underThousand(remaining));
    return parts.join(' و');
}
