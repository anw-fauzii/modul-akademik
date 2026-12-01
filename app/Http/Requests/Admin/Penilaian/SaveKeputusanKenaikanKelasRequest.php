<?php

namespace App\Http\Requests\Admin\Penilaian;

use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Support\Sqid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveKeputusanKenaikanKelasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super admin', 'admin unit', 'wali kelas']) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $rawKelasId = $this->input('kelas_id');
        if (is_string($rawKelasId) && $rawKelasId !== '' && ! ctype_digit($rawKelasId)) {
            $decoded = Sqid::decodeFor(Kelas::class, $rawKelasId);
            if ($decoded !== null) {
                $this->merge(['kelas_id' => (string) $decoded]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $validStatuses = array_keys(KeputusanKenaikanKelas::STATUS_LABELS);

        return [
            'kelas_id' => ['required', 'integer', 'exists:akademik_master_kelas,id'],
            'status_keputusan' => ['required', 'array'],
            'status_keputusan.*' => ['nullable', 'string', Rule::in($validStatuses)],
            'target_tingkat_kelas' => ['nullable', 'array'],
            'target_tingkat_kelas.*' => ['nullable', 'string', 'max:100'],
            'catatan_keputusan' => ['nullable', 'array'],
            'catatan_keputusan.*' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kelas_id.required' => 'Kelas wajib dipilih.',
            'kelas_id.exists' => 'Data kelas tidak ditemukan.',
            'status_keputusan.required' => 'Daftar status keputusan siswa tidak boleh kosong.',
            'status_keputusan.*.in' => 'Status keputusan yang dipilih tidak valid.',
            'target_tingkat_kelas.*.max' => 'Keterangan kelas tujuan maksimal 100 karakter.',
            'catatan_keputusan.*.max' => 'Catatan keputusan maksimal 1000 karakter.',
        ];
    }
}

