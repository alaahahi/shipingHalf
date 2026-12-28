import { router } from '@inertiajs/react';

export type GarageChoice = { id: number; name: string; enabled: boolean };

type Props = {
    vehicle: { id: number; garage_id?: number | null; location?: { has_garage?: boolean } | null };
    garages: GarageChoice[];
    /** Props to reload after saving, when the page loads some of them separately. */
    only?: string[];
    className?: string;
};

/** Which garage an arrived car is in; shows nothing for a car that has not arrived. */
export default function GarageSelect({ vehicle, garages, only, className = '' }: Props) {
    if (!vehicle.location?.has_garage || !garages.length) return null;

    return <select
        aria-label="الكراج"
        value={vehicle.garage_id ?? ''}
        onChange={event => router.put('/garages/assign', { vehicle_ids: [vehicle.id], garage_id: event.target.value || null }, { preserveScroll: true, preserveState: true, ...(only ? { only } : {}) })}
        className={`input input-sm !w-auto min-w-36 ${className}`}
    >
        <option value="">اختر الكراج</option>
        {garages.filter(garage => garage.enabled || garage.id === vehicle.garage_id).map(garage => <option key={garage.id} value={garage.id}>{garage.name}</option>)}
    </select>;
}
