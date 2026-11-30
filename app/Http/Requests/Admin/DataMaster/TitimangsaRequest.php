<?php

namespace App\Http\Requests\Admin\DataMaster;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Support\Sqid;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TitimangsaRequest extends FormRequest
{
    /**
     * Menentukan apakah user berwenang mengirim request ini.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Menormalisasi input jenjang, tingkatan (default '*'), dan kolom opsional sebelum validasi.
     */
    protected function prepareForValidation(): void
    {
        $tingkatanScope = trim((string) $this->input('tingkatan_scope', ''));
        $rawTingkatan = trim((string) $this->input('tingkatan_kelas', ''));

        if ($tingkatanScope === 'semua' || $rawTingkatan === '') {
            $normalizedTingkatan = Titimangsa::TINGKATAN_SEMUA;
        } else {
            $normalizedTingkatan = $rawTingkatan;
        }

        $rawSekolah = trim((string) $this->input('akademik_master_sekolah_id', ''));
        $decodedSekolahId = null;
        if ($rawSekolah !== '') {
            $decodedSekolahId = ctype_digit($rawSekolah) && (int) $rawSekolah > 0
                ? (int) $rawSekolah
                : Sqid::decodeFor(Sekolah::class, $rawSekolah);
        }

        $jenjang = strtoupper(trim((string) $this->input('jenjang_kelas', '')));
        if ($decodedSekolahId !== null && $jenjang === '') {
            try {
                $matchedSekolah = Sekolah::query()->select(['id', 'jenjang_kelas'])->find($decodedSekolahId);
                if ($matchedSekolah instanceof Sekolah) {
                    $jenjang = strtoupper(trim((string) $matchedSekolah->jenjang_kelas));
                }
            } catch (\Throwable) {
            }
        }

        $nipy = trim((string) $this->input('kepala_sekolah_nipy', ''));
        $snapshot = trim((string) $this->input('nama_kepala_sekolah_snapshot', ''));

        $this->merge([
            'akademik_master_sekolah_id' => $decodedSekolahId,
            'jenjang_kelas' => $jenjang,
            'tingkatan_kelas' => $normalizedTingkatan,
            'periode' => strtolower(trim((string) $this->input('periode', ''))),
            'tempat' => trim((string) $this->input('tempat', '')),
            'kepala_sekolah_nipy' => $nipy !== '' ? $nipy : null,
            'nama_kepala_sekolah_snapshot' => $snapshot !== '' ? $snapshot : null,
            'jabatan_kepala_sekolah' => trim((string) $this->input('jabatan_kepala_sekolah', '')) ?: Titimangsa::DEFAULT_JABATAN,
            'status' => $this->boolean('status', true),
        ]);
    }

    /**
     * Aturan validasi data master titimangsa & pejabat penandatangan rapor.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $titimangsa = $this->route('titimangsa');
        $sekolahId = $this->input('akademik_master_sekolah_id');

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
            'jenjang_kelas' => [
                'required',
                'string',
                'max:20',
            ],
            'tingkatan_kelas' => [
                'required',
                'string',
                'max:20',
            ],
            'periode' => [
                'required',
                'string',
                Rule::in(array_keys(Titimangsa::PERIODE_OPTIONS)),
                Rule::unique('akademik_master_titimangsa', 'periode')
                    ->where(fn ($query) => $query
                        ->where('akademik_master_tahun_ajaran_id', $this->input('akademik_master_tahun_ajaran_id'))
                        ->when(
                            is_numeric($sekolahId) && (int) $sekolahId > 0,
                            fn ($q) => $q->where('akademik_master_sekolah_id', (int) $sekolahId),
                            fn ($q) => $q->whereNull('akademik_master_sekolah_id')->where('jenjang_kelas', $this->input('jenjang_kelas'))
                        )
                        ->where('tingkatan_kelas', $this->input('tingkatan_kelas'))
                    )
                    ->ignore($titimangsa),
            ],
            'tempat' => [
                'required',
                'string',
                'max:100',
            ],
            'tanggal_titimangsa' => [
                'required',
                'date',
            ],
            'kepala_sekolah_nipy' => [
                'nullable',
                'string',
                'max:255',
                'exists:kepegawaian_master_karyawan,nipy',
            ],
            'nama_kepala_sekolah_snapshot' => [
                'nullable',
                'string',
                'max:150',
                'required_without:kepala_sekolah_nipy',
            ],
            'jabatan_kepala_sekolah' => [
                'required',
                'string',
                'max:100',
            ],
            'status' => [
                'nullable',
                'boolean',
            ],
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
            'akademik_master_tahun_ajaran_id.required' => 'Tahun Ajaran wajib dipilih.',
            'akademik_master_tahun_ajaran_id.exists' => 'Tahun Ajaran yang dipilih tidak valid.',
            'jenjang_kelas.required' => 'Jenjang kelas wajib dipilih.',
            'jenjang_kelas.max' => 'Jenjang kelas maksimal 20 karakter.',
            'tingkatan_kelas.required' => 'Cakupan tingkatan kelas wajib diisi.',
            'tingkatan_kelas.max' => 'Tingkatan kelas maksimal 20 karakter.',
            'periode.required' => 'Periode rapor wajib dipilih.',
            'periode.in' => 'Periode rapor harus Mid Semester atau Semester.',
            'periode.unique' => 'Pengaturan titimangsa untuk kombinasi Tahun Ajaran, Jenjang, Tingkatan, dan Periode ini sudah ada.',
            'tempat.required' => 'Kota / tempat terbit titimangsa wajib diisi.',
            'tempat.max' => 'Kota / tempat terbit maksimal 100 karakter.',
            'tanggal_titimangsa.required' => 'Tanggal titimangsa wajib diisi.',
            'tanggal_titimangsa.date' => 'Format tanggal titimangsa tidak valid.',
            'kepala_sekolah_nipy.exists' => 'Kepala Sekolah yang dipilih tidak ditemukan dalam data karyawan.',
            'nama_kepala_sekolah_snapshot.required_without' => 'Pilih Kepala Sekolah dari data karyawan atau isi nama penandatangan secara manual.',
            'nama_kepala_sekolah_snapshot.max' => 'Nama Kepala Sekolah maksimal 150 karakter.',
            'jabatan_kepala_sekolah.required' => 'Jabatan penandatangan wajib diisi.',
            'jabatan_kepala_sekolah.max' => 'Jabatan penandatangan maksimal 100 karakter.',
        ];
    }
}
