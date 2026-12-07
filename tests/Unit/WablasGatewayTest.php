<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\Komunikasi\WaGatewayController;
use App\Http\Requests\Admin\Komunikasi\WaTestSendRequest;
use App\Jobs\SendWablasMessageJob;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\UserUnitScope;
use App\Models\Admin\Informasi\Pengumuman;
use App\Models\Admin\Komunikasi\WaLog;
use App\Models\Admin\Komunikasi\WaSetting;
use App\Models\Admin\Komunikasi\WaTemplate;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\User;
use App\Services\Admin\Komunikasi\WaBroadcastService;
use App\Services\Admin\Komunikasi\WaDispatchService;
use App\Services\Admin\Komunikasi\WaGatewayAdminService;
use App\Services\Admin\Komunikasi\WaPresensiNotificationService;
use App\Services\Admin\UnitScopeService;
use App\Services\Shared\WablasClientService;
use App\Support\Sqid;
use App\Support\WaPhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MySqlConnection;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WablasGatewayTest extends TestCase
{
    private function makeUser(string $roleName, int $id = 1, string $noInduk = 'NIPY-001'): User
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
            'id' => $id,
            'name' => 'Tester '.$roleName,
            'email' => $roleName.'@primainsani.sch.id',
            'no_induk' => $noInduk,
        ]);
        $user->setRelation('roles', new EloquentCollection([$role]));
        $user->setRelation('permissions', new EloquentCollection);

        return $user;
    }

    public function test_phone_normalizer_and_template_renderer(): void
    {
        $this->assertSame('6281234567890', WaPhoneNormalizer::normalize('0812-3456-7890'));
        $this->assertSame('6281234567890', WaPhoneNormalizer::normalize('+62 812 3456 7890'));
        $this->assertSame('6281234567890', WaPhoneNormalizer::normalize('006281234567890'));
        $this->assertSame('6281234567890', WaPhoneNormalizer::normalize('81234567890'));
        $this->assertNull(WaPhoneNormalizer::normalize(''));
        $this->assertNull(WaPhoneNormalizer::normalize('0812'));
        $this->assertNull(WaPhoneNormalizer::normalize('abc-xyz'));

        $siswaFallback = Siswa::make(['nis' => '101', 'whatsapp' => '  ', 'nomor_hp' => '0852-1111-2222']);
        $this->assertSame('6285211112222', WaPhoneNormalizer::resolveSiswaPhone($siswaFallback));

        $siswaPrimary = Siswa::make(['nis' => '102', 'whatsapp' => '081399990000', 'nomor_hp' => '085211112222']);
        $this->assertSame('6281399990000', WaPhoneNormalizer::resolveSiswaPhone($siswaPrimary));

        $rendered = WaTemplate::renderFromString(
            'Halo {{nama_siswa}} ({{kelas}}) - {{telat_menit}} mnt {{unknown_token}}',
            ['nama_siswa' => 'Ahmad', 'kelas' => '5A', 'telat_menit' => '10']
        );
        $this->assertSame('Halo Ahmad (5A) - 10 mnt', $rendered);
    }

    public function test_wablas_client_formats_headers_endpoints_and_parses_responses(): void
    {
        Http::fake([
            'https://pati.wablas.com/api/v2/send-message' => Http::response([
                'status' => true,
                'message' => 'Message sent',
                'data' => [
                    'messages' => [['id' => 'WBL-MSG-001', 'status' => 'pending']],
                ],
            ], 200),
            'https://pati.wablas.com/api/send-document' => Http::response([
                'status' => true,
                'message' => 'Document queued',
                'data' => ['id' => 'WBL-DOC-002'],
            ], 200),
            'https://pati.wablas.com/api/device/info' => Http::response([
                'status' => true,
                'message' => 'success',
                'data' => ['device' => '628123456789', 'status' => 'connected', 'quota' => 950],
            ], 200),
        ]);

        $client = new WablasClientService;
        $config = [
            'base_url' => 'https://pati.wablas.com/',
            'token' => 'MY_TOKEN',
            'secret_key' => 'MY_SECRET',
            'timeout' => 15,
        ];

        $msgRes = $client->sendMessage($config, '6281234567890', 'Assalamualaikum');
        $this->assertTrue($msgRes['ok']);
        $this->assertSame('WBL-MSG-001', $msgRes['message_id']);

        $docRes = $client->sendDocument($config, '6281234567890', 'https://example.com/rapor.pdf', 'Lampiran');
        $this->assertTrue($docRes['ok']);
        $this->assertSame('WBL-DOC-002', $docRes['message_id']);

        $devRes = $client->getDeviceInfo($config);
        $this->assertTrue($devRes['ok']);
        $this->assertSame('connected', $devRes['data']['status']);

        Http::assertSent(static function (HttpClientRequest $request): bool {
            return $request->url() === 'https://pati.wablas.com/api/v2/send-message'
                && $request->header('Authorization') === ['MY_TOKEN.MY_SECRET']
                && ($request['data'][0]['phone'] ?? null) === '6281234567890';
        });

        // Token without secret key falls back cleanly without trailing dot
        $this->assertSame('ONLY_TOKEN', $client->buildAuthorizationHeader('ONLY_TOKEN', null));
    }

    public function test_config_resolution_merges_unit_policy_with_global_and_env_fallback(): void
    {
        config([
            'services.wablas' => [
                'enabled' => true,
                'base_url' => 'https://pati.wablas.com',
                'token' => 'ENV_TOKEN',
                'secret_key' => 'ENV_SECRET',
                'timeout' => 20,
                'delay_min_seconds' => 3,
                'delay_max_seconds' => 7,
            ],
        ]);

        $globalRow = new WaSetting;
        $globalRow->setRawAttributes([
            'id' => 1,
            'scope_key' => 'global',
            'akademik_master_sekolah_id' => null,
            'is_active' => 1,
            'base_url' => 'https://solo.wablas.com',
            'delay_min_seconds' => 4,
            'delay_max_seconds' => 8,
            'auto_notify_presensi' => 0,
            'presensi_notify_statuses' => json_encode(['terlambat', 'alpa']),
            'notify_on_fingerspot_sync' => 1,
            'notify_on_manual_save' => 0,
        ]);
        $globalRow->token = 'GLOBAL_TOKEN';
        $globalRow->secret_key = 'GLOBAL_SECRET';

        // Encrypted at rest check
        $this->assertNotSame('GLOBAL_TOKEN', $globalRow->getAttributes()['token']);
        $this->assertSame('GLOBAL_TOKEN', $globalRow->token);

        // Unit override: inherits global credentials when unit token left blank, customizes presensi policy
        $unitRow = new WaSetting;
        $unitRow->setRawAttributes([
            'id' => 2,
            'scope_key' => 'sekolah:10',
            'akademik_master_sekolah_id' => 10,
            'is_active' => 1,
            'base_url' => null,
            'token' => null,
            'secret_key' => null,
            'delay_min_seconds' => 2,
            'delay_max_seconds' => 5,
            'auto_notify_presensi' => 1,
            'presensi_notify_statuses' => json_encode(['hadir', 'terlambat']),
            'notify_on_fingerspot_sync' => 1,
            'notify_on_manual_save' => 1,
        ]);

        $indexed = collect([
            'global' => $globalRow,
            'sekolah:10' => $unitRow,
        ]);

        $dispatchService = new WaDispatchService(new WablasClientService);

        $unitCfg = $dispatchService->resolveConfigForSekolah(10, $indexed);
        $this->assertTrue($unitCfg['is_active']);
        $this->assertTrue($unitCfg['is_configured']);
        $this->assertSame('https://solo.wablas.com', $unitCfg['base_url']);
        $this->assertSame('GLOBAL_TOKEN', $unitCfg['token']);
        $this->assertSame('db_unit_policy', $unitCfg['source']);
        $this->assertSame(['hadir', 'terlambat'], $unitCfg['presensi_notify_statuses']);
        $this->assertTrue($unitCfg['notify_on_manual_save']);
    }

    public function test_dispatch_batch_and_presensi_today_guard_with_queue_and_idempotency(): void
    {
        Queue::fake();
        Schema::shouldReceive('hasTable')->andReturn(true);

        $todayYmd = Carbon::now(WaPresensiNotificationService::TIMEZONE)->toDateString();
        $yesterdayYmd = Carbon::now(WaPresensiNotificationService::TIMEZONE)->subDay()->toDateString();

        $sekolah = Sekolah::make(['kode_unit' => 'SD', 'jenjang_kelas' => 'SD', 'nama_sekolah' => 'SD Islam Terpadu', 'status' => true]);
        $sekolah->id = 10;

        $wali = Karyawan::make(['nipy' => 'NIPY-01', 'nama_lengkap' => 'Budi Santoso', 'gelar' => 'S.Pd']);
        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'jenjang_kelas' => 'SD',
            'nama_kelas' => '5 Al-Fatih',
            'karyawan_nipy' => 'NIPY-01',
        ]);
        $kelas->id = 101;
        $kelas->setRelation('sekolah', $sekolah);
        $kelas->setRelation('waliKelas', $wali);

        $siswa1 = Siswa::make(['nis' => '1001', 'nama_lengkap' => 'Zaki', 'whatsapp' => '081234567890']);
        $siswa2 = Siswa::make(['nis' => '1002', 'nama_lengkap' => 'Rafi', 'whatsapp' => '', 'nomor_hp' => '']);

        $ak1 = AnggotaKelas::make(['akademik_master_kelas_id' => 101, 'siswa_nis' => '1001']);
        $ak1->id = 501;
        $ak1->setRelation('siswa', $siswa1);
        $ak1->setRelation('kelas', $kelas);

        $ak2 = AnggotaKelas::make(['akademik_master_kelas_id' => 101, 'siswa_nis' => '1002']);
        $ak2->id = 502;
        $ak2->setRelation('siswa', $siswa2);
        $ak2->setRelation('kelas', $kelas);

        $store = [
            'akademik_wa_settings' => [
                1 => (object) [
                    'id' => 1,
                    'scope_key' => 'sekolah:10',
                    'akademik_master_sekolah_id' => 10,
                    'is_active' => 1,
                    'base_url' => 'https://pati.wablas.com',
                    'token' => encrypt('TEST_TOKEN'),
                    'secret_key' => encrypt('TEST_SECRET'),
                    'delay_min_seconds' => 2,
                    'delay_max_seconds' => 4,
                    'auto_notify_presensi' => 1,
                    'presensi_notify_statuses' => json_encode(['terlambat', 'alpa']),
                    'notify_on_fingerspot_sync' => 1,
                    'notify_on_manual_save' => 0,
                ],
            ],
            'akademik_wa_templates' => [],
            'akademik_wa_logs' => [],
            'akademik_master_sekolah' => [10 => (object) $sekolah->getAttributes()],
            'akademik_master_kelas' => [101 => (object) $kelas->getAttributes()],
            'akademik_master_anggota_kelas' => [501 => (object) $ak1->getAttributes(), 502 => (object) $ak2->getAttributes()],
            'akademik_master_siswa' => [
                '1001' => (object) $siswa1->getAttributes(),
                '1002' => (object) $siswa2->getAttributes(),
            ],
            'kepegawaian_master_karyawan' => ['NIPY-01' => (object) $wali->getAttributes()],
        ];

        $this->withInMemoryWaDb($store, function () use ($todayYmd, $yesterdayYmd, &$store): void {
            $presensiWa = new WaPresensiNotificationService;

            $firstRun = $presensiWa->notifyForAttendanceRows([
                // Historical date MUST be blocked by only_today guard on fingerspot trigger
                ['anggota_kelas_id' => 501, 'tanggal' => $yesterdayYmd, 'status' => 'terlambat', 'jam_masuk' => '07:45:00', 'keterlambatan_menit' => 15],
                // Status 'hadir' is excluded from configured ['terlambat', 'alpa']
                ['anggota_kelas_id' => 501, 'tanggal' => $todayYmd, 'status' => 'hadir', 'jam_masuk' => '07:05:00', 'keterlambatan_menit' => 0],
                // Valid today 'terlambat' for 501 -> queued!
                ['anggota_kelas_id' => 501, 'tanggal' => $todayYmd, 'status' => 'terlambat', 'jam_masuk' => '07:40:00', 'keterlambatan_menit' => 10],
                // Valid today 'alpa' for 502 (missing phone) -> skipped log created!
                ['anggota_kelas_id' => 502, 'tanggal' => $todayYmd, 'status' => 'alpa', 'jam_masuk' => null, 'keterlambatan_menit' => 0],
            ], [
                'trigger' => 'fingerspot',
                'only_today' => true,
            ]);

            $this->assertSame(1, $firstRun['queued'], json_encode($firstRun));
            $this->assertSame(1, $firstRun['skipped_no_phone']);
            Queue::assertPushed(SendWablasMessageJob::class, 1);

            // Second run with same student+date+status MUST be deduplicated by idempotency_key
            $secondRun = $presensiWa->notifyForAttendanceRows([
                ['anggota_kelas_id' => 501, 'tanggal' => $todayYmd, 'status' => 'terlambat', 'jam_masuk' => '07:40:00', 'keterlambatan_menit' => 10],
            ], [
                'trigger' => 'fingerspot',
                'only_today' => true,
            ]);

            $this->assertSame(0, $secondRun['queued']);
            $this->assertSame(1, $secondRun['skipped_duplicate']);
            $this->assertCount(2, $store['akademik_wa_logs']);
        });
    }

    public function test_policies_unit_scope_routes_and_views_work_without_lazy_loading(): void
    {
        $superAdmin = $this->makeUser('super admin', 1);
        $adminUnit = $this->makeUser('admin unit', 2);
        $waliKelas = $this->makeUser('wali kelas', 3);

        $scopeRow = new UserUnitScope;
        $scopeRow->setRawAttributes(['user_id' => 2, 'akademik_master_sekolah_id' => 10]);
        $sekolah10 = Sekolah::make(['kode_unit' => 'SD', 'jenjang_kelas' => 'SD', 'nama_sekolah' => 'SD Prima Insani', 'status' => true]);
        $sekolah10->id = 10;
        $scopeRow->setRelation('sekolah', $sekolah10);
        $adminUnit->setRelation('unitScopes', new EloquentCollection([$scopeRow]));

        $unitScopeService = app(UnitScopeService::class);
        $globalSetting = new WaSetting;
        $globalSetting->setRawAttributes(['id' => 1, 'scope_key' => 'global', 'akademik_master_sekolah_id' => null]);

        $sdLog = new WaLog;
        $sdLog->setRawAttributes(['id' => 1, 'akademik_master_sekolah_id' => 10, 'kategori' => 'presensi', 'recipient_name' => 'Ahmad', 'phone' => '6281234567890', 'message_body' => 'Halo', 'status' => 'queued', 'attempts' => 0]);
        $sdLog->exists = true;
        $sdLog->setRelation('sekolah', $sekolah10);
        $sdLog->setRelation('kelas', null);
        $sdLog->setRelation('user', $superAdmin);

        $smpLog = new WaLog;
        $smpLog->setRawAttributes(['id' => 2, 'akademik_master_sekolah_id' => 20, 'message_body' => 'Halo SMP', 'status' => 'queued']);

        $this->assertTrue($unitScopeService->authorizeModelForAdminUnit($adminUnit, $sdLog));
        $this->assertFalse($unitScopeService->authorizeModelForAdminUnit($adminUnit, $smpLog));
        $this->assertFalse($unitScopeService->authorizeModelForAdminUnit($adminUnit, $globalSetting));

        $this->assertTrue(Gate::forUser($superAdmin)->allows('viewAny', WaSetting::class));
        $this->assertTrue(Gate::forUser($adminUnit)->allows('viewAny', WaSetting::class));
        $this->assertFalse(Gate::forUser($waliKelas)->allows('viewAny', WaSetting::class));
        $this->assertTrue(Gate::forUser($adminUnit)->allows('update', $sdLog));
        $this->assertFalse(Gate::forUser($adminUnit)->allows('update', $smpLog));

        // Controller middleware check
        $controller = app()->make(WaGatewayController::class);
        $middlewares = collect($controller->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|admin unit', $middlewares);

        // Route checks
        $this->assertSame('/komunikasi/whatsapp', parse_url(route('wa-gateway.index'), PHP_URL_PATH));
        $this->assertSame('/presensi/presensi-siswa/notify-wa', parse_url(route('presensi-siswa.notify-wa'), PHP_URL_PATH));
        $this->assertSame('/wali-kelas/presensi-siswa/notify-wa', parse_url(route('wali-kelas.presensi-siswa.notify-wa'), PHP_URL_PATH));
        $this->assertSame('/wali-kelas/anggota-kelas/send-wa', parse_url(route('wali-kelas.anggota-kelas.send-wa'), PHP_URL_PATH));

        // Ensure Admin Unit 403s when requesting global scope directly
        try {
            (new WaGatewayAdminService)->resolveAuthorizedScope($adminUnit, 'global');
            $this->fail('Seharusnya menolak Admin Unit yang meminta scope global.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        // Request prepareForValidation Sqid test
        $req = WaTestSendRequest::create('/komunikasi/whatsapp/send-test', 'POST', [
            'scope' => Sqid::encodeFor(Sekolah::class, 10),
            'phone' => '0812-3456-7890',
            'message' => 'Tes pesan',
        ]);
        $req->setContainer(app());
        $refMethod = new \ReflectionMethod($req, 'prepareForValidation');
        $refMethod->setAccessible(true);
        $refMethod->invoke($req);
        $this->assertSame(10, $req->input('sekolah_id'));
        $this->assertSame('6281234567890', $req->input('phone'));

        // Render Blade views with lazy loading prevention
        view()->share('errors', new ViewErrorBag);
        $paginator = new LengthAwarePaginator([$sdLog], 1, 20, 1);

        Model::preventLazyLoading(true);
        try {
            $waDashboardHtml = view('admin.komunikasi.whatsapp.index', [
                'isSuperAdmin' => true,
                'allowedSchools' => new EloquentCollection([$sekolah10]),
                'scopeIsGlobal' => false,
                'targetSekolahId' => 10,
                'targetSekolah' => $sekolah10,
                'targetScopeValue' => $sekolah10->sqid,
                'effectiveConfig' => [
                    'is_active' => true,
                    'is_configured' => true,
                    'base_url' => 'https://pati.wablas.com',
                    'delay_min_seconds' => 3,
                    'delay_max_seconds' => 7,
                    'auto_notify_presensi' => true,
                    'presensi_notify_statuses' => ['terlambat', 'alpa'],
                    'notify_on_fingerspot_sync' => true,
                    'notify_on_manual_save' => false,
                    'has_custom_credentials' => false,
                ],
                'storedSetting' => null,
                'templateItems' => [
                    'presensi_terlambat' => [
                        'kode' => 'presensi_terlambat',
                        'nama' => 'Notifikasi Presensi Terlambat',
                        'variables' => ['nama_siswa', 'kelas'],
                        'body_template' => 'Halo {{nama_siswa}}',
                        'is_overridden' => false,
                        'is_active' => true,
                    ],
                ],
                'presensiStatusOptions' => PresensiSiswa::STATUS_OPTIONS,
                'logStatusOptions' => WaLog::STATUS_LABELS,
                'logKategoriOptions' => WaLog::KATEGORI_LABELS,
                'logStats' => ['total' => 1, 'sent' => 0, 'queued' => 1, 'failed' => 0, 'skipped' => 0],
                'logs' => $paginator,
                'filters' => ['scope' => $sekolah10->sqid, 'status' => '', 'kategori' => '', 'search' => ''],
                'activeTab' => 'logs',
            ])->render();

            $pengumumanFormHtml = view('admin.informasi.pengumuman._form', [
                'tahunAjaran' => new EloquentCollection,
                'sekolahOptions' => new EloquentCollection([$sekolah10]),
                'canCreateGlobalUnit' => true,
                'unitOptions' => Pengumuman::UNIT_OPTIONS,
            ])->render();

            $taActive = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
            $taActive->id = 1;
            $kelasObj = Kelas::make(['akademik_master_tahun_ajaran_id' => 1, 'akademik_master_sekolah_id' => 10, 'jenjang_kelas' => 'SD', 'tingkatan_kelas' => '5', 'nama_kelas' => '5 Al-Fatih']);
            $kelasObj->id = 101;
            $siswaSample = Siswa::make(['nis' => '1001', 'nama_lengkap' => 'Zaki', 'jenis_kelamin' => 'L', 'whatsapp' => '081234567890']);
            $akSample = AnggotaKelas::make(['siswa_nis' => '1001', 'akademik_master_kelas_id' => 101, 'pendaftaran' => 'Siswa Baru']);
            $akSample->id = 501;
            $akSample->exists = true;
            $akSample->setRelation('siswa', $siswaSample);
            $akSample->setRelation('anggotaT2q', new EloquentCollection);

            $waliAnggotaHtml = view('waliKelas.anggotaKelas.index', [
                'isEligible' => true,
                'peranDiKelas' => 'Wali Kelas',
                'assignedClasses' => new EloquentCollection([$kelasObj]),
                'selectedKelas' => $kelasObj,
                'activeTahunAjaran' => $taActive,
                'students' => new EloquentCollection([$akSample]),
                'studentStats' => ['total' => 1, 'laki' => 1, 'perempuan' => 0, 'aktif' => 1, 'by_pendaftaran' => ['Siswa Baru' => 1]],
            ])->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('WhatsApp Gateway (Wablas)', $waDashboardHtml);
        $this->assertStringContainsString(route('wa-gateway.send-test'), $waDashboardHtml);
        $this->assertStringContainsString('send_wa_broadcast', $pengumumanFormHtml);
        $this->assertStringContainsString(route('wali-kelas.anggota-kelas.send-wa'), $waliAnggotaHtml);
        $this->assertStringContainsString('wkBroadcastWaModal', $waliAnggotaHtml);
    }

    public function test_wali_kelas_and_pengumuman_broadcast_queue_deduplicated_messages(): void
    {
        Queue::fake();
        Schema::shouldReceive('hasTable')->andReturn(true);

        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta->id = 1;
        $sekolah = Sekolah::make(['kode_unit' => 'SD', 'jenjang_kelas' => 'SD', 'nama_sekolah' => 'SD Islam Terpadu', 'status' => true]);
        $sekolah->id = 10;
        $wali = Karyawan::make(['nipy' => 'NIPY-01', 'nama_lengkap' => 'Siti Aminah', 'gelar' => 'S.Pd']);
        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'jenjang_kelas' => 'SD',
            'nama_kelas' => '5 Al-Fatih',
            'karyawan_nipy' => 'NIPY-01',
        ]);
        $kelas->id = 101;

        $siswa1 = Siswa::make(['nis' => '1001', 'nama_lengkap' => 'Zaki', 'whatsapp' => '081234567890']);
        $ak1 = AnggotaKelas::make(['akademik_master_kelas_id' => 101, 'siswa_nis' => '1001']);
        $ak1->id = 501;

        $store = [
            'akademik_master_tahun_ajaran' => [1 => (object) $ta->getAttributes()],
            'akademik_wa_settings' => [
                1 => (object) [
                    'id' => 1,
                    'scope_key' => 'sekolah:10',
                    'akademik_master_sekolah_id' => 10,
                    'is_active' => 1,
                    'base_url' => 'https://pati.wablas.com',
                    'token' => encrypt('TOKEN'),
                    'secret_key' => encrypt('SECRET'),
                    'delay_min_seconds' => 1,
                    'delay_max_seconds' => 2,
                    'auto_notify_presensi' => 1,
                    'presensi_notify_statuses' => json_encode(['terlambat']),
                    'notify_on_fingerspot_sync' => 1,
                    'notify_on_manual_save' => 0,
                ],
            ],
            'akademik_wa_templates' => [],
            'akademik_wa_logs' => [],
            'akademik_master_sekolah' => [10 => (object) $sekolah->getAttributes()],
            'akademik_master_kelas' => [101 => (object) $kelas->getAttributes()],
            'akademik_master_anggota_kelas' => [501 => (object) $ak1->getAttributes()],
            'akademik_master_siswa' => ['1001' => (object) $siswa1->getAttributes()],
            'kepegawaian_master_karyawan' => ['NIPY-01' => (object) $wali->getAttributes()],
        ];

        $waliUser = $this->makeUser('wali kelas', 3, 'NIPY-01');
        $pengumuman = Pengumuman::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'unit' => 'SD',
            'judul' => 'Libur Semester',
            'isi' => '<p>Besok kegiatan belajar <strong>diliburkan</strong>.</p>',
            'jenis' => Pengumuman::JENIS_SISWA,
        ]);

        $this->withInMemoryWaDb($store, function () use ($waliUser, $pengumuman, &$store): void {
            $broadcast = new WaBroadcastService;
            $wkResult = $broadcast->sendWaliKelasBroadcast($waliUser, 101, 'Harap membawa buku iqro.');
            $this->assertSame(1, $wkResult['queued']);

            $annResult = $broadcast->broadcastPengumuman($pengumuman, $waliUser);
            $this->assertSame(1, $annResult['queued']);
            $this->assertCount(2, $store['akademik_wa_logs']);
            Queue::assertPushed(SendWablasMessageJob::class, 2);
        });
    }

    /**
     * In-memory lightweight MySQL connection mock agar transaksi & batch query dapat diuji tanpa server SQL live.
     *
     * @param  array<string, array<int|string, object>>  $tables
     */
    private function withInMemoryWaDb(array &$tables, callable $callback): void
    {
        $originalManager = DB::getFacadeRoot();
        $prevResolver = Model::getConnectionResolver();
        $autoInc = ['akademik_wa_logs' => 0, 'akademik_wa_settings' => 10, 'akademik_wa_templates' => 10];

        $connection = new class($tables, $autoInc) extends MySqlConnection
        {
            public function __construct(
                private array &$tables,
                private array &$autoInc,
            ) {
                parent::__construct(static fn () => throw new \RuntimeException('No PDO required'), 'test_db', '', ['driver' => 'mysql']);
            }

            public function transaction(\Closure $callback, $attempts = 1): mixed
            {
                return $callback($this);
            }

            public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = []): array
            {
                if (str_contains($query, 'anggota_kelas_count')) {
                    return array_values($this->tables['akademik_master_kelas'] ?? []);
                }

                if (! preg_match('/from\s+`([^`]+)`/i', $query, $match)) {
                    return [];
                }
                $table = $match[1];
                $rows = array_values($this->tables[$table] ?? []);

                if ($table === 'akademik_master_tahun_ajaran' && str_contains($query, '`id` in')) {
                    $ids = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->id, $ids, true)));
                }

                if ($table === 'akademik_wa_logs' && str_contains($query, '`idempotency_key` in')) {
                    $keys = array_map('strval', $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((string) ($r->idempotency_key ?? ''), $keys, true)));
                }

                if ($table === 'akademik_wa_logs' && str_contains($query, '`batch_id` =')) {
                    $batchId = (string) ($bindings[0] ?? '');

                    return array_values(array_filter($rows, static fn (object $r): bool => (string) ($r->batch_id ?? '') === $batchId));
                }

                if ($table === 'akademik_master_anggota_kelas' && str_contains($query, '`id` in')) {
                    $ids = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->id, $ids, true)));
                }

                if ($table === 'akademik_master_anggota_kelas' && str_contains($query, '`akademik_master_kelas_id` in')) {
                    $ids = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->akademik_master_kelas_id, $ids, true)));
                }

                if ($table === 'akademik_master_anggota_kelas' && str_contains($query, '`akademik_master_kelas_id` =')) {
                    $kId = (int) ($bindings[0] ?? 0);

                    return array_values(array_filter($rows, static fn (object $r): bool => (int) $r->akademik_master_kelas_id === $kId));
                }

                if ($table === 'akademik_master_siswa' && str_contains($query, '`nis` in')) {
                    $nises = array_map('strval', $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((string) $r->nis, $nises, true)));
                }

                if ($table === 'akademik_master_kelas' && str_contains($query, '`id` in')) {
                    $ids = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->id, $ids, true)));
                }

                if ($table === 'akademik_master_sekolah' && str_contains($query, '`id` in')) {
                    $ids = $this->extractInIds($query, $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((int) $r->id, $ids, true)));
                }

                if ($table === 'kepegawaian_master_karyawan' && str_contains($query, '`nipy` in')) {
                    $nipys = array_map('strval', $bindings);

                    return array_values(array_filter($rows, static fn (object $r): bool => in_array((string) $r->nipy, $nipys, true)));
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

            public function insert($query, $bindings = [], $sequence = null): bool
            {
                if (! preg_match('/insert into `([^`]+)` \(([^)]+)\)/i', $query, $match)) {
                    return true;
                }
                $table = $match[1];
                $columns = array_map(static fn (string $c): string => trim(str_replace('`', '', $c)), explode(',', $match[2]));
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
        };

        $resolver = new class($connection) implements ConnectionResolverInterface
        {
            public function __construct(private ConnectionInterface $conn) {}

            public function connection($name = null): ConnectionInterface
            {
                return $this->conn;
            }

            public function getDefaultConnection(): string
            {
                return 'mysql';
            }

            public function setDefaultConnection($name): void {}

            /**
             * @param  array<int, mixed>  $parameters
             */
            public function __call(string $method, array $parameters): mixed
            {
                return $this->conn->{$method}(...$parameters);
            }
        };

        Model::setConnectionResolver($resolver);
        DB::swap($resolver);

        try {
            $callback();
        } finally {
            if ($prevResolver !== null) {
                Model::setConnectionResolver($prevResolver);
            }
            DB::swap($originalManager);
        }
    }
}
