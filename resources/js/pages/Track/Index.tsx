import { useEffect, useRef } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

type VehicleLocation = { name_ar: string; latitude: number | null; longitude: number | null; color: string };
type Attachment = { id: number; original_name: string; mime_type: string; url: string };
type Vehicle = { id: number; stock_no: string | null; vin: string; make: string; model: string; year?: number; color?: string; location: VehicleLocation | null; attachments: Attachment[] };

type Props = { vehicles?: Vehicle[]; searched?: boolean; notFound?: boolean };

export default function Track({ vehicles = [], searched = false, notFound = false }: Props) {
    const { data, setData, processing } = useForm({ phone_last10: '' });
    const mapRef = useRef<HTMLDivElement>(null);
    const mapInstance = useRef<L.Map | null>(null);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const digits = data.phone_last10.replace(/\D/g, '');
        if (digits.length < 10 || digits.length > 11) return;
        router.post('/track', { phone_last10: digits.slice(-10) }, { preserveScroll: false });
    };

    useEffect(() => {
        if (!mapRef.current) return;
        if (mapInstance.current) { mapInstance.current.remove(); mapInstance.current = null; }

        const map = L.map(mapRef.current, { center: [33.5, 44.0], zoom: 6, zoomControl: true });
        mapInstance.current = map;

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            maxZoom: 18,
        }).addTo(map);

        // Group vehicles by location
        const groups: Record<string, { loc: VehicleLocation; items: Vehicle[] }> = {};
        vehicles.forEach(v => {
            if (!v.location?.latitude || !v.location?.longitude) return;
            const key = `${v.location.latitude},${v.location.longitude}`;
            if (!groups[key]) groups[key] = { loc: v.location, items: [] };
            groups[key].items.push(v);
        });

        const bounds: [number, number][] = [];
        Object.values(groups).forEach(({ loc, items }) => {
            const lat = loc.latitude!;
            const lng = loc.longitude!;
            bounds.push([lat, lng]);

            const icon = L.divIcon({
                className: '',
                html: `<div style="background:${loc.color};width:36px;height:36px;border-radius:50%;border:3px solid white;box-shadow:0 2px 8px rgba(0,0,0,.35);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:14px;color:white;">${items.length}</div>`,
                iconSize: [36, 36],
                iconAnchor: [18, 18],
            });

            const popupHtml = `
                <div style="font-family:sans-serif;min-width:180px;direction:rtl;text-align:right">
                    <b style="color:${loc.color}">${loc.name_ar}</b>
                    <hr style="margin:6px 0"/>
                    ${items.map(v => `<div style="margin-bottom:4px"><b>${v.make} ${v.model}${v.year ? ' ' + v.year : ''}</b><br/><small style="color:#666">${v.stock_no ?? ''} · ${v.color ?? ''}</small></div>`).join('')}
                </div>`;

            L.marker([lat, lng], { icon })
                .addTo(map)
                .bindPopup(popupHtml, { maxWidth: 260 });
        });

        if (bounds.length) {
            map.fitBounds(bounds, { padding: [60, 60], maxZoom: 10 });
        }

        return () => { map.remove(); mapInstance.current = null; };
    }, [vehicles]);

    const isImage = (mime: string) => mime.startsWith('image/');

    return (
        <>
            <Head title="تتبع سيارتك" />
            <div className="min-h-screen bg-slate-50" dir="rtl">
                {/* Header */}
                <div className="bg-white border-b shadow-sm">
                    <div className="max-w-4xl mx-auto px-4 py-5 flex items-center gap-3">
                        <div className="size-10 rounded-xl bg-indigo-600 flex items-center justify-center">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="white" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="10" r="3"/><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/></svg>
                        </div>
                        <div>
                            <h1 className="text-lg font-black text-slate-900">تتبع سيارتك</h1>
                            <p className="text-xs text-slate-500">أدخل آخر 10 أرقام من رقم هاتفك لرؤية سياراتك</p>
                        </div>
                    </div>
                </div>

                <div className="max-w-4xl mx-auto px-4 py-6">
                    {/* Search form */}
                    <div className="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 mb-6">
                        <form onSubmit={submit} className="flex gap-3 flex-wrap">
                            <input
                                type="tel"
                                value={data.phone_last10}
                                onChange={e => setData('phone_last10', e.target.value)}
                                placeholder="أدخل رقمك (10 أو 11 رقم)"
                                maxLength={15}
                                dir="ltr"
                                className="flex-1 min-w-48 h-12 rounded-xl border border-slate-300 px-4 text-lg font-mono tracking-widest outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                            />
                            <button
                                type="submit"
                                disabled={processing || (data.phone_last10.replace(/\D/g, '').length < 10 || data.phone_last10.replace(/\D/g, '').length > 11)}
                                className="h-12 px-6 rounded-xl bg-indigo-600 text-white font-black disabled:opacity-40 hover:bg-indigo-700 transition"
                            >
                                {processing ? 'جارٍ البحث...' : 'بحث'}
                            </button>
                        </form>
                    </div>

                    {/* Not found */}
                    {searched && notFound && (
                        <div className="bg-amber-50 border border-amber-200 rounded-2xl p-6 text-center mb-6">
                            <p className="text-amber-800 font-bold">لم يتم العثور على سيارات مرتبطة بهذا الرقم</p>
                            <p className="text-amber-600 text-sm mt-1">تأكد من إدخال آخر 10 أرقام بشكل صحيح</p>
                        </div>
                    )}

                    {/* Results */}
                    {searched && !notFound && vehicles.length > 0 && (
                        <>
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="font-black text-slate-800">سياراتك ({vehicles.length})</h2>
                            </div>

                            {/* Map */}
                            <div className="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-6">
                                <div ref={mapRef} style={{ height: '360px', width: '100%' }} />
                            </div>

                            {/* Vehicle cards */}
                            <div className="grid gap-4 sm:grid-cols-2">
                                {vehicles.map(v => (
                                    <div key={v.id} className="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                                        {/* Location badge */}
                                        {v.location && (
                                            <div className="px-4 py-2 text-xs font-black text-white" style={{ backgroundColor: v.location.color }}>
                                                📍 {v.location.name_ar}
                                            </div>
                                        )}
                                        <div className="p-4">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <h3 className="font-black text-slate-900">{v.make} {v.model} {v.year ?? ''}</h3>
                                                    {v.color && <p className="text-sm text-slate-500 mt-0.5">اللون: {v.color}</p>}
                                                </div>
                                                {v.stock_no && (
                                                    <span className="text-xs font-mono bg-slate-100 text-slate-600 px-2 py-1 rounded-lg shrink-0">{v.stock_no}</span>
                                                )}
                                            </div>
                                            {v.vin && (
                                                <p className="text-xs text-slate-400 mt-2 font-mono" dir="ltr">VIN: {v.vin}</p>
                                            )}

                                            {/* Attachments */}
                                            {v.attachments.length > 0 && (
                                                <div className="mt-3 pt-3 border-t border-slate-100">
                                                    <p className="text-xs font-bold text-slate-500 mb-2">المرفقات ({v.attachments.length})</p>
                                                    <div className="flex flex-wrap gap-2">
                                                        {v.attachments.map(a => (
                                                            <a
                                                                key={a.id}
                                                                href={a.url}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                title={a.original_name}
                                                                className="block"
                                                            >
                                                                {isImage(a.mime_type) ? (
                                                                    <img
                                                                        src={a.url}
                                                                        alt={a.original_name}
                                                                        className="size-16 rounded-lg object-cover border border-slate-200 hover:opacity-80 transition"
                                                                    />
                                                                ) : (
                                                                    <div className="size-16 rounded-lg border border-slate-200 bg-slate-50 flex flex-col items-center justify-center gap-1 hover:bg-slate-100 transition">
                                                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6b7280" strokeWidth="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                                                        <span className="text-[9px] text-slate-400 text-center px-1 leading-tight">{a.original_name.split('.').pop()?.toUpperCase()}</span>
                                                                    </div>
                                                                )}
                                                            </a>
                                                        ))}
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </>
                    )}

                    {searched && !notFound && vehicles.length === 0 && !notFound && (
                        <div className="bg-slate-100 rounded-2xl p-6 text-center">
                            <p className="text-slate-600 font-bold">لا توجد سيارات مرتبطة بهذا الرقم حالياً</p>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

