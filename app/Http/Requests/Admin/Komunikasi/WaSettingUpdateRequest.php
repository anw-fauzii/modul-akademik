<?php

namespace App\Http\Requests\Admin\Komunikasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Support\Sqid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WaSettingUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawScope = trim((string) $this->input('scope', ''));
        $decodedSekolahId = null;

        if ($rawScope !== '' && $rawScope !== 'global') {
            $decodedSekolahId = ctype_digit($rawScope) && (int) $rawScope > 0
                ? (int) $rawScope
                : Sqid::decodeFor(Sekolah::class, $rawScope);
        }

        $this->merge([
            'sekolah_id' => $decodedSekolahId,
            'scope_mode' => $rawScope === 'global' || $rawScope === '' ? 'global' : 'unit',
            'is_active' => $this->boolean('is_active'),
            'clear_credentials' => $this->boolean('clear_credentials'),
            'auto_notify_presensi' => $this->boolean('auto_notify_presensi'),
            'notify_on_fingerspot_sync' => $this->boolean('notify_on_fingerspot_sync'),
            'notify_on_manual_save' => $this->boolean('notify_on_manual_save'),
            'base_url' => is_string($this->input('base_url')) ? rtrim(trim($this->input('base_url')), '/') : null,
            'token' => is_string($this->input('token')) ? trim($this->input('token')) : null,
            'secret_key' => is_string($this->input('secret_key')) ? trim($this->input('secret_key')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowedStatuses = array_keys(PresensiSiswa::STATUS_OPTIONS);

        return [
            'scope_mode' => ['required', Rule::in(['global', 'unit'])],
            'sekolah_id' => ['nullable', 'integer', Rule::exists('akademik_master_sekolah', 'id')],
            'is_active' => ['boolean'],
            'base_url' => ['nullable', 'url:http,https', 'max:255'],
            'token' => ['nullable', 'string', 'max:500'],
            'secret_key' => ['nullable', 'string', 'max:500'],
            'clear_credentials' => ['boolean'],
            'delay_min_seconds' => ['required', 'integer', 'min:0', 'max:60'],
            'delay_max_seconds' => ['required', 'integer', 'min:0', 'max:120', 'gte:delay_min_seconds'],
            'auto_notify_presensi' => ['boolean'],
            'presensi_notify_statuses' => ['nullable', 'array'],
            'presensi_notify_statuses.*' => ['string', Rule::in($allowedStatuses)],
            'notify_on_fingerspot_sync' => ['boolean'],
            'notify_on_manual_save' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'base_url' => 'URL Server Wablas',
            'token' => 'API Token Wablas',
            'secret_key' => 'Secret Key Wablas',
            'delay_min_seconds' => 'Jeda Minimal (detik)',
            'delay_max_seconds' => 'Jeda Maksimal (detik)',
        ];
    }
}

