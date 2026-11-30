<?php

namespace App\Http\Requests\Admin\DataMaster;

use App\Models\Admin\DataMaster\Sekolah;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SekolahRequest extends FormRequest
{
    /**
     * Menentukan apakah user berwenang mengirim request ini.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Menormalisasi input jenjang dan membersihkan spasi kolom teks.
     */
    protected function prepareForValidation(): void
    {
        $nullableStrings = [
            'nama_yayasan',
            'npsn',
            'nss',
            'rt',
            'rw',
            'kelurahan',
            'kecamatan',
            'kabupaten',
            'provinsi',
            'kode_pos',
            'telepon',
            'email',
            'website',
        ];

        $jenjangKelas = strtoupper(trim((string) $this->input('jenjang_kelas', '')));
        $rawKodeUnit = strtoupper(trim((string) $this->input('kode_unit', '')));
        $normalizedKodeUnit = preg_replace('/[^A-Z0-9_-]+/', '-', $rawKodeUnit !== '' ? $rawKodeUnit : $jenjangKelas) ?? '';
        $normalizedKodeUnit = trim($normalizedKodeUnit, '-');
        if ($normalizedKodeUnit === '' && $jenjangKelas !== '') {
            $normalizedKodeUnit = $jenjangKelas;
        }

        $rawUrutan = $this->input('urutan');
        $urutan = is_numeric($rawUrutan) && (int) $rawUrutan > 0
            ? (int) $rawUrutan
            : Sekolah::resolveDefaultOrder($jenjangKelas);

        $normalized = [
            'kode_unit' => $normalizedKodeUnit,
            'urutan' => $urutan,
            'jenjang_kelas' => $jenjangKelas,
            'nama_sekolah' => trim((string) $this->input('nama_sekolah', '')),
            'alamat' => trim((string) $this->input('alamat', '')),
            'status' => $this->boolean('status', true),
        ];

        foreach ($nullableStrings as $field) {
            $value = trim((string) $this->input($field, ''));
            $normalized[$field] = $value !== '' ? $value : null;
        }

        $this->merge($normalized);
    }

    /**
     * Aturan validasi data master identitas sekolah.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $sekolah = $this->route('sekolah');

        return [
            'kode_unit' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('akademik_master_sekolah', 'kode_unit')->ignore($sekolah),
            ],
            'urutan' => ['nullable', 'integer', 'min:1', 'max:999'],
            'jenjang_kelas' => [
                'required',
                'string',
                'max:20',
            ],
            'nama_yayasan' => ['nullable', 'string', 'max:150'],
            'nama_sekolah' => ['required', 'string', 'max:150'],
            'npsn' => ['nullable', 'string', 'max:30'],
            'nss' => ['nullable', 'string', 'max:30'],
            'alamat' => ['required', 'string', 'max:1000'],
            'rt' => ['nullable', 'string', 'max:10'],
            'rw' => ['nullable', 'string', 'max:10'],
            'kelurahan' => ['nullable', 'string', 'max:100'],
            'kecamatan' => ['nullable', 'string', 'max:100'],
            'kabupaten' => ['nullable', 'string', 'max:100'],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'kode_pos' => ['nullable', 'string', 'max:20'],
            'telepon' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Pesan validasi kustom dalam Bahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode_unit.required' => 'Kode unit sekolah wajib diisi.',
            'kode_unit.regex' => 'Kode unit hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'kode_unit.unique' => 'Kode unit sekolah tersebut sudah terdaftar.',
            'urutan.integer' => 'Urutan unit harus berupa angka.',
            'jenjang_kelas.required' => 'Jenjang sekolah wajib dipilih.',
            'nama_sekolah.required' => 'Nama resmi sekolah wajib diisi.',
            'nama_sekolah.max' => 'Nama sekolah maksimal 150 karakter.',
            'alamat.required' => 'Alamat sekolah wajib diisi.',
            'email.email' => 'Format email sekolah tidak valid.',
        ];
    }
}
