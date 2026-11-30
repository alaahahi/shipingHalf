import { Form, router } from '@inertiajs/react';
import { DatabaseBackup, FileWarning, ImageUp, MessageCircle, Play, Upload } from 'lucide-react';
import AppLayout from '../../components/AppLayout';
import { Button, Card } from '../../components/UI';

type MessageTemplates = { ar: string; en: string; ckb: string };
type Props = {
    migrationStatus?: string;
    errorLog?: string;
    logoUrl?: string | null;
    vehicleMessageTemplates: { registration: MessageTemplates; erbil_arrival: MessageTemplates };
    waQueueSettings: { enabled: boolean; base_url?: string | null; sender_id?: string | number | null };
};

const languages = [
    { key: 'ar', label: 'العربية', dir: 'rtl' },
    { key: 'en', label: 'English', dir: 'ltr' },
    { key: 'ckb', label: 'کوردی', dir: 'rtl' },
] as const;

function MessageTemplateEditor({ title, description, endpoint, templates }: { title: string; description: string; endpoint: string; templates: MessageTemplates }) {
    return <Card className="mt-5 overflow-hidden">
        <div className="flex items-start gap-3 border-b p-5 dark:border-slate-700"><div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"><MessageCircle size={20}/></div><div><h2 className="font-black">{title}</h2><p className="text-sm leading-6 text-slate-500">{description}</p></div></div>
        <Form action={endpoint} method="put" className="p-5">{({ processing, errors }) => <>
            <div className="grid gap-5 xl:grid-cols-3">{languages.map(language => <label key={language.key} className="block"><span className="mb-2 block text-sm font-black">{language.label}</span><textarea name={language.key} defaultValue={templates[language.key]} dir={language.dir} rows={18} required className="w-full resize-y rounded-xl border border-slate-300 bg-white p-3 text-sm leading-7 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 dark:border-slate-600 dark:bg-slate-800 dark:text-white"/>{errors[language.key] && <p className="mt-1 text-xs font-bold text-red-600">{errors[language.key]}</p>}</label>)}</div>
            <div className="mt-4 rounded-xl bg-slate-50 p-3 text-xs leading-6 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><b>متغيرات معلومات السيارة:</b> {'{stock_no}'}، {'{vin}'}، {'{lot_no}'}، {'{year}'}، {'{make}'}، {'{model}'}، {'{color}'}، {'{trader}'}</div>
            <div className="mt-4 flex justify-end"><Button disabled={processing}>حفظ القالب باللغات الثلاث</Button></div>
        </>}</Form>
    </Card>;
}

