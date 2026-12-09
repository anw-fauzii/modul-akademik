<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\DataMaster\TahunAjaranController;
use App\Http\Requests\Admin\DataMaster\SemesterTransitionRequest;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Services\Admin\DataMaster\SemesterTransitionService;
use App\Services\Admin\DataMaster\TahunAjaranService;
use App\Support\Sqid;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MySqlConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SemesterTransitionTest extends TestCase
{
    public function test_module_defaults_exclude_target_capaian_and_tujuan_pembelajaran(): void
    {
        $defaults = SemesterTransitionService::defaultModuleKeys();

        $this->assertContains('kelas', $defaults);
        $this->assertContains('anggota_kelas', $defaults);
        $this->assertContains('jadwal_pelajaran', $defaults);
        $this->assertContains('kkm', $defaults);
        $this->assertContains('ekstrakurikuler', $defaults);
        $this->assertContains('anggota_t2q', $defaults);
        $this->assertContains('jemputan', $defaults);

        // Kedua modul ini berbeda tiap semester sehingga tidak tercentang default
        $this->assertNotContains('target_capaian', $defaults);
        $this->assertNotContains('tujuan_pembelajaran', $defaults);
    }

    public function test_routes_sqids_and_validation_enforce_same_academic_year_and_super_admin_role(): void
    {
        $this->assertSame('/data-master/tahun-ajaran/transisi', parse_url(route('tahun-ajaran.transisi.index'), PHP_URL_PATH));
        $this->assertSame('/data-master/tahun-ajaran/transisi', parse_url(route('tahun-ajaran.transisi.execute'), PHP_URL_PATH));

        $encoded = Sqid::encodeQueryParams([
            'source_tahun_ajaran_id' => 1,
            'target_tahun_ajaran_id' => 2,
            'sekolah_id' => 10,
        ]);
        $this->assertNotSame('1', (string) $encoded['source_tahun_ajaran_id']);
        $this->assertNotSame('2', (string) $encoded['target_tahun_ajaran_id']);
        $this->assertSame(1, Sqid::decodeFor(TahunAjaran::class, $encoded['source_tahun_ajaran_id']));
        $this->assertSame(2, Sqid::decodeFor(TahunAjaran::class, $encoded['target_tahun_ajaran_id']));
        $this->assertSame(10, Sqid::decodeFor(Sekolah::class, $encoded['sekolah_id']));

        // Request authorization check
        $superAdmin = $this->makeUser('super admin');
        $adminUnit = $this->makeUser('admin unit');

        $allowedReq = SemesterTransitionRequest::create('/data-master/tahun-ajaran/transisi', 'POST', [
            'source_tahun_ajaran_id' => 1,
            'target_tahun_ajaran_id' => 2,
            'sekolah_id' => 'all',
            'modules' => ['kelas', 'anggota_kelas'],
        ]);
        $allowedReq->setUserResolver(static fn (): User => $superAdmin);
        $this->assertTrue($allowedReq->authorize());

        $deniedReq = SemesterTransitionRequest::create('/data-master/tahun-ajaran/transisi', 'POST', []);
        $deniedReq->setUserResolver(static fn (): User => $adminUnit);
        $this->assertFalse($deniedReq->authorize());
    }

    public function test_preview_and_execute_reject_cross_year_or_identical_semesters(): void
    {
        $store = $this->makeInitialInMemoryTables();
        $store['akademik_master_tahun_ajaran'][3] = (object) [
            'id' => 3,
            'nama_tahun_ajaran' => '2027/2028',
            'semester' => '1',
            'is_active' => 0,
        ];

        $this->withInMemoryDb($store, function (): void {
            $service = new SemesterTransitionService;

            try {
                $service->preview(1, 1, ['kelas']);
                $this->fail('Seharusnya menolak semester sumber dan tujuan yang sama.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('target_tahun_ajaran_id', $e->errors());
            }

            try {
                $service->preview(1, 3, ['kelas']);
                $this->fail('Seharusnya menolak perpindahan lintas nama tahun ajaran.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('target_tahun_ajaran_id', $e->errors());
            }

            try {
                $service->preview(1, 2, []);
                $this->fail('Seharusnya menolak daftar modul kosong.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('modules', $e->errors());
            }
        });
    }

    public function test_preview_execute_idempotency_and_anti_n_plus_one_bulk_queries(): void
    {
        $store = $this->makeInitialInMemoryTables();

        $queries = $this->withInMemoryDb($store, function () use (&$store): array {
            $service = new SemesterTransitionService;
            $modules = SemesterTransitionService::defaultModuleKeys();

            // 1. Preview dry-run tidak boleh menyisipkan baris ke DB
            $preview = $service->preview(1, 2, $modules);
            $this->assertSame('preview', $preview['mode']);
            $this->assertSame(2, $preview['modules']['kelas']['copied']);
            $this->assertSame(2, $preview['modules']['anggota_kelas']['copied']); // Siswa Lulus dilewati!
            $this->assertSame(1, $preview['modules']['anggota_kelas']['skipped']);
            $this->assertSame(2, $preview['modules']['jadwal_pelajaran']['copied']);
            $this->assertSame(1, $preview['modules']['kkm']['copied']);
            $this->assertSame(3, $preview['modules']['ekstrakurikuler']['copied']); // 1 master ekskul + 2 anggota aktif
            $this->assertSame(2, $preview['modules']['anggota_t2q']['copied']);
            $this->assertSame(2, $preview['modules']['jemputan']['copied']); // 1 jemputan + 1 anggota aktif
            $this->assertCount(2, $store['akademik_master_kelas']); // Target masih kosong setelah preview!

            // 2. Execute menyalin seluruh modul default (Semester 2 aktif -> sekaligus sinkronkan siswa)
            $exec = $service->execute(1, 2, $modules);
            $this->assertSame('execute', $exec['mode']);
            $this->assertSame(14, $exec['totals']['copied']);
            $this->assertArrayHasKey('siswaSyncStats', $exec);
            $this->assertSame(2, $exec['siswaSyncStats']['kelas_synced']);

            // Verifikasi nilai ekstrakurikuler Semester 1 TIDAK terbawa ke Semester 2
            $targetEkskulMembers = array_values(array_filter(
                $store['akademik_master_anggota_ekstrakuler'],
                static fn (object $row): bool => (int) $row->akademik_master_ekstrakuler_id === 2
            ));
            $this->assertCount(2, $targetEkskulMembers);
            foreach ($targetEkskulMembers as $member) {
                $this->assertNull($member->nilai);
                $this->assertNull($member->predikat);
                $this->assertNull($member->keterangan);
                $this->assertSame('Lanjutan', $member->pendaftaran);
            }

            // Verifikasi KkmPredikat tersalin untuk Kkm baru
            $targetKkmPredikats = array_values(array_filter(
                $store['akademik_penilaian_kkm_predikat'],
                static fn (object $row): bool => (int) $row->kkm_id === 2
            ));
            $this->assertCount(2, $targetKkmPredikats);

            // Verifikasi Siswa Lulus tidak ikut ke Semester 2
            $targetAnggotaNis = array_values(array_map(
                static fn (object $r): string => $r->siswa_nis,
                array_filter(
                    $store['akademik_master_anggota_kelas'],
                    static fn (object $r): bool => in_array((int) $r->akademik_master_kelas_id, [3, 4], true)
                )
            ));
            $this->assertSame(['1001', '1002'], $targetAnggotaNis);

            // Verifikasi TargetCapaian & TP tidak tersalin karena tidak dicentang
            $this->assertCount(1, $store['akademik_master_t2q_target_capaian']);
            $this->assertCount(1, $store['akademik_pelajaran_tujuan_pembelajaran']);

            // 3. Idempotensi: eksekusi ulang menghasilkan 0 data baru disalin
            $reRun = $service->execute(1, 2, $modules);
            $this->assertSame(0, $reRun['totals']['copied']);
            $this->assertSame(4, count($store['akademik_master_kelas']));

            // 4. Opsional: salin TargetCapaian & TP saat dicentang manual
            $optRun = $service->execute(1, 2, ['target_capaian', 'tujuan_pembelajaran']);
            $this->assertSame(1, $optRun['modules']['target_capaian']['copied']);
            $this->assertSame(1, $optRun['modules']['tujuan_pembelajaran']['copied']);
            $this->assertCount(2, $store['akademik_master_t2q_target_capaian']);
            $this->assertCount(2, $store['akademik_pelajaran_tujuan_pembelajaran']);

            return [];
        });

        // Pastikan total jumlah query terbatasi untuk seluruh 4 skenario sekaligus (~27 query per run)
        $this->assertNotEmpty($queries);
        $this->assertLessThan(130, count($queries));

        // Uji skalabilitas anti-N+1: tambahkan 20 siswa aktif di kelas yang sama — jumlah query eksekusi penuh harus tetap konstan (< 45 query)
        $scaledStore = $this->makeInitialInMemoryTables();
        for ($i = 1; $i <= 20; $i++) {
            $nis = (string) (2000 + $i);
            $akId = 200 + $i;
            $scaledStore['akademik_master_siswa'][$nis] = (object) [
                'nis' => $nis,
                'status' => Siswa::STATUS_AKTIF,
                'akademik_master_kelas_id' => 1,
                'akademik_master_sekolah_id' => 10,
                'karyawan_nipy' => 'W1',
                'akademik_master_ekstrakuler_id' => null,
                'akademik_master_jemputan_id' => null,
            ];
            $scaledStore['akademik_master_anggota_kelas'][$akId] = (object) [
                'id' => $akId,
                'siswa_nis' => $nis,
                'akademik_master_kelas_id' => 1,
                'pendaftaran' => 'Siswa Baru',
            ];
            $scaledStore['akademik_master_anggota_t2q'][200 + $i] = (object) [
                'id' => 200 + $i,
                'anggota_kelas_id' => $akId,
                'karyawan_nipy' => 'T1',
                'tingkat' => '5',
                'pendaftaran' => 'Baru',
                'keterangan' => null,
            ];
        }

        $scaledQueries = $this->withInMemoryDb($scaledStore, function (): void {
            $service = new SemesterTransitionService;
            $res = $service->execute(1, 2, SemesterTransitionService::defaultModuleKeys());
            $this->assertSame(54, $res['totals']['copied']); // 14 awal + 20 anggota_kelas + 20 anggota_t2q
        });

        $this->assertLessThan(45, count($scaledQueries));
    }

    public function test_controller_and_views_render_transition_form_preview_and_result_without_lazy_loading(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $permProp = new \ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new EloquentCollection);

        view()->share('errors', new ViewErrorBag);

        $ta1 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => false]);
        $ta1->id = 1;
        $ta2 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '2', 'is_active' => true]);
        $ta2->id = 2;

        $sekolah = Sekolah::make(['kode_unit' => 'SDIT', 'jenjang_kelas' => 'SD', 'nama_sekolah' => 'SDIT Prima Insani']);
        $sekolah->id = 10;

        $superAdmin = $this->makeUser('super admin');
        Auth::shouldUse('web');
        Auth::setUser($superAdmin);

        $taService = $this->createMock(TahunAjaranService::class);
        $taService->method('getAll')->willReturn(new EloquentCollection([$ta1, $ta2]));

        $previewPayload = [
            'mode' => 'preview',
            'sourceTahunAjaran' => $ta1,
            'targetTahunAjaran' => $ta2,
            'selectedSekolah' => null,
            'modules' => [
                'kelas' => [
                    'label' => 'Kelas & Wali / Pendamping',
                    'total_source' => 2,
                    'copied' => 2,
                    'skipped' => 0,
                    'unmapped_dependency' => 0,
                    'note' => null,
                ],
            ],
            'warnings' => [],
            'siswaSyncStats' => null,
            'totals' => ['copied' => 2, 'skipped' => 0],
        ];

        $transitionService = $this->createMock(SemesterTransitionService::class);
        $transitionService->expects($this->once())
            ->method('getWorkspaceData')
            ->willReturn([
                'tahunAjarans' => new EloquentCollection([$ta1, $ta2]),
                'sekolahOptions' => new EloquentCollection([$sekolah]),
                'moduleDefinitions' => SemesterTransitionService::MODULE_DEFINITIONS,
                'defaultModules' => SemesterTransitionService::defaultModuleKeys(),
                'suggestedSourceId' => 1,
                'suggestedTargetId' => 2,
            ]);
        $transitionService->expects($this->once())
            ->method('preview')
            ->with(1, 2, SemesterTransitionService::defaultModuleKeys(), null)
            ->willReturn($previewPayload);
        $transitionService->expects($this->once())
            ->method('execute')
            ->with(1, 2, ['kelas'], null)
            ->willReturn([
                ...$previewPayload,
                'mode' => 'execute',
                'totals' => ['copied' => 2, 'skipped' => 0],
            ]);

        $controller = new TahunAjaranController($taService, $transitionService);
        $indexView = $controller->index();

        $req = Request::create('/data-master/tahun-ajaran/transisi', 'GET');
        $req->setUserResolver(static fn (): User => $superAdmin);
        $transitionView = $controller->transitionForm($req);

        $execReq = SemesterTransitionRequest::create('/data-master/tahun-ajaran/transisi', 'POST', [
            'source_tahun_ajaran_id' => 1,
            'target_tahun_ajaran_id' => 2,
            'sekolah_id' => null,
            'modules' => ['kelas'],
        ]);
        $execReq->setUserResolver(static fn (): User => $superAdmin);
        $validator = app('validator')->make($execReq->all(), [
            'source_tahun_ajaran_id' => 'required|integer',
            'target_tahun_ajaran_id' => 'required|integer',
            'sekolah_id' => 'nullable|integer',
            'modules' => 'required|array|min:1',
        ]);
        $validator->validate();
        $execReq->setValidator($validator);
        $execResponse = $controller->transitionExecute($execReq);

        Model::preventLazyLoading(true);
        try {
            $indexHtml = $indexView->render();
            $transitionHtml = $transitionView->render();
        } finally {
            Model::preventLazyLoading(false);
            Auth::logout();
        }

        $this->assertTrue($execResponse->isRedirect());
        $flashedResult = $execResponse->getSession()->get('transition_result');
        $this->assertIsArray($flashedResult);
        $this->assertSame('2026/2027 - Semester 2', $flashedResult['target_label'] ?? null);
        $this->assertIsArray($flashedResult['targetTahunAjaran'] ?? null);
        $this->assertSame('2026/2027 - Semester 2', $flashedResult['targetTahunAjaran']['full_label'] ?? null);

        // Simulasikan JSON session serialization (config session.serialization = json) saat render ulang halaman transisi
        $jsonRoundTripped = json_decode((string) json_encode($flashedResult), true);
        $legacyArrayFlash = [
            'mode' => 'execute',
            'targetTahunAjaran' => [
                'id' => 2,
                'nama_tahun_ajaran' => '2026/2027',
                'semester' => '2',
                'is_active' => true,
            ],
            'modules' => $previewPayload['modules'],
            'totals' => ['copied' => 2, 'skipped' => 0],
        ];
        $renderTransitionWithFlash = static function (array $flashPayload) use ($ta1, $ta2, $sekolah, $previewPayload): string {
            session()->flash('transition_result', $flashPayload);

            return view('admin.dataMaster.tahunAjaran.transition', [
                'tahunAjarans' => new EloquentCollection([$ta1, $ta2]),
                'sekolahOptions' => new EloquentCollection([$sekolah]),
                'moduleDefinitions' => SemesterTransitionService::MODULE_DEFINITIONS,
                'defaultModules' => SemesterTransitionService::defaultModuleKeys(),
                'selectedSourceId' => 1,
                'selectedTargetId' => 2,
                'selectedSekolahId' => null,
                'selectedModules' => ['kelas'],
                'previewResult' => $previewPayload,
                'previewError' => null,
            ])->render();
        };

        Model::preventLazyLoading(true);
        try {
            $afterExecuteHtml = $renderTransitionWithFlash($jsonRoundTripped);
            $afterLegacyFlashHtml = $renderTransitionWithFlash($legacyArrayFlash);
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('Salin Setup ke 2026/2027 - Semester 2 Berhasil Dijalankan', $afterExecuteHtml);
        $this->assertStringContainsString('Salin Setup ke 2026/2027 - Semester 2 Berhasil Dijalankan', $afterLegacyFlashHtml);
        $this->assertStringContainsString('Salin Setup Semester', $indexHtml);
        $this->assertStringContainsString(route('tahun-ajaran.transisi.index'), $indexHtml);
        $this->assertStringContainsString('Salin Setup ke Semester Ini', $indexHtml);

        $this->assertStringContainsString('Salin Setup Antar Semester', $transitionHtml);
        $this->assertStringContainsString('Kelas &amp; Wali / Pendamping', $transitionHtml);
        $this->assertStringContainsString('Eksekusi Salin (+2 Data)', $transitionHtml);
        $this->assertStringContainsString('Target Capaian T2Q', $transitionHtml);
        $this->assertStringNotContainsString('onclick="return confirm(', $transitionHtml);
        $this->assertStringContainsString('data-target-label="2026/2027 - Semester 2"', $transitionHtml);
        $this->assertStringContainsString('Swal.fire', $transitionHtml);
        $this->assertStringContainsString('Konfirmasi Salin Setup Semester', $transitionHtml);
    }

    private function makeUser(string $roleName): User
    {
        $role = new Role;
        $role->setRawAttributes(['name' => $roleName, 'guard_name' => 'web']);
        $role->setRelation('permissions', new EloquentCollection);

        $user = new User;
        $user->setRawAttributes(['id' => 1, 'name' => 'Admin', 'email' => 'admin@primainsani.sch.id']);
        $user->setRelation('roles', new EloquentCollection([$role]));
        $user->setRelation('permissions', new EloquentCollection);

        return $user;
    }

    /**
     * @return array<string, array<int, object>>
     */
    private function makeInitialInMemoryTables(): array
    {
        return [
            'akademik_master_tahun_ajaran' => [
                1 => (object) ['id' => 1, 'nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => 0],
                2 => (object) ['id' => 2, 'nama_tahun_ajaran' => '2026/2027', 'semester' => '2', 'is_active' => 1],
            ],
            'akademik_master_sekolah' => [
                10 => (object) ['id' => 10, 'kode_unit' => 'SDIT', 'jenjang_kelas' => 'SD', 'nama_sekolah' => 'SDIT Prima Insani', 'status' => 1, 'urutan' => 1],
            ],
            'akademik_master_kelas' => [
                1 => (object) ['id' => 1, 'akademik_master_tahun_ajaran_id' => 1, 'akademik_master_sekolah_id' => 10, 'karyawan_nipy' => 'W1', 'pendamping_nipy' => null, 'tingkatan_kelas' => '5', 'nama_kelas' => '5 Al-Fatih', 'jenjang_kelas' => 'SD', 'romawi' => 'V'],
                2 => (object) ['id' => 2, 'akademik_master_tahun_ajaran_id' => 1, 'akademik_master_sekolah_id' => 10, 'karyawan_nipy' => 'W2', 'pendamping_nipy' => null, 'tingkatan_kelas' => '6', 'nama_kelas' => '6 Al-Mulk', 'jenjang_kelas' => 'SD', 'romawi' => 'VI'],
            ],
            'akademik_master_siswa' => [
                '1001' => (object) ['nis' => '1001', 'status' => Siswa::STATUS_AKTIF, 'akademik_master_kelas_id' => 1, 'akademik_master_sekolah_id' => 10, 'karyawan_nipy' => 'W1', 'akademik_master_ekstrakuler_id' => null, 'akademik_master_jemputan_id' => null],
                '1002' => (object) ['nis' => '1002', 'status' => Siswa::STATUS_AKTIF, 'akademik_master_kelas_id' => 2, 'akademik_master_sekolah_id' => 10, 'karyawan_nipy' => 'W2', 'akademik_master_ekstrakuler_id' => null, 'akademik_master_jemputan_id' => null],
                '1003' => (object) ['nis' => '1003', 'status' => Siswa::STATUS_LULUS, 'akademik_master_kelas_id' => 2, 'akademik_master_sekolah_id' => 10, 'karyawan_nipy' => 'W2', 'akademik_master_ekstrakuler_id' => null, 'akademik_master_jemputan_id' => null],
            ],
            'akademik_master_anggota_kelas' => [
                101 => (object) ['id' => 101, 'siswa_nis' => '1001', 'akademik_master_kelas_id' => 1, 'pendaftaran' => 'Naik Kelas'],
                102 => (object) ['id' => 102, 'siswa_nis' => '1002', 'akademik_master_kelas_id' => 2, 'pendaftaran' => 'Naik Kelas'],
                103 => (object) ['id' => 103, 'siswa_nis' => '1003', 'akademik_master_kelas_id' => 2, 'pendaftaran' => 'Naik Kelas'],
            ],
            'akademik_pelajaran_jadwal_pelajaran' => [
                1 => (object) ['id' => 1, 'akademik_master_tahun_ajaran_id' => 1, 'akademik_master_kelas_id' => 1, 'akademik_pelajaran_jam_pelajaran_id' => 1, 'akademik_pelajaran_mata_pelajaran_id' => 10, 'karyawan_nipy' => 'G1', 'hari' => 1, 'ruang' => '5A', 'keterangan' => null, 'status' => 1],
                2 => (object) ['id' => 2, 'akademik_master_tahun_ajaran_id' => 1, 'akademik_master_kelas_id' => 2, 'akademik_pelajaran_jam_pelajaran_id' => 2, 'akademik_pelajaran_mata_pelajaran_id' => 11, 'karyawan_nipy' => 'G2', 'hari' => 2, 'ruang' => '6A', 'keterangan' => null, 'status' => 1],
            ],
            'akademik_penilaian_kkm' => [
                1 => (object) ['id' => 1, 'akademik_master_tahun_ajaran_id' => 1, 'akademik_pelajaran_mata_pelajaran_id' => 10, 'tingkatan_kelas' => '5', 'nilai_kkm' => 75.0, 'bobot_tp' => 60, 'bobot_sumatif' => 20, 'bobot_ujian' => 20, 'status' => 1],
            ],
            'akademik_penilaian_kkm_predikat' => [
                1 => (object) ['id' => 1, 'kkm_id' => 1, 'predikat' => 'A', 'keterangan' => 'Sangat Baik', 'nilai_min' => 92, 'nilai_max' => 100, 'is_tuntas' => 1, 'urutan' => 1],
                2 => (object) ['id' => 2, 'kkm_id' => 1, 'predikat' => 'B', 'keterangan' => 'Baik', 'nilai_min' => 83, 'nilai_max' => 91, 'is_tuntas' => 1, 'urutan' => 2],
            ],
            'akademik_master_ekstrakuler' => [
                1 => (object) ['id' => 1, 'akademik_master_tahun_ajaran_id' => 1, 'karyawan_nipy' => 'E1', 'nama_ekstrakurikuler' => 'Panahan', 'biaya' => 0, 'unit' => 'SD', 'sifat' => 'Pilihan', 'kkm' => 75, 'materi' => 'Fokus & teknik'],
            ],
            'akademik_master_anggota_ekstrakuler' => [
                1 => (object) ['id' => 1, 'anggota_kelas_id' => 101, 'akademik_master_ekstrakuler_id' => 1, 'pendaftaran' => 'Baru', 'nilai' => 95, 'predikat' => 'SAB', 'keterangan' => 'Hebat'],
                2 => (object) ['id' => 2, 'anggota_kelas_id' => 102, 'akademik_master_ekstrakuler_id' => 1, 'pendaftaran' => 'Baru', 'nilai' => 88, 'predikat' => 'BSH', 'keterangan' => 'Baik'],
                3 => (object) ['id' => 3, 'anggota_kelas_id' => 103, 'akademik_master_ekstrakuler_id' => 1, 'pendaftaran' => 'Baru', 'nilai' => 90, 'predikat' => 'BSH', 'keterangan' => 'Lulus'],
            ],
            'akademik_master_anggota_t2q' => [
                1 => (object) ['id' => 1, 'anggota_kelas_id' => 101, 'karyawan_nipy' => 'T1', 'tingkat' => '5', 'pendaftaran' => 'Baru', 'keterangan' => 'Kelompok A'],
                2 => (object) ['id' => 2, 'anggota_kelas_id' => 102, 'karyawan_nipy' => 'T2', 'tingkat' => '6', 'pendaftaran' => 'Baru', 'keterangan' => 'Kelompok B'],
                3 => (object) ['id' => 3, 'anggota_kelas_id' => 103, 'karyawan_nipy' => 'T2', 'tingkat' => '6', 'pendaftaran' => 'Baru', 'keterangan' => 'Lulus'],
            ],
            'akademik_master_jemputan' => [
                1 => (object) ['id' => 1, 'akademik_master_tahun_ajaran_id' => 1, 'karyawan_nipy' => 'J1', 'harga_pp' => 250000, 'harga_setengah' => 150000],
            ],
            'akademik_master_anggota_jemputan' => [
                1 => (object) ['id' => 1, 'anggota_kelas_id' => 101, 'akademik_master_jemputan_id' => 1, 'pendaftaran' => 'Baru', 'keterangan' => 'Rute Barat'],
                2 => (object) ['id' => 2, 'anggota_kelas_id' => 103, 'akademik_master_jemputan_id' => 1, 'pendaftaran' => 'Baru', 'keterangan' => 'Lulus'],
            ],
            'akademik_master_t2q_target_capaian' => [
                1 => (object) ['id' => 1, 'akademik_master_tahun_ajaran_id' => 1, 'tingkat' => '5', 'akademik_master_t2q_daftar_jilid_id' => 2, 'akademik_master_t2q_surah_id' => 5],
            ],
            'akademik_pelajaran_tujuan_pembelajaran' => [
                1 => (object) ['id' => 1, 'akademik_master_tahun_ajaran_id' => 1, 'akademik_pelajaran_mata_pelajaran_id' => 10, 'tingkatan_kelas' => '5', 'fase' => 'C', 'elemen' => 'Bilangan', 'kode_tp' => 'TP 5.1', 'tujuan_pembelajaran' => 'Operasi pecahan', 'lingkup_materi' => 'Pecahan', 'urutan' => 1, 'status' => 1],
            ],
        ];
    }

    /**
     * Simulator DB MySQL in-memory agar test dapat memverifikasi preview, bulk insert, constraint anti-N+1, dan idempotensi.
     *
     * @param  array<string, array<int|string, object>>  $tables
     * @return list<string>
     */
    private function withInMemoryDb(array &$tables, callable $callback): array
    {
        $conn = new class($tables) extends MySqlConnection
        {
            /** @var array<string, array<int|string, object>> */
            public array $tables;

            /** @var array<string, int> */
            public array $autoInc = [];

            /** @var list<string> */
            public array $executedSqlLog = [];

            /**
             * @param  array<string, array<int|string, object>>  $tables
             */
            public function __construct(array &$tables)
            {
                parent::__construct(static fn () => throw new RuntimeException('No PDO required'), 'testing', '', ['driver' => 'mysql']);
                $this->tables = &$tables;
                foreach ($tables as $name => $rows) {
                    $maxId = 0;
                    foreach ($rows as $row) {
                        if (isset($row->id)) {
                            $maxId = max($maxId, (int) $row->id);
                        }
                    }
                    $this->autoInc[$name] = $maxId;
                }
            }

            public function transaction(Closure $callback, $attempts = 1): mixed
            {
                return $callback($this);
            }

            public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = []): array
            {
                $this->executedSqlLog[] = $query;

                if (! preg_match('/from `([^`]+)`/i', $query, $match)) {
                    return [];
                }
                $table = $match[1];
                $rows = array_values($this->tables[$table] ?? []);

                // Tangani query join anggota_kelas -> kelas untuk target TA & sync siswa
                if ($table === 'akademik_master_anggota_kelas' && str_contains($query, 'inner join `akademik_master_kelas`')) {
                    $taId = (int) ($bindings[0] ?? 0);
                    $matched = [];
                    foreach ($rows as $ak) {
                        $kelas = $this->tables['akademik_master_kelas'][$ak->akademik_master_kelas_id] ?? null;
                        if ($kelas && (int) $kelas->akademik_master_tahun_ajaran_id === $taId) {
                            $matched[] = (object) [
                                'id' => $ak->id,
                                'siswa_nis' => $ak->siswa_nis,
                                'akademik_master_kelas_id' => $ak->akademik_master_kelas_id,
                                'akademik_master_sekolah_id' => $kelas->akademik_master_sekolah_id,
                                'karyawan_nipy' => $kelas->karyawan_nipy,
                            ];
                        }
                    }

                    return $matched;
                }

                if ($table === 'akademik_master_anggota_ekstrakuler' && str_contains($query, 'inner join `akademik_master_ekstrakuler`')) {
                    $taId = (int) ($bindings[0] ?? 0);
                    $matched = [];
                    foreach ($rows as $ae) {
                        $ak = $this->tables['akademik_master_anggota_kelas'][$ae->anggota_kelas_id] ?? null;
                        $ek = $this->tables['akademik_master_ekstrakuler'][$ae->akademik_master_ekstrakuler_id] ?? null;
                        if ($ak && $ek && (int) $ek->akademik_master_tahun_ajaran_id === $taId) {
                            $matched[] = (object) [
                                'siswa_nis' => $ak->siswa_nis,
                                'akademik_master_ekstrakuler_id' => $ae->akademik_master_ekstrakuler_id,
                                'sifat' => $ek->sifat ?? null,
                            ];
                        }
                    }

                    return $matched;
                }

                if ($table === 'akademik_master_anggota_jemputan' && str_contains($query, 'inner join `akademik_master_jemputan`')) {
                    $taId = (int) ($bindings[0] ?? 0);
                    $matched = [];
                    foreach ($rows as $aj) {
                        $ak = $this->tables['akademik_master_anggota_kelas'][$aj->anggota_kelas_id] ?? null;
                        $jm = $this->tables['akademik_master_jemputan'][$aj->akademik_master_jemputan_id] ?? null;
                        if ($ak && $jm && (int) $jm->akademik_master_tahun_ajaran_id === $taId) {
                            $matched[] = (object) [
                                'siswa_nis' => $ak->siswa_nis,
                                'akademik_master_jemputan_id' => $aj->akademik_master_jemputan_id,
                            ];
                        }
                    }

                    return $matched;
                }

                return $this->filterRows($table, $rows, $query, $bindings);
            }

            public function insert($query, $bindings = [], $sequence = null): bool
            {
                $this->executedSqlLog[] = $query;

                if (! preg_match('/insert into `([^`]+)` \(([^)]+)\)/i', $query, $match)) {
                    return true;
                }

                $table = $match[1];
                $columns = array_map(
                    static fn (string $c): string => trim(str_replace('`', '', $c)),
                    explode(',', $match[2])
                );
                $colCount = count($columns);
                if ($colCount === 0) {
                    return true;
                }

                foreach (array_chunk($bindings, $colCount) as $rowValues) {
                    $record = [];
                    foreach ($columns as $i => $colName) {
                        $record[$colName] = $rowValues[$i] ?? null;
                    }
                    $id = ++$this->autoInc[$table];
                    $record['id'] = $id;
                    $this->tables[$table][$id] = (object) $record;
                }

                return true;
            }

            public function update($query, $bindings = []): int
            {
                $this->executedSqlLog[] = $query;

                return 1;
            }

            /**
             * @param  list<object>  $rows
             * @param  array<int, mixed>  $bindings
             * @return list<object>
             */
            private function filterRows(string $table, array $rows, string $query, array $bindings): array
            {
                if ($table === 'akademik_master_tahun_ajaran' && str_contains($query, 'where `id` in')) {
                    $ids = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->id, $ids, true)));
                }

                if ($table === 'akademik_master_siswa' && str_contains($query, 'in (')) {
                    $nises = array_map('strval', $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((string) $r->nis, $nises, true)));
                }

                if ($table === 'akademik_penilaian_kkm_predikat' && str_contains($query, 'in (')) {
                    $ids = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->kkm_id, $ids, true)));
                }

                if (str_contains($query, '`akademik_master_tahun_ajaran_id` = ?')) {
                    $taId = (int) ($bindings[0] ?? 0);

                    return array_values(array_filter($rows, static fn (object $r): bool => (int) ($r->akademik_master_tahun_ajaran_id ?? 0) === $taId));
                }

                if ($table === 'akademik_master_anggota_kelas' && str_contains($query, '`akademik_master_kelas_id` in')) {
                    $kelasIds = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->akademik_master_kelas_id, $kelasIds, true)));
                }

                if (in_array($table, ['akademik_master_anggota_t2q', 'akademik_master_anggota_jemputan', 'akademik_master_anggota_ekstrakuler'], true) && str_contains($query, '`anggota_kelas_id` in')) {
                    $akIds = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->anggota_kelas_id, $akIds, true)));
                }

                return $rows;
            }

            /**
             * @param  array<int, mixed>  $bindings
             * @return list<int>
             */
            private function extractInIds(string $query, array $bindings): array
            {
                if ($bindings !== []) {
                    return array_map('intval', $bindings);
                }

                if (preg_match('/\bin\s*\(([^)]+)\)/i', $query, $m)) {
                    return array_values(array_filter(
                        array_map('intval', explode(',', $m[1])),
                        static fn (int $v): bool => $v > 0
                    ));
                }

                return [];
            }
        };

        $resolver = new class($conn) implements ConnectionResolverInterface
        {
            public function __construct(private ConnectionInterface $connection) {}

            public function connection($name = null): ConnectionInterface
            {
                return $this->connection;
            }

            public function getDefaultConnection(): string
            {
                return 'testing';
            }

            public function setDefaultConnection($name): void {}

            /**
             * @param  array<int, mixed>  $parameters
             */
            public function __call(string $method, array $parameters): mixed
            {
                return $this->connection->{$method}(...$parameters);
            }
        };

        $prevDb = DB::getFacadeRoot();
        $prevResolver = Model::getConnectionResolver();

        DB::swap($resolver);
        Model::setConnectionResolver($resolver);

        try {
            $callback();
        } finally {
            DB::swap($prevDb);
            if ($prevResolver !== null) {
                Model::setConnectionResolver($prevResolver);
            }
        }

        return $conn->executedSqlLog;
    }
}
