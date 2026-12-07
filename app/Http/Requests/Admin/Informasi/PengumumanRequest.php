<?php

namespace App\Http\Requests\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Informasi\Pengumuman;
use App\Support\HtmlSanitizer;
use App\Support\Sqid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PengumumanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawJudul = $this->input('judul');
        $rawIsi = $this->input('isi');
        $normalizedIsi = $rawIsi;

        if (is_string($rawIsi)) {
            $sanitizedIsi = HtmlSanitizer::sanitize($rawIsi);
            $normalizedIsi = HtmlSanitizer::extractPlainText($sanitizedIsi) === ''
                ? ''
                : $sanitizedIsi;
        }

        $rawSekolah = trim((string) $this->input('akademik_master_sekolah_id', ''));
        $decodedSekolahId = null;
        if ($rawSekolah !== '') {
            $decodedSekolahId = ctype_digit($rawSekolah) && (int) $rawSekolah > 0
                ? (int) $rawSekolah
                : Sqid::decodeFor(Sekolah::class, $rawSekolah);
        }

        $rawUnit = trim((string) $this->input('unit', ''));
        $unit = $rawUnit === '' ? 'Semua Unit' : $rawUnit;
        if (strcasecmp($unit, 'Semua Unit') === 0 && $decodedSekolahId === null) {
            $unit = 'Semua Unit';
        } elseif ($decodedSekolahId !== null) {
            try {
                $sekolah = Sekolah::query()->select(['id', 'jenjang_kelas'])->find($decodedSekolahId);
                if ($sekolah instanceof Sekolah) {
                    $unit = strtoupper(trim((string) $sekolah->jenjang_kelas));
                }
            } catch (\Throwable) {
            }
        } elseif ($rawUnit !== '') {
            $unit = strtoupper($rawUnit);
        }

        $this->merge([
            'akademik_master_sekolah_id' => $decodedSekolahId,
            'unit' => $unit,
            'judul' => is_string($rawJudul)
                ? trim((string) preg_replace('/\s+/u', ' ', $rawJudul))
                : $rawJudul,
            'isi' => $normalizedIsi,
            // Aplikasi akademik khusus mengelola pengumuman bertipe siswa.
            'jenis' => Pengumuman::JENIS_SISWA,
            'send_wa_broadcast' => $this->boolean('send_wa_broadcast'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'akademik_master_tahun_ajaran_id' => [
                'required',
                'integer',
                Rule::exists('akademik_master_tahun_ajaran', 'id'),
            ],
            'akademik_master_sekolah_id' => [
                'nullable',
                'integer',
                Rule::exists('akademik_master_sekolah', 'id'),
            ],
            'unit' => [
                'required',
                'string',
                'max:100',
                Rule::in(Pengumuman::UNIT_OPTIONS),
            ],
            'judul' => [
                'required',
                'string',
                'max:255',
            ],
            'isi' => [
                'required',
                'string',
            ],
            'jenis' => [
                'required',
                'string',
                Rule::in([Pengumuman::JENIS_SISWA]),
            ],
            'send_wa_broadcast' => [
                'boolean',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'akademik_master_tahun_ajaran_id' => 'Tahun Ajaran',
            'akademik_master_sekolah_id' => 'Unit Sekolah',
            'unit' => 'Unit',
            'judul' => 'Judul Pengumuman',
            'isi' => 'Isi Pengumuman',
            'jenis' => 'Jenis Pengumuman',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'akademik_master_tahun_ajaran_id.required' => 'Tahun ajaran wajib dipilih.',
            'akademik_master_tahun_ajaran_id.integer' => 'Tahun ajaran tidak valid.',
            'akademik_master_tahun_ajaran_id.exists' => 'Tahun ajaran yang dipilih tidak ditemukan.',
            'judul.required' => 'Judul pengumuman wajib diisi.',
            'judul.max' => 'Judul pengumuman maksimal 255 karakter.',
            'isi.required' => 'Isi pengumuman wajib diisi.',
            'jenis.required' => 'Jenis pengumuman wajib diisi.',
            'jenis.in' => 'Jenis pengumuman pada aplikasi akademik hanya diperbolehkan untuk siswa.',
        ];
    }
}
