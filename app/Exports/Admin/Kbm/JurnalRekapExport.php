<?php

namespace App\Exports\Admin\Kbm;

use App\Exports\Admin\Presensi\Concerns\FormatsPresensiExportSheet;
use App\Exports\Admin\Presensi\Sheets\PresensiSummaryTableSheet;
use App\Models\Admin\Kbm\JurnalMengajar;
use App\Models\Admin\Kbm\JurnalMengajarPresensi;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

class JurnalRekapExport implements Export, WithMultipleSheets, WithStrictNullComparison
{
    use FormatsPresensiExportSheet;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly array $payload
    ) {}

    /**
     * @return list<PresensiSummaryTableSheet>
     */
    public function sheets(): array
    {
        $selectedKelas = $this->payload['selectedKelas'] ?? null;
        $sekolah = $this->payload['sekolah'] ?? null;
        $selectedTa = $this->payload['selectedTahunAjaran'] ?? null;
        $periodLabel = (string) ($this->payload['periodLabel'] ?? 'Rekap Semester');
        $peran = (string) ($this->payload['peranDiKelas'] ?? 'Admin SD');
        $summary = $this->payload['summary'] ?? [];
        $rekap = $this->payload['rekapSemester'] ?? [];

        $namaSekolah = $sekolah?->nama_sekolah ?: 'SD Prima Insani';
        $taLabel = $selectedTa?->full_label ?? '-';
        $scopeLabel = $selectedKelas ? 'Kelas '.$selectedKelas->nama_kelas : "Seluruh Kelas SD ({$peran})";

        $commonMeta = [
            ['Unit / Sekolah', ": {$namaSekolah}", '', 'Tahun Ajaran', ": {$taLabel}"],
            ['Cakupan Data', ": {$scopeLabel}", '', 'Periode Rekap', ": {$periodLabel}"],
        ];

        $teacherRows = $rekap['teacherRows'] ?? new Collection;
        $mapelTpRows = $rekap['mapelTpRows'] ?? new Collection;
        $studentEventRows = $rekap['studentEventRows'] ?? new Collection;
        $jurnalList = $this->payload['jurnalList'] ?? new Collection;
        $totals = $rekap['totals'] ?? [];

        $sheets = [];

        // Sheet 1: Rekap Pelaksanaan & Keterlambatan Guru
        $teacherFormatted = [];
        $sumMengajarSesi = 0;
        $sumMengajarJp = 0;
        $sumTerlaksana = 0;
        $sumInval = 0;
        $sumTugas = 0;
        $sumBatal = 0;
        $sumTepat = 0;
        $sumTelatCount = 0;
        $sumTelatMenit = 0;

        foreach ($teacherRows as $idx => $tRow) {
            $ketList = $tRow['keterangan_telat_list'] ?? [];
            $mengajarSesi = (int) ($tRow['mengajar_sesi'] ?? $tRow['total_sesi'] ?? 0);
            $mengajarJp = (int) ($tRow['mengajar_jp'] ?? $tRow['total_jp'] ?? 0);
            $kelasCount = (int) ($tRow['kelas_count'] ?? count($tRow['kelas_list'] ?? []));
            $hariCount = (int) ($tRow['hari_count'] ?? 0);
            $terlaksana = (int) ($tRow['terlaksana'] ?? 0);
            $inval = (int) ($tRow['inval'] ?? 0);
            $tugas = (int) ($tRow['tugas_mandiri'] ?? 0);
            $batal = (int) ($tRow['dibatalkan'] ?? 0);
            $tepat = (int) ($tRow['tepat_waktu'] ?? 0);
            $telatCount = (int) ($tRow['terlambat_count'] ?? 0);
            $telatMenit = (int) ($tRow['total_telat_menit'] ?? 0);

            $sumMengajarSesi += $mengajarSesi;
            $sumMengajarJp += $mengajarJp;
            $sumTerlaksana += $terlaksana;
            $sumInval += $inval;
            $sumTugas += $tugas;
            $sumBatal += $batal;
            $sumTepat += $tepat;
            $sumTelatCount += $telatCount;
            $sumTelatMenit += $telatMenit;

            $teacherFormatted[] = [
                $idx + 1,
                (string) ($tRow['nipy'] ?? '-'),
                (string) ($tRow['nama_guru'] ?? '-'),
                $mengajarSesi,
                $mengajarJp,
                $kelasCount,
                $hariCount,
                implode(', ', $tRow['kelas_list'] ?? []) ?: '-',
                $terlaksana,
                $inval,
                $tugas,
                $batal,
                $tepat,
                $telatCount,
                $telatMenit,
                $ketList !== [] ? implode(' | ', $ketList) : '-',
            ];
        }

        $sheets[] = new PresensiSummaryTableSheet(
            sheetTitle: 'Rekap Guru',
            headingTitle: 'REKAP SEMESTER JURNAL KBM (SD) - REALISASI MENGAJAR & KETERLAMBATAN GURU',
            metaRows: $commonMeta,
            headers: [
                'No',
                'NIPY',
                'Nama Guru',
                'Mengajar (Sesi)',
                'JP',
                'Kelas',
                'Hari',
                'Kelas Diajar',
                'Normal',
                'Inval',
                'Tugas Mandiri',
                'Dibatalkan',
                'Tepat Waktu',
                'Terlambat (x)',
                'Telat (Menit)',
                'Keterangan Keterlambatan',
            ],
            dataRows: $teacherFormatted,
            footerRow: [
                'Total Keseluruhan',
                '',
                count($teacherFormatted).' Guru',
                $sumMengajarSesi,
                $sumMengajarJp,
                '',
                '',
                '-',
                $sumTerlaksana,
                $sumInval,
                $sumTugas,
                $sumBatal,
                $sumTepat,
                $sumTelatCount,
                $sumTelatMenit,
                '',
            ],
            emptyMessage: 'Belum ada data pelaksanaan guru pada periode ini.',
            freezePane: 'D6'
        );

        // Sheet 2: Progres Mapel & Tujuan Pembelajaran (TP)
        $mapelFormatted = [];
        foreach ($mapelTpRows as $idx => $mRow) {
            $masterCount = (int) ($mRow['master_tp_count'] ?? 0);
            $coveredCount = (int) ($mRow['covered_tp_count'] ?? 0);
            $pct = $mRow['progress_tp_pct'];

            $mapelFormatted[] = [
                $idx + 1,
                (string) ($mRow['kelas_nama'] ?? '-'),
                (string) ($mRow['tingkatan_kelas'] ?? '-'),
                (string) ($mRow['mapel_nama'] ?? '-'),
                (int) ($mRow['total_pertemuan'] ?? 0),
                (int) ($mRow['total_jp'] ?? 0),
                ! empty($mRow['is_non_mapel']) ? '-' : $coveredCount,
                ! empty($mRow['is_non_mapel']) ? '-' : $masterCount,
                $pct !== null ? $pct : '-',
                implode(', ', $mRow['covered_tp_codes'] ?? []) ?: '-',
                implode(', ', $mRow['uncovered_tp_codes'] ?? []) ?: '-',
            ];
        }

        $sheets[] = new PresensiSummaryTableSheet(
            sheetTitle: 'Progres Mapel & TP',
            headingTitle: 'REKAP SEMESTER JURNAL KBM (SD) - REALISASI & PROGRES TP',
            metaRows: $commonMeta,
            headers: [
                'No',
                'Kelas',
                'Tingkat',
                'Mata Pelajaran / Kegiatan',
                'Jml Pertemuan',
                'Total JP',
                'TP Terajarkan',
                'Total Master TP',
                '% Progres TP',
                'TP Sudah Diajarkan',
                'TP Belum Diajarkan',
            ],
            dataRows: $mapelFormatted,
            footerRow: [
                'Total',
                '',
                '',
                count($mapelFormatted).' Kelompok',
                (int) ($totals['sesi'] ?? 0),
                (int) ($totals['jp'] ?? 0),
                (int) ($totals['covered_tp'] ?? 0),
                (int) ($totals['master_tp'] ?? 0),
                $totals['progress_pct'] ?? '-',
                '',
                '',
            ],
            emptyMessage: 'Belum ada data progres mapel dan TP pada periode ini.',
            freezePane: 'E6'
        );

        // Sheet 3: Rekap Kejadian Siswa Saat KBM
        $studentFormatted = [];
        foreach ($studentEventRows as $idx => $sRow) {
            $studentFormatted[] = [
                $idx + 1,
                (string) ($sRow['nis'] ?? '-'),
                (string) ($sRow['nama_lengkap'] ?? '-'),
                (string) ($sRow['kelas_nama'] ?? '-'),
                (int) ($sRow['sakit_sesi'] ?? 0),
                (int) ($sRow['izin_pulang'] ?? 0),
                (int) ($sRow['izin_kegiatan'] ?? 0),
                (int) ($sRow['alpa_sesi'] ?? 0),
                (int) ($sRow['total_kejadian'] ?? 0),
                trim((string) ($sRow['latest_tanggal'] ?? '').' - '.(string) ($sRow['latest_detail'] ?? '-')),
            ];
        }

        $sheets[] = new PresensiSummaryTableSheet(
            sheetTitle: 'Kejadian Siswa KBM',
            headingTitle: 'REKAP KEJADIAN KEHADIRAN SISWA SAAT JAM KBM (IZIN PULANG / SAKIT SESI)',
            metaRows: $commonMeta,
            headers: [
                'No',
                'NIS',
                'Nama Siswa',
                'Kelas',
                'Sakit Saat KBM',
                'Izin Pulang',
                'Dispensasi',
                'Alpa Sesi',
                'Total Kejadian',
                'Kejadian Terakhir & Keterangan',
            ],
            dataRows: $studentFormatted,
            footerRow: [
                'Total',
                '',
                count($studentFormatted).' Siswa Tercatat',
                '',
                (int) ($summary['sakit_sesi'] ?? 0),
                (int) ($summary['izin_pulang'] ?? 0),
                (int) ($summary['izin_kegiatan'] ?? 0),
                (int) ($summary['alpa_sesi'] ?? 0),
                (int) ($summary['kejadian_siswa'] ?? 0),
                '',
            ],
            emptyMessage: 'Tidak ada siswa dengan kejadian khusus (izin pulang / sakit saat KBM) pada periode ini.',
            freezePane: 'D6'
        );

        // Sheet 4: Log Detail Jurnal KBM
        $logFormatted = [];
        foreach ($jurnalList as $idx => $jurnal) {
            /** @var JurnalMengajar $jurnal */
            $kls = $jurnal->relationLoaded('kelas') ? $jurnal->kelas : null;
            $pengajar = $jurnal->relationLoaded('pengajar') ? $jurnal->pengajar : null;
            $guruJadwal = $jurnal->relationLoaded('guruJadwal') ? $jurnal->guruJadwal : null;
            $tps = $jurnal->relationLoaded('tujuanPembelajaran') ? $jurnal->tujuanPembelajaran : new Collection;
            $presensi = $jurnal->relationLoaded('presensiSesi') ? $jurnal->presensiSesi : new Collection;

            $tpText = $tps->pluck('kode_tp')->filter()->implode(', ');
            $presensiText = $presensi->map(static function (JurnalMengajarPresensi $ps): string {
                $stu = ($ps->relationLoaded('anggotaKelas') && $ps->anggotaKelas?->relationLoaded('siswa'))
                    ? $ps->anggotaKelas->siswa?->nama_lengkap
                    : 'Siswa';
                $ket = filled($ps->keterangan) ? " ({$ps->keterangan})" : '';

                return "{$stu}: {$ps->status_sesi_label}{$ket}";
            })->implode(' | ');

            $logFormatted[] = [
                $idx + 1,
                $jurnal->tanggal_formatted,
                $jurnal->hari_label,
                $kls?->nama_kelas ?? '-',
                $jurnal->rentang_jam_label,
                (int) $jurnal->jumlah_jp,
                $jurnal->judul_tampil,
                $jurnal->status_kbm_label,
                $pengajar?->nama_gelar ?? ($jurnal->pengajar_nipy ?: '-'),
                $guruJadwal?->nama_gelar ?? ($jurnal->guru_jadwal_nipy ?: '-'),
                $jurnal->is_guru_terlambat ? 'Terlambat' : 'Tepat Waktu',
                (int) $jurnal->keterlambatan_guru_menit,
                (string) ($jurnal->keterangan_keterlambatan_guru ?? '-'),
                $tpText !== '' ? $tpText : '-',
                $jurnal->ringkasan_materi,
                (string) ($jurnal->tugas_pr ?? '-'),
                $presensiText !== '' ? $presensiText : '-',
            ];
        }

        $sheets[] = new PresensiSummaryTableSheet(
            sheetTitle: 'Log Detail Jurnal',
            headingTitle: 'LOG DETAIL JURNAL MENGAJAR KBM (SD)',
            metaRows: $commonMeta,
            headers: [
                'No',
                'Tanggal',
                'Hari',
                'Kelas',
                'Jam Ke',
                'JP',
                'Mapel / Kegiatan',
                'Status KBM',
                'Pengajar Aktual',
                'Guru Jadwal Asli',
                'Kehadiran Guru',
                'Telat (Menit)',
                'Ket. Telat Guru',
                'TP Dibahas',
                'Ringkasan Materi',
                'Tugas / PR',
                'Kejadian Siswa Saat KBM',
            ],
            dataRows: $logFormatted,
            footerRow: null,
            emptyMessage: 'Belum ada log jurnal KBM pada periode ini.',
            freezePane: 'E6'
        );

        return $sheets;
    }
}
