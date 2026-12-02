<?php

namespace App\Http\Requests\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Support\Sqid;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KalenderAkademikRequest extends FormRequest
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

        $rawUnit = trim((string) $this->input('unit', ''));
        $unit = $rawUnit;
        if (strcasecmp($rawUnit, 'Semua Unit') === 0) {
            $unit = 'Semua Unit';
            $decodedSekolahId = null;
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

        $tanggalMulai = trim((string) $this->input('tanggal_mulai', ''));
        $tanggalSelesai = trim((string) $this->input('tanggal_selesai', ''));
        if ($tanggalSelesai === '' && $tanggalMulai !== '') {
            $tanggalSelesai = $tanggalMulai;
        }

        $rawJam = trim((string) $this->input('jam', ''));
        if (preg_match('/^(\d{2}:\d{2}):\d{2}$/', $rawJam, $matches) === 1) {
            $rawJam = $matches[1];
        }

        $kategori = trim((string) $this->input('kategori', KalenderAkademik::KATEGORI_KEGIATAN));
        $defaultLibur = (KalenderAkademik::KATEGORI_META[$kategori]['default_libur'] ?? false);

        $isHariLibur = $this->has('is_hari_libur')
            ? filter_var($this->input('is_hari_libur'), FILTER_VALIDATE_BOOLEAN)
            : $defaultLibur;

        $this->merge([
            'akademik_master_sekolah_id' => $decodedSekolahId,
            'unit' => $unit !== '' ? $unit : 'Semua Unit',
            'judul' => trim((string) $this->input('judul', '')),
            'kategori' => $kategori,
            'tanggal_mulai' => $tanggalMulai,
            'tanggal_selesai' => $tanggalSelesai,
            'jam' => $rawJam !== '' ? $rawJam : null,
            'is_hari_libur' => $isHariLibur,
            'keterangan' => ($ket = trim((string) $this->input('keterangan', ''))) !== '' ? $ket : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'akademik_master_tahun_ajaran_id' => [
                'required',
                'integer',
                'exists:akademik_master_tahun_ajaran,id',
            ],
            'akademik_master_sekolah_id' => [
                'nullable',
                'integer',
                'exists:akademik_master_sekolah,id',
            ],
            'unit' => [
                'required',
                'string',
                'max:50',
            ],
            'judul' => [
                'required',
                'string',
                'max:180',
            ],
            'kategori' => [
                'required',
                Rule::in(array_keys(KalenderAkademik::KATEGORI_META)),
            ],
            'tanggal_mulai' => [
                'required',
                'date_format:Y-m-d',
            ],
            'tanggal_selesai' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:tanggal_mulai',
            ],
            'jam' => [
                'nullable',
                'date_format:H:i',
            ],
            'is_hari_libur' => [
                'required',
                'boolean',
            ],
            'keterangan' => [
                'nullable',
                'string',
                'max:1000',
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
            'akademik_master_sekolah_id' => 'Sekolah / Unit',
            'unit' => 'Unit',
            'judul' => 'Judul Kegiatan / Libur',
            'kategori' => 'Kategori',
            'tanggal_mulai' => 'Tanggal Mulai',
            'tanggal_selesai' => 'Tanggal Selesai',
            'jam' => 'Jam Pelaksanaan',
            'is_hari_libur' => 'Status Hari Libur',
            'keterangan' => 'Keterangan',
        ];
    }
}
