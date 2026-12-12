import { Form, Link, router } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, FileImage, FileText, Paperclip, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../components/AppLayout';
import ContainerAttachments from '../../components/ContainerAttachments';
import { Button, Card, Field, formatDate, Input, Modal, Select, money } from '../../components/UI';
import { Vehicle, VehicleAttachment, VehicleLocation } from '../../types';

type Expense = { id:number; category:string; description?:string; amount:string; expense_date:string };
type Allocation = { id:number; amount:string; vehicle:Vehicle };
type ContainerData = { id:number; sequence_no?:number; shipment_date?:string; container_no:string; bill_of_lading?:string; arf_date?:string; shipping_agent?:string; paid_amount:string; currency:string; status:string; allocation_locked_at?:string; vehicles:Vehicle[]; expenses:Expense[]; allocations:Allocation[]; attachments:{id:number;original_name:string;mime_type:string;size:number;created_at:string}[] };

const MEDIA_MIME = /^(image\/(jpeg|png|webp|gif)|video\/(mp4|webm|quicktime))$/;

async function uploadVehicleMedia(file: File, vehicleId: number) {
    const authRes = await fetch('/api/imagekit/upload-auth', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const auth = await authRes.json();
    if (!authRes.ok) throw new Error(auth.message ?? 'تعذر تجهيز رفع ImageKit.');
    const payload = new FormData();
    payload.append('file', file); payload.append('fileName', file.name); payload.append('publicKey', auth.publicKey);
    payload.append('token', auth.token); payload.append('expire', String(auth.expire)); payload.append('signature', auth.signature);
    payload.append('folder', `/haulf-logistics/vehicles/${vehicleId}`);
    const res = await fetch('https://upload.imagekit.io/api/v1/files/upload', { method: 'POST', body: payload });
    const uploaded = await res.json();
    if (!res.ok) throw new Error(uploaded.message ?? 'فشل رفع الملف إلى ImageKit.');
    await new Promise<void>((resolve, reject) =>
        router.post(`/vehicles/${vehicleId}/attachments`, { file_id: uploaded.fileId, url: uploaded.url, file_name: file.name, mime_type: file.type, size: file.size }, { preserveScroll: true, onSuccess: () => resolve(), onError: errors => reject(new Error(Object.values(errors)[0] as string ?? 'تعذر ربط المرفق بالسيارة.')) })
    );
}

async function uploadVehicleFile(file: File, vehicleId: number) {
    await new Promise<void>((resolve, reject) =>
        router.post(`/vehicles/${vehicleId}/attachments/file`, { file } as any, { preserveScroll: true, onSuccess: () => resolve(), onError: errors => reject(new Error((Object.values(errors)[0] as string) ?? 'تعذر رفع الملف.')) })
    );
}

function VehicleAttachModal({ vehicle, open, onClose }: { vehicle: Vehicle; open: boolean; onClose: () => void }) {
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const [err, setErr] = useState('');
    const attachments: VehicleAttachment[] = vehicle.attachments ?? [];

    const upload = async () => {
        if (!file) return;
        setBusy(true); setErr('');
        try {
            if (MEDIA_MIME.test(file.type)) await uploadVehicleMedia(file, vehicle.id);
            else await uploadVehicleFile(file, vehicle.id);
            setFile(null);
        } catch (e) { setErr((e as Error).message); }
        setBusy(false);
    };

    return (
        <Modal open={open} onClose={onClose} title={`مرفقات — ${vehicle.make} ${vehicle.model}`} wide>
            <div className="p-5 space-y-4">
                {attachments.length > 0
                    ? <div className="space-y-2">
                        {attachments.map(att => (
                            <div key={att.id} className="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                <a href={`/vehicles/${vehicle.id}/attachments/${att.id}`} target="_blank" rel="noreferrer" className="flex min-w-0 flex-1 items-center gap-2 text-sm font-bold hover:text-indigo-600">
                                    {att.mime_type.startsWith('image/') || att.mime_type.startsWith('video/') ? <FileImage size={17} className="shrink-0 text-indigo-500"/> : <FileText size={17} className="shrink-0 text-slate-400"/>}
                                    <span className="truncate">{att.original_name}</span>
                                    <span className="shrink-0 text-xs font-normal text-slate-400">{(att.size / 1024 / 1024).toFixed(1)} MB</span>
                                </a>
                                <button onClick={() => confirm('حذف هذا المرفق نهائياً؟') && router.delete(`/vehicles/${vehicle.id}/attachments/${att.id}`, { preserveScroll: true })} className="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950"><Trash2 size={15}/></button>
                            </div>
                        ))}
                    </div>
                    : <div className="rounded-xl border border-dashed p-8 text-center text-sm text-slate-400">لا توجد مرفقات بعد</div>
                }
                <div className="flex flex-wrap items-center gap-2 border-t pt-4 dark:border-slate-700">
                    <label className="cursor-pointer rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold dark:border-slate-700 dark:bg-slate-900">
                        <span className="flex items-center gap-2"><Paperclip size={16}/>{file?.name ?? 'اختيار ملف'}</span>
                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,application/pdf,.doc,.docx,.xls,.xlsx" onChange={e => { setFile(e.target.files?.[0] ?? null); setErr(''); }} className="sr-only"/>
                    </label>
                    {file && <Button disabled={busy} onClick={upload}>{busy ? 'جارٍ الرفع...' : 'رفع'}</Button>}
                </div>
                {err && <p className="text-xs text-red-600">{err}</p>}
            </div>
        </Modal>
    );
}

export default function ContainerShow({ container, availableVehicles, vehicleLocations }: { container: ContainerData; availableVehicles: Vehicle[]; vehicleLocations: VehicleLocation[] }) {
    const [expenseOpen, setExpenseOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [attachVehicleId, setAttachVehicleId] = useState<number | null>(null);
    const locked = Boolean(container.allocation_locked_at);
    const total = container.expenses.reduce((sum, expense) => sum + Number(expense.amount), 0);
    const preview = container.vehicles.length ? total / container.vehicles.length : 0;
    const amount = (category:string) => container.expenses.reduce((sum, expense) => expense.category === category ? sum + Number(expense.amount) : sum, 0);
    const paid = Number(container.paid_amount ?? 0);
    const attachVehicle = attachVehicleId ? container.vehicles.find(v => v.id === attachVehicleId) : undefined;

    return <AppLayout title={`الحاوية ${container.container_no}`} description={`${container.shipping_agent ?? 'بدون وكيل'} · ${container.bill_of_lading ? `BL ${container.bill_of_lading}` : 'بدون BL'}`} action={<div className="flex gap-2">{!locked&&<Button onClick={()=>setEditOpen(true)}><span className="flex items-center gap-2"><Pencil size={16}/>تعديل المعلومات</span></Button>}<Link href="/containers" className="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold dark:border-slate-700 dark:bg-slate-900"><ArrowRight size={17}/>رجوع</Link></div>}>
        <Card className="mb-5 p-5"><div className="mb-4 flex items-center justify-between"><h2 className="font-black">معلومات الحاوية — حسب Excel</h2><span className="rounded-full bg-indigo-50 px-3 py-1 text-xs font-bold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">تسلسل #{container.sequence_no??'—'}</span></div><div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5"><Info label="التاريخ" value={container.shipment_date}/><Info label="الوكيل / ACENTA" value={container.shipping_agent}/><Info label="رقم BL" value={container.bill_of_lading}/><Info label="رقم الحاوية" value={container.container_no}/><Info label="تاريخ ARF" value={container.arf_date}/><Info label="أجور الوكيل" value={money(amount('agent'))}/><Info label="MIP" value={money(amount('mip'))}/><Info label="Demurrage" value={money(amount('demurrage'))}/><Info label="المخزن / DEPO" value={money(amount('depot'))}/><Info label="العمولة" value={money(amount('commission'))}/><Info label="مصروف الجمارك" value={money(amount('customs'))}/><Info label="المدفوع" value={money(paid)} tone="green"/><Info label="مجموع المصاريف" value={money(total)}/><Info label="المتبقي" value={money(total-paid)} tone="amber"/></div></Card>
        <div className="grid gap-5 xl:grid-cols-3">
            <Card className="p-5 xl:col-span-2">
                <div className="mb-4 flex items-center justify-between">
                    <div><h2 className="font-black">سيارات الحاوية</h2><p className="text-xs text-slate-500 dark:text-slate-400">{container.vehicles.length} من 4 سيارات</p></div>
                    {locked && <span className="flex items-center gap-1 text-sm font-bold text-emerald-600"><CheckCircle2 size={18}/>التوزيع معتمد</span>}
                </div>
                {!locked && container.vehicles.length < 4 && <Form action={`/containers/${container.id}/vehicles`} method="post" className="mb-5 flex gap-2">{({ processing, errors }) => <><Select name="vehicle_id" required><option value="">اختر سيارة لإضافتها</option>{availableVehicles.filter(v => !container.vehicles.some(current => current.id === v.id)).map(v => <option key={v.id} value={v.id}>{v.stock_no} — {v.make} {v.model} — {v.trader?.name ?? 'بدون تاجر'}</option>)}</Select><Button disabled={processing}>إضافة</Button>{errors.vehicle_id && <span className="text-xs text-red-600">{errors.vehicle_id}</span>}</>}</Form>}
                <div className="space-y-2">
                    {container.vehicles.map(vehicle => (
                        <div key={vehicle.id} className="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <div className="min-w-0 flex-1">
                                <div className="font-black">{vehicle.stock_no} · {vehicle.make} {vehicle.model}</div>
                                <div className="text-xs text-slate-500">{vehicle.vin} · {vehicle.trader?.name ?? 'بدون تاجر'}</div>
                                <select
                                    value={vehicle.vehicle_location_id ?? ''}
                                    onChange={e => { if (!e.target.value) return; router.put(`/vehicles/${vehicle.id}/location`, { vehicle_location_id: Number(e.target.value) }, { preserveScroll: true }); }}
                                    className="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800">
                                    <option value="">— الموقع / الحالة —</option>
                                    {vehicleLocations.filter(loc => loc.enabled || loc.id === vehicle.vehicle_location_id).map(loc => (
                                        <option key={loc.id} value={loc.id}>{loc.name_ar}</option>
                                    ))}
                                </select>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                <button
                                    onClick={() => setAttachVehicleId(vehicle.id)}
                                    className="flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-bold text-slate-500 transition hover:border-indigo-400 hover:text-indigo-600 dark:border-slate-700 dark:hover:text-indigo-400">
                                    <Paperclip size={13}/>
                                    {(vehicle.attachments?.length ?? 0) > 0 && <span className="rounded-full bg-indigo-100 px-1.5 text-indigo-700 dark:bg-indigo-900 dark:text-indigo-300">{vehicle.attachments!.length}</span>}
                                </button>
                                <div className="text-left">
                                    <div className="text-xs text-slate-500">حصة الحاوية</div>
                                    <div className="font-black">{money(locked ? vehicle.container_cost ?? 0 : preview)}</div>
                                </div>
                                {!locked && <button onClick={() => router.delete(`/containers/${container.id}/vehicles/${vehicle.id}`)} className="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950"><Trash2 size={17}/></button>}
                            </div>
                        </div>
                    ))}
                    {!container.vehicles.length && <div className="rounded-xl border border-dashed p-10 text-center text-sm text-slate-400">أضف سيارة واحدة على الأقل</div>}
                </div>
            </Card>
            <Card className="p-5"><h2 className="font-black">ملخص التوزيع</h2><div className="mt-5 space-y-3"><div className="flex justify-between text-sm"><span className="text-slate-500">مجموع المصاريف</span><b>{money(total)}</b></div><div className="flex justify-between text-sm"><span className="text-slate-500">عدد السيارات</span><b>{container.vehicles.length}</b></div><div className="flex justify-between border-t pt-3"><span className="font-bold">حصة السيارة التقريبية</span><b className="text-lg text-indigo-600 dark:text-indigo-400">{money(preview)}</b></div></div>{!locked && <Button disabled={!container.vehicles.length} onClick={() => confirm('اعتماد التوزيع سيقفل السيارات والمصاريف. هل تريد المتابعة؟') && router.post(`/containers/${container.id}/allocate`)} className="mt-5 w-full">اعتماد التوزيع</Button>}</Card>
        </div>
        <ContainerAttachments containerId={container.id} attachments={container.attachments}/>
        <Card className="mt-5 overflow-hidden"><div className="flex items-center justify-between border-b p-5"><div><h2 className="font-black">مصاريف الحاوية</h2><p className="text-xs text-slate-500">توزع بالتساوي عند الاعتماد</p></div>{!locked && <Button onClick={() => setExpenseOpen(true)}><span className="flex items-center gap-2"><Plus size={16}/>إضافة مصروف</span></Button>}</div><table className="w-full text-sm"><thead className="bg-slate-50 text-slate-500"><tr><th className="p-3 text-right">البند</th><th className="p-3 text-right">الوصف</th><th className="p-3 text-right">التاريخ</th><th className="p-3 text-right">المبلغ</th></tr></thead><tbody>{container.expenses.map(expense => <tr key={expense.id} className="border-t"><td className="p-3 font-bold">{expense.category}</td><td className="p-3">{expense.description ?? '—'}</td><td className="p-3">{expense.expense_date}</td><td className="p-3 font-black">{money(expense.amount)}</td></tr>)}{!container.expenses.length && <tr><td colSpan={4} className="p-10 text-center text-slate-400">لا توجد مصاريف بعد</td></tr>}</tbody></table></Card>

        {attachVehicle && <VehicleAttachModal vehicle={attachVehicle} open={Boolean(attachVehicleId)} onClose={() => setAttachVehicleId(null)}/>}

        <Modal open={expenseOpen} onClose={() => setExpenseOpen(false)} title="إضافة مصروف حاوية"><Form action={`/containers/${container.id}/expenses`} method="post" onSuccess={() => setExpenseOpen(false)} className="grid gap-4 p-5 sm:grid-cols-2">{({ processing }) => <><Field label="نوع المصروف"><Select name="category" required><option value="agent">أجور الوكيل</option><option value="mip">MIP</option><option value="demurrage">Demurrage</option><option value="depot">المخزن</option><option value="commission">العمولة</option><option value="customs">الجمارك</option><option value="other">أخرى</option></Select></Field><Field label="المبلغ"><Input name="amount" type="number" step="0.01" min="0.01" required/></Field><Field label="التاريخ"><Input name="expense_date" type="date" required/></Field><Field label="الوصف"><Input name="description"/></Field><div className="col-span-full flex justify-end border-t pt-4"><Button disabled={processing}>حفظ المصروف</Button></div></>}</Form></Modal>
        <Modal open={editOpen} onClose={()=>setEditOpen(false)} title="تعديل معلومات الحاوية"><Form action={`/containers/${container.id}`} method="put" onSuccess={()=>setEditOpen(false)} className="grid gap-4 p-5 sm:grid-cols-2">{({processing})=><><Field label="التاريخ"><Input name="shipment_date" type="date" defaultValue={container.shipment_date?.slice(0,10)}/></Field><Field label="الوكيل / ACENTA"><Input name="shipping_agent" defaultValue={container.shipping_agent}/></Field><Field label="رقم BL"><Input name="bill_of_lading" defaultValue={container.bill_of_lading}/></Field><Field label="رقم الحاوية"><Input name="container_no" defaultValue={container.container_no} required/></Field><Field label="تاريخ ARF"><Input name="arf_date" type="date" defaultValue={container.arf_date?.slice(0,10)}/></Field><Field label="أجور الوكيل"><Input name="agent_fee" type="number" step="0.01" defaultValue={amount('agent')}/></Field><Field label="MIP"><Input name="mip" type="number" step="0.01" defaultValue={amount('mip')}/></Field><Field label="Demurrage"><Input name="demurrage" type="number" step="0.01" defaultValue={amount('demurrage')}/></Field><Field label="المخزن / DEPO"><Input name="depot" type="number" step="0.01" defaultValue={amount('depot')}/></Field><Field label="العمولة"><Input name="commission" type="number" step="0.01" defaultValue={amount('commission')}/></Field><Field label="مصروف الجمارك"><Input name="customs" type="number" step="0.01" defaultValue={amount('customs')}/></Field><Field label="المدفوع"><Input name="paid_amount" type="number" step="0.01" defaultValue={container.paid_amount}/></Field><div className="col-span-full flex justify-end border-t pt-4"><Button disabled={processing}>حفظ التعديلات</Button></div></>}</Form></Modal>
    </AppLayout>;
}

function Info({label,value,tone}:{label:string;value?:string|number;tone?:'green'|'amber'}) { return <div className="rounded-xl bg-slate-50 p-3 dark:bg-slate-800"><div className="text-[11px] font-bold text-slate-500">{label}</div><div className={`mt-1 font-black ${tone==='green'?'text-emerald-600':tone==='amber'?'text-amber-600':''}`}>{value||'—'}</div></div>; }
