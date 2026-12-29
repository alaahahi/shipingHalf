import { Modal } from '../../components/UI';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { History, Phone, Search, UserRound, X } from 'lucide-react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

type VehicleLocation = { name_ar: string; latitude: number | null; longitude: number | null; color: string };
type Attachment = { id: number; original_name: string; mime_type: string; url: string };
type Movement = { id: number; from: string | null; to: string | null; time: string };
type Vehicle = { location_history: Movement[]; status?: string; id: number; container_no?: string; stock_no: string | null; vin: string; make: string; model: string; year?: number; color?: string; location: VehicleLocation | null; attachments: Attachment[]; trader?: string | null };

const statusLabels: Record<string,string> = { purchased:'تم الشراء', in_container:'داخل الحاوية', port_arrived:'وصلت الميناء', road_transport:'النقل البري', delivered:'تم التسليم', sold:'مباعة' };
const emptyFilters = { location:'', status:'' };
type Props = { filters?: typeof emptyFilters; locations?: {id:number;name_ar:string}[]; statuses?:string[]; activityToken?: string; profileName?: string; profilePhone?: string; vehicles?: Vehicle[]; searched?: boolean; notFound?: boolean; admin?: boolean; query?: string };

/** The phone is remembered on this device so the page opens with the cars already shown. */
const PHONE_KEY = 'track-phone';

