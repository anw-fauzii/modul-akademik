<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\Penilaian\KenaikanKelasController;
use App\Http\Requests\Admin\Penilaian\SaveKeputusanKenaikanKelasRequest;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\DataMaster\UserUnitScope;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\User;
use App\Services\Admin\Penilaian\KenaikanKelasService;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class KenaikanKelasTest extends TestCase
{
    private function seedEmptyPermissionsCache(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $permProp = new \ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new Collection);
    }

    private function makeUserWithRole(int $id, string $name, string $roleName, ?string $noInduk = null): User
    {
        $role = new Role;
        $role->setRawAttributes(['name' => $roleName, 'guard_name' => 'web']);
        $role->setRelation('permissions', new Collection);

        $user = new User;
        $user->setRawAttributes([
            'id' => $id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@primainsani.sch.id',
            'no_induk' => $noInduk,
        ]);
        $user->setRelation('roles', new Collection([$role]));
        $user->setRelation('permissions', new Collection);

        return $user;
    }

    public function test_semester_dua_and_grade_level_helpers_behave_correctly(): void
    {
        $taSem1 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => false]);
        $taSem2 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '2', 'is_active' => true]);
        $taMid2 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => 'mid 2', 'is_active' => false]);

        $this->assertFalse(KeputusanKenaikanKelas::isSemesterDuaTahunAjaran(null));
        $this->assertFalse(KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($taSem1));
        $this->assertTrue(KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($taSem2));
        $this->assertTrue(KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($taMid2));

        $kelasSd5 = Kelas::make(['jenjang_kelas' => 'SD', 'tingkatan_kelas' => '5', 'nama_kelas' => '5 Al-Fatih']);
        $kelasSd6 = Kelas::make(['jenjang_kelas' => 'SD', 'tingkatan_kelas' => '6', 'nama_kelas' => '6 Khadijah']);
        $kelasSmp9 = Kelas::make(['jenjang_kelas' => 'SMP', 'tingkatan_kelas' => '9', 'nama_kelas' => '9 Al-Farabi']);

        $this->assertFalse(KeputusanKenaikanKelas::isFinalGradeForKelas($kelasSd5));
        $this->assertTrue(KeputusanKenaikanKelas::isFinalGradeForKelas($kelasSd6));
        $this->assertTrue(KeputusanKenaikanKelas::isFinalGradeForKelas($kelasSmp9));

        $this->assertSame(
            [
                KeputusanKenaikanKelas::STATUS_NAIK => 'Naik Kelas',
                KeputusanKenaikanKelas::STATUS_TINGGAL => 'Tinggal Kelas',
            ],
            KeputusanKenaikanKelas::allowedStatusesForKelas($kelasSd5)
        );
        $this->assertSame(
            [
                KeputusanKenaikanKelas::STATUS_LULUS => 'Lulus',
                KeputusanKenaikanKelas::STATUS_TIDAK_LULUS => 'Tidak Lulus',
            ],
            KeputusanKenaikanKelas::allowedStatusesForKelas($kelasSd6)
        );

        $this->assertSame('Kelas 6', KeputusanKenaikanKelas::suggestTargetTingkat($kelasSd5, KeputusanKenaikanKelas::STATUS_NAIK));
        $this->assertSame('Kelas 5', KeputusanKenaikanKelas::suggestTargetTingkat($kelasSd5, KeputusanKenaikanKelas::STATUS_TINGGAL));
        $this->assertSame('Lulus Satuan Pendidikan', KeputusanKenaikanKelas::suggestTargetTingkat($kelasSd6, KeputusanKenaikanKelas::STATUS_LULUS));

        $decision = KeputusanKenaikanKelas::make([
            'status_keputusan' => KeputusanKenaikanKelas::STATUS_NAIK,
            'target_tingkat_kelas' => 'Kelas 6',
        ]);
        $this->assertSame('Naik ke Kelas 6', $decision->formatDecisionStatement());
    }

    public function test_policy_allows_admin_and_wali_kelas_only_and_enforces_unit_scope(): void
    {
        $sd1 = Sekolah::make(['kode_unit' => 'SD-1', 'jenjang_kelas' => 'SD', 'nama_sekolah' => 'SD Prima Insani 1', 'status' => true]);
        $sd1->id = 10;
        $smp = Sekolah::make(['kode_unit' => 'SMP', 'jenjang_kelas' => 'SMP', 'nama_sekolah' => 'SMP Prima Insani', 'status' => true]);
        $smp->id = 20;

        $kelasSd1 = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'NIPY-WALI-1',
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5A',
            'jenjang_kelas' => 'SD',
        ]);
        $kelasSd1->id = 101;
        $kelasSmp = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 20,
            'karyawan_nipy' => 'NIPY-WALI-2',
            'tingkatan_kelas' => '7',
            'nama_kelas' => '7A',
            'jenjang_kelas' => 'SMP',
        ]);
        $kelasSmp->id = 201;

        $superAdmin = $this->makeUserWithRole(1, 'Super Admin', 'super admin');

        $adminSd1 = $this->makeUserWithRole(2, 'Admin SD1', 'admin unit');
        $scopeRow = UserUnitScope::make(['user_id' => 2, 'akademik_master_sekolah_id' => 10, 'is_default' => true]);
        $scopeRow->setRelation('sekolah', $sd1);
        $adminSd1->setRelation('unitScopes', new Collection([$scopeRow]));

        $wali1 = $this->makeUserWithRole(3, 'Wali Kelas 5A', 'wali kelas', 'NIPY-WALI-1');
        $waliKaryawan = Karyawan::make(['nipy' => 'NIPY-WALI-1', 'nama_lengkap' => 'Sari Wulandari']);
        $wali1->setRelation('karyawan', $waliKaryawan);

        $guruMapel = $this->makeUserWithRole(4, 'Guru Mapel', 'guru mapel sd', 'NIPY-GM');
        $guruT2q = $this->makeUserWithRole(5, 'Guru T2Q', 'guru t2q', 'NIPY-T2Q');

        $scopeMock = $this->createMock(WaliKelasScopeService::class);
        $scopeMock->method('authorizeKelasIdForUser')->willReturnCallback(function (User $u, int $kelasId) use ($kelasSd1): array {
            if ($kelasId !== 101 || $u->no_induk !== 'NIPY-WALI-1') {
                abort(403, 'Bukan kelas binaan');
            }

            return ['selectedKelas' => $kelasSd1];
        });
        $this->app->instance(WaliKelasScopeService::class, $scopeMock);
        $this->seedEmptyPermissionsCache();

        $this->assertTrue(Gate::forUser($superAdmin)->allows('viewAny', KeputusanKenaikanKelas::class));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('manageKelas', [KeputusanKenaikanKelas::class, $kelasSmp]));

        $this->assertTrue(Gate::forUser($adminSd1)->allows('viewAny', KeputusanKenaikanKelas::class));
        $this->assertTrue(Gate::forUser($adminSd1)->allows('manageKelas', [KeputusanKenaikanKelas::class, $kelasSd1]));
        $this->assertFalse(Gate::forUser($adminSd1)->allows('manageKelas', [KeputusanKenaikanKelas::class, $kelasSmp]));

        $this->assertTrue(Gate::forUser($wali1)->allows('viewAny', KeputusanKenaikanKelas::class));
        $this->assertTrue(Gate::forUser($wali1)->allows('manageKelas', [KeputusanKenaikanKelas::class, $kelasSd1]));
        $this->assertFalse(Gate::forUser($wali1)->allows('manageKelas', [KeputusanKenaikanKelas::class, $kelasSmp]));

        $this->assertFalse(Gate::forUser($guruMapel)->allows('viewAny', KeputusanKenaikanKelas::class));
        $this->assertFalse(Gate::forUser($guruT2q)->allows('viewAny', KeputusanKenaikanKelas::class));
        $this->assertFalse(Gate::forUser($guruMapel)->allows('manageKelas', [KeputusanKenaikanKelas::class, $kelasSd1]));
        $this->assertFalse(Gate::forUser($guruT2q)->allows('manageKelas', [KeputusanKenaikanKelas::class, $kelasSd1]));
    }

    public function test_shared_views_sidebar_and_rapor_pdf_render_without_lazy_loading(): void
    {
        $sd1 = Sekolah::make(['kode_unit' => 'SD-1', 'jenjang_kelas' => 'SD', 'nama_sekolah' => 'SD Prima Insani 1', 'status' => true]);
        $sd1->id = 10;
        $taSem1 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => false]);
        $taSem1->id = 1;
        $taSem2 = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '2', 'is_active' => true]);
        $taSem2->id = 2;

        $wali = Karyawan::make(['nipy' => 'NIPY-001', 'nama_lengkap' => 'Sari Wulandari', 'gelar' => 'S.Pd']);
        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'NIPY-001',
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5 Al-Fatih',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas->id = 101;
        $kelas->setRelation('tahunAjaran', $taSem2);
        $kelas->setRelation('sekolah', $sd1);
        $kelas->setRelation('waliKelas', $wali);
        $kelas->setRelation('pendamping', null);

        $siswa = Siswa::make(['nis' => '1001', 'nama_lengkap' => 'Ahmad Zaki', 'nisn' => '001', 'jenis_kelamin' => 'L']);
        $anggota = AnggotaKelas::make(['siswa_nis' => '1001', 'akademik_master_kelas_id' => 101, 'pendaftaran' => 'Naik Kelas']);
        $anggota->id = 501;
        $anggota->setRelation('siswa', $siswa);

        $decision = KeputusanKenaikanKelas::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_kelas_id' => 101,
            'anggota_kelas_id' => 501,
            'status_keputusan' => KeputusanKenaikanKelas::STATUS_NAIK,
            'target_tingkat_kelas' => 'Kelas 6',
            'catatan_keputusan' => 'Prestasi akademik sangat baik.',
            'updated_by_name' => 'Sari Wulandari',
            'updated_by_role_label' => 'Wali Kelas',
        ]);

        $titimangsa = Titimangsa::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'unit' => 'SD',
            'tingkatan' => '5',
            'periode' => PeriodeTp::PERIODE_SEMESTER,
            'lokasi' => 'Garut',
            'tanggal' => '2027-06-20',
            'nama_kepala_sekolah_snapshot' => 'Drs. H. Ahmad',
            'kepala_sekolah_nipy' => 'NIPY-KS',
        ]);
        $titimangsa->setRelation('kepalaSekolah', null);

        $superAdmin = $this->makeUserWithRole(1, 'Super Admin', 'super admin');
        $waliUser = $this->makeUserWithRole(2, 'Sari Wulandari', 'wali kelas', 'NIPY-001');
        $guruMapel = $this->makeUserWithRole(3, 'Guru Mapel', 'guru mapel sd', 'NIPY-GM');
        $guruT2q = $this->makeUserWithRole(4, 'Guru T2Q', 'guru t2q', 'NIPY-T2Q');

        $mockService = $this->createMock(KenaikanKelasService::class);
        $mockService->expects($this->once())
            ->method('getWorkspaceData')
            ->willReturn([
                'isAdminMode' => true,
                'isEligible' => true,
                'ineligibleReason' => null,
                'peranDiKelas' => null,
                'tahunAjaranOptions' => new Collection([$taSem2, $taSem1]),
                'selectedTahunAjaran' => $taSem2,
                'selectedTahunAjaranId' => 2,
                'kelasOptions' => new Collection([$kelas]),
                'selectedKelas' => $kelas,
                'isSemesterDua' => true,
                'isFinalGrade' => false,
                'statusOptions' => KeputusanKenaikanKelas::allowedStatusesForKelas($kelas),
                'defaultStatus' => KeputusanKenaikanKelas::STATUS_NAIK,
                'suggestedTarget' => 'Kelas 6',
                'students' => new Collection([$anggota]),
                'decisionsByAnggota' => [501 => $decision],
                'rekapSummaryByAnggota' => [501 => ['mapel_count' => 8, 'rata_rapor' => 89.5, 'belum_tuntas' => 0]],
                'presensiByAnggota' => [501 => ['sakit' => 1, 'izin' => 0, 'alpa' => 0]],
                'stats' => ['total' => 1, 'decided' => 1, 'pending' => 0, 'positive' => 1, 'retained' => 0],
            ]);

        Auth::shouldUse('web');
        Auth::setUser($superAdmin);
        $req = Request::create('/penilaian/kenaikan-kelas', 'GET');
        $req->setUserResolver(static fn (): User => $superAdmin);
        $req->setRouteResolver(fn () => app('router')->getRoutes()->match($req));
        $this->app->instance('request', $req);
        Facade::clearResolvedInstance('request');

        $controller = new KenaikanKelasController($mockService);
        $this->seedEmptyPermissionsCache();
        $view = $controller->index($req);

        Model::preventLazyLoading(true);
        try {
            $adminHtml = $view->render();
            $sem1GuardHtml = view('admin.penilaian.kenaikanKelas.index', [
                'isAdminMode' => true,
                'routePrefix' => 'penilaian-kenaikan-kelas',
                'tahunAjaranOptions' => new Collection([$taSem1]),
                'selectedTahunAjaran' => $taSem1,
                'selectedTahunAjaranId' => 1,
                'kelasOptions' => new Collection([$kelas]),
                'selectedKelas' => $kelas,
                'isSemesterDua' => false,
            ])->render();

            $pdfSem2Html = view('pdf.rapor.nilai', [
                'kelas' => $kelas,
                'tahunAjaran' => $taSem2,
                'periode' => PeriodeTp::PERIODE_SEMESTER,
                'isSemesterDua' => true,
                'periodeLabel' => 'Semester',
                'fase' => 'C',
                'sekolah' => $sd1,
                'titimangsa' => $titimangsa,
                'logoDataUri' => null,
                'entries' => [[
                    'anggota' => $anggota,
                    'siswa' => $siswa,
                    'mapelRows' => [],
                    'mapelGroups' => [],
                    'ekskulRows' => [],
                    't2q' => null,
                    't2qRapor' => null,
                    'presensi' => ['sakit' => 1, 'izin' => 0, 'alpa' => 0],
                    'catatanWali' => null,
                    'keputusan' => $decision,
                ]],
            ])->render();

            $pdfMidHtml = view('pdf.rapor.nilai', [
                'kelas' => $kelas,
                'tahunAjaran' => $taSem2,
                'periode' => PeriodeTp::PERIODE_MID,
                'isSemesterDua' => true,
                'periodeLabel' => 'Mid Semester',
                'fase' => 'C',
                'sekolah' => $sd1,
                'titimangsa' => $titimangsa,
                'logoDataUri' => null,
                'entries' => [[
                    'anggota' => $anggota,
                    'siswa' => $siswa,
                    'mapelRows' => [],
                    'mapelGroups' => [],
                    'ekskulRows' => [],
                    't2q' => null,
                    't2qRapor' => null,
                    'presensi' => ['sakit' => 1, 'izin' => 0, 'alpa' => 0],
                    'catatanWali' => null,
                    'keputusan' => $decision,
                ]],
            ])->render();

            Auth::setUser($superAdmin);
            $adminSidebarHtml = view('layouts.sidebar')->render();
            Auth::setUser($waliUser);
            $waliSidebarHtml = view('layouts.sidebar')->render();
            Auth::setUser($guruMapel);
            $mapelSidebarHtml = view('layouts.sidebar')->render();
            Auth::setUser($guruT2q);
            $t2qSidebarHtml = view('layouts.sidebar')->render();
        } finally {
            Model::preventLazyLoading(false);
            Auth::logout();
        }

        $this->assertStringContainsString('Ahmad Zaki', $adminHtml);
        $this->assertStringContainsString('Tetapkan Semua Naik Kelas', $adminHtml);
        $this->assertStringContainsString('Pengisian Keputusan Kenaikan Kelas Hanya Aktif pada Semester 2', $sem1GuardHtml);

        $this->assertStringContainsString('KEPUTUSAN', $pdfSem2Html);
        $this->assertStringContainsString('Naik ke Kelas 6', $pdfSem2Html);
        $this->assertStringNotContainsString('KEPUTUSAN', $pdfMidHtml);

        $this->assertStringContainsString(route('penilaian-kenaikan-kelas.index'), $adminSidebarHtml);
        $this->assertStringContainsString(route('wali-kelas.kenaikan-kelas.index'), $waliSidebarHtml);
        $this->assertStringNotContainsString('kenaikan-kelas', $mapelSidebarHtml);
        $this->assertStringNotContainsString('kenaikan-kelas', $t2qSidebarHtml);

        $formRequest = SaveKeputusanKenaikanKelasRequest::create('/penilaian/kenaikan-kelas', 'POST');
        $rules = $formRequest->rules();
        $this->assertArrayHasKey('kelas_id', $rules);
        $this->assertArrayHasKey('status_keputusan', $rules);
    }

    public function test_wali_kelas_workspace_invokes_real_resolve_scope_context_signature_without_type_error(): void
    {
        $wali = $this->makeUserWithRole(30, 'Wali Kosong', 'wali kelas', 'NIPY-001');

        $scopeSpy = $this->createMock(WaliKelasScopeService::class);
        $scopeSpy->expects($this->exactly(2))
            ->method('resolveScopeContext')
            ->willReturnCallback(static function (User $user, ?int $requestedKelasId = null, bool $withKaryawanProfile = true): array {
                return [
                    'isEligible' => false,
                    'ineligibleReason' => $withKaryawanProfile ? 'ok_'.$requestedKelasId : 'wrong_args',
                    'nipy' => (string) $user->no_induk,
                    'karyawanProfile' => null,
                    'activeTahunAjaran' => null,
                    'assignedClasses' => new Collection,
                    'selectedKelas' => null,
                    'peranDiKelas' => null,
                ];
            });

        $service = new KenaikanKelasService(waliScopeService: $scopeSpy);
        $payloadWithId = $service->getWorkspaceData($wali, null, 101, true);
        $payloadWithoutId = $service->getWorkspaceData($wali, null, null, true);

        $this->assertFalse($payloadWithId['isAdminMode']);
        $this->assertSame('ok_101', $payloadWithId['ineligibleReason']);
        $this->assertSame('ok_', $payloadWithoutId['ineligibleReason']);
    }
}
