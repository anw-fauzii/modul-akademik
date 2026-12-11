<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\DataMaster\SiswaController;
use App\Http\Controllers\WaliKelas\AnggotaKelasController as WaliKelasAnggotaKelasController;
use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\DaftarJilid;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\Surah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\CatatanRaporWali;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\Admin\Prestasi\PrestasiSiswa;
use App\Models\Admin\T2q\YaumiyahTahfizh;
use App\Models\Admin\T2q\YaumiyahTahsin;
use App\Models\User;
use App\Services\Admin\DataMaster\SiswaService;
use App\Services\Admin\DataMaster\SiswaStatistikService;
use App\Services\Admin\Penilaian\PenilaianFinalisasiService;
use App\Services\Admin\Penilaian\RaporPdfService;
use App\Services\WaliKelas\WaliKelasAnggotaKelasService;
use App\Support\Sqid;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SiswaStatistikTest extends TestCase
{
    private function makeUserWithRole(string $roleName, string $noInduk = 'NIPY-001'): User
    {
        $registrar = app(PermissionRegistrar::class);
        $permProp = new \ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new EloquentCollection);

        $role = new Role;
        $role->setRawAttributes(['name' => $roleName, 'guard_name' => 'web']);
        $role->setRelation('permissions', new EloquentCollection);

        $user = new User;
        $user->setRawAttributes([
            'id' => 15,
            'name' => 'Tester',
            'email' => 'tester@primainsani.sch.id',
            'no_induk' => $noInduk,
        ]);
        $user->setRelation('roles', new EloquentCollection([$role]));
        $user->setRelation('permissions', new EloquentCollection);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSampleStatistikFixtures(): array
    {
        $ta1 = TahunAjaran::make(['nama_tahun_ajaran' => '2025/2026', 'semester' => '1', 'is_active' => false]);
        $ta1->id = 1;

        $ta2 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta2->id = 2;

        $sekolah = Sekolah::make([
            'kode_unit' => 'SDIT',
            'jenjang_kelas' => 'SD',
            'nama_sekolah' => 'SD Islam Terpadu Prima Insani',
            'kabupaten' => 'Garut',
        ]);
        $sekolah->id = 10;

        $wali1 = Karyawan::make(['nipy' => 'NIPY-W1', 'nama_lengkap' => 'Dewi Sartika', 'gelar' => 'S.Pd']);
        $wali2 = Karyawan::make(['nipy' => 'NIPY-W2', 'nama_lengkap' => 'Sari Wulandari', 'gelar' => 'M.Pd']);
        $guruT2q = Karyawan::make(['nipy' => 'NIPY-TQ', 'nama_lengkap' => 'Fatimah Az-Zahra', 'gelar' => 'S.Pd.I']);

        $kelas1 = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'NIPY-W1',
            'tingkatan_kelas' => '4',
            'nama_kelas' => '4 Al-Kautsar',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas1->id = 101;
        $kelas1->setRelation('tahunAjaran', $ta1);
        $kelas1->setRelation('waliKelas', $wali1);
        $kelas1->setRelation('sekolah', $sekolah);

        $kelas2 = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'NIPY-W2',
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5 Al-Fatih',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas2->id = 102;
        $kelas2->setRelation('tahunAjaran', $ta2);
        $kelas2->setRelation('waliKelas', $wali2);
        $kelas2->setRelation('sekolah', $sekolah);

        $siswa = Siswa::make([
            'nis' => '202601001',
            'nisn' => '0123456789',
            'nama_lengkap' => 'Ahmad Zaki',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
            'akademik_master_kelas_id' => 102,
            'akademik_master_sekolah_id' => 10,
            'whatsapp' => '081234567890',
        ]);
        $siswa->setRelation('kelas', $kelas2);
        $siswa->setRelation('karyawan', null);
        $siswa->setRelation('ekstrakurikuler', null);
        $siswa->setRelation('jemputan', null);
        $siswa->setRelation('berkebutuhanKhusus', null);
        $siswa->setRelation('transportasi', null);
        $siswa->setRelation('jenjangPendidikanAyah', null);
        $siswa->setRelation('pekerjaanAyah', null);
        $siswa->setRelation('penghasilanAyah', null);
        $siswa->setRelation('berkebutuhanKhususAyah', null);
        $siswa->setRelation('jenjangPendidikanIbu', null);
        $siswa->setRelation('pekerjaanIbu', null);
        $siswa->setRelation('penghasilanIbu', null);
        $siswa->setRelation('berkebutuhanKhususIbu', null);
        $siswa->setRelation('jenjangPendidikanWali', null);
        $siswa->setRelation('pekerjaanWali', null);
        $siswa->setRelation('penghasilanWali', null);
        $siswa->setRelation('berkebutuhanKhususWali', null);

        $ak1 = AnggotaKelas::make(['siswa_nis' => '202601001', 'akademik_master_kelas_id' => 101, 'pendaftaran' => 'Naik Kelas']);
        $ak1->id = 501;
        $ak1->setRelation('kelas', $kelas1);
        $ak1->setRelation('siswa', $siswa);

        $ak2 = AnggotaKelas::make(['siswa_nis' => '202601001', 'akademik_master_kelas_id' => 102, 'pendaftaran' => 'Naik Kelas']);
        $ak2->id = 502;
        $ak2->setRelation('kelas', $kelas2);
        $ak2->setRelation('siswa', $siswa);

        $prestasi1 = PrestasiSiswa::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'nama_prestasi' => 'Juara 1 Olimpiade Matematika',
            'kategori' => PrestasiSiswa::KATEGORI_AKADEMIK,
            'tingkat' => 'Kabupaten/Kota',
            'peringkat' => 'Juara 1',
            'penyelenggara' => 'Dinas Pendidikan',
            'tanggal' => '2026-10-15',
        ]);
        $prestasi1->id = 91;
        $prestasi1->setRelation('tahunAjaran', $ta2);
        $prestasi1->setRelation('siswa', new EloquentCollection([$siswa]));

        $siswa->setRelation('prestasi', new EloquentCollection([$prestasi1]));
        $siswa->setRelation('mutasiRiwayat', new EloquentCollection);

        $mapelMtk = MataPelajaran::make(['singkatan' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'urutan' => 1]);
        $mapelMtk->id = 11;

        $rmMid = RekapMapel::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_pelajaran_mata_pelajaran_id' => 11,
            'anggota_kelas_id' => 502,
            'periode' => PeriodeTp::PERIODE_MID,
            'nilai_akhir_rapor' => 86.0,
            'nilai_kkm_snapshot' => 75.0,
            'predikat_rapor' => 'B',
            'tuntas_kkm' => true,
        ]);
        $rmMid->setRelation('mataPelajaran', $mapelMtk);

        $rmSem = RekapMapel::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_pelajaran_mata_pelajaran_id' => 11,
            'anggota_kelas_id' => 502,
            'periode' => PeriodeTp::PERIODE_SEMESTER,
            'nilai_akhir_rapor' => 92.5,
            'nilai_kkm_snapshot' => 75.0,
            'predikat_rapor' => 'A',
            'tuntas_kkm' => true,
        ]);
        $rmSem->setRelation('mataPelajaran', $mapelMtk);

        $rmOld = RekapMapel::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_pelajaran_mata_pelajaran_id' => 11,
            'anggota_kelas_id' => 501,
            'periode' => PeriodeTp::PERIODE_SEMESTER,
            'nilai_akhir_rapor' => 84.0,
            'nilai_kkm_snapshot' => 75.0,
            'predikat_rapor' => 'B',
            'tuntas_kkm' => true,
        ]);
        $rmOld->setRelation('mataPelajaran', $mapelMtk);

        $anggotaT2q = AnggotaT2q::make([
            'anggota_kelas_id' => 502,
            'karyawan_nipy' => 'NIPY-TQ',
            'tingkat' => '5',
            'pendaftaran' => 'Lanjutan',
        ]);
        $anggotaT2q->id = 701;
        $anggotaT2q->setRelation('guruT2q', $guruT2q);

        $jilid = DaftarJilid::make(['jilid_latin' => 'Jilid 5', 'jenis' => 'jilid', 'urutan' => 5]);
        $surah = Surah::make(['nama_surah' => 'An-Naba', 'jumlah_ayat' => 40]);

        $recentTahsin = YaumiyahTahsin::make(['anggota_t2q_id' => 701, 'tanggal' => '2026-11-20', 'nilai' => 88]);
        $recentTahsin->setRelation('daftarJilid', $jilid);
        $recentTahsin->setRelation('surah', null);
        $recentTahsin->setRelation('angkaArab', null);

        $recentTahfizh = YaumiyahTahfizh::make(['anggota_t2q_id' => 701, 'tanggal' => '2026-11-21', 'nilai' => 90]);
        $recentTahfizh->setRelation('surah', $surah);
        $recentTahfizh->setRelation('angkaArab', null);

        $ekskul = Ekstrakurikuler::make(['nama_ekstrakurikuler' => 'Panahan']);
        $anggotaEkskul = AnggotaEkstrakurikuler::make([
            'anggota_kelas_id' => 502,
            'nilai' => 90,
            'predikat' => 'SAB',
            'keterangan' => 'Fokus dan konsisten dalam latihan.',
        ]);
        $anggotaEkskul->setRelation('ekstrakurikuler', $ekskul);

        $catatan = CatatanRaporWali::make([
            'anggota_kelas_id' => 502,
            'periode' => PeriodeTp::PERIODE_SEMESTER,
            'catatan' => 'Pertahankan semangat belajar dan prestasi akademik.',
        ]);

        $keputusan = KeputusanKenaikanKelas::make([
            'anggota_kelas_id' => 501,
            'status_keputusan' => KeputusanKenaikanKelas::STATUS_NAIK,
            'target_tingkat_kelas' => '5',
        ]);

        $titimangsa = Titimangsa::make([
            'tempat' => 'Garut',
            'tanggal_titimangsa' => '2026-12-19',
            'nama_kepala_sekolah_snapshot' => 'Drs. H. Ahmad',
            'kepala_sekolah_nipy' => 'NIPY-KS',
        ]);
        $titimangsa->setRelation('kepalaSekolah', null);

        return compact(
            'ta1', 'ta2', 'sekolah', 'kelas1', 'kelas2', 'siswa', 'ak1', 'ak2',
            'prestasi1', 'rmMid', 'rmSem', 'rmOld', 'anggotaT2q',
            'recentTahsin', 'recentTahfizh', 'anggotaEkskul', 'catatan', 'keputusan', 'titimangsa'
        );
    }

    /**
     * @param  array<string, mixed>  $fx
     * @return array<string, mixed>
     */
    private function buildSampleStatistikPayload(array $fx, bool $withHistory = true): array
    {
        if (! $withHistory) {
            return [
                'siswa' => $fx['siswa'],
                'periode' => PeriodeTp::PERIODE_SEMESTER,
                'timelineRows' => collect(),
                'cumulativeSummary' => [
                    'semester_count' => 0,
                    'avg_nilai' => null,
                    'presensi' => ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'total_telat_menit' => 0, 'total_catatan' => 0, 'hadir_efektif' => 0, 'persentase_hadir' => 0.0, 'predikat' => ['label' => 'Belum Ada Data', 'badge_class' => 'badge-secondary']],
                    'avg_t2q' => null,
                    'latest_t2q_tingkat' => null,
                    'latest_tahsin_materi' => null,
                    'latest_tahfizh_materi' => null,
                    'total_prestasi' => 0,
                    'prestasi_akademik' => 0,
                    'prestasi_non_akademik' => 0,
                    'total_ekskul_unik' => 0,
                    'ekskul_names' => [],
                ],
                'selectedPeriod' => null,
                'prestasiList' => collect(),
                'hasHistory' => false,
                'kelas' => null,
                'sekolah' => $fx['sekolah'],
                'titimangsa' => null,
                'logoDataUri' => null,
                'printedAt' => '08 Desember 2026 11:45',
            ];
        }

        $pres1 = ['hadir' => 90, 'terlambat' => 2, 'izin' => 1, 'sakit' => 1, 'alpa' => 0, 'total_telat_menit' => 10, 'total_catatan' => 94, 'hadir_efektif' => 92, 'persentase_hadir' => 97.9, 'predikat' => ['label' => 'Sangat Baik', 'badge_class' => 'badge-success']];
        $pres2 = ['hadir' => 38, 'terlambat' => 1, 'izin' => 0, 'sakit' => 1, 'alpa' => 0, 'total_telat_menit' => 5, 'total_catatan' => 40, 'hadir_efektif' => 39, 'persentase_hadir' => 97.5, 'predikat' => ['label' => 'Sangat Baik', 'badge_class' => 'badge-success']];

        $timelineRows = collect([
            [
                'anggota' => $fx['ak1'],
                'kelas' => $fx['kelas1'],
                'tahun_ajaran' => $fx['ta1'],
                'wali_label' => 'Dewi Sartika, S.Pd',
                'periode_label' => '2025/2026 (Sem 1)',
                'short_label' => '2025/2026 S1',
                'is_selected' => false,
                'is_active_ta' => false,
                'akademik' => ['is_sd' => true, 'avg_mid' => null, 'avg_semester' => 84.0, 'avg_focus' => 84.0, 'dinilai_count' => 1, 'tuntas_count' => 1],
                'presensi' => $pres1,
                't2q' => ['has_t2q' => false, 'tingkat' => '-', 'guru_nama' => '-', 'tahsin_count' => 0, 'tahsin_avg' => null, 'tahfizh_count' => 0, 'tahfizh_avg' => null, 'avg_yaumiyah' => null, 'tahsin_materi' => null, 'tahfizh_materi' => null],
                'ekskul_count' => 0,
                'ekskul_names' => [],
                'prestasi_count' => 0,
                'keputusan' => ['status' => 'naik_kelas', 'label' => 'Naik Kelas', 'target_tingkat' => '5'],
            ],
            [
                'anggota' => $fx['ak2'],
                'kelas' => $fx['kelas2'],
                'tahun_ajaran' => $fx['ta2'],
                'wali_label' => 'Sari Wulandari, M.Pd',
                'periode_label' => '2026/2027 (Sem 1)',
                'short_label' => '2026/2027 S1',
                'is_selected' => true,
                'is_active_ta' => true,
                'akademik' => ['is_sd' => true, 'avg_mid' => 86.0, 'avg_semester' => 92.5, 'avg_focus' => 92.5, 'dinilai_count' => 1, 'tuntas_count' => 1],
                'presensi' => $pres2,
                't2q' => ['has_t2q' => true, 'tingkat' => '5', 'guru_nama' => 'Fatimah Az-Zahra, S.Pd.I', 'tahsin_count' => 12, 'tahsin_avg' => 88.0, 'tahfizh_count' => 10, 'tahfizh_avg' => 90.0, 'avg_yaumiyah' => 89.0, 'tahsin_materi' => 'Jilid 5', 'tahfizh_materi' => 'Surah An-Naba'],
                'ekskul_count' => 1,
                'ekskul_names' => ['Panahan'],
                'prestasi_count' => 1,
                'keputusan' => null,
            ],
        ]);

        $selectedPeriod = [
            'anggota' => $fx['ak2'],
            'kelas' => $fx['kelas2'],
            'tahun_ajaran' => $fx['ta2'],
            'periode_label' => '2026/2027 (Semester 1)',
            'wali_label' => 'Sari Wulandari, M.Pd',
            'is_sd' => true,
            'subject_rows' => collect([
                [
                    'mapel' => $fx['rmSem']->mataPelajaran,
                    'urutan' => 1,
                    'nama_mapel' => 'Matematika',
                    'kode_mapel' => 'MTK',
                    'kkm' => 75.0,
                    'mid' => $fx['rmMid'],
                    'semester' => $fx['rmSem'],
                    'focus' => $fx['rmSem'],
                ],
            ]),
            'presensi_summary' => $pres2,
            'presensi_monthly' => collect([
                ['bulan' => '2026-11', 'label' => 'November 2026', 'counts' => $pres2],
            ]),
            't2q' => [
                'anggota_t2q' => $fx['anggotaT2q'],
                'summary' => [
                    'tahsin_count' => 12,
                    'tahsin_avg' => 88.0,
                    'tahfizh_count' => 10,
                    'tahfizh_avg' => 90.0,
                    'avg_yaumiyah' => 89.0,
                    'tahsin_rapor_nilai' => 89.0,
                    'tahsin_rapor_predikat' => 'SAB',
                    'tahsin_materi' => 'Jilid 5',
                    'tahfizh_rapor_nilai' => 91.0,
                    'tahfizh_rapor_predikat' => 'SAB',
                    'tahfizh_materi' => 'Surah An-Naba',
                ],
                'tahsin_stat' => ['total_setoran' => 12, 'rata_nilai' => 88.0, 'predikat_label' => 'Sangat Berkembang'],
                'tahfizh_stat' => ['total_setoran' => 10, 'rata_nilai' => 90.0, 'predikat_label' => 'Sangat Berkembang'],
                'rapor_mid' => null,
                'rapor_semester' => null,
                'recent_tahsin' => collect([$fx['recentTahsin']]),
                'recent_tahfizh' => collect([$fx['recentTahfizh']]),
            ],
            'ekstrakurikuler' => collect([$fx['anggotaEkskul']]),
            'prestasi' => collect([$fx['prestasi1']]),
            'catatan_wali' => $fx['catatan'],
            'keputusan' => null,
        ];

        return [
            'siswa' => $fx['siswa'],
            'periode' => PeriodeTp::PERIODE_SEMESTER,
            'timelineRows' => $timelineRows,
            'cumulativeSummary' => [
                'semester_count' => 2,
                'avg_nilai' => 88.25,
                'presensi' => ['hadir' => 128, 'terlambat' => 3, 'izin' => 1, 'sakit' => 2, 'alpa' => 0, 'total_telat_menit' => 15, 'total_catatan' => 134, 'hadir_efektif' => 131, 'persentase_hadir' => 97.8, 'predikat' => ['label' => 'Sangat Baik', 'badge_class' => 'badge-success']],
                'avg_t2q' => 89.0,
                'latest_t2q_tingkat' => '5',
                'latest_tahsin_materi' => 'Jilid 5',
                'latest_tahfizh_materi' => 'Surah An-Naba',
                'total_prestasi' => 1,
                'prestasi_akademik' => 1,
                'prestasi_non_akademik' => 0,
                'total_ekskul_unik' => 1,
                'ekskul_names' => ['Panahan'],
            ],
            'selectedPeriod' => $selectedPeriod,
            'prestasiList' => collect([$fx['prestasi1']]),
            'hasHistory' => true,
            'kelas' => $fx['kelas2'],
            'sekolah' => $fx['sekolah'],
            'titimangsa' => $fx['titimangsa'],
            'logoDataUri' => null,
            'printedAt' => '08 Desember 2026 11:45',
        ];
    }

    public function test_sqid_query_param_and_routes_resolve_for_admin_and_wali_kelas(): void
    {
        $this->assertSame(AnggotaKelas::class, Sqid::QUERY_PARAM_MAP['riwayat_anggota_id'] ?? null);
        $this->assertArrayNotHasKey('anggota_kelas_id', Sqid::QUERY_PARAM_MAP);

        $fx = $this->buildSampleStatistikFixtures();
        $siswaToken = Sqid::encodeFor(Siswa::class, '202601001');
        $akToken = Sqid::encodeFor(AnggotaKelas::class, 502);

        $this->assertStringContainsString("/data-master/siswa/{$siswaToken}/statistik", route('siswa.statistik', $fx['siswa']));
        $this->assertStringContainsString("/data-master/siswa/{$siswaToken}/statistik/pdf", route('siswa.statistik.pdf', $fx['siswa']));
        $this->assertStringContainsString("/wali-kelas/anggota-kelas/{$akToken}/statistik", route('wali-kelas.anggota-kelas.statistik', $fx['ak2']));
        $this->assertStringContainsString("/wali-kelas/anggota-kelas/{$akToken}/statistik/pdf", route('wali-kelas.anggota-kelas.statistik.pdf', $fx['ak2']));

        $adminMiddlewares = collect(app()->make(SiswaController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|admin unit', $adminMiddlewares);
        $this->assertContains('can:view,siswa', $adminMiddlewares);

        $waliMiddlewares = collect(app()->make(WaliKelasAnggotaKelasController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliMiddlewares);
        $this->assertContains('can:view,anggota_kelas', $waliMiddlewares);
    }

    public function test_statistik_panel_show_view_and_pdf_render_cleanly_without_lazy_loading(): void
    {
        $fx = $this->buildSampleStatistikFixtures();
        $payload = $this->buildSampleStatistikPayload($fx, true);
        $emptyPayload = $this->buildSampleStatistikPayload($fx, false);

        Model::preventLazyLoading(true);
        try {
            $adminPartialHtml = view('admin.dataMaster.siswa.partials._statistik_panel', [
                'statistikPayload' => $payload,
                'showAdminLinks' => true,
                'statistikEndpointUrl' => route('siswa.statistik', $fx['siswa']),
                'statistikPdfUrl' => route('siswa.statistik.pdf', $fx['siswa']),
            ])->render();

            $waliShowPreloadedHtml = view('admin.dataMaster.siswa.show', [
                'siswa' => $fx['siswa'],
                'anggotaKelas' => $fx['ak2'],
                'showAdminLinks' => false,
                'backUrl' => route('wali-kelas.anggota-kelas.index'),
                'backLabel' => 'Kembali ke Anggota Kelas',
                'statistikTabActive' => true,
                'statistikPayload' => $payload,
                'statistikEndpointUrl' => route('wali-kelas.anggota-kelas.statistik', $fx['ak2']),
                'statistikPdfUrl' => route('wali-kelas.anggota-kelas.statistik.pdf', $fx['ak2']),
            ])->render();

            $emptyPartialHtml = view('admin.dataMaster.siswa.partials._statistik_panel', [
                'statistikPayload' => $emptyPayload,
                'showAdminLinks' => true,
                'statistikEndpointUrl' => route('siswa.statistik', $fx['siswa']),
                'statistikPdfUrl' => route('siswa.statistik.pdf', $fx['siswa']),
            ])->render();

            $pdfBytes = Pdf::loadView('pdf.siswa.statistik', $payload)->setPaper('a4', 'portrait')->output();
            $emptyPdfBytes = Pdf::loadView('pdf.siswa.statistik', $emptyPayload)->setPaper('a4', 'portrait')->output();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('Statistik &amp; Perkembangan Terpadu Siswa', $adminPartialHtml);
        $this->assertStringContainsString('4 Al-Kautsar', $adminPartialHtml);
        $this->assertStringContainsString('5 Al-Fatih', $adminPartialHtml);
        $this->assertStringContainsString('Matematika', $adminPartialHtml);
        $this->assertStringContainsString('92.5', $adminPartialHtml);
        $this->assertStringContainsString('November 2026', $adminPartialHtml);
        $this->assertStringContainsString('Jilid 5', $adminPartialHtml);
        $this->assertStringContainsString('An-Naba', $adminPartialHtml);
        $this->assertStringContainsString('Panahan', $adminPartialHtml);
        $this->assertStringContainsString('Juara 1 Olimpiade Matematika', $adminPartialHtml);
        $this->assertStringContainsString('Pertahankan semangat belajar', $adminPartialHtml);

        // Wali Kelas view keeps Admin-only routes hidden
        $this->assertStringContainsString('data-siswa-tab="statistik"', $waliShowPreloadedHtml);
        $this->assertStringContainsString('panel-statistik', $waliShowPreloadedHtml);
        $this->assertStringContainsString(route('wali-kelas.anggota-kelas.statistik.pdf', $fx['ak2']), $waliShowPreloadedHtml);
        $this->assertStringNotContainsString(route('siswa.statistik', $fx['siswa']), $waliShowPreloadedHtml);
        $this->assertStringNotContainsString(route('siswa.edit', $fx['siswa']), $waliShowPreloadedHtml);

        $this->assertStringContainsString('Belum Ada Riwayat Penempatan Kelas', $emptyPartialHtml);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertStringStartsWith('%PDF-', $emptyPdfBytes);
    }

    public function test_admin_and_wali_kelas_controllers_serve_statistik_partial_and_pdf(): void
    {
        $fx = $this->buildSampleStatistikFixtures();
        $payload = $this->buildSampleStatistikPayload($fx, true);

        $adminUser = $this->makeUserWithRole('super admin', 'ADM-01');
        $waliUser = $this->makeUserWithRole('wali kelas', 'NIPY-W2');
        $riwayatSqid = Sqid::encodeFor(AnggotaKelas::class, 501);

        $siswaService = $this->createMock(SiswaService::class);
        $siswaService->method('loadDetail')->with($fx['siswa'])->willReturn($fx['siswa']);

        $statService = $this->createMock(SiswaStatistikService::class);
        $statService->expects($this->exactly(6))
            ->method('buildStatistikPayload')
            ->willReturnCallback(function ($siswaArg, $reqAkId, $periode) use ($fx, $payload): array {
                $this->assertSame($fx['siswa']->nis, $siswaArg->nis);
                $this->assertContains($periode, [PeriodeTp::PERIODE_MID, PeriodeTp::PERIODE_SEMESTER]);

                return $payload;
            });
        $statService->method('buildPdfFilename')
            ->willReturn('statistik-siswa-202601001-ahmad-zaki-5-al-fatih.pdf');

        $adminController = new SiswaController($siswaService, $statService);

        $defaultShowRequest = Request::create('/data-master/siswa/x', 'GET');
        $defaultShowRequest->setUserResolver(static fn (): User => $adminUser);
        $defaultShowView = $adminController->show($fx['siswa'], $defaultShowRequest);
        $this->assertFalse($defaultShowView->getData()['statistikTabActive']);
        $this->assertNull($defaultShowView->getData()['statistikPayload']);

        $preloadedShowRequest = Request::create("/data-master/siswa/x?tab=statistik&riwayat_anggota_id={$riwayatSqid}&periode=mid", 'GET');
        $preloadedShowRequest->setUserResolver(static fn (): User => $adminUser);
        $preloadedShowView = $adminController->show($fx['siswa'], $preloadedShowRequest);
        $this->assertTrue($preloadedShowView->getData()['statistikTabActive']);
        $this->assertNotNull($preloadedShowView->getData()['statistikPayload']);

        $adminPartialView = $adminController->statistik($fx['siswa'], $preloadedShowRequest);
        $this->assertSame('admin.dataMaster.siswa.partials._statistik_panel', $adminPartialView->name());

        $adminPdfResponse = $adminController->statistikPdf($fx['siswa'], $preloadedShowRequest);
        $this->assertInstanceOf(Response::class, $adminPdfResponse);
        $this->assertSame('application/pdf', $adminPdfResponse->headers->get('content-type'));
        $this->assertStringContainsString('statistik-siswa-202601001-ahmad-zaki-5-al-fatih.pdf', (string) $adminPdfResponse->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $adminPdfResponse->getContent());

        // Wali Kelas controller flows
        $waliService = $this->createMock(WaliKelasAnggotaKelasService::class);
        $waliService->method('getStudentDetail')
            ->willReturn([
                'isEligible' => true,
                'ineligibleReason' => null,
                'nipy' => 'NIPY-W2',
                'karyawanProfile' => null,
                'activeTahunAjaran' => $fx['ta2'],
                'assignedClasses' => new EloquentCollection([$fx['kelas2']]),
                'selectedKelas' => $fx['kelas2'],
                'peranDiKelas' => 'Wali Kelas',
                'anggotaKelas' => $fx['ak2'],
                'siswa' => $fx['siswa'],
            ]);
        $waliService->expects($this->exactly(2))
            ->method('authorizeForStatistik')
            ->with($waliUser, $fx['ak2'])
            ->willReturn($fx['siswa']);

        $waliController = new WaliKelasAnggotaKelasController($waliService, $statService);
        $waliRequest = Request::create('/wali-kelas/anggota-kelas/x?tab=statistik', 'GET');
        $waliRequest->setUserResolver(static fn (): User => $waliUser);

        $waliShowView = $waliController->show($fx['ak2'], $waliRequest);
        $this->assertTrue($waliShowView->getData()['statistikTabActive']);
        $this->assertFalse($waliShowView->getData()['showAdminLinks']);

        $waliPartial = $waliController->statistik($fx['ak2'], $waliRequest);
        $this->assertSame('admin.dataMaster.siswa.partials._statistik_panel', $waliPartial->name());
        $this->assertFalse($waliPartial->getData()['showAdminLinks']);

        $waliPdf = $waliController->statistikPdf($fx['ak2'], $waliRequest);
        $this->assertSame('application/pdf', $waliPdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $waliPdf->getContent());

        // Ineligible / unauthorized wali kelas rejected with 403
        $ineligibleWaliService = $this->createMock(WaliKelasAnggotaKelasService::class);
        $ineligibleWaliService->method('authorizeForStatistik')
            ->willThrowException(new HttpException(403, 'Akses ditolak.'));
        $guardedWaliController = new WaliKelasAnggotaKelasController($ineligibleWaliService, $statService);

        $this->expectException(HttpException::class);
        $guardedWaliController->statistik($fx['ak2'], $waliRequest);
    }

    public function test_index_views_contain_statistik_shortcuts_and_service_computes_metrics_accurately(): void
    {
        $fx = $this->buildSampleStatistikFixtures();

        $siswaIndexHtml = view('admin.dataMaster.siswa.index', [
            'siswa' => new EloquentCollection([$fx['siswa']]),
            'hasActiveFilter' => true,
            'statistics' => ['total' => 1, 'aktif' => 1, 'lulus' => 0, 'pindah' => 0, 'nonaktif_keluar' => 0, 'laki_laki' => 1, 'perempuan' => 0, 'aktif_laki_laki' => 1, 'aktif_perempuan' => 0, 'punya_kelas' => 1, 'belum_punya_kelas' => 0, 'jenjang_aktif' => ['SD' => 1]],
            'kelasOptions' => new EloquentCollection([$fx['kelas2']]),
            'jenjangOptions' => ['SD'],
        ])->render();

        $this->assertStringContainsString('Statistik Terpadu', $siswaIndexHtml);
        $this->assertStringContainsString(route('siswa.show', ['siswa' => $fx['siswa'], 'tab' => 'statistik']), $siswaIndexHtml);

        $waliIndexHtml = view('waliKelas.anggotaKelas.index', [
            'isEligible' => true,
            'ineligibleReason' => null,
            'nipy' => 'NIPY-W2',
            'karyawanProfile' => null,
            'activeTahunAjaran' => $fx['ta2'],
            'assignedClasses' => new EloquentCollection([$fx['kelas2']]),
            'selectedKelas' => $fx['kelas2'],
            'peranDiKelas' => 'Wali Kelas',
            'students' => new EloquentCollection([$fx['ak2']->setRelation('anggotaT2q', new EloquentCollection)]),
            'studentStats' => ['total' => 1, 'aktif' => 1, 'laki' => 1, 'perempuan' => 0],
        ])->render();

        $this->assertStringContainsString(route('wali-kelas.anggota-kelas.show', $fx['ak2']), $waliIndexHtml);
        $this->assertStringNotContainsString(route('wali-kelas.anggota-kelas.show', ['anggota_kelas' => $fx['ak2'], 'tab' => 'statistik']), $waliIndexHtml);

        // Exercise SiswaStatistikService pure assembly/calculation helpers via Reflection
        $service = app(SiswaStatistikService::class);
        $this->assertSame('statistik-siswa-202601001-ahmad-zaki-5-al-fatih.pdf', $service->buildPdfFilename($fx['siswa'], $fx['kelas2']));

        $assembleTimeline = new \ReflectionMethod(SiswaStatistikService::class, 'assembleTimelineRows');
        $assembleTimeline->setAccessible(true);

        $timeline = $assembleTimeline->invokeArgs($service, [
            new EloquentCollection([$fx['ak1'], $fx['ak2']]),
            $fx['ak2'],
            PeriodeTp::PERIODE_SEMESTER,
            collect([
                501 => collect([$fx['rmOld']]),
                502 => collect([$fx['rmMid'], $fx['rmSem']]),
            ]),
            [
                501 => ['hadir' => 18, 'terlambat' => 1, 'izin' => 0, 'sakit' => 1, 'alpa' => 0, 'total_telat_menit' => 5, 'total_catatan' => 20, 'hadir_efektif' => 19, 'persentase_hadir' => 95.0, 'predikat' => ['label' => 'Sangat Baik', 'badge_class' => 'badge-success']],
                502 => ['hadir' => 9, 'terlambat' => 1, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'total_telat_menit' => 4, 'total_catatan' => 10, 'hadir_efektif' => 10, 'persentase_hadir' => 100.0, 'predikat' => ['label' => 'Sangat Baik', 'badge_class' => 'badge-success']],
            ],
            [
                'anggota_by_ak' => collect([502 => collect([$fx['anggotaT2q']])]),
                'tahsin_stats' => [701 => ['total_setoran' => 4, 'rata_nilai' => 88.0]],
                'tahfizh_stats' => [701 => ['total_setoran' => 4, 'rata_nilai' => 92.0]],
                'rapor_by_t2q' => collect(),
            ],
            collect([502 => collect([$fx['anggotaEkskul']])]),
            collect([2 => collect([$fx['prestasi1']])]),
            collect([501 => $fx['keputusan']]),
        ]);

        $this->assertCount(2, $timeline);
        $this->assertSame(84.0, $timeline[0]['akademik']['avg_focus']);
        $this->assertSame('Naik Kelas', $timeline[0]['keputusan']['label']);
        $this->assertSame(92.5, $timeline[1]['akademik']['avg_focus']);
        $this->assertSame(90.0, $timeline[1]['t2q']['avg_yaumiyah']);

        $assembleSummary = new \ReflectionMethod(SiswaStatistikService::class, 'assembleCumulativeSummary');
        $assembleSummary->setAccessible(true);

        $summary = $assembleSummary->invokeArgs($service, [
            $timeline,
            collect([$fx['prestasi1']]),
            collect([502 => collect([$fx['anggotaEkskul']])]),
        ]);

        $this->assertSame(2, $summary['semester_count']);
        $this->assertSame(88.25, $summary['avg_nilai']);
        $this->assertSame(96.7, $summary['presensi']['persentase_hadir']);
        $this->assertSame(90.0, $summary['avg_t2q']);
        $this->assertSame(1, $summary['total_prestasi']);
        $this->assertSame(1, $summary['total_ekskul_unik']);

        $assembleDetail = new \ReflectionMethod(SiswaStatistikService::class, 'assembleSelectedPeriodDetail');
        $assembleDetail->setAccessible(true);
        $detail = $assembleDetail->invokeArgs($service, [
            $fx['ak2'],
            PeriodeTp::PERIODE_SEMESTER,
            collect([502 => collect([$fx['rmMid'], $fx['rmSem']])]),
            [502 => ['hadir' => 9, 'terlambat' => 1, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'total_telat_menit' => 4, 'total_catatan' => 10, 'hadir_efektif' => 10, 'persentase_hadir' => 100.0, 'predikat' => ['label' => 'Sangat Baik', 'badge_class' => 'badge-success']]],
            collect(),
            [
                'anggota_by_ak' => collect([502 => collect([$fx['anggotaT2q']])]),
                'tahsin_stats' => [701 => ['total_setoran' => 4, 'rata_nilai' => 88.0]],
                'tahfizh_stats' => [701 => ['total_setoran' => 4, 'rata_nilai' => 92.0]],
                'rapor_by_t2q' => collect(),
                'recent_tahsin' => collect([$fx['recentTahsin']]),
                'recent_tahfizh' => collect([$fx['recentTahfizh']]),
            ],
            collect([502 => collect([$fx['anggotaEkskul']])]),
            collect([2 => collect([$fx['prestasi1']])]),
            collect([502 => collect([$fx['catatan']])]),
            collect(),
        ]);

        $this->assertSame('Matematika', $detail['subject_rows'][0]['nama_mapel']);
        $this->assertSame('MTK', $detail['subject_rows'][0]['kode_mapel']);

        // Pastikan tidak ada nama accessor non-kolom di daftar kolom eager loading SQL
        $serviceSource = (string) file_get_contents(app_path('Services/Admin/DataMaster/SiswaStatistikService.php'));
        $this->assertStringNotContainsString('alamat_lengkap', $serviceSource);
        $this->assertStringNotContainsString('mataPelajaran:id,kode_mapel', $serviceSource);
    }

    public function test_statistik_rapor_pdf_routes_controller_authorization_and_422_redirect(): void
    {
        $fx = $this->buildSampleStatistikFixtures();
        $siswaToken = Sqid::encodeFor(Siswa::class, '202601001');
        $akActiveToken = Sqid::encodeFor(AnggotaKelas::class, 502);
        $akHistoryToken = Sqid::encodeFor(AnggotaKelas::class, 501);

        $this->assertStringContainsString("/data-master/siswa/{$siswaToken}/statistik/rapor-pdf", route('siswa.statistik.rapor-pdf', $fx['siswa']));
        $this->assertStringContainsString("/wali-kelas/anggota-kelas/{$akActiveToken}/statistik/rapor-pdf", route('wali-kelas.anggota-kelas.statistik.rapor-pdf', $fx['ak2']));

        $adminCanViewSiswaActions = collect(app()->make(SiswaController::class)->getMiddleware())
            ->where('middleware', 'can:view,siswa')
            ->flatMap(static fn (array $m): array => $m['options']['only'] ?? [])
            ->all();
        $this->assertContains('statistikRaporPdf', $adminCanViewSiswaActions);

        $waliCanViewAkActions = collect(app()->make(WaliKelasAnggotaKelasController::class)->getMiddleware())
            ->where('middleware', 'can:view,anggota_kelas')
            ->flatMap(static fn (array $m): array => $m['options']['only'] ?? [])
            ->all();
        $this->assertContains('statistikRaporPdf', $waliCanViewAkActions);

        $adminUser = $this->makeUserWithRole('super admin', 'ADM-01');
        $waliUser = $this->makeUserWithRole('wali kelas', 'NIPY-W2');

        $statService = $this->createMock(SiswaStatistikService::class);
        $statService->expects($this->exactly(5))
            ->method('authorizeAnggotaForRapor')
            ->willReturn($fx['ak1']);

        $pdfResponse = new Response('%PDF-1.4-mock', 200, ['content-type' => 'application/pdf']);
        $identitasResponse = new Response('%PDF-1.4-identitas', 200, ['content-type' => 'application/pdf']);

        $raporService = $this->createMock(RaporPdfService::class);
        $raporService->expects($this->once())
            ->method('streamIdentitasPdf')
            ->with($fx['kelas1'], $fx['ak1'])
            ->willReturn($identitasResponse);
        $raporService->expects($this->exactly(4))
            ->method('streamNilaiPdf')
            ->willReturnOnConsecutiveCalls(
                $pdfResponse,
                $pdfResponse,
                $this->throwException(new HttpException(422, 'Rapor kelas 4 Al-Kautsar periode Mid Semester belum difinalkan.')),
                $this->throwException(new HttpException(422, 'Rapor kelas 4 Al-Kautsar periode Semester belum difinalkan.'))
            );

        $waliService = $this->createMock(WaliKelasAnggotaKelasService::class);
        $waliService->expects($this->exactly(3))
            ->method('authorizeForStatistik')
            ->with($waliUser, $fx['ak2'])
            ->willReturn($fx['siswa']);

        $waliController = new WaliKelasAnggotaKelasController($waliService, $statService, $raporService);

        $waliNilaiReq = Request::create("/wali-kelas/anggota-kelas/x/statistik/rapor-pdf?riwayat_anggota_id={$akHistoryToken}&periode=mid&jenis=nilai", 'GET');
        $waliNilaiReq->setUserResolver(static fn (): User => $waliUser);
        $waliNilaiRes = $waliController->statistikRaporPdf($fx['ak2'], $waliNilaiReq);
        $this->assertInstanceOf(Response::class, $waliNilaiRes);
        $this->assertSame('%PDF-1.4-mock', $waliNilaiRes->getContent());

        $waliIdentitasReq = Request::create("/wali-kelas/anggota-kelas/x/statistik/rapor-pdf?riwayat_anggota_id={$akHistoryToken}&periode=mid&jenis=identitas", 'GET');
        $waliIdentitasReq->setUserResolver(static fn (): User => $waliUser);
        $waliIdentitasRes = $waliController->statistikRaporPdf($fx['ak2'], $waliIdentitasReq);
        $this->assertInstanceOf(Response::class, $waliIdentitasRes);
        $this->assertSame('%PDF-1.4-identitas', $waliIdentitasRes->getContent());

        $adminController = new SiswaController($this->createMock(SiswaService::class), $statService, null, $raporService);
        $adminNilaiReq = Request::create("/data-master/siswa/x/statistik/rapor-pdf?riwayat_anggota_id={$akHistoryToken}&periode=semester&jenis=nilai", 'GET');
        $adminNilaiReq->setUserResolver(static fn (): User => $adminUser);
        $adminNilaiRes = $adminController->statistikRaporPdf($fx['siswa'], $adminNilaiReq);
        $this->assertInstanceOf(Response::class, $adminNilaiRes);
        $this->assertSame('%PDF-1.4-mock', $adminNilaiRes->getContent());

        // 422 Unfinalized -> graceful redirect back to Statistik tab preserving selected riwayat & periode
        $waliBlockedRes = $waliController->statistikRaporPdf($fx['ak2'], $waliNilaiReq);
        $this->assertInstanceOf(RedirectResponse::class, $waliBlockedRes);
        $this->assertStringContainsString("/wali-kelas/anggota-kelas/{$akActiveToken}", $waliBlockedRes->getTargetUrl());
        $this->assertStringContainsString('tab=statistik', $waliBlockedRes->getTargetUrl());
        $this->assertStringContainsString("riwayat_anggota_id={$akHistoryToken}", $waliBlockedRes->getTargetUrl());
        $this->assertStringContainsString('belum+difinalkan', $waliBlockedRes->getTargetUrl().' '.urlencode((string) $waliBlockedRes->getSession()->get('error')));
        $this->assertStringContainsString('belum difinalkan', (string) $waliBlockedRes->getSession()->get('error'));

        $adminBlockedRes = $adminController->statistikRaporPdf($fx['siswa'], $adminNilaiReq);
        $this->assertInstanceOf(RedirectResponse::class, $adminBlockedRes);
        $this->assertStringContainsString("/data-master/siswa/{$siswaToken}", $adminBlockedRes->getTargetUrl());
        $this->assertStringContainsString('tab=statistik', $adminBlockedRes->getTargetUrl());
        $this->assertStringContainsString("riwayat_anggota_id={$akHistoryToken}", $adminBlockedRes->getTargetUrl());

        // Strict NIS ownership & timeline membership guards inside SiswaStatistikService::authorizeAnggotaForRapor
        $stubHistory = new EloquentCollection([$fx['ak1'], $fx['ak2']]);
        $testableStatService = new class($stubHistory) extends SiswaStatistikService
        {
            public function __construct(public EloquentCollection $fakeHistory)
            {
                parent::__construct();
            }

            protected function resolveVisibleTimelineAnggota(Siswa $siswa, ?User $viewer): EloquentCollection
            {
                return $this->fakeHistory;
            }
        };

        // Valid historical anggota belonging to same student -> succeeds
        $resolvedHistoryAk = $testableStatService->authorizeAnggotaForRapor($fx['siswa'], 501, $waliUser, $fx['ak2']);
        $this->assertSame(501, $resolvedHistoryAk->id);

        // Tampered context AnggotaKelas (different siswa_nis) -> rejected with 403
        $wrongAk = AnggotaKelas::make(['siswa_nis' => '999999999', 'akademik_master_kelas_id' => 999]);
        $wrongAk->id = 999;

        try {
            $testableStatService->authorizeAnggotaForRapor($fx['siswa'], 501, $waliUser, $wrongAk);
            $this->fail('Expected 403 when context AnggotaKelas siswa_nis does not match Siswa.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Tampered cross-student riwayat_anggota_id (not in student history) -> rejected with 403
        try {
            $testableStatService->authorizeAnggotaForRapor($fx['siswa'], 888, $waliUser, $fx['ak2']);
            $this->fail('Expected 403 when riwayat_anggota_id does not belong to student visible history.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Empty history -> rejected with 404
        $testableStatService->fakeHistory = new EloquentCollection;
        try {
            $testableStatService->authorizeAnggotaForRapor($fx['siswa'], 501, $waliUser, $fx['ak2']);
            $this->fail('Expected 404 when student has no visible history.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_statistik_panel_renders_rapor_print_dropdown_ready_locked_and_non_sd_states_without_lazy_loading(): void
    {
        $fx = $this->buildSampleStatistikFixtures();

        // 1. Verify resolveRaporPrintStatus across Non-SD, SD Finalized, SD Pending, and Null
        $finalisasiMock = $this->createMock(PenilaianFinalisasiService::class);
        $finalisasiMock->expects($this->exactly(2))
            ->method('getClassReadiness')
            ->willReturnOnConsecutiveCalls(
                [
                    'periode' => PeriodeTp::PERIODE_SEMESTER,
                    'periode_label' => 'Semester',
                    'is_sd' => true,
                    'is_ready' => true,
                    'finalized_count' => 5,
                    'pending_count' => 0,
                    'total_components' => 5,
                ],
                [
                    'periode' => PeriodeTp::PERIODE_MID,
                    'periode_label' => 'Mid Semester',
                    'is_sd' => true,
                    'is_ready' => false,
                    'finalized_count' => 2,
                    'pending_count' => 3,
                    'total_components' => 5,
                ]
            );

        $statService = new SiswaStatistikService(finalisasiService: $finalisasiMock);

        $readyStatus = $statService->resolveRaporPrintStatus($fx['ak1'], PeriodeTp::PERIODE_SEMESTER);
        $this->assertTrue($readyStatus['can_print_nilai']);
        $this->assertTrue($readyStatus['can_print_identitas']);
        $this->assertSame('Siap Cetak', $readyStatus['status_label']);
        $this->assertNull($readyStatus['blocked_reason']);

        $pendingStatus = $statService->resolveRaporPrintStatus($fx['ak1'], PeriodeTp::PERIODE_MID);
        $this->assertFalse($pendingStatus['can_print_nilai']);
        $this->assertTrue($pendingStatus['can_print_identitas']);
        $this->assertSame('Belum Final (2/5)', $pendingStatus['status_label']);
        $this->assertStringContainsString('3 dari 5 komponen', (string) $pendingStatus['blocked_reason']);

        $tkKelas = Kelas::make(['jenjang_kelas' => 'TK', 'nama_kelas' => 'TK A']);
        $tkAk = AnggotaKelas::make(['siswa_nis' => '202601001']);
        $tkAk->id = 601;
        $tkAk->setRelation('kelas', $tkKelas);
        $tkStatus = $statService->resolveRaporPrintStatus($tkAk, PeriodeTp::PERIODE_SEMESTER);
        $this->assertFalse($tkStatus['can_print_nilai']);
        $this->assertTrue($tkStatus['can_print_identitas']);
        $this->assertSame('Identitas Saja (Non-SD)', $tkStatus['status_label']);

        $nullStatus = $statService->resolveRaporPrintStatus(null, PeriodeTp::PERIODE_SEMESTER);
        $this->assertFalse($nullStatus['can_print_nilai']);
        $this->assertFalse($nullStatus['can_print_identitas']);

        // 2. Render Wali Kelas view with READY & LOCKED historical states under preventLazyLoading(true)
        $readyPayload = $this->buildSampleStatistikPayload($fx, true);
        $readyPayload['selectedPeriod']['rapor_print_status'] = $readyStatus;

        $lockedPayload = $this->buildSampleStatistikPayload($fx, true);
        $lockedPayload['selectedPeriod']['rapor_print_status'] = $pendingStatus;

        $waliRaporUrl = route('wali-kelas.anggota-kelas.statistik.rapor-pdf', $fx['ak2']);

        Model::preventLazyLoading(true);
        try {
            $readyHtml = view('admin.dataMaster.siswa.show', [
                'siswa' => $fx['siswa'],
                'anggotaKelas' => $fx['ak2'],
                'showAdminLinks' => false,
                'backUrl' => route('wali-kelas.anggota-kelas.index'),
                'backLabel' => 'Kembali ke Anggota Kelas',
                'statistikTabActive' => true,
                'statistikPayload' => $readyPayload,
                'statistikEndpointUrl' => route('wali-kelas.anggota-kelas.statistik', $fx['ak2']),
                'statistikPdfUrl' => route('wali-kelas.anggota-kelas.statistik.pdf', $fx['ak2']),
                'statistikRaporUrl' => $waliRaporUrl,
            ])->render();

            $lockedPartialHtml = view('admin.dataMaster.siswa.partials._statistik_panel', [
                'statistikPayload' => $lockedPayload,
                'showAdminLinks' => false,
                'statistikEndpointUrl' => route('wali-kelas.anggota-kelas.statistik', $fx['ak2']),
                'statistikPdfUrl' => route('wali-kelas.anggota-kelas.statistik.pdf', $fx['ak2']),
                'statistikRaporUrl' => $waliRaporUrl,
            ])->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('Cetak Rapor PDF', $readyHtml);
        $this->assertStringContainsString($waliRaporUrl, $readyHtml);
        $this->assertStringContainsString('jenis=nilai', $readyHtml);
        $this->assertStringContainsString('jenis=identitas', $readyHtml);
        $this->assertStringContainsString('Siap Cetak', $readyHtml);
        $this->assertStringNotContainsString(route('siswa.statistik.rapor-pdf', $fx['siswa']), $readyHtml);

        $this->assertStringContainsString('Belum Final (2/5)', $lockedPartialHtml);
        $this->assertStringContainsString('data-rapor-blocked-reason', $lockedPartialHtml);
        $this->assertStringContainsString('jenis=identitas', $lockedPartialHtml);
    }
}
