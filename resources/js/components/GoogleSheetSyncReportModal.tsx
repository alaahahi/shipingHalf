import { AlertTriangle, ArrowLeftRight, CheckCircle2, FileSpreadsheet, Plus, RefreshCw, XCircle } from 'lucide-react';
import { Button, Card, Modal } from './UI';

export type GoogleSheetSyncReport = {
    id?: string;
    synced_at?: string;
    entity?: 'vehicles' | 'containers';
    summary: { added: number; updated: number; unchanged: number; skipped: number };
    changes: { kind: 'added' | 'updated'; stock_no?: string | null; vin?: string | null; vehicle?: string; changes: { field: string; label: string; old?: string | null; new?: string | null }[] }[];
    skipped_rows?: { stock_no?: string | null; vin?: string | null; vehicle?: string; reason: string }[];
};

export default function GoogleSheetSyncReportModal({ report, onClose }: { report: GoogleSheetSyncReport | null; onClose: () => void }) {
    if (!report) return null;
    const isContainerReport = report.entity === 'containers';
    const metrics = [
        { label: isContainerReport ? 'حاويات جديدة' : 'سيارات جديدة', value: report.summary.added, icon: Plus, color: 'text-emerald-700 bg-emerald-50 dark:text-emerald-300 dark:bg-emerald-950/40' },
        { label: isContainerReport ? 'حاويات تغيّرت' : 'سيارات تغيّرت', value: report.summary.updated, icon: RefreshCw, color: 'text-amber-700 bg-amber-50 dark:text-amber-300 dark:bg-amber-950/40' },
        { label: 'بلا تغيير', value: report.summary.unchanged, icon: CheckCircle2, color: 'text-slate-600 bg-slate-100 dark:text-slate-300 dark:bg-slate-800' },
        { label: 'صفوف متجاوزة', value: report.summary.skipped, icon: AlertTriangle, color: 'text-red-700 bg-red-50 dark:text-red-300 dark:bg-red-950/40' },
    ];

    return <Modal open onClose={onClose} title="تقرير مزامنة Google Sheets" wide>
        <div className="space-y-5 p-5">
            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-sky-50 p-4 text-sm dark:bg-sky-950/30">
                <span className="flex items-center gap-2 font-bold"><FileSpreadsheet size={18}/>{isContainerReport ? 'اكتملت قراءة الشيت ومقارنة بيانات الحاويات' : 'اكتملت قراءة الشيت ومقارنة بيانات السيارات'}</span>
                {report.synced_at && <span className="text-xs text-slate-500">وقت المزامنة: {report.synced_at}</span>}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {metrics.map(({ label, value, icon: Icon, color }) => <Card key={label} className="flex items-center gap-3 p-3"><span className={`rounded-xl p-2.5 ${color}`}><Icon size={18}/></span><div><div className="text-xs text-slate-500">{label}</div><b className="text-lg">{value}</b></div></Card>)}
            </div>

            <section className="space-y-3">
                <div className="flex items-center gap-2 font-black"><ArrowLeftRight size={18}/>{isContainerReport ? 'التغييرات المحفوظة للحاويات' : 'التغييرات المحفوظة للسيارات'} ({report.changes.length})</div>
                {report.changes.length ? <div className="max-h-[48vh] space-y-3 overflow-auto pe-1">
                    {report.changes.map((item, index) => <Card key={`${item.vin}:${index}`} className="overflow-hidden">
                        <div className={`flex flex-wrap items-start justify-between gap-2 border-b p-3 ${item.kind === 'added' ? 'bg-emerald-50 dark:bg-emerald-950/30' : 'bg-amber-50 dark:bg-amber-950/30'}`}>
                            <div><b>{item.kind === 'added' ? (isContainerReport ? 'حاوية جديدة' : 'سيارة جديدة') : (isContainerReport ? 'تعديل حاوية' : 'تعديل سيارة')}</b><div className="mt-1 text-sm">{item.vehicle || '—'}{item.stock_no ? ` · ${isContainerReport ? 'رقم الحجز' : 'المخزون'} ${item.stock_no}` : ''}</div></div>
                            {item.vin && <span className="rounded-lg bg-white/70 px-2 py-1 font-mono text-xs dark:bg-slate-900/70" dir="ltr">VIN: {item.vin}</span>}
                        </div>
                        <div className="divide-y divide-slate-100 dark:divide-slate-800">{item.changes.map((change, changeIndex) => <div key={`${change.field}:${changeIndex}`} className="grid gap-2 p-3 text-sm sm:grid-cols-[minmax(120px,0.7fr)_1fr_auto_1fr] sm:items-center">
                            <b className="text-slate-600 dark:text-slate-300">{change.label || change.field}</b>
                            <span className="break-words rounded-lg bg-red-50 px-2.5 py-2 text-red-800 dark:bg-red-950/30 dark:text-red-200">{change.old || '—'}</span>
                            <span className="hidden text-slate-400 sm:inline">←</span>
                            <span className="break-words rounded-lg bg-emerald-50 px-2.5 py-2 text-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200">{change.new || '—'}</span>
                        </div>)}</div>
                    </Card>)}
                </div> : <Card className="p-8 text-center text-sm text-slate-500">{isContainerReport ? 'ما في حاويات جديدة أو تعديلات على بيانات الحاويات بهالمزامنة.' : 'ما في سيارات جديدة أو تعديلات على بيانات السيارات بهالمزامنة.'}</Card>}
            </section>

            {!!report.skipped_rows?.length && <section className="space-y-3">
                <h3 className="flex items-center gap-2 font-black text-red-700 dark:text-red-300"><XCircle size={18}/>صفوف لم تُستورد ({report.skipped_rows.length})</h3>
                <div className="max-h-52 space-y-2 overflow-auto">{report.skipped_rows.map((row, index) => <div key={`${row.vin}:${index}`} className="rounded-xl border border-red-100 bg-red-50/60 p-3 text-sm dark:border-red-950 dark:bg-red-950/20"><div className="flex flex-wrap justify-between gap-2"><b>{row.vehicle || 'سيارة غير محددة'}{row.stock_no ? ` · ${row.stock_no}` : ''}</b>{row.vin && <span className="font-mono text-xs" dir="ltr">{row.vin}</span>}</div><p className="mt-1 text-xs text-red-700 dark:text-red-300">{row.reason}</p></div>)}</div>
            </section>}
            <div className="flex justify-end border-t pt-4"><Button type="button" onClick={onClose}>إغلاق التقرير</Button></div>
        </div>
    </Modal>;
}
