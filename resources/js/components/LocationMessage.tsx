import { Form, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button, Field, Input, Modal } from './UI';
import type { Vehicle } from '../types';

export function CrossingField({value, change}: {value:string; change:(value:string)=>void}) {
    return <Field label="المعبر الحدودي"><Input name="crossing" list="border-points" maxLength={100} placeholder="اختر أو اكتب اسم المعبر" value={value} onChange={e => change(e.target.value)} />
        <datalist id="border-points"><option value="إبراهيم الخليل"/><option value="حاج عمران"/><option value="باشماخ"/></datalist>
    </Field>;
}

export default function LocationMessage() {
    const { locationChanges } = usePage<{locationChanges: Vehicle[]}>().props;
    const [queue,setQueue] = useState<Vehicle[]>([]);
    useEffect(() => { if (locationChanges?.length) setQueue(locationChanges); }, [locationChanges]);
    const vehicle = queue[0];
    if (!vehicle) return null;
    return <Modal open onClose={() => setQueue([])} title={'تم تحديث الموقع · إشعار واتساب (' + queue.length + ')'}>
        <Notice key={vehicle.id} vehicle={vehicle} next={() => setQueue(list => list.slice(1))}/>
    </Modal>;
}

function Notice({vehicle,next}:{vehicle:Vehicle;next:()=>void}) {
    const [crossing,setCrossing] = useState(vehicle.crossing_point ?? '');
    const [company,setCompany] = useState(false);
    const recipient = company ? vehicle.consignee_trader : vehicle.trader;
    return <Form action={'/vehicles/' + vehicle.id + '/send-message'} method="post" onSuccess={next} options={{preserveScroll:true}} className="space-y-4 p-5">
        {({processing,errors}) => <>
            <input type="hidden" name="template_type" value="location"/>
            <input type="hidden" name="locale" value="ar"/>
            <input type="hidden" name="location_id" value={vehicle.vehicle_location_id}/>
            <input type="hidden" name="recipient_phone" value={recipient?.phone ?? ''}/>
            <Field label="المستلم"><select className="w-full rounded-lg border p-2 dark:bg-slate-800" name="recipient" value={company?'company':'trader'} onChange={e=>setCompany(e.target.value==='company')}>
                <option value="trader">التاجر · {vehicle.trader?.name}</option>
                {vehicle.consignee_trader && <option value="company">الشركة المستلمة · {vehicle.consignee_trader.name}</option>}
            </select></Field>
            <div dir="ltr">{recipient?.phone || 'أضف رقم الهاتف في صفحة التجار'}</div>
            <CrossingField value={crossing} change={setCrossing}/>
            <div className="rounded-xl bg-emerald-50 p-4 leading-8 text-emerald-950">السيارة {vehicle.make} {vehicle.model}<br/>VIN: {vehicle.vin}<br/>الحالة الحالية: {vehicle.location?.name_ar}{crossing.trim() && <div>المعبر الحدودي: {crossing.trim()}</div>}</div>
            {errors.message && <p role="alert">{errors.message}</p>}
            <div className="flex gap-2"><Button disabled={processing || !recipient?.phone}>إرسال واتساب</Button><Button type="button" disabled={processing} onClick={next} className="bg-slate-500">تخطي</Button></div>
        </>}
    </Form>;
}
