<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\Penilaian\KesiapanRaporController;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\PenilaianFinalisasi;
use App\Models\Admin\Penilaian\PenilaianFinalisasiLog;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\User;
use App\Services\Admin\Penilaian\MonitoringRaporService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ViewErrorBag;
use ReflectionProperty;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class KesiapanRaporTest extends TestCase
{
    private function seedEmptyPermissionsCache(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $permProp = new ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new EloquentCollection);
    }

    private function makeUserWithRole(int $id, string $roleName): User
    {
        $role = new Role;
        $role->setRawAttributes(['name' => $roleName, 'guard_name' => 'web']);
        $role->setRelation('permissions', new EloquentCollection);

        $user = new User;
        $user->setRawAttributes([
            'id' => $id,
            'name' => ucfirst($roleName).' User',
            'email' => str_replace(' ', '.', $roleName).'@primainsani.sch.id',
        ]);
        $user->setRelation('roles', new EloquentCollection([$role]));
        $user->setRelation('permissions', new EloquentCollection);
        $user->setRelation('unitScopes', new EloquentCollection);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSampleDashboardData(?string $statusFilter = MonitoringRaporService::STATUS_ALL): array
    {
        $ta = TahunAjaran::make([
            'nama_tahun_ajaran' => '2026/2027',
            'semester' => '2',
            'is_active' => true,
        ]);
        $ta->id = 5;

        $sd = Sekolah::make([
            'kode_unit' => 'SDIT',
            'jenjang_kelas' => 'SD',
            'nama_sekolah' => 'SD Islam Terpadu Prima Insani',
        ]);
        $sd->id = 10;

        $tk = Sekolah::make([
            'kode_unit' => 'TKIT',
            'jenjang_kelas' => 'TK',
            'nama_sekolah' => 'TK Islam Terpadu Prima Insani',
        ]);
        $tk->id = 11;

        $wali4a = Karyawan::make(['nipy' => 'WALI-4A', 'nama_lengkap' => 'Siti Aminah', 'gelar' => 'S.Pd']);
        $wali4b = Karyawan::make(['nipy' => 'WALI-4B', 'nama_lengkap' => 'Dewi Lestari', 'gelar' => 'S.Pd']);
        $guruMtk = Karyawan::make(['nipy' => 'GURU-MTK', 'nama_lengkap' => 'Ahmad Fauzi', 'gelar' => 'S.Pd']);
        $pembinaFutsal = Karyawan::make(['nipy' => 'COACH-1', 'nama_lengkap' => 'Rudi Hartono']);

        $kelas4a = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 5,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'WALI-4A',
            'tingkatan_kelas' => '4',
            'nama_kelas' => '4 Al-Fatih',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas4a->id = 101;
        $kelas4a->setRelation('tahunAjaran', $ta);
        $kelas4a->setRelation('sekolah', $sd);
        $kelas4a->setRelation('waliKelas', $wali4a);
        $kelas4a->setRelation('pendamping', null);

        $kelas4b = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 5,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'WALI-4B',
            'tingkatan_kelas' => '4',
            'nama_kelas' => '4 Al-Qalam',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas4b->id = 102;
        $kelas4b->setRelation('tahunAjaran', $ta);
        $kelas4b->setRelation('sekolah', $sd);
        $kelas4b->setRelation('waliKelas', $wali4b);
        $kelas4b->setRelation('pendamping', null);

        $kelasTk = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 5,
            'akademik_master_sekolah_id' => 11,
            'karyawan_nipy' => 'WALI-TK',
            'tingkatan_kelas' => 'B',
            'nama_kelas' => 'TK B1',
            'jenjang_kelas' => 'TK',
        ]);
        $kelasTk->id = 103;
        $kelasTk->setRelation('tahunAjaran', $ta);
        $kelasTk->setRelation('sekolah', $tk);
        $kelasTk->setRelation('waliKelas', null);
        $kelasTk->setRelation('pendamping', null);

        $mpMtk = MataPelajaran::make(['singkatan' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'urutan' => 1]);
        $mpMtk->id = 201;

        $ekskulFutsal = Ekstrakurikuler::make([
            'nama_ekstrakurikuler' => 'Futsal',
            'karyawan_nipy' => 'COACH-1',
            'sifat' => 'pilihan',
            'unit' => 'SD',
        ]);
        $ekskulFutsal->id = 301;
        $ekskulFutsal->setRelation('pembina', $pembinaFutsal);

        $titimangsaSd = Titimangsa::make([
            'akademik_master_tahun_ajaran_id' => 5,
            'akademik_master_sekolah_id' => 10,
            'jenjang_kelas' => 'SD',
            'tingkatan_kelas' => Titimangsa::TINGKATAN_SEMUA,
            'periode' => PeriodeTp::PERIODE_SEMESTER,
            'tempat' => 'Garut',
            'tanggal_titimangsa' => '2026-12-19',
            'status' => true,
        ]);

        // Pre-seed Finalisasi records: 4A full final; 4B missing Mapel MTK + Futsal (shared); TK full final (nilai)
        $finalKeys = [
            PenilaianFinalisasi::buildScopeKey(5, PenilaianFinalisasi::JENIS_MAPEL, 101, 201, null, PeriodeTp::PERIODE_SEMESTER),
            PenilaianFinalisasi::buildScopeKey(5, PenilaianFinalisasi::JENIS_EKSKUL_WAJIB, 101, null, null, PeriodeTp::PERIODE_SEMESTER),
            PenilaianFinalisasi::buildScopeKey(5, PenilaianFinalisasi::JENIS_PRESENSI, 101, null, null, PeriodeTp::PERIODE_SEMESTER),
            PenilaianFinalisasi::buildScopeKey(5, PenilaianFinalisasi::JENIS_EKSKUL_WAJIB, 102, null, null, PeriodeTp::PERIODE_SEMESTER),
            PenilaianFinalisasi::buildScopeKey(5, PenilaianFinalisasi::JENIS_PRESENSI, 102, null, null, PeriodeTp::PERIODE_SEMESTER),
            PenilaianFinalisasi::buildScopeKey(5, PenilaianFinalisasi::JENIS_EKSKUL_WAJIB, 103, null, null, PeriodeTp::PERIODE_SEMESTER),
            PenilaianFinalisasi::buildScopeKey(5, PenilaianFinalisasi::JENIS_PRESENSI, 103, null, null, PeriodeTp::PERIODE_SEMESTER),
        ];

        $finalRecords = collect();
        foreach ($finalKeys as $key) {
            $rec = PenilaianFinalisasi::make([
                'scope_key' => $key,
                'status' => PenilaianFinalisasi::STATUS_FINAL,
                'finalized_by_name' => 'Admin Sekolah',
            ]);
            $finalRecords->put($key, $rec);
        }

        $raporEvent = KalenderAkademik::make([
            'judul' => 'Pembagian Rapor Semester Genap',
            'kategori' => KalenderAkademik::KATEGORI_RAPOR,
            'tanggal_mulai' => '2026-12-19',
            'tanggal_selesai' => '2026-12-19',
            'jam' => '08:00:00',
            'is_hari_libur' => false,
            'unit' => 'Semua Unit',
        ]);

        $admin = $this->makeUserWithRole(1, 'super admin');
        $service = new MonitoringRaporService;

        $assembled = $service->assembleMonitoringPayload(
            $ta,
            new EloquentCollection([$kelas4a, $kelas4b, $kelasTk]),
            PeriodeTp::PERIODE_SEMESTER,
            [
                'anggotaIdsByKelas' => [
                    101 => [1, 2],
                    102 => [3, 4],
                    103 => [5],
                ],
                'scheduledMapelsByKelas' => [
                    101 => [201 => ['nipys' => ['GURU-MTK'], 'owners' => ['GURU-MTK' => $guruMtk->nama_gelar]]],
                    102 => [201 => ['nipys' => ['GURU-MTK'], 'owners' => ['GURU-MTK' => $guruMtk->nama_gelar]]],
                ],
                'scoredMapelIdsByKelas' => [],
                'mapelsById' => collect([201 => $mpMtk]),
                'pilihanEkskulIdsByKelas' => [
                    102 => [301],
                    103 => [301],
                ],
                'ekskulsById' => collect([301 => $ekskulFutsal]),
                't2qByKelas' => [
                    102 => ['count' => 2, 'nipys' => ['GURU-T2Q'], 'owners' => ['GURU-T2Q' => 'Ust. Hasan']],
                ],
                'finalisasiRecords' => $finalRecords,
                'catatanFilledCountByKelas' => [
                    101 => 2,
                    102 => 1,
                    103 => 1,
                ],
                'kenaikanFilledCountByKelas' => [
                    101 => 2,
                    102 => 0,
                    103 => 1,
                ],
                'titimangsaList' => collect([$titimangsaSd]),
                'auditLogs' => collect([
                    tap(PenilaianFinalisasiLog::make([
                        'penilaian_finalisasi_id' => 901,
                        'jenis_komponen' => PenilaianFinalisasi::JENIS_MAPEL,
                        'akademik_master_kelas_id' => 102,
                        'akademik_pelajaran_mata_pelajaran_id' => 201,
                        'periode' => PeriodeTp::PERIODE_SEMESTER,
                        'action' => PenilaianFinalisasiLog::ACTION_UNLOCK,
                        'actor_name' => 'Ahmad Fauzi, S.Pd',
                        'actor_role_label' => 'Guru Mapel SD',
                        'reason' => 'Revisi nilai susulan remedial MTK.',
                        'created_at' => '2026-12-14 09:30:00',
                    ]), static function (PenilaianFinalisasiLog $log) use ($kelas4b, $mpMtk): void {
                        $log->id = 4;
                        $log->setRelation('kelas', $kelas4b);
                        $log->setRelation('mataPelajaran', $mpMtk);
                    }),
                    tap(PenilaianFinalisasiLog::make([
                        'penilaian_finalisasi_id' => 901,
                        'jenis_komponen' => PenilaianFinalisasi::JENIS_MAPEL,
                        'akademik_master_kelas_id' => 102,
                        'akademik_pelajaran_mata_pelajaran_id' => 201,
                        'periode' => PeriodeTp::PERIODE_SEMESTER,
                        'action' => PenilaianFinalisasiLog::ACTION_UNLOCK,
                        'actor_name' => 'Admin Sekolah',
                        'actor_role_label' => 'Admin Unit',
                        'reason' => 'Perbaikan nilai tugas Bab 2.',
                        'created_at' => '2026-12-13 14:15:00',
                    ]), static function (PenilaianFinalisasiLog $log) use ($kelas4b, $mpMtk): void {
                        $log->id = 3;
                        $log->setRelation('kelas', $kelas4b);
                        $log->setRelation('mataPelajaran', $mpMtk);
                    }),
                    tap(PenilaianFinalisasiLog::make([
                        'penilaian_finalisasi_id' => 902,
                        'jenis_komponen' => PenilaianFinalisasi::JENIS_PRESENSI,
                        'akademik_master_kelas_id' => 101,
                        'periode' => PeriodeTp::PERIODE_SEMESTER,
                        'action' => PenilaianFinalisasiLog::ACTION_FINALIZE,
                        'actor_name' => 'Siti Aminah, S.Pd',
                        'actor_role_label' => 'Wali Kelas',
                        'reason' => null,
                        'created_at' => '2026-12-13 08:00:00',
                    ]), static function (PenilaianFinalisasiLog $log) use ($kelas4a): void {
                        $log->id = 2;
                        $log->setRelation('kelas', $kelas4a);
                    }),
                ]),
            ],
            $admin,
            $raporEvent,
            Carbon::createFromFormat('Y-m-d', '2026-12-14')->startOfDay(),
            $statusFilter ?? MonitoringRaporService::STATUS_ALL,
            4,
            ['isAllUnitsMode' => true, 'allowedJenjangs' => ['SD', 'TK']]
        );

        return [
            ...$assembled,
            'tahunAjaranOptions' => new EloquentCollection([$ta]),
            'selectedTahunAjaranId' => $ta->id,
            'selectedTahunAjaran' => $ta,
            'periodeOptions' => PeriodeTp::PERIODE_OPTIONS,
            'statusOptions' => MonitoringRaporService::STATUS_OPTIONS,
            'jenjangOptions' => Titimangsa::JENJANG_OPTIONS,
            'jenjangFilter' => '',
            'statusFilter' => $statusFilter ?? MonitoringRaporService::STATUS_ALL,
            'unitContext' => ['isAllUnitsMode' => true, 'allowedJenjangs' => ['SD', 'TK'], 'activeSekolah' => null, 'activeJenjang' => null],
            'canFilterJenjang' => true,
        ];
    }

    public function test_controller_registers_admin_only_middleware(): void
    {
        $controller = app()->make(KesiapanRaporController::class);
        $middlewares = collect($controller->getMiddleware())->pluck('middleware')->all();

        $this->assertContains('role:super admin|admin unit', $middlewares);
    }

    public function test_monitoring_service_computes_multi_class_readiness_owner_bottlenecks_and_countdown(): void
    {
        $this->seedEmptyPermissionsCache();

        $payload = $this->buildSampleDashboardData();

        $this->assertTrue($payload['requiresKenaikan']);
        $this->assertSame('H-5', $payload['raporCountdown']['badge_label']);
        $this->assertSame(4, $payload['raporCountdown']['effective_days']);

        $this->assertSame(3, $payload['summary']['total_classes']);
        $this->assertSame(1, $payload['summary']['fully_ready_count']);
        $this->assertSame(1, $payload['summary']['finalisasi_ready_count']);
        $this->assertSame(2, $payload['summary']['titimangsa_ready_classes']);

        // Periksa status masing-masing kelas
        $byId = collect($payload['rows'])->keyBy('kelas_id');

        $row4a = $byId->get(101);
        $this->assertTrue($row4a['is_fully_ready']);
        $this->assertSame('ready', $row4a['status_code']);
        $this->assertSame(100, $row4a['progress_pct']);

        $row4b = $byId->get(102);
        $this->assertFalse($row4b['is_finalisasi_ready']);
        $this->assertFalse($row4b['is_fully_ready']);
        $this->assertSame('pending', $row4b['status_code']);
        $this->assertFalse($row4b['catatan_wali']['is_complete']);
        $this->assertFalse($row4b['kenaikan_kelas']['is_complete']);

        $rowTk = $byId->get(103);
        $this->assertFalse($rowTk['mapel_summary']['applicable']);
        $this->assertFalse($rowTk['titimangsa_complete']);
        $this->assertFalse($rowTk['is_finalisasi_ready']); // Futsal pilihan belum final

        // Futsal shared across 102 & 103 harus di-deduplikasi pada owner Rudi Hartono
        $ownersByName = collect($payload['pendingByOwner'])->keyBy('owner_name');
        $coach = $ownersByName->get('Rudi Hartono');
        $this->assertNotNull($coach);
        $this->assertCount(1, $coach['finalisasi_items']);
        $this->assertSame('4 Al-Qalam, TK B1', $coach['finalisasi_items'][0]['kelas_label']);
        $this->assertStringContainsString('Futsal', $coach['wa_message']);

        // Wali Kelas 4B punya tunggakan administrasi Catatan + Kenaikan
        $wali4b = $ownersByName->get('Dewi Lestari, S.Pd');
        $this->assertNotNull($wali4b);
        $this->assertCount(2, $wali4b['admin_items']);

        // Filter 'siap' hanya menampilkan 4 Al-Fatih
        $readyOnly = $this->buildSampleDashboardData(MonitoringRaporService::STATUS_READY);
        $this->assertCount(1, $readyOnly['rows']);
        $this->assertSame(101, $readyOnly['rows'][0]['kelas_id']);

        // Verifikasi statistik & entri Audit Log Finalisasi & Buka Kunci
        $this->assertSame(3, $payload['auditSummary']['total_events']);
        $this->assertSame(2, $payload['auditSummary']['unlock_events_count']);
        $this->assertSame(1, $payload['auditSummary']['finalize_events_count']);
        $this->assertSame(1, $payload['auditSummary']['multi_unlock_count']);
        $this->assertTrue($payload['auditLogs'][0]['is_unlock']);
        $this->assertSame(2, $payload['auditLogs'][0]['unlock_count']);
        $this->assertSame('[MTK] Matematika', $payload['auditLogs'][0]['komponen_label']);
        $this->assertSame('Revisi nilai susulan remedial MTK.', $payload['auditLogs'][0]['reason']);
    }

    public function test_kesiapan_rapor_view_and_sidebar_render_cleanly_without_lazy_loading(): void
    {
        $this->seedEmptyPermissionsCache();

        $admin = $this->makeUserWithRole(1, 'super admin');
        $payload = $this->buildSampleDashboardData();

        $prev = Model::preventsLazyLoading();
        Model::preventLazyLoading(true);
        app('view')->share('errors', new ViewErrorBag);
        Auth::setUser($admin);

        try {
            $html = view('admin.penilaian.kesiapanRapor.index', $payload)->render();
            $this->assertStringContainsString('Monitoring Kesiapan Rapor', $html);
            $this->assertStringContainsString('H-5', $html);
            $this->assertStringContainsString('4 Al-Fatih', $html);
            $this->assertStringContainsString('4 Al-Qalam', $html);
            $this->assertStringContainsString('Ahmad Fauzi, S.Pd', $html);
            $this->assertStringContainsString('Salin Rekap WA Semua', $html);
            $this->assertStringContainsString('id="krTabBtnKelas"', $html);
            $this->assertStringContainsString('id="krTabBtnGuru"', $html);
            $this->assertStringContainsString('id="krTabBtnAudit"', $html);
            $this->assertStringContainsString('id="krPanelAudit"', $html);
            $this->assertStringContainsString('2x unlock', $html);
            $this->assertStringContainsString('Revisi nilai susulan remedial MTK.', $html);
            $this->assertStringContainsString('id="fnFinalizeModal"', $html);

            $request = Request::create('/penilaian/kesiapan-rapor', 'GET');
            $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
            $this->app->instance('request', $request);
            Facade::clearResolvedInstance('request');

            $sidebarHtml = view('layouts.sidebar')->render();
            $this->assertStringContainsString(route('penilaian-kesiapan-rapor.index'), $sidebarHtml);
            $this->assertStringContainsString('Kesiapan Rapor', $sidebarHtml);
            $this->assertMatchesRegularExpression(
                '/<a href="'.preg_quote(route('penilaian-kesiapan-rapor.index'), '/').'"[^>]*from-orange-600/s',
                $sidebarHtml
            );
            $this->assertMatchesRegularExpression(
                '/data-sidebar-toggle="submenu-penilaian"\s+aria-expanded="false"/s',
                $sidebarHtml
            );
        } finally {
            Auth::guard()->forgetUser();
            Model::preventLazyLoading($prev);
        }
    }
}