export default function Settings({ migrationStatus, errorLog, logoUrl, vehicleMessageTemplates, waQueueSettings }: Props) {
    const runMigrations = () => {
        if (confirm('سيتم إنشاء Backup أولاً ثم تشغيل migrations. هل تريد المتابعة؟')) router.post('/settings/migrations');
    };

    return <AppLayout title="الإعدادات" description="الشعار وصيانة قاعدة البيانات وسجل الأخطاء">
        <div className="grid gap-5 xl:grid-cols-2">
            <Card className="p-5"><div className="flex items-start gap-4"><div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-violet-100 text-violet-700"><ImageUp/></div><div><h2 className="font-black">شعار النظام</h2><p className="text-sm text-slate-500">PNG أو JPG أو WEBP، بحد أقصى 3 MB.</p></div></div>{logoUrl && <div className="mt-5 flex h-28 items-center justify-center rounded-2xl bg-slate-100 p-4 dark:bg-slate-800"><img src={logoUrl} className="max-h-full max-w-full object-contain"/></div>}<Form action="/settings/logo" method="post" encType="multipart/form-data" className="mt-5 flex flex-wrap items-center gap-3">{({ processing, errors }) => <><label className="cursor-pointer rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold dark:border-slate-700"><span className="flex items-center gap-2"><Upload size={17}/>اختيار الشعار</span><input name="logo" type="file" accept="image/png,image/jpeg,image/webp" required className="sr-only"/></label><Button disabled={processing}>رفع الشعار</Button>{errors.logo && <p className="w-full text-sm font-bold text-red-600">{errors.logo}</p>}</>}</Form></Card>
            <Card className="p-5"><div className="flex items-start gap-4"><div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700"><DatabaseBackup/></div><div><h2 className="font-black">تحديث قاعدة البيانات</h2><p className="text-sm leading-6 text-slate-500">ينشئ نسخة احتياطية تلقائياً ثم يشغّل migrations الجديدة فقط، دون حذف البيانات.</p></div></div><Button onClick={runMigrations} className="mt-5"><span className="flex items-center gap-2"><Play size={17}/>Backup وتشغيل Migrations</span></Button><pre className="mt-5 max-h-64 overflow-auto rounded-2xl bg-slate-950 p-4 text-left text-xs leading-6 text-slate-200" dir="ltr">{migrationStatus}</pre></Card>
        </div>
        <Card className="mt-5 p-5"><div className="flex items-start gap-3"><div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"><MessageCircle size={20}/></div><div><h2 className="font-black">إعدادات WA Queue</h2><p className="text-sm text-slate-500">اربط النظام بنفس خادم واتساب المستخدم في Vinstack.</p></div></div><Form action="/settings/wa-queue" method="put" className="mt-5 grid gap-4 md:grid-cols-3">{({ processing, errors }) => <><label className="flex items-center gap-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700"><input type="checkbox" name="enabled" value="1" defaultChecked={waQueueSettings.enabled}/><b>تفعيل إرسال واتساب</b></label><label className="md:col-span-2"><span className="mb-1.5 block text-xs font-bold">WA Queue Base URL</span><input name="base_url" type="url" required defaultValue={waQueueSettings.base_url ?? ''} placeholder="https://wa-queue.example.com/api/v1" dir="ltr" className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"/>{errors.base_url && <p className="text-xs text-red-600">{errors.base_url}</p>}</label><label><span className="mb-1.5 block text-xs font-bold">Sender ID</span><input name="sender_id" type="number" min="1" defaultValue={waQueueSettings.sender_id ?? ''} dir="ltr" className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"/></label><div className="flex flex-wrap items-end gap-2 md:col-span-2"><Button disabled={processing}>حفظ إعدادات واتساب</Button><Button type="button" onClick={() => router.post('/settings/wa-queue/test')} className="bg-slate-700 hover:bg-slate-800">اختبار الاتصال</Button>{errors.wa_queue && <p className="w-full text-sm font-bold text-red-600">{errors.wa_queue}</p>}</div></>}</Form></Card>
        <MessageTemplateEditor title="رسالة تسجيل السيارة قبل الحدود" description="تُرسل للتاجر قبل إرسال السيارة إلى المنفذ الحدودي، وتُضاف معلومات السيارة تلقائياً." endpoint="/settings/vehicle-message-templates" templates={vehicleMessageTemplates.registration}/>
        <MessageTemplateEditor title="رسالة وصول السيارة إلى أربيل" description="تُرسل للتاجر عند وصول السيارة إلى أربيل، وتستخدم معلومات السيارة نفسها مع محتوى مستقل." endpoint="/settings/erbil-arrival-message-templates" templates={vehicleMessageTemplates.erbil_arrival}/>
        <Card className="mt-5 overflow-hidden"><div className="flex items-center gap-3 border-b p-5 dark:border-slate-700"><div className="flex size-10 items-center justify-center rounded-xl bg-red-100 text-red-700"><FileWarning size={20}/></div><div><h2 className="font-black">سجل أخطاء Laravel</h2><p className="text-xs text-slate-500">آخر 250 سطراً من laravel.log</p></div></div><pre className="max-h-[520px] overflow-auto bg-slate-950 p-5 text-left text-xs leading-6 text-slate-200" dir="ltr">{errorLog}</pre></Card>
    </AppLayout>;
}