export default function Track({ filters = emptyFilters, locations = [], statuses = [], activityToken, profileName, profilePhone, vehicles: cars = [], searched = false, notFound = false, admin = false, query = '' }: Props) {
    const [savedPhone, setSavedPhone] = useState(() => (typeof window === 'undefined' ? '' : localStorage.getItem(PHONE_KEY) ?? ''));
    const { branding } = usePage<{branding?: {app_name?: string}}>().props;
    const appName = branding?.app_name || 'هاف أوتو';
    const [phone, setPhone] = useState(profilePhone ?? savedPhone);
    const [editing, setEditing] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');
    const [selected,setSelected] = useState(filters);
    const filtered = Boolean(selected.location || selected.status);
    const [term, setTerm] = useState(query);
    const autoLoaded = useRef(false);
    const mapRef = useRef<HTMLDivElement>(null);
    const mapInstance = useRef<L.Map | null>(null);
    const active = searched && !notFound && !!profilePhone && !editing;
    const locationOptions = useMemo(() => admin ? locations.map(l => ({value:String(l.id), name:l.name_ar}))
        : [...new Set(cars.flatMap(v => v.location ? [v.location.name_ar] : []))].map(name => ({value:name,name})), [admin, locations, cars]);
    const vehicles = useMemo(() => {
        if (!active) return [];
        if (admin) return cars;
        const words = term.trim().toLowerCase().split(/\s+/);
        return cars.filter(v => {
            if (selected.location && selected.location !== v.location?.name_ar) return false;
            const text = [v.vin,v.stock_no,v.container_no,v.make,v.model,v.year,v.color,v.location?.name_ar].join(' ').toLowerCase();
            return words.every(word => text.includes(word));
        });
    }, [active, admin, cars, term, selected.location]);

    const [media, setMedia] = useState<{vehicle: Vehicle; file: Attachment} | null>(null);
    const [historyId, setHistoryId] = useState<number | null>(null);
    const historyVehicle = active ? vehicles.find(v => v.id === historyId) : undefined;
    const log = useCallback((event: string, details: Record<string,string|number> = {}) => {
        if (!activityToken) return;
        const csrf = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.slice(11);
        if (!csrf) return;
        void fetch('/track/activity', {
            method: 'POST', keepalive: true,
            headers: {'Content-Type':'application/json', Accept:'application/json', 'X-XSRF-TOKEN':decodeURIComponent(csrf)},
            body: JSON.stringify({token:activityToken, event, ...details}),
        }).catch(() => {});
    }, [activityToken]);
    const lastSearch = useRef('');
    useEffect(() => {
        const key = [term.trim(),selected.location].filter(Boolean).join('|');
        if (!active || admin || lastSearch.current === key) return;
        const timer = setTimeout(() => {
            lastSearch.current = key;
            log(key ? 'search' : 'clear', {query:term.trim(), results:vehicles.length, ...(selected.location ? {location:selected.location} : {})});
        }, 400);
        return () => clearTimeout(timer);
    }, [term, active, admin, vehicles, log, selected.location]);
    useEffect(() => {
        if (!active) return;
        let lastScroll = 0;
        function scroll() {
            if (!document.hidden && Date.now() - lastScroll > 15000) {
                lastScroll = Date.now();
                log('scroll');
            }
        }
        const history = () => log('history');
        const visible = () => { if (!document.hidden) log('back'); };
        window.addEventListener('popstate', history);
        window.addEventListener('scroll', scroll, { passive:true });
        document.addEventListener('visibilitychange', visible);
        return () => {
            window.removeEventListener('popstate', history);
            window.removeEventListener('scroll', scroll);
            document.removeEventListener('visibilitychange', visible);
        };
    }, [active, log]);

    function lookup(number: string, search = '') {
        setError('');
        setProcessing(true);
        router.post('/track', { phone: number.trim(), query: search, ...(active && admin ? selected : {}), clear: active && !search }, {
            preserveScroll: active, preserveState: true, replace: true,
            onSuccess: page => {
                if (page.props.notFound) {
                    localStorage.removeItem(PHONE_KEY);
                    setSavedPhone('');
                    return;
                }
                localStorage.setItem(PHONE_KEY, number.trim());
                setSavedPhone(number.trim());
                if (!active) setSelected(emptyFilters);
                setEditing(false);
            },
            onError: errors => setError(errors.phone || errors.query || 'تعذر تحميل السيارات'),
            onFinish: () => setProcessing(false),
        });
    }

    useEffect(() => {
        if (autoLoaded.current || searched || !savedPhone) return;
        autoLoaded.current = true;
        lookup(savedPhone);
    }, []);

    useEffect(() => {
        if (!active || !admin || (term.trim() === query && selected.location === filters.location && selected.status === filters.status)) return;
        const timer = window.setTimeout(() => lookup(profilePhone!, term.trim()), 400);
        return () => window.clearTimeout(timer);
    }, [active, admin, term, query, profilePhone, selected, filters.location, filters.status]);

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
                .bindPopup(popupHtml, { maxWidth: 260 })
                .on('popupopen', () => log('map', {location:loc.name_ar, results:items.length}));
        });

        if (bounds.length) {
            map.fitBounds(bounds, { padding: [60, 60], maxZoom: 10 });
        }

        map.on('dragend', () => log('drag'));
        map.on('zoomend', () => log('zoom'));
        return () => { map.remove(); mapInstance.current = null; };
    }, [vehicles, log]);

    const isImage = (mime: string) => mime.startsWith('image/');

    return (
        <>
            {media && <MediaViewer media={media} log={log} close={() => setMedia(null)}/>}
            {historyVehicle && <Modal open title="سجل مواقع السيارة" onClose={() => setHistoryId(null)}>
                <div className="max-h-[75vh] overflow-y-auto p-5" dir="rtl">
                    <h3 className="font-bold">{historyVehicle.make} {historyVehicle.model} {historyVehicle.year}</h3>
                    <bdi className="font-mono text-sm">{historyVehicle.vin}</bdi>
                    <p className="my-3 rounded-xl bg-[var(--soft)] p-3">الموقع الحالي · {historyVehicle.location?.name_ar ?? 'غير محدد'}</p>
                    {historyVehicle.location_history.length ? <>
                        <p className="mb-4 text-xs text-slate-500">الأحدث أولًا · توقيت بغداد</p>
                        <ol className="ms-2 border-s-2 border-teal-500/30">
                            {historyVehicle.location_history.map((move, index) => <li key={move.id} className="relative ps-5 pb-5">
                                <span className={`absolute -start-[7px] top-1 size-3 rounded-full ${index ? 'bg-slate-400' : 'bg-teal-600'}`}/>
                                <div className="font-bold">{move.from ? move.from + ' ← ' : ''}{move.to ?? 'موقع غير متاح'}</div>
                                <time dir="ltr" className="inline-block text-sm tabular-nums text-slate-500">{move.time}</time>
                            </li>)}
                        </ol>
                    </> : <p>لا توجد تغييرات مسجّلة على الموقع بعد.</p>}
                </div>
            </Modal>}
            <Head title={appName + ' · تتبّع السيارات'} />
            <div className="mx-auto min-h-screen w-full px-3 py-4 sm:p-5 lg:p-8" dir="rtl"><div className="overflow-hidden rounded-[28px] bg-[var(--panel)] pb-2 shadow-[var(--shadow-pop)]">
                <header className="bg-gradient-to-bl from-teal-800 to-slate-900 p-6 text-white sm:p-8">
                    <div className="mb-5 text-sm font-bold text-teal-100">{appName} · تتبّع السيارات</div>
                    <div className="flex flex-wrap items-center gap-4">
                        <div className="grid size-16 place-items-center rounded-full bg-white/15 text-2xl font-bold ring-2 ring-white/25">{active && profileName ? profileName.slice(0,1) : <UserRound size={30}/>}</div>
                        <div className="flex-1"><h1 className="text-xl font-bold">{active ? profileName : 'تتبّع سياراتك'}</h1>
                            {active && <div dir="ltr" className="mt-1 text-right font-mono text-teal-100">{profilePhone}</div>}
                        </div>
                        {active && <button disabled={processing} onClick={() => { log('change'); lastSearch.current = ''; setEditing(true); setTerm(''); setPhone(''); setError(''); }} className="flex items-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-bold text-teal-900"><Phone size={17}/>تغيير الرقم</button>}
                    </div>
                </header>
                <div className="px-4 py-5 sm:px-6">
                    {!active ? <form className="card mb-4 space-y-3 p-5" onSubmit={e => { e.preventDefault(); lookup(phone); }}>
                        <p className="text-xs text-slate-500">يُسجّل نشاط التتبّع المرتبط بالرقم، بما فيه البحث وعرض الصور وتشغيل الفيديو.</p>
                        <label htmlFor="track-phone" className="font-bold">رقم الهاتف</label>
                        <p className="text-sm text-slate-500">أدخل الرقم مع رمز البلد مثل <bdi dir="ltr">+90 532 123 4567</bdi> أو رقم الموبايل العراقي المحلي.</p>
                        <div className="flex flex-wrap gap-3">
                            <input id="track-phone" type="tel" autoComplete="tel" autoFocus={editing} value={phone} disabled={processing} required maxLength={40} dir="ltr" placeholder="+964 750 000 0000" className="input min-w-40 flex-1 !h-12 font-mono" onChange={e => {setPhone(e.target.value); setError('');}}/>
                            <button disabled={processing || !phone.trim()} className="btn btn-primary !min-h-12">{processing ? 'جارٍ التحميل…' : 'عرض السيارات'}</button>
                            {editing && profilePhone && <button type="button" disabled={processing} onClick={() => { log('cancel'); setPhone(profilePhone); setTerm(query); setEditing(false); setError(''); }}>إلغاء</button>}
                        </div>
                        {notFound && !processing && <p role="alert" className="text-[var(--warn)]">ما لقينا حساب بهالرقم. تأكد من الرقم ورمز البلد.</p>}
                    </form> : <div className="mb-5">
                        <div className="relative">
                            <Search className="absolute right-4 top-4 text-slate-400" size={19}/>
                            <input aria-label="بحث السيارات" className="input !h-13 w-full !px-12" placeholder={admin ? 'ابحث في كل السيارات بالشاصي أو الحاوية أو التاجر' : 'ابحث بالشاصي، الموديل، الحاوية أو الموقع'} maxLength={100} value={term} onChange={e => setTerm(e.target.value)}/>
                            {term && <button aria-label="مسح البحث" onClick={() => setTerm('')} className="absolute left-3 top-3 p-1"><X size={18}/></button>}
                        </div>
                        <div className={admin ? 'mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto]' : 'mt-3 grid gap-3 sm:grid-cols-[1fr_auto]'}>
                            {admin && <select className="input" aria-label="حالة السيارة" value={selected.status} onChange={e => setSelected({...selected,status:e.target.value})}>
                                <option value="">كل الحالات</option>{statuses.map(status => <option key={status} value={status}>{statusLabels[status] ?? status}</option>)}
                            </select>}
                            <select className="input" aria-label="موقع السيارة" value={selected.location} onChange={e => setSelected({...selected,location:e.target.value})}>
                                <option value="">كل المواقع</option>{locationOptions.map(loc => <option key={loc.value} value={loc.value}>{loc.name}</option>)}
                            </select>
                            <button className="btn" disabled={!filtered} onClick={() => setSelected(emptyFilters)}>مسح الفلاتر</button>
                        </div>
                        <div className="mt-3 flex justify-between gap-2 text-xs text-slate-500">
                            <span aria-live="polite">{processing ? 'جارٍ البحث…' : (term.trim() || filtered) ? 'نتائج البحث · ' + vehicles.length : admin ? 'الإدارة · البحث يشمل كل السيارات' : 'السيارات المرتبطة · ' + cars.length}</span>
                            <button disabled={processing} onClick={() => { log('forget'); localStorage.removeItem(PHONE_KEY); setSavedPhone(''); router.get('/track', {}, {replace:true, preserveState:false}); }}>نسيان الرقم على هذا الجهاز</button>
                        </div>
                        {!processing && (term.trim() || filtered) && !vehicles.length && <p className="p-5 text-center font-bold">لا توجد سيارة مطابقة</p>}
                    </div>}
                    {error && <p role="alert" className="mb-4 text-red-600">{error}</p>}

                    {/* Results */}
                    {active && vehicles.length > 0 && (
                        <>
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="card-title">{(term.trim() || filtered) ? 'نتيجة البحث' : admin ? 'أحدث السيارات' : 'سياراتك'} ({vehicles.length})</h2>
                            </div>

                            {/* Map */}
                            {vehicles.some(v => v.location?.latitude && v.location.longitude) && <div className="card isolate overflow-hidden mb-[18px]">
                                <div ref={mapRef} style={{ height: '360px', width: '100%' }} />
                            </div>}

                            {/* Vehicle cards */}
                            <div className="grid gap-[18px] sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                                {vehicles.map(v => (
                                    <div key={v.id} onClick={() => log('vehicle', {vehicle_id:v.id})} className="card overflow-hidden">
                                        {/* Location badge */}
                                        {v.location && (
                                            <div className="px-4 py-2 text-xs font-black text-white" style={{ backgroundColor: v.location.color }}>
                                                📍 {v.location.name_ar}
                                            </div>
                                        )}
                                        <div className="p-4">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <h3 className="card-title">{v.make} {v.model} {v.year ?? ''}</h3>
                                                    {v.color && <p className="text-sm text-slate-500 mt-0.5">اللون: {v.color}</p>}
                                                    {admin && v.status && <span className="pill pill-accent">{statusLabels[v.status] ?? v.status}</span>}
                                                    {v.trader && <p className="text-sm text-slate-500 mt-0.5">التاجر: {v.trader}</p>}
                                                </div>
                                                {v.stock_no && (
                                                    <span className="pill pill-accent font-mono shrink-0">{v.stock_no}</span>
                                                )}
                                            </div>
                                            {v.vin && (
                                                <p className="text-xs text-slate-400 mt-2 font-mono" dir="ltr">VIN: {v.vin}</p>
                                            )}

                                            <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                                                <div className="text-xs text-slate-500">آخر تحديث للموقع
                                                    <div className="mt-1 font-bold tabular-nums"><bdi dir="ltr">{v.location_history[0]?.time ?? 'غير مسجّل'}</bdi></div>
                                                </div>
                                                <button type="button" className="btn btn-primary flex items-center gap-2" onClick={e => {
                                                    e.stopPropagation();
                                                    setHistoryId(v.id);
                                                    log('locations', {vehicle_id:v.id, results:v.location_history.length});
                                                }}><History size={16}/>سجل المواقع</button>
                                            </div>

                                            {/* Attachments */}
                                            {v.attachments.length > 0 && (
                                                <div className="mt-3 pt-3 border-t">
                                                    <p className="text-xs font-bold text-slate-500 mb-2">المرفقات ({v.attachments.length})</p>
                                                    <div className="flex flex-wrap gap-2">
                                                        {v.attachments.map(a => (
                                                            <a
                                                                key={a.id}
                                                                href={a.url}
                                                                onClick={e => {
                                                                    e.stopPropagation();
                                                                    const video = a.mime_type.startsWith('video/');
                                                                    if (video || isImage(a.mime_type)) {
                                                                        e.preventDefault();
                                                                        setMedia({vehicle:v,file:a});
                                                                    }
                                                                    if (!isImage(a.mime_type)) log(video ? 'video' : 'file', {vehicle_id:v.id, attachment_id:a.id});
                                                                }}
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
                                                                    <div className="size-16 rounded-lg border bg-[var(--soft)] flex flex-col items-center justify-center gap-1 transition">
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

                    {active && !filtered && !term.trim() && !processing && vehicles.length === 0 && (
                        <div className="card p-6 text-center">
                            <p className="text-slate-600 font-bold">{admin ? 'لا توجد سيارات في النظام حالياً' : 'لا توجد سيارات مرتبطة بهذا الرقم حالياً'}</p>
                        </div>
                    )}
                </div>
            </div></div>
        </>
    );
}

function MediaViewer({media,log,close}: {
    media:{vehicle:Vehicle;file:Attachment};
    log:(event:string, details:Record<string,string|number>)=>void;
    close:()=>void;
}) {
    const {file,vehicle} = media;
    const video = useRef<HTMLVideoElement>(null);
    const since = useRef<number|null>(null);
    const watched = useRef(0);
    const reported = useRef(0);
    function settle() {
        if (since.current !== null) watched.current += (performance.now() - since.current) / 1000;
        since.current = null;
    }
    function record(event:string) {
        const player = video.current;
        settle();
        if (player && !player.paused && !player.seeking && !document.hidden && player.readyState >= 3) since.current = performance.now();
        log(event, {vehicle_id:vehicle.id, attachment_id:file.id, ...(player ? {
            position:Math.floor(player.currentTime), watched:Math.floor(watched.current),
        } : {})});
    }
    useEffect(() => {
        function visibility() {
            if (document.hidden) { settle(); video.current?.pause(); }
        }
        const leave = () => record('close');
        document.addEventListener('visibilitychange', visibility);
        window.addEventListener('pagehide', leave);
        return () => {
            document.removeEventListener('visibilitychange', visibility);
            window.removeEventListener('pagehide', leave);
        };
    }, []);
    return <Modal open title={file.original_name} onClose={() => {record('close'); close();}}>
        <div className="bg-black">
            {file.mime_type.startsWith('video/') ?
                <video controls playsInline ref={video} src={file.url} className="max-h-[75vh] w-full"
                    onPlaying={() => record('playing')} onWaiting={settle} onSeeking={settle}
                    onSeeked={() => record('seek')} onEnded={() => record('ended')}
                    onPause={e => {if (!e.currentTarget.ended) record('pause');}}
                    onError={() => record('error')}
                    onTimeUpdate={() => {
                        if (since.current === null) return;
                        const elapsed = watched.current + (performance.now() - since.current) / 1000;
                        if (elapsed - reported.current >= 15) {reported.current = elapsed; record('progress');}
                    }}/>
                : <img src={file.url} alt={file.original_name} className="mx-auto max-h-[75vh] object-contain" onLoad={() => record('image')} onError={() => record('error')}/>}
        </div>
    </Modal>;
}

