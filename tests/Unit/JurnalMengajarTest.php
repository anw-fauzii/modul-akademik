<?php

namespace Tests\Unit;

use App\Exports\Admin\Kbm\JurnalRekapExport;
use App\Http\Middleware\DecodeSqidParameters;
use App\Http\Requests\Kbm\JurnalMengajarRequest;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Kbm\JurnalMengajar;
use App\Models\Admin\Kbm\JurnalMengajarPresensi;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\TujuanPembelajaran\TujuanPembelajaran;
use App\Models\User;
use App\Services\Kbm\JurnalMengajarService;
use App\Services\WaliKelas\WaliKelasScopeService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class JurnalMengajarTest extends TestCase
{
    private function makeUserWithRole(string $id, string $name, string $roleName, ?string $nipy = null): User
    {
        $role = new Role;
        $role->setRawAttributes(['name' => $roleName, 'guard_name' => 'web']);

        $user = new User;
        $user->setRawAttributes([
            'id' => (int) $id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@primainsani.sch.id',
            'no_induk' => $nipy,
        ]);
        $user->setRelation('roles', new EloquentCollection([$role]));
        $user->setRelation('permissions', new EloquentCollection);

        return $user;
    }

    public function test_jurnal_models_delay_calculation_routes_and_sqid_roundtrip(): void
    {
        $jurnal = JurnalMengajar::make([
            'jam_mulai_ke' => 4,
            'jam_selesai_ke' => 5,
            'jam_mulai_waktu' => '08:40:00',
            'jam_selesai_waktu' => '09:15:00',
            'jumlah_jp' => 2,
            'status_kbm' => JurnalMengajar::STATUS_INVAL,
            'is_guru_terlambat' => true,
            'jam_masuk_guru' => '08:52:00',
            'keterlambatan_guru_menit' => 12,
            'keterangan_keterlambatan_guru' => 'Menangani piket pagi',
            'tanggal' => '2026-12-21',
            'hari' => JadwalPelajaran::HARI_SENIN,
        ]);
        $jurnal->id = 88;

        $this->assertSame('akademik_kbm_jurnal_mengajar', $jurnal->getTable());
        $this->assertSame('akademik_kbm_jurnal_presensi', (new JurnalMengajarPresensi)->getTable());
        $this->assertSame('SD', JurnalMengajar::TARGET_UNIT);
        $this->assertSame(12, JurnalMengajar::calculateGuruDelayMinutes('08:40:00', '08:52'));
        $this->assertSame(0, JurnalMengajar::calculateGuruDelayMinutes('08:40:00', '08:35'));

        Model::preventLazyLoading(true);
        try {
            $this->assertSame('Jam ke-4–5 (08:40 - 09:15)', $jurnal->rentang_jam_label);
            $this->assertSame('Terlambat 12 menit (Masuk 08:52)', $jurnal->keterlambatan_label);
            $this->assertSame('Diganti Guru Lain (Inval)', $jurnal->status_kbm_label);
            $this->assertSame('Senin', $jurnal->hari_label);
        } finally {
            Model::preventLazyLoading(false);
        }

        // Sqid registration & isolation
        $this->assertSame(JurnalMengajar::class, Sqid::TYPE_MAP[44] ?? null);
        $this->assertSame(JadwalPelajaran::class, Sqid::QUERY_PARAM_MAP['jadwal_pelajaran_id'] ?? null);
        $this->assertSame(JurnalMengajar::class, Sqid::QUERY_PARAM_MAP['jurnal_mengajar_id'] ?? null);
        $token = Sqid::encodeFor(JurnalMengajar::class, 88);
        $this->assertSame(88, Sqid::decodeFor(JurnalMengajar::class, $token));
        $this->assertNull((new JurnalMengajar)->resolveRouteBinding('88'));

        $middleware = new DecodeSqidParameters;
        $jadwalToken = Sqid::encodeFor(JadwalPelajaran::class, 77);
        $req = Request::create('/guru-mapel/jurnal-mengajar/create', 'GET', ['jadwal_pelajaran_id' => $jadwalToken]);
        $middleware->handle($req, static fn ($r) => response($r->query('jadwal_pelajaran_id')));
        $this->assertSame('77', $req->query('jadwal_pelajaran_id'));

        $this->expectException(NotFoundHttpException::class);
        $middleware->handle(Request::create('/guru-mapel/jurnal-mengajar/create', 'GET', ['jadwal_pelajaran_id' => '77']), static fn () => response('ok'));
    }

    public function test_routes_exist_for_admin_wali_kelas_and_guru_mapel(): void
    {
        $routes = collect(Route::getRoutes()->getRoutesByName());

        foreach (['jurnal-mengajar', 'wali-kelas.jurnal-mengajar', 'guru-mapel.jurnal-mengajar'] as $prefix) {
            foreach (['index', 'create', 'store', 'show', 'edit', 'update', 'destroy', 'export-excel', 'export-pdf'] as $action) {
                $this->assertTrue($routes->has("{$prefix}.{$action}"), "Route {$prefix}.{$action} wajib terdaftar.");
            }
        }
    }

    public function test_policy_allows_wali_kelas_to_view_teacher_delay_and_handle_inval_while_isolating_foreign_classes(): void
    {
        $superAdmin = $this->makeUserWithRole('1', 'Super Admin', 'super admin');
        $wali = $this->makeUserWithRole('2', 'Sari Wali', 'wali kelas', 'NIPY-WALI-1');
        $guruMapel = $this->makeUserWithRole('3', 'Farhan Mapel', 'guru mapel sd', 'NIPY-GM-1');
        $otherGuru = $this->makeUserWithRole('4', 'Rina Mapel', 'guru mapel sd', 'NIPY-GM-2');

        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta->id = 1;

        $ownSdClass = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'karyawan_nipy' => 'NIPY-WALI-1',
            'nama_kelas' => '5A',
            'jenjang_kelas' => 'SD',
            'tingkatan_kelas' => '5',
        ]);
        $ownSdClass->id = 10;

        $foreignSdClass = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'karyawan_nipy' => 'NIPY-LAIN',
            'nama_kelas' => '5B',
            'jenjang_kelas' => 'SD',
            'tingkatan_kelas' => '5',
        ]);
        $foreignSdClass->id = 20;

        $guruJournal = JurnalMengajar::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'guru_jadwal_nipy' => 'NIPY-GM-1',
            'pengajar_nipy' => 'NIPY-GM-1',
            'status_kbm' => JurnalMengajar::STATUS_TERLAKSANA,
            'is_guru_terlambat' => true,
            'keterlambatan_guru_menit' => 10,
            'created_by' => 3,
        ]);
        $guruJournal->id = 501;

        $waliInvalJournal = JurnalMengajar::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'guru_jadwal_nipy' => 'NIPY-GM-1',
            'pengajar_nipy' => 'NIPY-WALI-1',
            'status_kbm' => JurnalMengajar::STATUS_INVAL,
            'created_by' => 2,
        ]);
        $waliInvalJournal->id = 502;

        $scopeMock = $this->createMock(WaliKelasScopeService::class);
        $scopeMock->method('authorizeKelasIdForUser')->willReturnCallback(static function (User $user, int $kelasId) use ($ownSdClass): array {
            if ($user->no_induk === 'NIPY-WALI-1' && $kelasId === 10) {
                return ['isEligible' => true, 'selectedKelas' => $ownSdClass];
            }
            abort(403, 'Unauthorized');
        });
        $this->app->instance(WaliKelasScopeService::class, $scopeMock);

        $registrar = app(PermissionRegistrar::class);
        $permProp = new \ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new EloquentCollection);

        $this->assertTrue(Gate::forUser($superAdmin)->allows('view', $guruJournal));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('delete', $guruJournal));

        // Wali Kelas SD boleh melihat jurnal guru mapel di kelasnya (termasuk keterlambatan) + update + menghapus jurnal Inval buatannya sendiri
        $this->assertTrue(Gate::forUser($wali)->allows('view', $guruJournal));
        $this->assertTrue(Gate::forUser($wali)->allows('update', $guruJournal));
        $this->assertTrue(Gate::forUser($wali)->denies('delete', $guruJournal));
        $this->assertTrue(Gate::forUser($wali)->allows('delete', $waliInvalJournal));

        // Wali Kelas tidak boleh melihat jurnal kelas lain
        $foreignJournal = JurnalMengajar::make(['akademik_master_kelas_id' => 20, 'pengajar_nipy' => 'NIPY-GM-2', 'created_by' => 4]);
        $foreignJournal->id = 503;
        $this->assertTrue(Gate::forUser($wali)->denies('view', $foreignJournal));

        // Guru Mapel SD bisa kelola jurnal miliknya, ditolak untuk jurnal guru lain
        $this->assertTrue(Gate::forUser($guruMapel)->allows('view', $guruJournal));
        $this->assertTrue(Gate::forUser($guruMapel)->allows('update', $guruJournal));
        $this->assertTrue(Gate::forUser($guruMapel)->allows('delete', $guruJournal));
        $this->assertTrue(Gate::forUser($otherGuru)->denies('view', $guruJournal));
        $this->assertTrue(Gate::forUser($otherGuru)->denies('update', $guruJournal));
    }

    public function test_request_normalizes_actual_time_and_enforces_required_conditional_fields(): void
    {
        $request = new JurnalMengajarRequest;
        $refNorm = new \ReflectionMethod($request, 'normalizeNullableString');
        $this->assertSame('08:52', $refNorm->invoke($request, '08:52:00'));

        // Cek rule Inval wajib punya pengajar_nipy & non-mapel wajib punya kegiatan_label
        $formRequest = JurnalMengajarRequest::create('/guru-mapel/jurnal-mengajar', 'POST', [
            'status_kbm' => JurnalMengajar::STATUS_INVAL,
            'akademik_pelajaran_mata_pelajaran_id' => null,
            'tanggal' => '2026-12-21',
            'jam_mulai_ke' => 4,
            'jam_selesai_ke' => 5,
            'is_guru_terlambat' => true,
            'keterlambatan_guru_menit' => 0,
            'ringkasan_materi' => 'Latihan soal pecahan',
        ]);

        // Cek opsi presensi sesi valid mencakup sakit saat KBM dan izin pulang
        $this->assertArrayHasKey(JurnalMengajarPresensi::STATUS_SAKIT_SESI, JurnalMengajarPresensi::STATUS_SESI_OPTIONS);
        $this->assertArrayHasKey(JurnalMengajarPresensi::STATUS_IZIN_PULANG, JurnalMengajarPresensi::STATUS_SESI_OPTIONS);

        // Pastikan validator menolak status_sesi asing
        $v = Validator::make([
            'presensi_sesi' => [10 => ['status_sesi' => 'bolos_ngawur']],
        ], [
            'presensi_sesi.*.status_sesi' => ['nullable', 'in:'.implode(',', array_keys(JurnalMengajarPresensi::STATUS_SESI_OPTIONS))],
        ]);
        $this->assertTrue($v->fails());

        $vOk = Validator::make([
            'presensi_sesi' => [
                10 => ['status_sesi' => JurnalMengajarPresensi::STATUS_IZIN_PULANG, 'keterangan' => 'Dijemput ayah pkl 10.15'],
                11 => ['status_sesi' => JurnalMengajarPresensi::STATUS_SAKIT_SESI, 'keterangan' => 'Ke UKS'],
            ],
        ], [
            'presensi_sesi.*.status_sesi' => ['nullable', 'in:'.implode(',', array_keys(JurnalMengajarPresensi::STATUS_SESI_OPTIONS))],
        ]);
        $this->assertTrue($vOk->passes());
        $this->assertNotEmpty($formRequest->messages()['pengajar_nipy.required']);
    }

    public function test_dashboard_helper_merges_consecutive_blocks_and_jurnal_views_render_without_lazy_loading(): void
    {
        view()->share('errors', new ViewErrorBag);

        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta->id = 1;

        $waliKaryawan = Karyawan::make(['nipy' => 'NIPY-WALI-1', 'nama_lengkap' => 'Sari Wulandari', 'gelar' => 'S.Pd']);
        $guruMapelKaryawan = Karyawan::make(['nipy' => 'NIPY-GM-1', 'nama_lengkap' => 'Akbar Al Firdaus', 'gelar' => 'M.Pd.']);
        $waliUser = $this->makeUserWithRole('2', 'Sari Wulandari', 'wali kelas', 'NIPY-WALI-1');
        $waliUser->setRelation('karyawan', $waliKaryawan);

        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'karyawan_nipy' => 'NIPY-WALI-1',
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5 Al-Fatihah',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas->id = 10;

        $mapel = MataPelajaran::make(['singkatan' => 'PAI', 'nama_mata_pelajaran' => 'Pendidikan Agama Islam', 'unit' => 'SD', 'status' => true]);
        $mapel->id = 30;

        $jam4 = JamPelajaran::make(['jam_ke' => 4, 'unit' => 'SD', 'jam_mulai' => '08:40:00', 'jam_selesai' => '08:45:00']);
        $jam4->id = 4;
        $jam5 = JamPelajaran::make(['jam_ke' => 5, 'unit' => 'SD', 'jam_mulai' => '08:45:00', 'jam_selesai' => '09:15:00']);
        $jam5->id = 5;
        $jam6 = JamPelajaran::make(['jam_ke' => 6, 'unit' => 'SD', 'jam_mulai' => '09:15:00', 'jam_selesai' => '09:50:00']);
        $jam6->id = 6;

        $slot4 = JadwalPelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'akademik_pelajaran_jam_pelajaran_id' => 4,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'karyawan_nipy' => 'NIPY-GM-1',
            'hari' => 1,
            'ruang' => 'R.5A',
            'status' => true,
        ]);
        $slot4->id = 401;
        $slot4->setRelation('kelas', $kelas);
        $slot4->setRelation('jamPelajaran', $jam4);
        $slot4->setRelation('mataPelajaran', $mapel);
        $slot4->setRelation('guru', $guruMapelKaryawan);

        $slot5 = JadwalPelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'akademik_pelajaran_jam_pelajaran_id' => 5,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'karyawan_nipy' => 'NIPY-GM-1',
            'hari' => 1,
            'ruang' => 'R.5A',
            'status' => true,
        ]);
        $slot5->id = 402;
        $slot5->setRelation('kelas', $kelas);
        $slot5->setRelation('jamPelajaran', $jam5);
        $slot5->setRelation('mataPelajaran', $mapel);
        $slot5->setRelation('guru', $guruMapelKaryawan);

        $tp = TujuanPembelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'tingkatan_kelas' => '5',
            'kode_tp' => 'PAI.5.1',
            'lingkup_materi' => 'Akhlak Terpuji',
            'tujuan_pembelajaran' => 'Membiasakan sikap jujur dalam keseharian',
        ]);
        $tp->id = 70;

        $siswa1 = Siswa::make(['nis' => '202601', 'nama_lengkap' => 'Ani Kartika', 'jenis_kelamin' => 'P']);
        $anggota1 = AnggotaKelas::make(['siswa_nis' => '202601', 'akademik_master_kelas_id' => 10]);
        $anggota1->id = 901;
        $anggota1->setRelation('siswa', $siswa1);

        $presensiIzinPulang = JurnalMengajarPresensi::make([
            'jurnal_mengajar_id' => 801,
            'anggota_kelas_id' => 901,
            'status_harian_awal' => 'hadir',
            'status_sesi' => JurnalMengajarPresensi::STATUS_IZIN_PULANG,
            'keterangan' => 'Dijemput ayah pkl 09.00',
        ]);
        $presensiIzinPulang->id = 1;
        $presensiIzinPulang->setRelation('anggotaKelas', $anggota1);

        $jurnal = JurnalMengajar::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'akademik_pelajaran_jadwal_pelajaran_id' => 401,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'guru_jadwal_nipy' => 'NIPY-GM-1',
            'pengajar_nipy' => 'NIPY-GM-1',
            'tanggal' => '2026-12-21',
            'hari' => 1,
            'jam_mulai_ke' => 4,
            'jam_selesai_ke' => 5,
            'jam_mulai_waktu' => '08:40:00',
            'jam_selesai_waktu' => '09:15:00',
            'jumlah_jp' => 2,
            'status_kbm' => JurnalMengajar::STATUS_TERLAKSANA,
            'is_guru_terlambat' => true,
            'jam_masuk_guru' => '08:49:00',
            'keterlambatan_guru_menit' => 9,
            'keterangan_keterlambatan_guru' => 'Koordinasi pembina lomba',
            'ringkasan_materi' => 'Diskusi kisah teladan jujur dan praktik studi kasus',
            'tugas_pr' => 'Mengerjakan refleksi halaman 18',
            'created_by' => 3,
        ]);
        $jurnal->id = 801;
        $jurnal->setRelation('tahunAjaran', $ta);
        $jurnal->setRelation('kelas', $kelas);
        $jurnal->setRelation('mataPelajaran', $mapel);
        $jurnal->setRelation('guruJadwal', $guruMapelKaryawan);
        $jurnal->setRelation('pengajar', $guruMapelKaryawan);
        $jurnal->setRelation('tujuanPembelajaran', new EloquentCollection([$tp]));
        $jurnal->setRelation('presensiSesi', new EloquentCollection([$presensiIzinPulang]));

        // Cek penggabungan blok jadwal dashboard & pencocokan jurnal
        $blocks = JurnalMengajarService::mergeAndAnnotateDashboardSlots(
            new EloquentCollection([$slot4, $slot5]),
            collect([10 => collect([$jurnal])]),
            false
        );
        $this->assertCount(1, $blocks);
        $this->assertTrue($blocks->first()['isMerged']);
        $this->assertSame(4, $blocks->first()['jamMulaiKe']);
        $this->assertSame(5, $blocks->first()['jamSelesaiKe']);
        $this->assertSame($jurnal, $blocks->first()['jurnal']);

        // Unfilled Inval slot untuk Jam 6
        $slot6 = JadwalPelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'akademik_pelajaran_jam_pelajaran_id' => 6,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'karyawan_nipy' => 'NIPY-GM-1',
            'hari' => 1,
            'ruang' => 'R.5A',
            'status' => true,
        ]);
        $slot6->id = 403;
        $slot6->setRelation('kelas', $kelas);
        $slot6->setRelation('jamPelajaran', $jam6);
        $slot6->setRelation('mataPelajaran', $mapel);
        $slot6->setRelation('guru', $guruMapelKaryawan);

        $agendaBlocks = collect([
            [
                'primary' => $slot4,
                'slots' => [$slot4, $slot5],
                'jamSlots' => [$jam4, $jam5],
                'span' => 2,
                'rentangWaktu' => '08:40 - 09:15',
                'jamRangeLabel' => 'Jam ke-4–5',
                'isMerged' => true,
                'jamMulaiKe' => 4,
                'jamSelesaiKe' => 5,
                'jurnal' => $jurnal,
                'isOtherTeacherSlot' => true,
            ],
            [
                'primary' => $slot6,
                'slots' => [$slot6],
                'jamSlots' => [$jam6],
                'span' => 1,
                'rentangWaktu' => '09:15 - 09:50',
                'jamRangeLabel' => 'Jam ke-6',
                'isMerged' => false,
                'jamMulaiKe' => 6,
                'jamSelesaiKe' => 6,
                'jurnal' => null,
                'isOtherTeacherSlot' => true,
            ],
        ]);

        // Mock Scope agar @can('update', $jurnal) & @can('create', ...) berjalan tanpa query DB
        $scopeMock = $this->createMock(WaliKelasScopeService::class);
        $scopeMock->method('authorizeKelasIdForUser')->willReturn(['isEligible' => true, 'selectedKelas' => $kelas]);
        $this->app->instance(WaliKelasScopeService::class, $scopeMock);

        $registrar = app(PermissionRegistrar::class);
        $permProp = new \ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new EloquentCollection);

        Auth::shouldUse('web');
        Auth::setUser($waliUser);

        Model::preventLazyLoading(true);
        try {
            $indexHtml = view('kbm.jurnalMengajar.index', [
                'isEligible' => true,
                'ineligibleReason' => null,
                'nipy' => 'NIPY-WALI-1',
                'activeTahunAjaran' => $ta,
                'tahunAjaranOptions' => new EloquentCollection([$ta]),
                'selectedTahunAjaran' => $ta,
                'kelasOptions' => new EloquentCollection([$kelas]),
                'selectedKelas' => $kelas,
                'peranDiKelas' => 'Wali Kelas',
                'portalMode' => JurnalMengajarService::PORTAL_WALI_KELAS,
                'routePrefix' => 'wali-kelas.jurnal-mengajar',
                'selectedDate' => Carbon::create(2026, 12, 21),
                'selectedDateString' => '2026-12-21',
                'isToday' => true,
                'dateFilterActive' => true,
                'filters' => [
                    'tahun_ajaran_id' => '1',
                    'kelas_id' => '10',
                    'tanggal' => '2026-12-21',
                    'bulan' => '',
                    'status_kbm' => '',
                    'pengajar_nipy' => '',
                    'hanya_terlambat' => '',
                    'search' => '',
                ],
                'statusOptions' => JurnalMengajar::STATUS_OPTIONS,
                'agendaBlocks' => $agendaBlocks,
                'jurnalList' => new EloquentCollection([$jurnal]),
                'summary' => [
                    'total_jurnal' => 1,
                    'terlaksana' => 1,
                    'inval' => 0,
                    'tugas_mandiri' => 0,
                    'guru_terlambat' => 1,
                    'total_telat_menit' => 9,
                    'kejadian_siswa' => 1,
                    'sakit_sesi' => 0,
                    'izin_pulang' => 1,
                    'izin_kegiatan' => 0,
                    'alpa_sesi' => 0,
                    'agenda_total' => 2,
                    'agenda_terisi' => 1,
                    'agenda_belum' => 1,
                    'kelas_belum_jurnal' => 0,
                ],
                'guruOptions' => new EloquentCollection([$waliKaryawan, $guruMapelKaryawan]),
                'unfilledSdClassesCount' => 0,
            ])->render();

            $formHtml = view('kbm.jurnalMengajar.form', [
                'isEligible' => true,
                'portalMode' => JurnalMengajarService::PORTAL_WALI_KELAS,
                'routePrefix' => 'wali-kelas.jurnal-mengajar',
                'isEdit' => false,
                'jurnal' => null,
                'jadwalSlot' => $slot6,
                'selectedTa' => $ta,
                'kelasOptions' => new EloquentCollection([$kelas]),
                'selectedKelas' => $kelas,
                'selectedDate' => Carbon::create(2026, 12, 21),
                'selectedDateString' => '2026-12-21',
                'jamSlots' => new EloquentCollection([$jam4, $jam5, $jam6]),
                'jamMulaiKe' => 6,
                'jamSelesaiKe' => 6,
                'mapelOptions' => new EloquentCollection([$mapel]),
                'guruOptions' => new EloquentCollection([$waliKaryawan, $guruMapelKaryawan]),
                'tpOptions' => new EloquentCollection([$tp]),
                'statusOptions' => JurnalMengajar::STATUS_OPTIONS,
                'presensiSesiOptions' => JurnalMengajarPresensi::STATUS_SESI_OPTIONS,
                'selectedMapelId' => '30',
                'defaultKegiatanLabel' => '',
                'defaultStatusKbm' => JurnalMengajar::STATUS_INVAL,
                'defaultGuruJadwalNipy' => 'NIPY-GM-1',
                'defaultPengajarNipy' => 'NIPY-WALI-1',
                'selectedTpIds' => [],
                'studentAttendance' => [
                    'rows' => collect([[
                        'anggota_id' => 901,
                        'nis' => '202601',
                        'nama_lengkap' => 'Ani Kartika',
                        'jenis_kelamin' => 'P',
                        'daily_status' => 'hadir',
                        'daily_status_label' => 'Hadir',
                        'daily_locked' => false,
                        'daily_terlambat_menit' => 0,
                        'prior_events' => [[
                            'status_sesi' => JurnalMengajarPresensi::STATUS_IZIN_PULANG,
                            'status_label' => 'Izin Pulang',
                            'jam_label' => 'Jam ke-4',
                            'mapel_label' => 'Pendidikan Agama Islam',
                            'keterangan' => 'Dijemput ayah pkl 09.00',
                        ]],
                        'selected_status_sesi' => JurnalMengajarPresensi::STATUS_IZIN_PULANG,
                        'selected_keterangan' => 'Dijemput ayah pkl 09.00',
                    ]]),
                    'hasDailyPresensi' => true,
                    'summary' => ['total' => 1, 'hadir_harian' => 1, 'tidak_hadir_harian' => 0, 'kejadian_sesi' => 1, 'efektif_kbm' => 0],
                ],
            ])->render();

            $showHtml = view('kbm.jurnalMengajar.show', [
                'jurnal' => $jurnal,
                'portalMode' => JurnalMengajarService::PORTAL_WALI_KELAS,
                'routePrefix' => 'wali-kelas.jurnal-mengajar',
            ])->render();

            $ineligibleHtml = view('kbm.jurnalMengajar.ineligible', [
                'ineligibleReason' => 'non_sd_class_only',
                'portalMode' => JurnalMengajarService::PORTAL_WALI_KELAS,
                'activeTahunAjaran' => $ta,
            ])->render();

            $waliSidebarHtml = view('layouts.sidebar')->render();
            Auth::setUser($this->makeUserWithRole('3', 'Farhan Mapel', 'guru mapel sd', 'NIPY-GM-1'));
            $guruMapelSidebarHtml = view('layouts.sidebar')->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        // Pastikan fitur utama tampil bersih di view Wali Kelas & Detail
        $this->assertStringContainsString('Koordinasi pembina lomba', $indexHtml);
        $this->assertStringContainsString('Terlambat 9 menit (Masuk 08:49)', $indexHtml);
        $this->assertStringContainsString('Isi sebagai Inval', $indexHtml);
        $this->assertStringContainsString('Ani Kartika: Izin Pulang', $indexHtml);
        $this->assertStringContainsString('PAI.5.1', $indexHtml);

        $this->assertStringContainsString('Keterlambatan Guru Masuk Kelas', $formHtml);
        $this->assertStringContainsString('Izin Pulang', $formHtml);
        $this->assertStringContainsString('Dijemput ayah pkl 09.00', $formHtml);

        $this->assertStringContainsString('Koordinasi pembina lomba', $showHtml);
        $this->assertStringContainsString('Khusus Jenjang SD', $ineligibleHtml);

        $this->assertStringContainsString(route('wali-kelas.jurnal-mengajar.index'), $waliSidebarHtml);
        $this->assertStringContainsString(route('guru-mapel.jurnal-mengajar.index'), $guruMapelSidebarHtml);
    }

    public function test_rekap_semester_aggregation_tab_view_pdf_and_excel_export_work_without_lazy_loading(): void
    {
        view()->share('errors', new ViewErrorBag);

        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta->id = 1;

        $sekolah = Sekolah::make([
            'nama_yayasan' => 'Yayasan Prima Insani',
            'nama_sekolah' => 'SD Garut Islamic School Prima Insani',
            'kode_unit' => 'SD',
            'jenjang_kelas' => 'SD',
        ]);
        $sekolah->id = 1;

        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 1,
            'karyawan_nipy' => 'NIPY-WALI-1',
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5 Al-Fatihah',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas->id = 10;

        $pai = MataPelajaran::make(['singkatan' => 'PAI', 'nama_mata_pelajaran' => 'Pendidikan Agama Islam', 'unit' => 'SD', 'status' => true]);
        $pai->id = 30;
        $mtk = MataPelajaran::make(['singkatan' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'unit' => 'SD', 'status' => true]);
        $mtk->id = 31;

        $guruMapel = Karyawan::make(['nipy' => 'NIPY-GM-1', 'nama_lengkap' => 'Akbar Al Firdaus', 'gelar' => 'M.Pd.']);
        $waliKaryawan = Karyawan::make(['nipy' => 'NIPY-WALI-1', 'nama_lengkap' => 'Sari Wulandari', 'gelar' => 'S.Pd']);
        $waliUser = $this->makeUserWithRole('2', 'Sari Wulandari', 'wali kelas', 'NIPY-WALI-1');
        $waliUser->setRelation('karyawan', $waliKaryawan);

        $tp1 = TujuanPembelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'tingkatan_kelas' => '5',
            'kode_tp' => 'PAI.5.1',
            'tujuan_pembelajaran' => 'Sikap jujur',
        ]);
        $tp1->id = 70;

        $tp2 = TujuanPembelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'tingkatan_kelas' => '5',
            'kode_tp' => 'PAI.5.2',
            'tujuan_pembelajaran' => 'Sikap amanah',
        ]);
        $tp2->id = 71;

        $tpMtk1 = TujuanPembelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_pelajaran_mata_pelajaran_id' => 31,
            'tingkatan_kelas' => '5',
            'kode_tp' => 'MTK.5.1',
            'tujuan_pembelajaran' => 'Operasi pecahan',
        ]);
        $tpMtk1->id = 72;

        $siswa1 = Siswa::make(['nis' => '202601', 'nama_lengkap' => 'Ani Kartika', 'jenis_kelamin' => 'P']);
        $anggota1 = AnggotaKelas::make(['siswa_nis' => '202601', 'akademik_master_kelas_id' => 10]);
        $anggota1->id = 901;
        $anggota1->setRelation('siswa', $siswa1);

        $presensiPulang = JurnalMengajarPresensi::make([
            'jurnal_mengajar_id' => 801,
            'anggota_kelas_id' => 901,
            'status_harian_awal' => 'hadir',
            'status_sesi' => JurnalMengajarPresensi::STATUS_IZIN_PULANG,
            'keterangan' => 'Dijemput orang tua pkl 09.00',
        ]);
        $presensiPulang->id = 1;
        $presensiPulang->setRelation('anggotaKelas', $anggota1);

        $jurnal1 = JurnalMengajar::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'guru_jadwal_nipy' => 'NIPY-GM-1',
            'pengajar_nipy' => 'NIPY-GM-1',
            'tanggal' => '2026-12-21',
            'hari' => 1,
            'jam_mulai_ke' => 4,
            'jam_selesai_ke' => 5,
            'jam_mulai_waktu' => '08:40:00',
            'jam_selesai_waktu' => '09:15:00',
            'jumlah_jp' => 2,
            'status_kbm' => JurnalMengajar::STATUS_TERLAKSANA,
            'is_guru_terlambat' => true,
            'jam_masuk_guru' => '08:49:00',
            'keterlambatan_guru_menit' => 9,
            'keterangan_keterlambatan_guru' => 'Koordinasi pembina',
            'ringkasan_materi' => 'Adab jujur',
        ]);
        $jurnal1->id = 801;
        $jurnal1->setRelation('tahunAjaran', $ta);
        $jurnal1->setRelation('kelas', $kelas);
        $jurnal1->setRelation('mataPelajaran', $pai);
        $jurnal1->setRelation('guruJadwal', $guruMapel);
        $jurnal1->setRelation('pengajar', $guruMapel);
        $jurnal1->setRelation('tujuanPembelajaran', new EloquentCollection([$tp1]));
        $jurnal1->setRelation('presensiSesi', new EloquentCollection([$presensiPulang]));

        $jurnal2 = JurnalMengajar::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'guru_jadwal_nipy' => 'NIPY-GM-1',
            'pengajar_nipy' => 'NIPY-WALI-1',
            'tanggal' => '2026-12-22',
            'hari' => 2,
            'jam_mulai_ke' => 1,
            'jam_selesai_ke' => 1,
            'jam_mulai_waktu' => '07:15:00',
            'jam_selesai_waktu' => '07:30:00',
            'jumlah_jp' => 1,
            'status_kbm' => JurnalMengajar::STATUS_INVAL,
            'is_guru_terlambat' => false,
            'ringkasan_materi' => 'Review jujur oleh wali kelas',
        ]);
        $jurnal2->id = 802;
        $jurnal2->setRelation('tahunAjaran', $ta);
        $jurnal2->setRelation('kelas', $kelas);
        $jurnal2->setRelation('mataPelajaran', $pai);
        $jurnal2->setRelation('guruJadwal', $guruMapel);
        $jurnal2->setRelation('pengajar', $waliKaryawan);
        $jurnal2->setRelation('tujuanPembelajaran', new EloquentCollection);
        $jurnal2->setRelation('presensiSesi', new EloquentCollection);

        $jurnal3 = JurnalMengajar::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 10,
            'akademik_pelajaran_mata_pelajaran_id' => 30,
            'guru_jadwal_nipy' => 'NIPY-GM-1',
            'pengajar_nipy' => 'NIPY-GM-1',
            'tanggal' => '2026-12-23',
            'hari' => 3,
            'jam_mulai_ke' => 2,
            'jam_selesai_ke' => 3,
            'jam_mulai_waktu' => '07:45:00',
            'jam_selesai_waktu' => '08:25:00',
            'jumlah_jp' => 2,
            'status_kbm' => JurnalMengajar::STATUS_TUGAS_MANDIRI,
            'is_guru_terlambat' => false,
            'ringkasan_materi' => 'Latihan LKS mandiri saat rapat',
        ]);
        $jurnal3->id = 803;
        $jurnal3->setRelation('tahunAjaran', $ta);
        $jurnal3->setRelation('kelas', $kelas);
        $jurnal3->setRelation('mataPelajaran', $pai);
        $jurnal3->setRelation('guruJadwal', $guruMapel);
        $jurnal3->setRelation('pengajar', $guruMapel);
        $jurnal3->setRelation('tujuanPembelajaran', new EloquentCollection);
        $jurnal3->setRelation('presensiSesi', new EloquentCollection);

        $jurnalList = new EloquentCollection([$jurnal1, $jurnal2, $jurnal3]);
        $masterTps = new EloquentCollection([$tp1, $tp2, $tpMtk1]);
        $scheduledPairs = [
            ['kelas' => $kelas, 'mapel' => $pai],
            ['kelas' => $kelas, 'mapel' => $mtk],
        ];

        Model::preventLazyLoading(true);
        try {
            $rekap = JurnalMengajarService::aggregateSemesterRekap($jurnalList, $masterTps, $scheduledPairs);

            // 1. Cek agregasi Guru (Mengajar & JP hanya menghitung terlaksana+inval, Tugas Mandiri terpisah), Mapel & Progres TP, dan Kejadian Siswa
            $this->assertCount(2, $rekap['teacherRows']);
            $gmRow = $rekap['teacherRows']->firstWhere('nipy', 'NIPY-GM-1');
            $this->assertSame(2, $gmRow['total_sesi']);
            $this->assertSame(4, $gmRow['total_jp']);
            $this->assertSame(1, $gmRow['mengajar_sesi']);
            $this->assertSame(2, $gmRow['mengajar_jp']);
            $this->assertSame(1, $gmRow['kelas_count']);
            $this->assertSame(1, $gmRow['hari_count']);
            $this->assertSame(1, $gmRow['tugas_mandiri']);
            $this->assertSame(1, $gmRow['terlambat_count']);
            $this->assertSame(9, $gmRow['total_telat_menit']);

            $waliRow = $rekap['teacherRows']->firstWhere('nipy', 'NIPY-WALI-1');
            $this->assertSame(1, $waliRow['inval']);
            $this->assertSame(1, $waliRow['mengajar_sesi']);
            $this->assertSame(1, $waliRow['mengajar_jp']);
            $this->assertSame(1, $waliRow['kelas_count']);
            $this->assertSame(1, $waliRow['hari_count']);

            $paiRow = $rekap['mapelTpRows']->firstWhere('mapel_id', 30);
            $this->assertSame(3, $paiRow['total_pertemuan']);
            $this->assertSame(5, $paiRow['total_jp']);
            $this->assertSame(1, $paiRow['covered_tp_count']);
            $this->assertSame(2, $paiRow['master_tp_count']);
            $this->assertSame(50.0, $paiRow['progress_tp_pct']);
            $this->assertSame(['PAI.5.1'], $paiRow['covered_tp_codes']);
            $this->assertSame(['PAI.5.2'], $paiRow['uncovered_tp_codes']);

            $mtkRow = $rekap['mapelTpRows']->firstWhere('mapel_id', 31);
            $this->assertSame(0, $mtkRow['total_pertemuan']);
            $this->assertSame(0.0, $mtkRow['progress_tp_pct']);

            $this->assertCount(1, $rekap['studentEventRows']);
            $this->assertSame(1, $rekap['studentEventRows']->first()['izin_pulang']);

            $payload = [
                'isEligible' => true,
                'ineligibleReason' => null,
                'nipy' => 'NIPY-WALI-1',
                'activeTahunAjaran' => $ta,
                'tahunAjaranOptions' => new EloquentCollection([$ta]),
                'selectedTahunAjaran' => $ta,
                'kelasOptions' => new EloquentCollection([$kelas]),
                'selectedKelas' => $kelas,
                'peranDiKelas' => 'Wali Kelas',
                'portalMode' => JurnalMengajarService::PORTAL_WALI_KELAS,
                'routePrefix' => 'wali-kelas.jurnal-mengajar',
                'activeTab' => JurnalMengajarService::TAB_REKAP,
                'periodeMode' => JurnalMengajarService::PERIODE_SEMESTER,
                'periodLabel' => '1 Semester Penuh — 2026/2027 (Semester 1)',
                'monthOptions' => ['2026-07' => 'Juli 2026', '2026-12' => 'Desember 2026'],
                'selectedDate' => Carbon::create(2026, 12, 22),
                'selectedDateString' => '2026-12-22',
                'isToday' => true,
                'dateFilterActive' => false,
                'filters' => [
                    'tab' => 'rekap',
                    'periode_mode' => 'semester',
                    'tahun_ajaran_id' => '1',
                    'kelas_id' => '10',
                    'tanggal' => '2026-12-22',
                    'bulan' => '',
                    'status_kbm' => '',
                    'pengajar_nipy' => '',
                    'hanya_terlambat' => '',
                    'search' => '',
                ],
                'statusOptions' => JurnalMengajar::STATUS_OPTIONS,
                'agendaBlocks' => collect(),
                'jurnalList' => $jurnalList,
                'summary' => [
                    'total_jurnal' => 3,
                    'terlaksana' => 1,
                    'inval' => 1,
                    'tugas_mandiri' => 1,
                    'guru_terlambat' => 1,
                    'total_telat_menit' => 9,
                    'kejadian_siswa' => 1,
                    'sakit_sesi' => 0,
                    'izin_pulang' => 1,
                    'izin_kegiatan' => 0,
                    'alpa_sesi' => 0,
                    'agenda_total' => 0,
                    'agenda_terisi' => 0,
                    'agenda_belum' => 0,
                    'kelas_belum_jurnal' => 0,
                ],
                'rekapSemester' => $rekap,
                'guruOptions' => new EloquentCollection([$waliKaryawan, $guruMapel]),
                'unfilledSdClassesCount' => 0,
                'sekolah' => $sekolah,
                'kelas' => $kelas,
                'logoDataUri' => null,
                'printedAt' => '22 Desember 2026 06:50',
                'printedBy' => 'Sari Wulandari',
            ];

            $scopeMock = $this->createMock(WaliKelasScopeService::class);
            $scopeMock->method('authorizeKelasIdForUser')->willReturn(['isEligible' => true, 'selectedKelas' => $kelas]);
            $this->app->instance(WaliKelasScopeService::class, $scopeMock);

            $registrar = app(PermissionRegistrar::class);
            $permProp = new \ReflectionProperty($registrar, 'permissions');
            $permProp->setAccessible(true);
            $permProp->setValue($registrar, new EloquentCollection);

            Auth::shouldUse('web');
            Auth::setUser($waliUser);

            // 2. Render Tab Rekap Semester view
            $rekapViewHtml = view('kbm.jurnalMengajar.index', $payload)->render();
            $this->assertStringContainsString('id="jmRekapPanel"', $rekapViewHtml);
            $this->assertStringContainsString('Rekap Realisasi Mengajar &amp; Keterlambatan Guru', $rekapViewHtml);
            $this->assertStringContainsString('1 / 2 TP (50%)', $rekapViewHtml);
            $this->assertStringContainsString('PAI.5.1', $rekapViewHtml);
            $this->assertStringContainsString('PAI.5.2', $rekapViewHtml);
            $this->assertStringContainsString('MTK.5.1', $rekapViewHtml);
            $this->assertStringContainsString('Ani Kartika', $rekapViewHtml);
            $this->assertStringContainsString(route('wali-kelas.jurnal-mengajar.export-excel'), $rekapViewHtml);
            $this->assertStringContainsString(route('wali-kelas.jurnal-mengajar.export-pdf'), $rekapViewHtml);

            // 3. Render PDF view Rekap Semester
            $pdfHtml = view('pdf.kbm.jurnal-rekap', $payload)->render();
            $this->assertStringContainsString('Rekap Semester Jurnal Mengajar KBM (Jenjang SD)', $pdfHtml);
            $this->assertStringContainsString('SD Garut Islamic School Prima Insani', $pdfHtml);
            $this->assertStringContainsString('1/2', $pdfHtml);
            $this->assertStringContainsString('Ani Kartika', $pdfHtml);

            // 4. Instansiasi multi-sheet Excel Export
            $export = new JurnalRekapExport($payload);
            $sheets = $export->sheets();
            $this->assertCount(4, $sheets);
            $this->assertSame('Rekap Guru', $sheets[0]->title());
            $this->assertSame('Progres Mapel & TP', $sheets[1]->title());
            $this->assertSame('Kejadian Siswa KBM', $sheets[2]->title());
            $this->assertSame('Log Detail Jurnal', $sheets[3]->title());
            $this->assertGreaterThan(5, count($sheets[0]->array()));
            $this->assertGreaterThan(5, count($sheets[1]->array()));
            $this->assertGreaterThan(5, count($sheets[2]->array()));
            $this->assertGreaterThan(5, count($sheets[3]->array()));
        } finally {
            Model::preventLazyLoading(false);
        }
    }
}
