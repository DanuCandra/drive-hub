<?php

namespace App\Http\Requests\Api\V1;

class DepartureDriveInRequest extends ClockInRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_replace(parent::rules(), [
            'work_session_id' => ['required', 'integer', 'min:1'],
            'passenger_id' => ['required', 'integer', 'min:1'],
            'vehicle_id' => ['required', 'integer', 'min:1'],
            'origin_type' => ['required', 'in:AST,MESS'],
            'mess_location_id' => ['nullable', 'required_if:origin_type,MESS', 'prohibited_unless:origin_type,MESS', 'integer', 'min:1'],
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return array_replace(parent::messages(), [
            'work_session_id.required' => 'Absen Masuk terlebih dahulu.',
            'passenger_id.required' => 'Pilih User.', 'vehicle_id.required' => 'Pilih kendaraan.',
            'mess_location_id.required_if' => 'Pilih MESS.',
        ]);
    }
}
