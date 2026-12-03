<?php

namespace App\Http\Requests\Admin\DataMaster;

use App\Services\Admin\DataMaster\SemesterTransitionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SemesterTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $rawSekolah = $this->input('sekolah_id');
        if ($rawSekolah === null || (is_string($rawSekolah) && in_array(strtolower(trim($rawSekolah)), ['', 'all'], true))) {
            $this->merge(['sekolah_id' => null]);
        } elseif (is_string($rawSekolah) && ctype_digit(trim($rawSekolah))) {
            $this->merge(['sekolah_id' => (int) trim($rawSekolah)]);
        }

        $modules = $this->input('modules', []);
        if (! is_array($modules)) {
            $modules = [];
        }
        $this->merge(['modules' => array_values(array_unique(array_filter(array_map(static fn (mixed $v): string => trim((string) $v), $modules))))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_tahun_ajaran_id' => [
                'required',
                'integer',
                'exists:akademik_master_tahun_ajaran,id',
            ],
            'target_tahun_ajaran_id' => [
                'required',
                'integer',
                'different:source_tahun_ajaran_id',
                'exists:akademik_master_tahun_ajaran,id',
            ],
            'sekolah_id' => [
                'nullable',
                'integer',
                'exists:akademik_master_sekolah,id',
            ],
            'modules' => [
                'required',
                'array',
                'min:1',
            ],
            'modules.*' => [
                'string',
                Rule::in(array_keys(SemesterTransitionService::MODULE_DEFINITIONS)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'source_tahun_ajaran_id.required' => 'Semester sumber wajib dipilih.',
            'target_tahun_ajaran_id.required' => 'Semester tujuan wajib dipilih.',
            'target_tahun_ajaran_id.different' => 'Semester tujuan tidak boleh sama dengan semester sumber.',
            'modules.required' => 'Pilih minimal satu modul data yang akan disalin.',
            'modules.min' => 'Pilih minimal satu modul data yang akan disalin.',
            'modules.*.in' => 'Terdapat modul salinan yang tidak valid.',
        ];
    }
}

