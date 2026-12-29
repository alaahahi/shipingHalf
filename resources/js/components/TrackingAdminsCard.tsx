import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { Button, Card } from './UI';

export default function TrackingAdminsCard({ phones }: { phones: string[] }) {
    const form = useForm({ phones: phones.length ? phones : [''] });
    const errors = Object.values(form.errors);
    const change = (index: number, value: string) => form.setData('phones', form.data.phones.map((phone, i) => i === index ? value : phone));

    return <Card className="mt-5 p-5">
        <h2 className="font-black">أرقام الإدارة لصفحة التتبع</h2>
        <p className="mt-1 text-sm text-slate-500">من يدخل أحد هذه الأرقام في صفحة التتبع العامة يستطيع البحث عن أي سيارة.</p>
        <form onSubmit={event => { event.preventDefault(); form.put('/settings/tracking-admins', { preserveScroll: true }); }} className="mt-4 space-y-2">
            {form.data.phones.map((phone, index) => <div key={index} className="flex items-center gap-2">
                <input value={phone} onChange={event => change(index, event.target.value)} inputMode="tel" dir="ltr" placeholder="+90 532 123 4567" className="input max-w-xs"/>
                <button type="button" onClick={() => form.setData('phones', form.data.phones.filter((_, i) => i !== index))} className="ibtn ibtn-bad" aria-label="حذف"><Trash2 size={16}/></button>
            </div>)}
            {errors.length > 0 && <p className="text-xs text-red-600">{errors[0]}</p>}
            <div className="flex flex-wrap gap-2 pt-2">
                <Button type="button" variant="soft" onClick={() => form.setData('phones', [...form.data.phones, ''])}><span className="flex items-center gap-2"><Plus size={16}/>إضافة رقم</span></Button>
                <Button disabled={form.processing}>حفظ الأرقام</Button>
            </div>
        </form>
    </Card>;
}
