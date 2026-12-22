type Props = { from?: string; to?: string; onChange: (next: { moved_from?: string; moved_to?: string }) => void };

const today = () => {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
};

/** Narrows a car list to the cars whose location was changed on a day or between two days. */
export default function LocationChangeDateFilter({ from, to, onChange }: Props) {
    const set = (next: { moved_from?: string; moved_to?: string }) => onChange({ moved_from: from, moved_to: to, ...next });
    const isToday = !!from && from === to && from === today();

    return <div className="flex flex-wrap items-center gap-2 rounded-xl border px-3 py-2 sm:col-span-2" role="group" aria-label="تاريخ تغيّر الموقع">
        <span className="text-sm font-bold">تغيّر الموقع</span>
        <label className="flex items-center gap-1 text-xs">من<input type="date" className="input input-sm !w-auto" value={from ?? ''} max={to || undefined} onChange={event => set({ moved_from: event.target.value || undefined })} /></label>
        <label className="flex items-center gap-1 text-xs">إلى<input type="date" className="input input-sm !w-auto" value={to ?? ''} min={from || undefined} onChange={event => set({ moved_to: event.target.value || undefined })} /></label>
        <button type="button" className={'btn btn-sm ' + (isToday ? 'btn-soft' : 'btn-ghost')} onClick={() => set({ moved_from: today(), moved_to: today() })}>اليوم</button>
        {(from || to) && <button type="button" className="btn btn-ghost btn-sm !text-[var(--bad)]" onClick={() => set({ moved_from: undefined, moved_to: undefined })}>مسح التاريخ</button>}
    </div>;
}
