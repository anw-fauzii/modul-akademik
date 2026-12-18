<?php

namespace App\Http\Requests\Admin\DataMaster;

use App\Models\Admin\DataMaster\Angkatan;
use App\Models\Admin\DataMaster\Sekolah;
use App\Support\Sqid;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AngkatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawSekolah = trim((string) $this->input('akademik_master_sekolah_id', ''));
        $decodedSekolahId = null;
        if ($rawSekolah !== '') {
            $decodedSekolahId = ctype_digit($rawSekolah) && (int) $rawSekolah > 0
                ? (int) $rawSekolah
                : Sqid::decodeFor(Sekolah::class, $rawSekolah);
        }

        $tahunMasukRaw = trim((string) $this->input('tahun_masuk', ''));
        $tahunMasuk = is_numeric($tahunMasukRaw) ? (int) $tahunMasukRaw : null;

        $kode = trim((string) $this->input('kode_angkatan', ''));
        $nama = trim((string) $this->input('nama_angkatan', ''));
        if ($nama === '' && $tahunMasuk !== null) {
            $nama = "Angkatan {$tahunMasuk}";
        }

        $keterangan = trim((string) $this->input('keterangan', ''));

        $this->merge([
            'akademik_master_sekolah_id' => $decodedSekolahId,
            'tahun_masuk' => $tahunMasuk,
            'kode_angkatan' => $kode !== '' ? strtoupper($kode) : null,
            'nama_angkatan' => $nama,
            'status' => $this->boolean('status', true),
            'keterangan' => $keterangan !== '' ? $keterangan : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Angkatan|null $angkatan */
        $angkatan = $this->route('angkatan');
        $sekolahId = $this->input('akademik_master_sekolah_id');

        return [
            'akademik_master_sekolah_id' => [
                'nullable',
                'integer',
                'exists:akademik_master_sekolah,id',
            ],
            'tahun_masuk' => [
                'required',
                'integer',
                'min:1990',
                'max:2100',
                Rule::unique('akademik_master_angkatan', 'tahun_masuk')
                    ->where(static fn ($query) => $query->where('akademik_master_sekolah_id', $sekolahId))
                    ->ignore($angkatan?->id),
            ],
            'kode_angkatan' => ['nullable', 'string', 'max:30'],
            'nama_angkatan' => ['required', 'string', 'max:100'],
            'status' => ['required', 'boolean'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'akademik_master_sekolah_id.exists' => 'Unit sekolah yang dipilih tidak valid.',
            'tahun_masuk.required' => 'Tahun masuk angkatan wajib diisi.',
            'tahun_masuk.integer' => 'Tahun masuk harus berupa angka tahun.',
            'tahun_masuk.min' => 'Tahun masuk minimal 1990.',
            'tahun_masuk.max' => 'Tahun masuk maksimal 2100.',
            'tahun_masuk.unique' => 'Tahun masuk tersebut sudah terdaftar pada unit sekolah ini.',
            'kode_angkatan.max' => 'Kode angkatan maksimal 30 karakter.',
            'nama_angkatan.required' => 'Nama angkatan wajib diisi.',
            'nama_angkatan.max' => 'Nama angkatan maksimal 100 karakter.',
        ];
    }
}
