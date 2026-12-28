import { Form } from '@inertiajs/react';
import { Button, Card } from './UI';
import type { GarageChoice } from './GarageSelect';

export default function GarageSettingsCard({ garages }: { garages: GarageChoice[] }) {
    return <Card className="mt-5 p-5">
        <h2 className="font-black">الكراجات</h2>
        <p className="mt-1 text-sm text-slate-500">تُختار للسيارات الواصلة إلى أربيل. ألغِ «مفعّل» لإخفاء كراج من قائمة الاختيار.</p>
        <div className="mt-4 space-y-2">
            {garages.map(garage => <Form key={garage.id} action={`/settings/garages/${garage.id}`} method="put" options={{ preserveScroll: true }} className="flex flex-wrap items-center gap-2">
                {({ processing, errors }) => <>
                    <input name="name" defaultValue={garage.name} required className="input input-sm !w-auto min-w-56"/>
                    <input type="hidden" name="enabled" value="0"/>
                    <label className="flex items-center gap-1 text-xs font-bold"><input type="checkbox" name="enabled" value="1" defaultChecked={garage.enabled}/>مفعّل</label>
                    <Button disabled={processing} small>حفظ</Button>
                    {errors.name && <span className="text-xs text-red-600">{errors.name}</span>}
                </>}
            </Form>)}
            <Form action="/settings/garages" method="post" resetOnSuccess options={{ preserveScroll: true }} className="flex flex-wrap items-center gap-2 pt-2">
                {({ processing, errors }) => <>
                    <input name="name" required placeholder="اسم كراج جديد" className="input input-sm !w-auto min-w-56"/>
                    <Button disabled={processing} small>إضافة كراج</Button>
                    {errors.name && <span className="text-xs text-red-600">{errors.name}</span>}
                </>}
            </Form>
        </div>
    </Card>;
}
