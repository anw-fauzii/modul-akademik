<?php

namespace App\Http\Requests\Kbm;

use App\Models\Admin\Kbm\JurnalMengajar;
use App\Models\Admin\Kbm\JurnalMengajarPresensi;
use App\Services\Kbm\JurnalMengajarService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JurnalMengajarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [
            'akademik_master_tahun_ajaran_id' => $this->trimValue($this->input('akademik_master_tahun_ajaran_id')),
            'akademik_master_kelas_id' => $this->trimValue($this->input('akademik_master_kelas_id')),
            'akademik_pelajaran_jadwal_pelajaran_id' => $this->normalizeNullableString($this->input('akademik_pelajaran_jadwal_pelajaran_id')),
            'akademik_pelajaran_mata_pelajaran_id' => $this->normalizeNullableString($this->input('akademik_pelajaran_mata_pelajaran_id')),
            'kegiatan_label' => $this->normalizeNullableString($this->input('kegiatan_label')),
            'guru_jadwal_nipy' => $this->normalizeNullableString($this->input('guru_jadwal_nipy')),
            'pengajar_nipy' => $this->normalizeNullableString($this->input('pengajar_nipy')),
            'tanggal' => $this->trimValue($this->input('tanggal')),
            'jam_mulai_ke' => $this->trimValue($this->input('jam_mulai_ke')),
            'jam_selesai_ke' => $this->trimValue($this->input('jam_selesai_ke')),
            'status_kbm' => $this->trimValue($this->input('status_kbm') ?: JurnalMengajar::STATUS_TERLAKSANA),
            'is_guru_terlambat' => filter_var($this->input('is_guru_terlambat', false), FILTER_VALIDATE_BOOLEAN),
            'jam_masuk_guru' => $this->normalizeNullableString($this->input('jam_masuk_guru')),
            'keterlambatan_guru_menit' => max(0, (int) ($this->input('keterlambatan_guru_menit') ?? 0)),
            'keterangan_keterlambatan_guru' => $this->normalizeNullableString($this->input('keterangan_keterlambatan_guru')),
            'ringkasan_materi' => is_string($this->input('ringkasan_materi')) ? trim($this->input('ringkasan_materi')) : '',
            'tugas_pr' => $this->normalizeNullableString($this->input('tugas_pr')),
            'catatan_kbm' => $this->normalizeNullableString($this->input('catatan_kbm')),
        ];

        $this->merge($normalized);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'akademik_master_tahun_ajaran_id' => ['required', 'integer', Rule::exists('akademik_master_tahun_ajaran', 'id')],
            'akademik_master_kelas_id' => ['required', 'integer', Rule::exists('akademik_master_kelas', 'id')],
            'akademik_pelajaran_jadwal_pelajaran_id' => ['nullable', 'integer', Rule::exists('akademik_pelajaran_jadwal_pelajaran', 'id')],
            'akademik_pelajaran_mata_pelajaran_id' => ['nullable', 'integer', Rule::exists('akademik_pelajaran_mata_pelajaran', 'id')],
            'kegiatan_label' => [
                Rule::requiredIf(fn (): bool => blank($this->input('akademik_pelajaran_mata_pelajaran_id'))),
                'nullable',
                'string',
                'max:150',
            ],
            'guru_jadwal_nipy' => ['nullable', 'string', 'max:100', Rule::exists('kepegawaian_master_karyawan', 'nipy')],
            'pengajar_nipy' => [
                Rule::requiredIf(fn (): bool => $this->input('status_kbm') === JurnalMengajar::STATUS_INVAL),
                'nullable',
                'string',
                'max:100',
                Rule::exists('kepegawaian_master_karyawan', 'nipy'),
            ],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jam_mulai_ke' => ['required', 'integer', 'min:1', 'max:30'],
            'jam_selesai_ke' => ['required', 'integer', 'min:1', 'max:30'],
            'status_kbm' => ['required', 'string', Rule::in(array_keys(JurnalMengajar::STATUS_OPTIONS))],
            'is_guru_terlambat' => ['required', 'boolean'],
            'jam_masuk_guru' => ['nullable', 'date_format:H:i'],
            'keterlambatan_guru_menit' => ['nullable', 'integer', 'min:0', 'max:480'],
            'keterangan_keterlambatan_guru' => ['nullable', 'string', 'max:500'],
            'ringkasan_materi' => ['required', 'string', 'max:2000'],
            'tugas_pr' => ['nullable', 'string', 'max:1500'],
            'catatan_kbm' => ['nullable', 'string', 'max:1500'],
            'tujuan_pembelajaran_ids' => ['nullable', 'array'],
            'tujuan_pembelajaran_ids.*' => ['integer', Rule::exists('akademik_pelajaran_tujuan_pembelajaran', 'id')],
            'presensi_sesi' => ['nullable', 'array'],
            'presensi_sesi.*.status_sesi' => ['nullable', 'string', Rule::in(array_keys(JurnalMengajarPresensi::STATUS_SESI_OPTIONS))],
            'presensi_sesi.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $existing = $this->route('jurnal_mengajar');
                $existingModel = $existing instanceof JurnalMengajar ? $existing : null;

                app(JurnalMengajarService::class)->validateBusinessRules(
                    $validator,
                    $this->only([
                        'akademik_master_tahun_ajaran_id',
                        'akademik_master_kelas_id',
                        'tanggal',
                        'jam_mulai_ke',
                        'jam_selesai_ke',
                        'status_kbm',
                        'is_guru_terlambat',
                        'jam_masuk_guru',
                        'keterlambatan_guru_menit',
                        'keterangan_keterlambatan_guru',
                    ]),
                    $existingModel,
                    $this->user()
                );
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'akademik_master_tahun_ajaran_id.required' => 'Tahun ajaran wajib dipilih.',
            'akademik_master_kelas_id.required' => 'Kelas wajib dipilih.',
            'kegiatan_label.required' => 'Nama kegiatan wajib diisi bila tidak memilih mata pelajaran.',
            'pengajar_nipy.required' => 'Guru pengganti (inval) wajib dipilih saat status KBM adalah Inval.',
            'tanggal.required' => 'Tanggal KBM wajib diisi.',
            'tanggal.date_format' => 'Format tanggal KBM harus YYYY-MM-DD.',
            'jam_mulai_ke.required' => 'Jam mulai wajib dipilih.',
            'jam_selesai_ke.required' => 'Jam selesai wajib dipilih.',
            'status_kbm.in' => 'Status pelaksanaan KBM tidak valid.',
            'jam_masuk_guru.date_format' => 'Format jam masuk aktual harus HH:MM (contoh 08:47).',
            'ringkasan_materi.required' => 'Ringkasan materi / aktivitas KBM wajib diisi.',
            'ringkasan_materi.max' => 'Ringkasan materi maksimal 2000 karakter.',
        ];
    }

    private function trimValue(mixed $value): mixed
    {
        return is_string($value) ? trim($value) : $value;
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{2}:\d{2}):\d{2}$/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return $trimmed;
    }
}
