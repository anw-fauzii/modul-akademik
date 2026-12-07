<?php

namespace App\Http\Requests\Admin\Komunikasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Komunikasi\WaTemplate;
use App\Support\Sqid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WaTemplateUpdateRequest extends FormRequest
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
            'kode' => trim((string) $this->input('kode', '')),
            'body_template' => is_string($this->input('body_template')) ? trim($this->input('body_template')) : '',
            'is_active' => $this->boolean('is_active', true),
            'reset_default' => $this->boolean('reset_default'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scope_mode' => ['required', Rule::in(['global', 'unit'])],
            'sekolah_id' => ['nullable', 'integer', Rule::exists('akademik_master_sekolah', 'id')],
            'kode' => ['required', 'string', Rule::in(array_keys(WaTemplate::DEFAULT_TEMPLATES))],
            'body_template' => ['required_unless:reset_default,true', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'reset_default' => ['boolean'],
        ];
    }
}

