<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\DataMaster\AngkatanController;
use App\Http\Requests\Admin\DataMaster\AngkatanRequest;
use App\Http\Requests\Admin\DataMaster\SiswaRequest;
use App\Models\Admin\DataMaster\Angkatan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\SiswaMutasi;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Policies\UnitScopedPolicy;
use App\Services\Admin\DataMaster\AngkatanService;
use App\Services\Admin\DataMaster\SiswaMutasiService;
use App\Services\Admin\DataMaster\SiswaService;
use App\Services\Admin\UnitScopeService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ViewErrorBag;
use ReflectionProperty;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AngkatanTest extends TestCase
{
    private function seedEmptyPermissionsCache(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $permProp = new ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new Collection);
    }

    private function makeSekolah(int $id, string $kodeUnit, string $jenjang, string $nama): Sekolah
    {
        $sekolah = Sekolah::make([
            'kode_unit' => $kodeUnit,
            'urutan' => $id * 10,
            'jenjang_kelas' => $jenjang,
            'nama_sekolah' => $nama,
            'status' => true,
        ]);
        $sekolah->id = $id;

        return $sekolah;
    }

    private function makeRoleUser(int $id, string $roleName, array $schools = [], ?int $activeSekolahId = null): User
    {
        $this->seedEmptyPermissionsCache();

        $role = new Role;
        $role->setRawAttributes(['name' => $roleName, 'guard_name' => 'web']);
        $role->setRelation('permissions', new Collection);

        $user = new User;
        $user->setRawAttributes([
            'id' => $id,
            'name' => 'Penguji '.$roleName,
            'email' => "user{$id}@primainsani.sch.id",
            'no_induk' => 'NIPY-'.$id,
        ]);
        $user->setRelation('roles', new Collection([$role]));
        $user->setRelation('permissions', new Collection);
        $user->setRelation('scopedSekolahs', new Collection($schools));

        if ($activeSekolahId !== null && app()->bound('session')) {
            session()->put(UnitScopeService::SESSION_ACTIVE_SEKOLAH_ID, $activeSekolahId);
        }

        return $user;
    }

    public function test_angkatan_model_helpers_sqid_and_routes_work_correctly(): void
    {
        $this->assertSame(2020, Angkatan::extractStartYear('2020/2021'));
        $this->assertSame(2025, Angkatan::extractStartYear('TA 2025-2026'));
        $this->assertNull(Angkatan::extractStartYear(null));
        $this->assertNull(Angkatan::extractStartYear('Tahun Aktif'));

        $sd = $this->makeSekolah(10, 'SDIT', 'SD', 'SDIT Prima Insani');
        $angkatan = Angkatan::make([
            'akademik_master_sekolah_id' => 10,
            'tahun_masuk' => 2025,
            'kode_angkatan' => 'SDIT-2025',
            'nama_angkatan' => 'Angkatan 2025',
            'status' => true,
        ]);
        $angkatan->id = 45;
        $angkatan->setRelation('sekolah', $sd);

        $this->assertSame('Angkatan 2025 (SDIT)', $angkatan->display_label);
        $this->assertSame('Aktif', $angkatan->status_label);
        $this->assertSame('akademik_master_angkatan', $angkatan->getTable());

        $this->assertSame(Angkatan::class, Sqid::TYPE_MAP[43] ?? null);
        $this->assertSame(Angkatan::class, Sqid::QUERY_PARAM_MAP['angkatan_id'] ?? null);
        $this->assertArrayNotHasKey('akademik_master_angkatan_id', Sqid::QUERY_PARAM_MAP);

        $token = Sqid::encodeFor(Angkatan::class, 45);
        $this->assertSame(45, Sqid::decodeFor(Angkatan::class, $token));
        $this->assertStringContainsString("/data-master/angkatan/{$token}", route('angkatan.show', $angkatan));
        $this->assertStringContainsString('/data-master/angkatan/sync-siswa', route('angkatan.sync-siswa'));
    }

    public function test_angkatan_unit_scoped_policy_and_controller_middlewares(): void
    {
        $sd = $this->makeSekolah(10, 'SDIT', 'SD', 'SDIT Prima Insani');
        $tk = $this->makeSekolah(20, 'TKIT', 'TK', 'TKIT Prima Insani');

        $angkatanSd = Angkatan::make(['akademik_master_sekolah_id' => 10, 'tahun_masuk' => 2025, 'nama_angkatan' => 'Angkatan 2025']);
        $angkatanSd->id = 1;
        $angkatanTk = Angkatan::make(['akademik_master_sekolah_id' => 20, 'tahun_masuk' => 2025, 'nama_angkatan' => 'Angkatan 2025']);
        $angkatanTk->id = 2;

        $superAdmin = $this->makeRoleUser(1, UnitScopeService::ROLE_SUPER_ADMIN, [$sd, $tk]);
        $adminSd = $this->makeRoleUser(2, UnitScopeService::ROLE_ADMIN_UNIT, [$sd], 10);
        $waliUser = $this->makeRoleUser(3, 'wali kelas', [$sd]);

        $this->assertInstanceOf(UnitScopedPolicy::class, Gate::getPolicyFor(Angkatan::class));

        $unitScope = app(UnitScopeService::class);
        $this->assertTrue($unitScope->authorizeModelForAdminUnit($superAdmin, $angkatanTk));
        $this->assertTrue($unitScope->authorizeModelForAdminUnit($adminSd, $angkatanSd));
        $this->assertFalse($unitScope->authorizeModelForAdminUnit($adminSd, $angkatanTk));
        $this->assertFalse($unitScope->authorizeModelForAdminUnit($waliUser, $angkatanSd));

        $this->assertTrue(Gate::forUser($adminSd)->allows('update', $angkatanSd));
        $this->assertFalse(Gate::forUser($adminSd)->allows('update', $angkatanTk));
        $this->assertFalse(Gate::forUser($waliUser)->allows('viewAny', Angkatan::class));

        $controller = app()->make(AngkatanController::class);
        $middlewares = collect($controller->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|admin unit', $middlewares);
        $this->assertContains('can:toggleStatus,angkatan', $middlewares);
    }

    public function test_angkatan_request_and_siswa_request_decode_sqid_and_validate_rules(): void
    {
        $sd = $this->makeSekolah(10, 'SDIT', 'SD', 'SDIT Prima Insani');
        $sekolahSqid = Sqid::encodeFor(Sekolah::class, $sd->id);

        $request = AngkatanRequest::create('/data-master/angkatan', 'POST', [
            'akademik_master_sekolah_id' => $sekolahSqid,
            'tahun_masuk' => '2025',
            'kode_angkatan' => 'sd-2025',
            'nama_angkatan' => '',
            'status' => '1',
        ]);

        $invokePrepare = new \ReflectionMethod(AngkatanRequest::class, 'prepareForValidation');
        $invokePrepare->setAccessible(true);
        $invokePrepare->invoke($request);

        $this->assertSame(10, $request->input('akademik_master_sekolah_id'));
        $this->assertSame(2025, $request->input('tahun_masuk'));
        $this->assertSame('SD-2025', $request->input('kode_angkatan'));
        $this->assertSame('Angkatan 2025', $request->input('nama_angkatan'));
        $this->assertTrue($request->input('status'));

        $angkatanSqid = Sqid::encodeFor(Angkatan::class, 77);
        $siswaReq = SiswaRequest::create('/data-master/siswa', 'POST', [
            'akademik_master_sekolah_id' => $sekolahSqid,
            'akademik_master_angkatan_id' => $angkatanSqid,
        ]);
        $prepSiswa = new \ReflectionMethod(SiswaRequest::class, 'prepareForValidation');
        $prepSiswa->setAccessible(true);
        $prepSiswa->invoke($siswaReq);

        $this->assertSame(10, $siswaReq->input('akademik_master_sekolah_id'));
        $this->assertSame(77, $siswaReq->input('akademik_master_angkatan_id'));
        $this->assertArrayHasKey('akademik_master_angkatan_id', $siswaReq->rules());
    }

    public function test_queries_and_filters_integrate_angkatan_without_n_plus_one(): void
    {
        $angkatanService = new AngkatanService;
        $angkatanSqid = Sqid::encodeFor(Angkatan::class, 15);
        $sekolahSqid = Sqid::encodeFor(Sekolah::class, 10);

        $idxQuery = $angkatanService->buildIndexQuery([
            'sekolah_id' => $sekolahSqid,
            'status' => 'active',
            'search' => '2025',
        ]);
        $this->assertNotEmpty($idxQuery->getEagerLoads());
        $this->assertArrayHasKey('sekolah', $idxQuery->getEagerLoads());
        $this->assertStringContainsString('tahun_masuk', $idxQuery->toSql());

        $siswaService = new SiswaService;
        $filters = $siswaService->normalizeIndexFilters([
            'angkatan_id' => '15',
            'status' => Siswa::STATUS_AKTIF,
        ]);
        $this->assertSame('15', $filters['angkatan_id']);
        $this->assertTrue($siswaService->hasActiveFilters($filters));

        $siswaQuery = $siswaService->buildIndexQuery($filters);
        $this->assertStringContainsString('akademik_master_angkatan_id', $siswaQuery->toSql());
        $this->assertArrayHasKey('angkatan', $siswaQuery->getEagerLoads());

        $unassignedFilters = $siswaService->normalizeIndexFilters(['angkatan_id' => SiswaService::FILTER_KELAS_UNASSIGNED]);
        $this->assertSame(SiswaService::FILTER_KELAS_UNASSIGNED, $unassignedFilters['angkatan_id']);
        $this->assertStringContainsString('akademik_master_angkatan_id', $siswaService->buildIndexQuery($unassignedFilters)->toSql());

        $mutasiService = app(SiswaMutasiService::class);
        $mutasiFilters = $mutasiService->normalizeFilters(['angkatan_id' => $angkatanSqid]);
        $this->assertSame('15', $mutasiFilters['angkatan_id']);
        $this->assertTrue($mutasiFilters['hasActiveFilter']);
    }

    public function test_angkatan_controller_and_all_views_render_cleanly_without_lazy_loading(): void
    {
        $sd = $this->makeSekolah(10, 'SDIT', 'SD', 'SDIT Prima Insani');
        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2025/2026', 'semester' => '1', 'is_active' => true]);
        $ta->id = 5;

        $angkatan2020 = Angkatan::make([
            'akademik_master_sekolah_id' => 10,
            'tahun_masuk' => 2020,
            'kode_angkatan' => 'SDIT-2020',
            'nama_angkatan' => 'Angkatan 2020',
            'status' => true,
        ]);
        $angkatan2020->id = 11;
        $angkatan2020->total_siswa_count = 30;
        $angkatan2020->aktif_siswa_count = 28;
        $angkatan2020->lulus_siswa_count = 0;
        $angkatan2020->keluar_siswa_count = 2;
        $angkatan2020->setRelation('sekolah', $sd);

        $angkatan2025 = Angkatan::make([
            'akademik_master_sekolah_id' => 10,
            'tahun_masuk' => 2025,
            'kode_angkatan' => 'SDIT-2025',
            'nama_angkatan' => 'Angkatan 2025',
            'status' => true,
        ]);
        $angkatan2025->id = 12;
        $angkatan2025->total_siswa_count = 5;
        $angkatan2025->aktif_siswa_count = 5;
        $angkatan2025->lulus_siswa_count = 0;
        $angkatan2025->keluar_siswa_count = 0;
        $angkatan2025->setRelation('sekolah', $sd);

        $kelas5 = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 5,
            'akademik_master_sekolah_id' => 10,
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5 Al-Fatih',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas5->id = 55;
        $kelas5->setRelation('tahunAjaran', $ta);

        $siswaLama = Siswa::make([
            'nis' => '202001001',
            'akademik_master_sekolah_id' => 10,
            'akademik_master_angkatan_id' => 11,
            'akademik_master_kelas_id' => 55,
            'jenis_pendaftaran' => 'Siswa Baru',
            'nama_lengkap' => 'Ahmad Lama',
            'jenis_kelamin' => 'L',
            'status' => Siswa::STATUS_AKTIF,
        ]);
        $siswaLama->setRelation('kelas', $kelas5);
        $siswaLama->setRelation('angkatan', $angkatan2020);
        $siswaLama->setRelation('karyawan', null);
        $siswaLama->setRelation('ekstrakurikuler', null);
        $siswaLama->setRelation('jemputan', null);
        $siswaLama->setRelation('prestasi', new Collection);
        $siswaLama->setRelation('mutasiRiwayat', new Collection);

        $siswaPindahan = Siswa::make([
            'nis' => '202505009',
            'akademik_master_sekolah_id' => 10,
            'akademik_master_angkatan_id' => 12,
            'akademik_master_kelas_id' => 55,
            'jenis_pendaftaran' => 'Pindahan',
            'nama_lengkap' => 'Budi Pindahan',
            'jenis_kelamin' => 'L',
            'status' => Siswa::STATUS_AKTIF,
        ]);
        $siswaPindahan->setRelation('kelas', $kelas5);
        $siswaPindahan->setRelation('angkatan', $angkatan2025);
        $siswaPindahan->setRelation('karyawan', null);
        $siswaPindahan->setRelation('ekstrakurikuler', null);
        $siswaPindahan->setRelation('jemputan', null);

        // Mock controller actions
        $mockService = $this->createMock(AngkatanService::class);
        $mockService->expects($this->once())
            ->method('syncMissingSiswa')
            ->willReturn(['synced' => 4, 'created_angkatan' => 1]);
        $mockService->expects($this->once())
            ->method('toggleStatus')
            ->with($angkatan2025)
            ->willReturn(true);

        $controller = new AngkatanController($mockService);
        $syncRes = $controller->syncSiswa(Request::create('/data-master/angkatan/sync-siswa', 'POST'));
        $this->assertInstanceOf(RedirectResponse::class, $syncRes);
        $this->assertStringContainsString('4 siswa', (string) $syncRes->getSession()->get('success'));

        $toggleRes = $controller->toggleStatus($angkatan2025);
        $this->assertInstanceOf(RedirectResponse::class, $toggleRes);

        Model::preventLazyLoading(true);
        try {
            $angkatanIndexHtml = view('admin.dataMaster.angkatan.index', [
                'angkatan' => new Collection([$angkatan2025, $angkatan2020]),
                'summary' => [
                    'total_angkatan' => 2,
                    'angkatan_aktif' => 2,
                    'total_siswa' => 35,
                    'siswa_aktif' => 33,
                    'siswa_lulus' => 0,
                ],
                'unassignedSiswaCount' => 3,
                'sekolahOptions' => new Collection([$sd]),
                'filters' => ['sekolah_id' => '', 'status' => '', 'search' => ''],
            ])->render();

            $angkatanCreateHtml = view('admin.dataMaster.angkatan.create', [
                'sekolahOptions' => new Collection([$sd]),
                'activeSekolahId' => 10,
                'defaultTahunMasuk' => 2025,
            ])->with('errors', new ViewErrorBag)->render();

            $angkatanEditHtml = view('admin.dataMaster.angkatan.edit', [
                'angkatan' => $angkatan2025,
                'sekolahOptions' => new Collection([$sd]),
                'activeSekolahId' => 10,
                'defaultTahunMasuk' => 2025,
            ])->with('errors', new ViewErrorBag)->render();

            $angkatanShowHtml = view('admin.dataMaster.angkatan.show', [
                'angkatan' => $angkatan2020,
                'students' => new Collection([$siswaLama]),
                'statusFilter' => '',
                'stats' => [
                    'total' => 30,
                    'aktif' => 28,
                    'lulus' => 0,
                    'pindah' => 2,
                    'keluar_nonaktif' => 0,
                    'retensi_pct' => 93.3,
                ],
            ])->render();

            $siswaIndexHtml = view('admin.dataMaster.siswa.index', [
                'siswa' => new Collection([$siswaLama, $siswaPindahan]),
                'hasActiveFilter' => true,
                'filters' => [
                    'search' => '',
                    'status' => '',
                    'kelas_id' => '',
                    'angkatan_id' => '',
                    'jenjang' => '',
                    'jenis_kelamin' => '',
                    'show_all' => false,
                ],
                'statistics' => [
                    'total' => 2,
                    'aktif' => 2,
                    'lulus' => 0,
                    'pindah' => 0,
                    'nonaktif_keluar' => 0,
                    'laki_laki' => 2,
                    'perempuan' => 0,
                    'aktif_laki_laki' => 2,
                    'aktif_perempuan' => 0,
                    'punya_kelas' => 2,
                    'belum_punya_kelas' => 0,
                    'jenjang_aktif' => ['SD' => 2],
                ],
                'kelasOptions' => new Collection([$kelas5]),
                'angkatanOptions' => new Collection([$angkatan2025, $angkatan2020]),
                'jenjangOptions' => ['SD'],
            ])->render();

            $siswaShowHtml = view('admin.dataMaster.siswa.show', [
                'siswa' => $siswaLama,
                'showAdminLinks' => true,
            ])->render();

            $mutasiIndexHtml = view('admin.dataMaster.siswaMutasi.index', [
                'filters' => [
                    'search' => '',
                    'unit' => '',
                    'tahun_ajaran_id' => '',
                    'angkatan_id' => (string) $angkatan2025->id,
                    'kategori' => '',
                    'status_log' => 'aktif',
                    'show_all' => false,
                    'hasActiveFilter' => false,
                ],
                'hasActiveFilter' => false,
                'mutasiList' => new Collection,
                'statistics' => [
                    'total_aktif' => 0,
                    'total_lulus' => 0,
                    'total_pindah' => 0,
                    'total_keluar' => 0,
                    'total_nonaktif' => 0,
                    'total_masuk' => 0,
                    'total_dibatalkan' => 0,
                    'by_unit' => [],
                ],
                'tahunAjaranOptions' => new Collection([$ta]),
                'unitOptions' => ['SD'],
                'angkatanOptions' => new Collection([$angkatan2025, $angkatan2020]),
                'kategoriOptions' => SiswaMutasi::KATEGORI_OPTIONS,
            ])->render();

            $kpIndexHtml = view('admin.dataMaster.siswa.kartu-pelajar', [
                'tahunAjaranOptions' => new Collection([$ta]),
                'activeTahunAjaran' => $ta,
                'kelasOptions' => new Collection([$kelas5]),
                'selectedKelas' => null,
                'angkatanOptions' => new Collection([$angkatan2025, $angkatan2020]),
                'jenjangOptions' => ['SD'],
                'students' => new Collection,
                'hasExplicitFilter' => false,
                'previewCard' => null,
                'formatOptions' => [],
                'sideOptions' => [],
                'filters' => [
                    'tahun_ajaran_id' => (string) $ta->id,
                    'kelas_id' => '',
                    'angkatan_id' => (string) $angkatan2020->id,
                    'jenjang' => '',
                    'status' => 'Aktif',
                    'search' => '',
                    'show_all' => false,
                    'format' => 'a4_grid',
                    'side' => 'fold',
                ],
            ])->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('Data Master Angkatan Siswa', $angkatanIndexHtml);
        $this->assertStringContainsString('Sinkronkan 3 Siswa', $angkatanIndexHtml);
        $this->assertStringContainsString('SDIT-2025', $angkatanIndexHtml);
        $this->assertStringContainsString('Tambah Data Angkatan Siswa', $angkatanCreateHtml);
        $this->assertStringContainsString('Edit Data Angkatan', $angkatanEditHtml);
        $this->assertStringContainsString('Ahmad Lama', $angkatanShowHtml);
        $this->assertStringContainsString('93.3%', $angkatanShowHtml);

        $this->assertStringContainsString('Angkatan 2020 (SDIT)', $siswaIndexHtml);
        $this->assertStringContainsString('Angkatan 2025 (SDIT)', $siswaIndexHtml);
        $this->assertStringContainsString('Angkatan Masuk Unit', $siswaShowHtml);
        $this->assertStringContainsString('Angkatan 2020 (SDIT)', $siswaShowHtml);
        $this->assertStringContainsString('name="angkatan_id"', $mutasiIndexHtml);
        $this->assertStringContainsString('name="angkatan_id"', $kpIndexHtml);
    }

    public function test_migration_defines_expected_angkatan_schema_and_backfill(): void
    {
        $migrationPath = database_path('migrations/2026_12_18_103000_create_akademik_master_angkatan_table.php');
        $this->assertFileExists($migrationPath);

        $source = (string) file_get_contents($migrationPath);
        $this->assertStringContainsString('akademik_master_angkatan', $source);
        $this->assertStringContainsString('akademik_master_angkatan_id', $source);
        $this->assertStringContainsString('uq_angkatan_sekolah_tahun', $source);
        $this->assertStringContainsString('fk_siswa_angkatan', $source);
        $this->assertStringContainsString('nullOnDelete', $source);
        $this->assertStringContainsString('backfillSiswaAngkatan', $source);
    }
}
