<?php

namespace Tests\Unit;

use App\Http\Controllers\UnitContextController;
use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaJemputan;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\DaftarJilid;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Jemputan;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\KomentarRapor;
use App\Models\Admin\DataMaster\KomentarT2q;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\SiswaMutasi;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\TargetCapaian;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\DataMaster\UserUnitScope;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Models\Admin\Informasi\Pengumuman;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\Admin\Pelajaran\KelompokPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\AspekTp;
use App\Models\Admin\Penilaian\CatatanRaporWali;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PenilaianFinalisasi;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\Admin\Penilaian\SumatifBab;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\Admin\Prestasi\PrestasiSiswa;
use App\Models\Admin\T2q\YaumiyahTahfizh;
use App\Models\Admin\T2q\YaumiyahTahsin;
use App\Models\Admin\TujuanPembelajaran\TujuanPembelajaran;
use App\Models\User;
use App\Services\Admin\DataMaster\AnggotaEkstrakurikulerService;
use App\Services\Admin\DataMaster\AnggotaT2qService;
use App\Services\Admin\DataMaster\BankKomentarService;
use App\Services\Admin\DataMaster\EkstrakurikulerService;
use App\Services\Admin\DataMaster\KelasService;
use App\Services\Admin\DataMaster\SiswaMutasiService;
use App\Services\Admin\DataMaster\SiswaService;
use App\Services\Admin\DataMaster\TitimangsaService;
use App\Services\Admin\Informasi\KalenderAkademikService;
use App\Services\Admin\Informasi\PengumumanService;
use App\Services\Admin\Pelajaran\JamPelajaranService;
use App\Services\Admin\Pelajaran\MataPelajaranService;
use App\Services\Admin\Prestasi\PrestasiSiswaService;
use App\Services\Admin\TujuanPembelajaran\TujuanPembelajaranService;
use App\Services\Admin\UnitScopeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ViewErrorBag;
use ReflectionMethod;
use ReflectionProperty;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MultiUnitScopingTest extends TestCase
{
    private function makeRole(string $name): Role
    {
        $role = new Role;
        $role->setRawAttributes(['name' => $name, 'guard_name' => 'web']);
        $role->setRelation('permissions', new Collection);

        return $role;
    }

    private function makeSekolah(int $id, string $kodeUnit, string $jenjang, string $nama, int $urutan, bool $status = true): Sekolah
    {
        $sekolah = Sekolah::make([
            'kode_unit' => $kodeUnit,
            'urutan' => $urutan,
            'jenjang_kelas' => $jenjang,
            'nama_yayasan' => 'Yayasan Prima Insani',
            'nama_sekolah' => $nama,
            'status' => $status,
        ]);
        $sekolah->id = $id;

        return $sekolah;
    }

    /**
     * @param  list<Sekolah>  $assignedSchools
     */
    private function makeAdminUnitUser(int $id, array $assignedSchools, ?int $defaultSekolahId = null): User
    {
        $user = new User;
        $user->setRawAttributes([
            'id' => $id,
            'name' => "Admin Unit #{$id}",
            'email' => "admin.unit{$id}@primainsani.sch.id",
            'no_induk' => "UNIT-{$id}",
        ]);
        $user->setRelation('roles', new Collection([$this->makeRole(UnitScopeService::ROLE_ADMIN_UNIT)]));
        $user->setRelation('permissions', new Collection);
        $user->setRelation('karyawan', null);

        $scoped = new Collection;
        foreach ($assignedSchools as $index => $school) {
            $clone = clone $school;
            $pivot = new Pivot;
            $pivot->setRawAttributes([
                'user_id' => $id,
                'akademik_master_sekolah_id' => (int) $school->id,
                'is_default' => $defaultSekolahId !== null
                    ? ((int) $school->id === $defaultSekolahId ? 1 : 0)
                    : ($index === 0 ? 1 : 0),
            ]);
            $clone->setRelation('pivot', $pivot);
            $scoped->push($clone);
        }
        $user->setRelation('scopedSekolahs', $scoped);

        $scopes = new Collection($scoped->map(static function (Sekolah $s) use ($id): UserUnitScope {
            $scope = UserUnitScope::make([
                'user_id' => $id,
                'akademik_master_sekolah_id' => (int) $s->id,
                'is_default' => (bool) $s->pivot?->is_default,
            ]);
            $scope->id = ((int) $s->id) + 1000;
            $scope->setRelation('sekolah', $s);

            return $scope;
        })->all());
        $user->setRelation('unitScopes', $scopes);

        return $user;
    }

    private function makeSuperAdminUser(): User
    {
        $user = new User;
        $user->setRawAttributes([
            'id' => 900,
            'name' => 'Super Admin Yayasan',
            'email' => 'yayasan@primainsani.sch.id',
            'no_induk' => 'YYS-001',
        ]);
        $user->setRelation('roles', new Collection([$this->makeRole(UnitScopeService::ROLE_SUPER_ADMIN)]));
        $user->setRelation('permissions', new Collection);
        $user->setRelation('karyawan', null);

        return $user;
    }

    public function test_sekolah_resolution_distinguishes_multiple_schools_of_same_jenjang(): void
    {
        $sd1 = $this->makeSekolah(10, 'SD-1', 'SD', 'SD Prima Insani Kampus 1', 30);
        $sd2 = $this->makeSekolah(11, 'SD-2', 'SD', 'SD Prima Insani Kampus 2', 31);
        $tk = $this->makeSekolah(2, 'TK', 'TK', 'TK Prima Insani', 20);
        $inactiveSd3 = $this->makeSekolah(12, 'SD-3', 'SD', 'SD Nonaktif', 32, false);

        $pool = new Collection([$tk, $sd1, $sd2, $inactiveSd3]);

        Model::preventLazyLoading(true);
        try {
            $this->assertSame($sd2, Sekolah::resolveFromCollection($pool, 'SD', 11));
            $this->assertSame($sd1, Sekolah::resolveFromCollection($pool, 'SD', 10));
            $this->assertSame($sd1, Sekolah::resolveFromCollection($pool, 'SD', null));
            $this->assertSame($sd1, Sekolah::resolveFromCollection($pool, 'SD', 12));
            $this->assertSame('SD Prima Insani Kampus 1 (SD-1)', $sd1->display_label);
            $this->assertSame('SD Prima Insani Kampus 2 (SD-2)', $sd2->display_label);
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_unit_scope_context_resolution_switching_and_fail_closed_behavior(): void
    {
        $session = app('session.store');
        $session->forget(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID);
        request()->setLaravelSession($session);

        $sd1 = $this->makeSekolah(10, 'SD-1', 'SD', 'SD Prima Insani 1', 30);
        $sd2 = $this->makeSekolah(11, 'SD-2', 'SD', 'SD Prima Insani 2', 31);
        $tk = $this->makeSekolah(2, 'TK', 'TK', 'TK Prima Insani', 20);

        $unitScope = app(UnitScopeService::class);

        $singleSd1Admin = $this->makeAdminUnitUser(1, [$sd1]);
        $ctx1 = $unitScope->resolveContext($singleSd1Admin);
        $this->assertTrue($ctx1['isAdminUnit']);
        $this->assertFalse($ctx1['isSuperAdmin']);
        $this->assertFalse($ctx1['isAllUnitsMode']);
        $this->assertSame([10], $ctx1['allowedSekolahIds']);
        $this->assertSame(['SD'], $ctx1['allowedJenjangs']);
        $this->assertSame(10, $ctx1['activeSekolahId']);
        $this->assertSame('SD', $ctx1['activeJenjang']);
        $this->assertSame('SD-1', $ctx1['activeKodeUnit']);
        $this->assertFalse($ctx1['canSwitchUnit']);

        $multiSdAdmin = $this->makeAdminUnitUser(2, [$sd1, $sd2], 11);
        $ctxMulti = $unitScope->resolveContext($multiSdAdmin);
        $this->assertTrue($ctxMulti['canSwitchUnit']);
        $this->assertSame([10, 11], $ctxMulti['allowedSekolahIds']);
        $this->assertSame(11, $ctxMulti['activeSekolahId']);
        $this->assertSame('SD-2', $ctxMulti['activeKodeUnit']);

        $switched = $unitScope->switchActiveSekolah($multiSdAdmin, 10);
        $this->assertSame(10, $switched?->id);
        $this->assertSame(10, $unitScope->resolveContext($multiSdAdmin)['activeSekolahId']);

        // Session tampering to unauthorized school falls back safely to default school
        $session->put(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID, $tk->id);
        $tamperedCtx = $unitScope->resolveContext($multiSdAdmin);
        $this->assertSame(11, $tamperedCtx['activeSekolahId']);

        // Switching directly to unauthorized school aborts 403
        try {
            $unitScope->switchActiveSekolah($singleSd1Admin, $sd2->id);
            $this->fail('Switching to an unassigned school must abort 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            $session->forget(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID);
        }

        // Unassigned Admin Unit fails closed
        $unassignedAdmin = $this->makeAdminUnitUser(3, []);
        $emptyCtx = $unitScope->resolveContext($unassignedAdmin);
        $this->assertSame(UnitScopeService::EMPTY_SCOPE_SENTINEL, $emptyCtx['activeSekolahId']);
        $this->assertSame('__EMPTY__', $emptyCtx['activeJenjang']);
        $this->assertSame([], $emptyCtx['allowedSekolahIds']);
        $this->assertStringContainsString('1 = 0', $unitScope->scopeBySekolah(Kelas::query(), $unassignedAdmin)->toSql());
        $this->assertStringContainsString('1 = 0', $unitScope->scopeSiswaQuery(Siswa::query(), $unassignedAdmin)->toSql());
        $this->assertStringContainsString('1 = 0', $unitScope->scopeByJenjang(MataPelajaran::query(), $unassignedAdmin)->toSql());

        try {
            $unitScope->authorizeSekolahId($unassignedAdmin, 10, 'SD');
            $this->fail('Unassigned admin must receive 403 on authorizeSekolahId.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_same_jenjang_schools_isolate_operational_models_while_sharing_jenjang_curriculum_and_blocking_yayasan_only(): void
    {
        session()->forget(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID);

        $sd1 = $this->makeSekolah(10, 'SD-1', 'SD', 'SD Prima Insani 1', 30);
        $sd2 = $this->makeSekolah(11, 'SD-2', 'SD', 'SD Prima Insani 2', 31);
        $tk = $this->makeSekolah(2, 'TK', 'TK', 'TK Prima Insani', 20);

        $adminSd1 = $this->makeAdminUnitUser(101, [$sd1]);
        $adminSd2 = $this->makeAdminUnitUser(102, [$sd2]);
        $adminTk = $this->makeAdminUnitUser(103, [$tk]);
        $superAdmin = $this->makeSuperAdminUser();

        $kelasSd1 = Kelas::make(['akademik_master_sekolah_id' => 10, 'jenjang_kelas' => 'SD', 'nama_kelas' => '1A']);
        $kelasSd1->id = 100;
        $kelasSd2 = Kelas::make(['akademik_master_sekolah_id' => 11, 'jenjang_kelas' => 'SD', 'nama_kelas' => '1B']);
        $kelasSd2->id = 200;

        $siswaSd1 = Siswa::make(['nis' => 'S001', 'akademik_master_sekolah_id' => 10, 'akademik_master_kelas_id' => 100]);
        $siswaSd1->setRelation('kelas', $kelasSd1);
        $siswaSd2 = Siswa::make(['nis' => 'S002', 'akademik_master_sekolah_id' => null, 'akademik_master_kelas_id' => 200]);
        $siswaSd2->setRelation('kelas', $kelasSd2);

        $anggotaKelasSd1 = AnggotaKelas::make(['siswa_nis' => 'S001', 'akademik_master_kelas_id' => 100]);
        $anggotaKelasSd1->id = 1001;
        $anggotaKelasSd1->setRelation('kelas', $kelasSd1);
        $anggotaKelasSd2 = AnggotaKelas::make(['siswa_nis' => 'S002', 'akademik_master_kelas_id' => 200]);
        $anggotaKelasSd2->id = 1002;
        $anggotaKelasSd2->setRelation('kelas', $kelasSd2);

        $anggotaT2qSd1 = AnggotaT2q::make(['anggota_kelas_id' => 1001]);
        $anggotaT2qSd1->setRelation('anggotaKelas', $anggotaKelasSd1);
        $anggotaT2qSd2 = AnggotaT2q::make(['anggota_kelas_id' => 1002]);
        $anggotaT2qSd2->setRelation('anggotaKelas', $anggotaKelasSd2);

        $prestasiSd1 = PrestasiSiswa::make(['nama_prestasi' => 'Lomba SD1']);
        $prestasiSd1->setRelation('siswa', new Collection([$siswaSd1]));
        $prestasiSd2 = PrestasiSiswa::make(['nama_prestasi' => 'Lomba SD2']);
        $prestasiSd2->setRelation('siswa', new Collection([$siswaSd2]));

        $agendaSd1 = KalenderAkademik::make(['akademik_master_sekolah_id' => 10, 'unit' => 'SD', 'judul' => 'Event SD1']);
        $agendaSd2 = KalenderAkademik::make(['akademik_master_sekolah_id' => 11, 'unit' => 'SD', 'judul' => 'Event SD2']);
        $agendaGlobal = KalenderAkademik::make(['akademik_master_sekolah_id' => null, 'unit' => 'Semua Unit', 'judul' => 'Event Global']);

        $pengumumanSd1 = Pengumuman::make(['akademik_master_sekolah_id' => 10, 'unit' => 'SD', 'judul' => 'Info SD1']);
        $pengumumanSd2 = Pengumuman::make(['akademik_master_sekolah_id' => 11, 'unit' => 'SD', 'judul' => 'Info SD2']);
        $pengumumanGlobal = Pengumuman::make(['akademik_master_sekolah_id' => null, 'unit' => 'Semua Unit', 'judul' => 'Info Yayasan']);

        $mutasiSd1 = SiswaMutasi::make(['akademik_master_sekolah_id' => 10, 'unit' => 'SD']);
        $mutasiSd2 = SiswaMutasi::make(['akademik_master_sekolah_id' => 11, 'unit' => 'SD']);

        // Kurikulum shared per jenjang (SD-1 & SD-2 sama-sama SD -> shared, TK -> blocked)
        $mapelSd = MataPelajaran::make(['unit' => 'SD', 'nama_mata_pelajaran' => 'Matematika']);
        $ekskulSd = Ekstrakurikuler::make(['unit' => 'SD', 'nama_ekstrakurikuler' => 'Pramuka']);
        $komentarSd = KomentarRapor::make(['jenjang' => 'SD', 'judul' => 'Template SD']);
        $komentarUmum = KomentarRapor::make(['jenjang' => null, 'judul' => 'Template Global']);
        $tpSd = TujuanPembelajaran::make(['akademik_pelajaran_mata_pelajaran_id' => 1]);
        $tpSd->setRelation('mataPelajaran', $mapelSd);
        $kkmSd = Kkm::make(['akademik_pelajaran_mata_pelajaran_id' => 1]);
        $kkmSd->setRelation('mataPelajaran', $mapelSd);
        $sumatifSd = SumatifBab::make(['akademik_pelajaran_mata_pelajaran_id' => 1]);
        $sumatifSd->setRelation('mataPelajaran', $mapelSd);
        $aspekSd = AspekTp::make(['akademik_tp_tujuan_pembelajaran_id' => 1]);
        $aspekSd->setRelation('tujuanPembelajaran', $tpSd);

        $unitScope = app(UnitScopeService::class);
        $registrar = app(PermissionRegistrar::class);
        $permProp = new ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new Collection);

        Model::preventLazyLoading(true);
        try {
            // Operational isolation between SD-1 and SD-2
            foreach ([
                [$kelasSd1, $kelasSd2],
                [$siswaSd1, $siswaSd2],
                [$prestasiSd1, $prestasiSd2],
                [$anggotaKelasSd1, $anggotaKelasSd2],
                [AnggotaEkstrakurikuler::make(['anggota_kelas_id' => 1001])->setRelation('anggotaKelas', $anggotaKelasSd1), AnggotaEkstrakurikuler::make(['anggota_kelas_id' => 1002])->setRelation('anggotaKelas', $anggotaKelasSd2)],
                [$anggotaT2qSd1, $anggotaT2qSd2],
                [PresensiSiswa::make(['anggota_kelas_id' => 1001])->setRelation('anggotaKelas', $anggotaKelasSd1), PresensiSiswa::make(['anggota_kelas_id' => 1002])->setRelation('anggotaKelas', $anggotaKelasSd2)],
                [YaumiyahTahsin::make()->setRelation('anggotaT2q', $anggotaT2qSd1), YaumiyahTahsin::make()->setRelation('anggotaT2q', $anggotaT2qSd2)],
                [YaumiyahTahfizh::make()->setRelation('anggotaT2q', $anggotaT2qSd1), YaumiyahTahfizh::make()->setRelation('anggotaT2q', $anggotaT2qSd2)],
                [Titimangsa::make(['akademik_master_sekolah_id' => 10, 'jenjang_kelas' => 'SD']), Titimangsa::make(['akademik_master_sekolah_id' => 11, 'jenjang_kelas' => 'SD'])],
                [JamPelajaran::make(['akademik_master_sekolah_id' => 10, 'unit' => 'SD']), JamPelajaran::make(['akademik_master_sekolah_id' => 11, 'unit' => 'SD'])],
                [JadwalPelajaran::make(['akademik_master_kelas_id' => 100])->setRelation('kelas', $kelasSd1), JadwalPelajaran::make(['akademik_master_kelas_id' => 200])->setRelation('kelas', $kelasSd2)],
                [PenilaianFinalisasi::make(['akademik_master_kelas_id' => 100])->setRelation('kelas', $kelasSd1), PenilaianFinalisasi::make(['akademik_master_kelas_id' => 200])->setRelation('kelas', $kelasSd2)],
                [CatatanRaporWali::make(['anggota_kelas_id' => 1001])->setRelation('anggotaKelas', $anggotaKelasSd1), CatatanRaporWali::make(['anggota_kelas_id' => 1002])->setRelation('anggotaKelas', $anggotaKelasSd2)],
                [RekapMapel::make(['anggota_kelas_id' => 1001])->setRelation('anggotaKelas', $anggotaKelasSd1), RekapMapel::make(['anggota_kelas_id' => 1002])->setRelation('anggotaKelas', $anggotaKelasSd2)],
                [$agendaSd1, $agendaSd2],
                [$pengumumanSd1, $pengumumanSd2],
                [$mutasiSd1, $mutasiSd2],
            ] as [$sd1Model, $sd2Model]) {
                $class = get_class($sd1Model);
                $this->assertTrue($unitScope->authorizeModelForAdminUnit($adminSd1, $sd1Model), "SD-1 admin should access own {$class}");
                $this->assertFalse($unitScope->authorizeModelForAdminUnit($adminSd1, $sd2Model), "SD-1 admin must NOT access SD-2 {$class}");
                $this->assertTrue($unitScope->authorizeModelForAdminUnit($adminSd2, $sd2Model), "SD-2 admin should access own {$class}");
            }

            // Global items remain uneditable for Admin Unit
            $this->assertFalse($unitScope->authorizeModelForAdminUnit($adminSd1, $agendaGlobal));
            $this->assertFalse($unitScope->authorizeModelForAdminUnit($adminSd1, $pengumumanGlobal));
            $this->assertFalse($unitScope->authorizeModelForAdminUnit($adminSd1, $komentarUmum));
            $this->assertTrue($unitScope->authorizeModelForAdminUnit($superAdmin, $agendaGlobal));
            $this->assertTrue($unitScope->authorizeModelForAdminUnit($superAdmin, $pengumumanGlobal));

            // Shared jenjang curriculum: SD-1 & SD-2 allowed, TK blocked
            foreach ([$mapelSd, $ekskulSd, $komentarSd, $tpSd, $kkmSd, $sumatifSd, $aspekSd] as $sharedSdCurriculum) {
                $class = get_class($sharedSdCurriculum);
                $this->assertTrue($unitScope->authorizeModelForAdminUnit($adminSd1, $sharedSdCurriculum), "SD-1 allowed on {$class}");
                $this->assertTrue($unitScope->authorizeModelForAdminUnit($adminSd2, $sharedSdCurriculum), "SD-2 allowed on {$class}");
                $this->assertFalse($unitScope->authorizeModelForAdminUnit($adminTk, $sharedSdCurriculum), "TK blocked on {$class}");
            }

            // Gate / Policy checks (anti-IDOR)
            $this->assertTrue(Gate::forUser($adminSd1)->allows('update', $kelasSd1));
            $this->assertTrue(Gate::forUser($adminSd1)->denies('update', $kelasSd2));
            $this->assertTrue(Gate::forUser($adminSd1)->allows('update', $agendaSd1));
            $this->assertTrue(Gate::forUser($adminSd1)->denies('update', $agendaGlobal));
            $this->assertTrue(Gate::forUser($adminSd1)->allows('update', $pengumumanSd1));
            $this->assertTrue(Gate::forUser($adminSd1)->denies('update', $pengumumanSd2));
            $this->assertTrue(Gate::forUser($adminSd1)->denies('update', $pengumumanGlobal));

            foreach ([
                Sekolah::class,
                TahunAjaran::class,
                Karyawan::class,
                Jemputan::class,
                AnggotaJemputan::class,
                DaftarJilid::class,
                TargetCapaian::class,
                KelompokPelajaran::class,
                KomentarT2q::class,
                UserUnitScope::class,
                User::class,
            ] as $yayasanOnlyModel) {
                $this->assertTrue(Gate::forUser($adminSd1)->denies('viewAny', $yayasanOnlyModel), "Admin Unit must be denied {$yayasanOnlyModel}::viewAny");
                $this->assertTrue(Gate::forUser($superAdmin)->allows('viewAny', $yayasanOnlyModel), "Super Admin must be allowed {$yayasanOnlyModel}::viewAny");
            }

            // SD-only guard blocks TK admin unit
            try {
                $unitScope->ensureAllowedJenjang($adminTk, Kkm::TARGET_UNIT);
                $this->fail('TK Admin Unit must be blocked from SD-only KKM / Penilaian TP module.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            // ensureAllowedJenjang permits SD-1 admin
            $unitScope->ensureAllowedJenjang($adminSd1, Kkm::TARGET_UNIT);
            $this->assertTrue(true);
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_unit_context_controller_switch_enforces_scope_and_redirects(): void
    {
        $session = app('session.store');
        $session->forget(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID);

        $sd1 = $this->makeSekolah(10, 'SD-1', 'SD', 'SD Prima Insani 1', 30);
        $sd2 = $this->makeSekolah(11, 'SD-2', 'SD', 'SD Prima Insani 2', 31);
        $multiSdAdmin = $this->makeAdminUnitUser(101, [$sd1, $sd2], 10);

        $controller = new UnitContextController(app(UnitScopeService::class));
        $req = Request::create('/unit-context/switch', 'POST', ['sekolah_id' => 11]);
        $req->setLaravelSession($session);
        $this->app->instance('request', $req);
        Facade::clearResolvedInstance('request');
        $req->setUserResolver(static fn (): User => $multiSdAdmin);

        $response = $controller->switch($req);
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(11, $session->get(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID));
        $this->assertStringContainsString('SD Prima Insani 2 (SD-2)', (string) $response->getSession()->get('success'));

        $session->forget(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID);
    }

    public function test_scoped_service_queries_apply_school_and_jenjang_sql_constraints(): void
    {
        session()->forget(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID);

        $sd1 = $this->makeSekolah(10, 'SD-1', 'SD', 'SD Prima Insani 1', 30);
        $adminSd1 = $this->makeAdminUnitUser(201, [$sd1]);
        $unassigned = $this->makeAdminUnitUser(202, []);

        $kelasQuery = app(KelasService::class)->buildIndexQuery([], $adminSd1);
        $this->assertStringContainsString('akademik_master_sekolah_id', $kelasQuery->toSql());
        $this->assertContains(10, $kelasQuery->getBindings());

        $siswaQuery = app(SiswaService::class)->buildIndexQuery([], $adminSd1);
        $this->assertStringContainsString('akademik_master_sekolah_id', $siswaQuery->toSql());
        $this->assertContains(10, $siswaQuery->getBindings());

        $titimangsaQuery = app(TitimangsaService::class)->buildIndexQuery([], $adminSd1);
        $this->assertContains(10, $titimangsaQuery->getBindings());

        $jamQuery = app(JamPelajaranService::class)->buildIndexQuery([], $adminSd1);
        $this->assertContains(10, $jamQuery->getBindings());

        $mutasiService = app(SiswaMutasiService::class);
        $mutasiBuild = new ReflectionMethod($mutasiService, 'buildFilteredQuery');
        $mutasiQuery = $mutasiBuild->invoke($mutasiService, [
            'status_log' => 'aktif',
            'unit' => '',
            'tahun_ajaran_id' => '',
            'kategori' => '',
            'search' => '',
        ], $adminSd1);
        $this->assertContains(10, $mutasiQuery->getBindings());

        $mapelQuery = app(MataPelajaranService::class)->buildIndexQuery([], $adminSd1);
        $this->assertStringContainsString('unit', $mapelQuery->toSql());
        $this->assertContains('SD', $mapelQuery->getBindings());

        $ekskulQuery = app(EkstrakurikulerService::class)->buildIndexQuery($adminSd1);
        $this->assertContains('SD', $ekskulQuery->getBindings());
        $this->assertContains(10, $ekskulQuery->getBindings());

        $anggotaEkskulQuery = app(AnggotaEkstrakurikulerService::class)->buildIndexQuery(null, null, null, $adminSd1);
        $this->assertContains(10, $anggotaEkskulQuery->getBindings());

        $anggotaT2qQuery = app(AnggotaT2qService::class)->buildIndexQuery(null, null, null, null, $adminSd1);
        $this->assertContains(10, $anggotaT2qQuery->getBindings());

        $prestasiQuery = app(PrestasiSiswaService::class)->buildIndexQuery([], $adminSd1);
        $this->assertContains(10, $prestasiQuery->getBindings());

        $tpQuery = app(TujuanPembelajaranService::class)->buildIndexQuery([], $adminSd1);
        $this->assertContains('SD', $tpQuery->getBindings());

        $agendaQuery = app(KalenderAkademikService::class)->buildIndexQuery([], $adminSd1);
        $this->assertContains(10, $agendaQuery->getBindings());
        $this->assertContains('Semua Unit', $agendaQuery->getBindings());

        $pengumumanQuery = app(PengumumanService::class)->buildIndexQuery([], $adminSd1);
        $this->assertContains(10, $pengumumanQuery->getBindings());
        $this->assertContains('Semua Unit', $pengumumanQuery->getBindings());

        $visiblePengumumanQuery = Pengumuman::query()->visibleForSekolahOrUnits([10], ['SD']);
        $this->assertContains(10, $visiblePengumumanQuery->getBindings());
        $this->assertContains('Semua Unit', $visiblePengumumanQuery->getBindings());
        $this->assertContains('SD', $visiblePengumumanQuery->getBindings());
        $this->assertStringContainsString('1 = 0', app(PengumumanService::class)->buildIndexQuery([], $unassigned)->toSql());

        $emptyFilters = app(BankKomentarService::class)->normalizeFilters(['tab' => 'wali', 'jenjang' => 'sd']);
        $this->assertSame('SD', $emptyFilters['jenjang']);

        $this->assertStringContainsString('1 = 0', app(KelasService::class)->buildIndexQuery([], $unassigned)->toSql());
        $this->assertStringContainsString('1 = 0', app(MataPelajaranService::class)->buildIndexQuery([], $unassigned)->toSql());
    }

    public function test_sidebar_and_home_views_render_unit_context_without_lazy_loading(): void
    {
        session()->forget(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID);

        $sd1 = $this->makeSekolah(10, 'SD-1', 'SD', 'SD Prima Insani 1', 30);
        $tk = $this->makeSekolah(2, 'TK', 'TK', 'TK Prima Insani', 20);
        $adminSd1 = $this->makeAdminUnitUser(301, [$sd1]);
        $adminTk = $this->makeAdminUnitUser(302, [$tk]);
        $superAdmin = $this->makeSuperAdminUser();

        $renderSidebar = function (User $user): string {
            $request = Request::create('/home', 'GET');
            $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
            $this->app->instance('request', $request);
            Facade::clearResolvedInstance('request');
            Auth::setUser($user);

            try {
                Model::preventLazyLoading(true);

                return view('layouts.sidebar')->render();
            } finally {
                Model::preventLazyLoading(false);
                Auth::logout();
            }
        };

        $sdSidebarHtml = $renderSidebar($adminSd1);
        $this->assertStringContainsString('SD Prima Insani 1', $sdSidebarHtml);
        $this->assertStringContainsString('Penilaian (SD)', $sdSidebarHtml);
        $this->assertStringContainsString('Tujuan Pembelajaran', $sdSidebarHtml);
        $this->assertStringContainsString(route('pengumuman.index'), $sdSidebarHtml);
        $this->assertStringNotContainsString(route('sekolah.index'), $sdSidebarHtml);
        $this->assertStringNotContainsString(route('unit-scope.index'), $sdSidebarHtml);
        $this->assertStringNotContainsString(route('tahun-ajaran.index'), $sdSidebarHtml);

        $tkSidebarHtml = $renderSidebar($adminTk);
        $this->assertStringContainsString('TK Prima Insani', $tkSidebarHtml);
        $this->assertStringNotContainsString('Penilaian (SD)', $tkSidebarHtml);
        $this->assertStringNotContainsString('Tujuan Pembelajaran', $tkSidebarHtml);
        $this->assertStringNotContainsString(route('unit-scope.index'), $tkSidebarHtml);

        $superSidebarHtml = $renderSidebar($superAdmin);
        $this->assertStringContainsString(route('sekolah.index'), $superSidebarHtml);
        $this->assertStringContainsString(route('unit-scope.index'), $superSidebarHtml);
        $this->assertStringContainsString('Penilaian (SD)', $superSidebarHtml);

        $sd2 = $this->makeSekolah(11, 'SD-2', 'SD', 'SD Prima Insani 2', 31);
        $multiSdAdmin = $this->makeAdminUnitUser(303, [$sd1, $sd2], 10);
        $multiSidebarHtml = $renderSidebar($multiSdAdmin);
        $this->assertStringContainsString('id="pionUnitSwitcher"', $multiSidebarHtml);
        $this->assertStringContainsString('SD Prima Insani 1', $multiSidebarHtml);
        $this->assertStringContainsString('SD Prima Insani 2', $multiSidebarHtml);
        $this->assertStringContainsString(route('unit-context.switch'), $multiSidebarHtml);

        Auth::setUser($adminSd1);
        try {
            Model::preventLazyLoading(true);
            $homeHtml = view('home', [
                'todayDate' => Carbon::parse('2026-11-30 08:00:00', 'Asia/Jakarta'),
                'activeTahunAjaran' => null,
                'totalTahunAjaran' => 2,
                'tahunAjaranList' => new Collection,
                'unitContext' => app(UnitScopeService::class)->resolveContext($adminSd1),
                'studentStats' => [
                    'total' => 50,
                    'aktif' => 48,
                    'aktif_laki_laki' => 25,
                    'aktif_perempuan' => 23,
                    'punya_kelas' => 48,
                    'belum_punya_kelas' => 0,
                    'jenjang_aktif' => ['SD' => 48],
                ],
                'totalKaryawan' => 12,
                'totalSekolahAktif' => 1,
                'activeClasses' => new Collection,
                'kelasSummary' => ['total_kelas' => 2, 'total_siswa_rombel' => 48, 'per_unit' => ['SD' => ['kelas' => 2, 'siswa' => 48]]],
                'presensiTodaySummary' => ['total' => 48, 'hadir' => 46, 'terlambat' => 1, 'izin' => 1, 'sakit' => 0, 'alpa' => 0, 'belum' => 0, 'hadir_rate' => 97.9],
                'operationalSummary' => ['mapel_aktif' => 10, 'tp_aktif' => 25, 'jadwal_aktif' => 30, 'ekskul_aktif' => 4, 'anggota_t2q' => 45, 't2q_tahsin_hari_ini' => 12, 't2q_tahfizh_hari_ini' => 8, 'finalisasi_final' => 3],
                'prestasiSummary' => ['table_ready' => false, 'total' => 0, 'akademik' => 0, 'non_akademik' => 0, 'beregu' => 0, 'dengan_foto' => 0, 'per_unit' => []],
                'recentPrestasi' => new Collection,
                'upcomingAgendas' => new Collection,
                'latestPengumuman' => new Collection,
            ])->render();
        } finally {
            Model::preventLazyLoading(false);
            Auth::logout();
        }

        $this->assertStringContainsString('PANEL ADMIN UNIT', $homeHtml);
        $this->assertStringContainsString('SD Prima Insani 1', $homeHtml);
    }

    public function test_karyawan_uses_akademik_master_sekolah_id_without_lazy_loading(): void
    {
        $karyawan = new Karyawan;
        $this->assertContains('akademik_master_sekolah_id', $karyawan->getFillable());
        $this->assertNotContains('unit', $karyawan->getFillable());
        $this->assertSame('akademik_master_sekolah_id', $karyawan->sekolah()->getForeignKeyName());

        $sd1 = $this->makeSekolah(10, 'SD-1', 'SD', 'SD Prima Insani 1', 30);
        $guru = Karyawan::make([
            'nipy' => 'NIPY-SD1-01',
            'nama_lengkap' => 'Ahmad Fauzi',
            'gelar' => 'S.Pd',
            'jabatan' => 'Guru Kelas',
            'akademik_master_sekolah_id' => 10,
            'sertifikasi' => true,
        ]);
        $guru->setRelation('sekolah', $sd1);
        $guru->setRelation('user', null);
        $guru->setRelation('jenjangPendidikan', null);

        $guruNoSchool = Karyawan::make([
            'nipy' => 'NIPY-YYS-01',
            'nama_lengkap' => 'Staf Yayasan',
            'jabatan' => 'Admin Yayasan',
            'akademik_master_sekolah_id' => null,
            'sertifikasi' => false,
        ]);

        $unitUser = $this->makeAdminUnitUser(305, [$sd1], 10);
        $unitUser->setRelation('karyawan', $guru);

        Model::preventLazyLoading(true);
        try {
            $indexHtml = view('admin.dataMaster.karyawan.index', [
                'karyawan' => new Collection([$guru, $guruNoSchool]),
            ])->render();

            $showHtml = view('admin.dataMaster.karyawan.show', [
                'karyawan' => $guru,
            ])->render();

            $scopeHtml = view('admin.dataMaster.unitScope.index', [
                'users' => new Collection([$unitUser]),
                'sekolahList' => new Collection([$sd1]),
                'search' => '',
            ])->with('errors', new ViewErrorBag)->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('SD Prima Insani 1', $indexHtml);
        $this->assertStringContainsString('Yayasan Prima Insani', $indexHtml);
        $this->assertStringContainsString('SD-1', $showHtml);
        $this->assertStringContainsString($sd1->display_label, $showHtml);
        $this->assertStringContainsString('HR: SD-1', $scopeHtml);
        $this->assertStringContainsString($sd1->display_label, $scopeHtml);
    }
}
