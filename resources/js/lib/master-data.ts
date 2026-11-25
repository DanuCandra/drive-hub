export type MasterEntity = 'accounts' | 'drivers' | 'passengers' | 'vehicles' | 'standards';
export type MasterValue = string | number | boolean | null;
export interface MasterRecord {
    id: string;
    revision: string;
    name: string;
    [key: string]: MasterValue;
}
export interface MasterPage {
    data: MasterRecord[];
    meta: { current_page: number; last_page: number; total: number };
}
export interface MasterField {
    key: string;
    label: string;
    type?: string;
    source?: MasterEntity | 'origin' | 'role';
    required?: boolean;
    note?: string;
}
export const masterLabels: Record<MasterEntity, string> = {
    accounts: 'Akun',
    drivers: 'Driver',
    passengers: 'User',
    vehicles: 'Kendaraan',
    standards: 'Standar waktu',
};
export const masterEntities = Object.keys(masterLabels) as MasterEntity[];
export const masterFields: Record<MasterEntity, MasterField[]> = {
    accounts: [
        { key: 'nik', label: 'NIK', required: true },
        { key: 'name', label: 'Nama', required: true },
        { key: 'role', label: 'Role', source: 'role', required: true },
        { key: 'email', label: 'Email', type: 'email' },
        { key: 'is_active', label: 'Aktif', type: 'checkbox' },
    ],
    drivers: [
        { key: 'default_origin_type', label: 'Asal kendaraan', source: 'origin', required: true },
        {
            key: 'default_return_destination_type',
            label: 'Tujuan pulang',
            source: 'origin',
            required: true,
        },
        { key: 'default_vehicle_id', label: 'Kendaraan default', source: 'vehicles' },
        {
            key: 'default_passenger_id',
            label: 'User default',
            source: 'passengers',
            note: 'Dipakai untuk Berangkat dan Pulang.',
        },
    ],
    passengers: [
        { key: 'default_origin_type', label: 'Asal kendaraan', source: 'origin', required: true },
        { key: 'default_driver_id', label: 'Driver default', source: 'drivers' },
    ],
    vehicles: [
        { key: 'plate_number', label: 'Nomor polisi', required: true },
        { key: 'name', label: 'Nama kendaraan', required: true },
        { key: 'vehicle_type', label: 'Jenis kendaraan' },
        { key: 'is_active', label: 'Aktif', type: 'checkbox' },
    ],
    standards: [
        { key: 'passenger_id', label: 'User', source: 'passengers', required: true },
        { key: 'origin_type', label: 'Asal kendaraan', source: 'origin', required: true },
        { key: 'pickup_time', label: 'Waktu jemput', type: 'time', required: true },
        {
            key: 'outbound_minutes',
            label: 'AST → User (menit)',
            type: 'number',
        },
        { key: 'return_minutes', label: 'User → AST (menit)', type: 'number' },
    ],
};
export function masterPayload(
    entity: MasterEntity,
    form: Record<string, MasterValue>,
): Record<string, MasterValue> {
    const payload = Object.fromEntries(
        masterFields[entity].map((field) => [
            field.key,
            form[field.key] === '' ? null : (form[field.key] ?? null),
        ]),
    );
    if (entity === 'standards' && payload.origin_type === 'MESS') {
        payload.outbound_minutes = 0;
        payload.return_minutes = 0;
    }
    return payload;
}
