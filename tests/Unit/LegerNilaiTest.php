<?php

namespace Tests\Unit;

use App\Exports\Admin\Penilaian\LegerNilaiExport;
use App\Http\Controllers\Admin\Penilaian\LegerController;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\DataMaster\UserUnitScope;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\User;
use App\Services\Admin\Penilaian\LegerNilaiService;
use App\Services\Admin\Penilaian\RekapNilaiMatrixService;
use App\Services\WaliKelas\WaliKelasScopeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LegerNilaiTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function buildSamplePayload(bool $isSd = true, bool $showKeputusan = true): array
    {
        $ta = TahunAjaran::make([
            'nama_tahun_ajaran' => '2026/2027',
            'semester' => '2',
            'is_active' => true,
        ]);
        $ta->id = 2;

        $sekolah = Sekolah::make([
            'kode_unit' => $isSd ? 'SDIT' : 'TKIT',
            'jenjang_kelas' => $isSd ? 'SD' : 'TK',
            'nama_sekolah' => $isSd ? 'SD Islam Terpadu Prima Insani' : 'TK Islam Terpadu Prima Insani',
            'kabupaten' => 'Garut',
        ]);
        $sekolah->id = $isSd ? 10 : 11;

        $wali = Karyawan::make(['nipy' => 'NIPY-001', 'nama_lengkap' => 'Sari Wulandari', 'gelar' => 'S.Pd']);
        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_sekolah_id' => $sekolah->id,
            'karyawan_nipy' => 'NIPY-001',
            'tingkatan_kelas' => $isSd ? '5' : 'B',
            'nama_kelas' => $isSd ? '5 Al-Fatih' : 'TK B Mekah',
            'jenjang_kelas' => $isSd ? 'SD' : 'TK',
        ]);
        $kelas->id = 101;
        $kelas->setRelation('tahunAjaran', $ta);
        $kelas->setRelation('sekolah', $sekolah);
        $kelas->setRelation('waliKelas', $wali);
        $kelas->setRelation('pendamping', null);

        $mpMat = MataPelajaran::make(['singkatan' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'urutan' => 1]);
        $mpMat->id = 1;
        $mpBin = MataPelajaran::make(['singkatan' => 'BIN', 'nama_mata_pelajaran' => 'Bahasa Indonesia', 'urutan' => 2]);
        $mpBin->id = 2;
        $mapels = $isSd ? new Collection([$mpMat, $mpBin]) : new Collection;

        $siswa1 = Siswa::make(['nis' => '1001', 'nama_lengkap' => 'Ahmad Zaki', 'jenis_kelamin' => 'L']);
        $anggota1 = AnggotaKelas::make(['siswa_nis' => '1001', 'akademik_master_kelas_id' => 101]);
        $anggota1->id = 501;
        $anggota1->setRelation('siswa', $siswa1);

        $siswa2 = Siswa::make(['nis' => '1002', 'nama_lengkap' => 'Budi Santoso', 'jenis_kelamin' => 'L']);
        $anggota2 = AnggotaKelas::make(['siswa_nis' => '1002', 'akademik_master_kelas_id' => 101]);
        $anggota2->id = 502;
        $anggota2->setRelation('siswa', $siswa2);

        $keputusan1 = KeputusanKenaikanKelas::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_kelas_id' => 101,
            'anggota_kelas_id' => 501,
            'status_keputusan' => $isSd ? KeputusanKenaikanKelas::STATUS_NAIK : KeputusanKenaikanKelas::STATUS_LULUS,
            'target_tingkat_kelas' => $isSd ? 'Kelas 6' : 'Lulus Satuan Pendidikan',
        ]);

        $titimangsa = Titimangsa::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_sekolah_id' => $sekolah->id,
            'jenjang_kelas' => $sekolah->jenjang_kelas,
            'tingkatan_kelas' => $kelas->tingkatan_kelas,
            'periode' => PeriodeTp::PERIODE_SEMESTER,
            'tempat' => 'Garut',
            'tanggal_titimangsa' => '2027-06-20',
            'nama_kepala_sekolah_snapshot' => 'Drs. H. Ahmad',
            'kepala_sekolah_nipy' => 'NIPY-KS',
        ]);
        $titimangsa->setRelation('kepalaSekolah', null);

        $rows = [
            [
                'anggota' => $anggota1,
                'siswa' => $siswa1,
                'scores_by_mapel' => $isSd ? [
                    1 => ['nilai' => 92.0, 'predikat' => 'A', 'tuntas' => true],
                    2 => ['nilai' => 88.0, 'predikat' => 'A', 'tuntas' => true],
                ] : [],
                'jumlah_nilai' => $isSd ? 180.0 : null,
                'rata_rapor' => $isSd ? 90.0 : null,
                'scored_count' => $isSd ? 2 : 0,
                'tuntas_count' => $isSd ? 2 : 0,
                'belum_tuntas_count' => 0,
                'rank' => $isSd ? 1 : null,
                't2q_summary' => 'Ths: A | Thf: B+',
                'ekskul_summary' => 'Pramuka (A)',
                'presensi' => ['sakit' => 1, 'izin' => 0, 'alpa' => 0],
                'keputusan' => $showKeputusan ? $keputusan1 : null,
            ],
            [
                'anggota' => $anggota2,
                'siswa' => $siswa2,
                'scores_by_mapel' => $isSd ? [
                    1 => ['nilai' => 68.0, 'predikat' => 'C', 'tuntas' => false],
                    2 => ['nilai' => 84.0, 'predikat' => 'B', 'tuntas' => true],
                ] : [],
                'jumlah_nilai' => $isSd ? 152.0 : null,
                'rata_rapor' => $isSd ? 76.0 : null,
                'scored_count' => $isSd ? 2 : 0,
                'tuntas_count' => $isSd ? 1 : 0,
                'belum_tuntas_count' => $isSd ? 1 : 0,
                'rank' => $isSd ? 2 : null,
                't2q_summary' => 'Ths: B',
                'ekskul_summary' => '-',
                'presensi' => ['sakit' => 0, 'izin' => 2, 'alpa' => 1],
                'keputusan' => null,
            ],
        ];

        return [
            'kelas' => $kelas,
            'tahunAjaran' => $ta,
            'periode' => $showKeputusan ? PeriodeTp::PERIODE_SEMESTER : PeriodeTp::PERIODE_MID,
            'periodeOptions' => PeriodeTp::PERIODE_OPTIONS,
            'periodeLabel' => $showKeputusan ? 'Semester' : 'Mid Semester',
            'isSd' => $isSd,
            'isSemesterDua' => true,
            'showKeputusan' => $showKeputusan,
            'sekolah' => $sekolah,
            'titimangsa' => $titimangsa,
            'logoDataUri' => null,
            'students' => new Collection([$anggota1, $anggota2]),
            'mapels' => $mapels,
            'rows' => $rows,
            'mapelAverages' => $isSd ? [1 => 80.0, 2 => 86.0] : [],
            'summaryStats' => [
                'total_siswa' => 2,
                'total_mapel' => $mapels->count(),
                'class_average' => $isSd ? 83.0 : null,
                'highest_average' => $isSd ? 90.0 : null,
            ],
        ];
    }

    public function test_authorize_export_for_kelas_enforces_rbac_and_unit_isolation(): void
    {
        $kelasSd = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'NIPY-001',
            'jenjang_kelas' => 'SD',
            'nama_kelas' => '5 Al-Fatih',
        ]);
        $kelasSd->id = 101;

        $scopeMock = $this->createMock(WaliKelasScopeService::class);
        $scopeMock->method('authorizeKelasIdForUser')->willReturnCallback(function (User $u, int $kelasId) use ($kelasSd): array {
            if ($kelasId !== 101 || $u->no_induk !== 'NIPY-001') {
                abort(403, 'Bukan kelas binaan');
            }

            return ['selectedKelas' => $kelasSd];
        });
        $this->app->instance(WaliKelasScopeService::class, $scopeMock);
        $this->seedEmptyPermissionsCache();

        $service = new LegerNilaiService;

        $kelasOtherUnit = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 2,
            'akademik_master_sekolah_id' => 20,
            'karyawan_nipy' => 'NIPY-002',
            'jenjang_kelas' => 'SMP',
            'nama_kelas' => '7 Ibnu Sina',
        ]);
        $kelasOtherUnit->id = 202;

        $superAdmin = $this->makeUserWithRole(1, 'Super Admin', 'super admin');

        $sdSchool = Sekolah::make([
            'kode_unit' => 'SDIT',
            'jenjang_kelas' => 'SD',
            'nama_sekolah' => 'SD Islam Terpadu Prima Insani',
            'status' => true,
        ]);
        $sdSchool->id = 10;
        $sdPivot = new Pivot;
        $sdPivot->setRawAttributes(['user_id' => 2, 'akademik_master_sekolah_id' => 10, 'is_default' => 1]);
        $sdSchool->setRelation('pivot', $sdPivot);

        $adminSd = $this->makeUserWithRole(2, 'Admin SD', 'admin unit');
        $adminSd->setRelation('scopedSekolahs', new Collection([$sdSchool]));
        $scope = UserUnitScope::make(['user_id' => 2, 'akademik_master_sekolah_id' => 10, 'is_default' => true]);
        $scope->setRelation('sekolah', $sdSchool);
        $adminSd->setRelation('unitScopes', new Collection([$scope]));

        $waliOwn = $this->makeUserWithRole(3, 'Sari Wali', 'wali kelas', 'NIPY-001');
        $waliForeign = $this->makeUserWithRole(4, 'Wali Lain', 'wali kelas', 'NIPY-999');
        $guruMapel = $this->makeUserWithRole(5, 'Guru Mapel', 'guru mapel sd', 'NIPY-GM');
        $guruT2q = $this->makeUserWithRole(6, 'Guru T2Q', 'guru t2q', 'NIPY-T2Q');

        // Super admin & scoped Admin Unit & own Wali Kelas pass without throwing
        $service->authorizeExportForKelas($superAdmin, $kelasSd);
        $service->authorizeExportForKelas($adminSd, $kelasSd);
        $service->authorizeExportForKelas($waliOwn, $kelasSd);

        $this->assertSame('leger-nilai-5-al-fatih-semester.xlsx', $service->buildExportFilename($kelasSd, 'semester', 'xlsx'));
        $this->assertSame('leger-nilai-5-al-fatih-mid.pdf', $service->buildExportFilename($kelasSd, 'mid', 'pdf'));

        // Cross-unit Admin Unit denied by KelasPolicy
        try {
            $service->authorizeExportForKelas($adminSd, $kelasOtherUnit);
            $this->fail('Admin unit seharusnya ditolak untuk kelas unit lain.');
        } catch (AuthorizationException $e) {
            $this->addToAssertionCount(1);
        }

        // Foreign Wali Kelas denied by KelasPolicy
        try {
            $service->authorizeExportForKelas($waliForeign, $kelasSd);
            $this->fail('Wali kelas lain seharusnya ditolak.');
        } catch (AuthorizationException $e) {
            $this->addToAssertionCount(1);
        }

        // Guru Mapel SD & Guru T2Q denied explicitly with 403
        foreach ([$guruMapel, $guruT2q] as $deniedUser) {
            try {
                $service->authorizeExportForKelas($deniedUser, $kelasSd);
                $this->fail('Guru Mapel / Guru T2Q seharusnya ditolak mengakses leger.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_excel_export_builds_valid_xlsx_and_handles_sd_and_non_sd_layouts(): void
    {
        $sdPayload = $this->buildSamplePayload(true, true);
        $sdExport = new LegerNilaiExport($sdPayload);

        $sdRows = $sdExport->array();
        $this->assertSame('Leger 5 Al-Fatih', $sdExport->title());
        $this->assertContains('MTK', $sdRows[4]);
        $this->assertContains('BIN', $sdRows[4]);
        $this->assertContains('Peringkat', $sdRows[4]);
        $this->assertContains('Keputusan', $sdRows[4]);
        $this->assertSame('Ahmad Zaki', $sdRows[5][2]);
        $this->assertSame(1, $sdRows[5][8]); // Rank 1
        $this->assertSame('Naik ke Kelas 6', $sdRows[5][15]);
        $this->assertSame(0, $sdRows[5][13]); // Izin = 0 strictly preserved
        $this->assertSame('Rata-Rata / Total Kelas', $sdRows[7][2]);
        $this->assertSame(83.0, $sdRows[7][7]);
        $this->assertSame('1/2 Ditetapkan', $sdRows[7][15]);

        $spreadsheet = new Spreadsheet;
        $styles = $sdExport->styles($spreadsheet->getActiveSheet());
        $this->assertIsArray($styles);
        $this->assertArrayHasKey('A5:P5', $styles);
        $this->assertArrayHasKey('A8:P8', $styles);

        $xlsxBinary = Excel::raw($sdExport, ExcelWriter::XLSX);
        $this->assertStringStartsWith('PK', $xlsxBinary);

        // Non-SD layout without mapel & without keputusan (Mid Semester)
        $tkPayload = $this->buildSamplePayload(false, false);
        $tkExport = new LegerNilaiExport($tkPayload);
        $tkRows = $tkExport->array();
        $this->assertNotContains('Peringkat', $tkRows[4]);
        $this->assertNotContains('Keputusan', $tkRows[4]);
        $this->assertSame('Ths: A | Thf: B+', $tkRows[5][4]);
    }

    public function test_leger_views_pdf_and_sidebar_render_without_lazy_loading_and_respect_roles(): void
    {
        $this->seedEmptyPermissionsCache();
        $payload = $this->buildSamplePayload(true, true);

        $superAdmin = $this->makeUserWithRole(1, 'Super Admin', 'super admin');
        $adminUnit = $this->makeUserWithRole(2, 'Admin SD', 'admin unit');
        $waliUser = $this->makeUserWithRole(3, 'Sari Wulandari', 'wali kelas', 'NIPY-001');
        $guruMapel = $this->makeUserWithRole(4, 'Guru Mapel', 'guru mapel sd', 'NIPY-GM');
        $guruT2q = $this->makeUserWithRole(5, 'Guru T2Q', 'guru t2q', 'NIPY-T2Q');

        $workspaceData = [
            ...$payload,
            'isAdminMode' => true,
            'isEligible' => true,
            'ineligibleReason' => null,
            'peranDiKelas' => null,
            'tahunAjaranOptions' => new Collection([$payload['tahunAjaran']]),
            'selectedTahunAjaran' => $payload['tahunAjaran'],
            'selectedTahunAjaranId' => 2,
            'kelasOptions' => new Collection([$payload['kelas']]),
            'selectedKelas' => $payload['kelas'],
        ];

        $mockService = $this->createMock(LegerNilaiService::class);
        $mockService->expects($this->once())
            ->method('getWorkspaceData')
            ->willReturn($workspaceData);

        Auth::shouldUse('web');
        Auth::setUser($superAdmin);
        $req = Request::create('/penilaian/leger', 'GET');
        $req->setUserResolver(static fn (): User => $superAdmin);
        $req->setRouteResolver(fn () => app('router')->getRoutes()->match($req));
        $this->app->instance('request', $req);
        Facade::clearResolvedInstance('request');

        $controller = new LegerController($mockService);
        $view = $controller->index($req);

        Model::preventLazyLoading(true);
        try {
            $previewHtml = $view->render();
            $emptyHtml = view('admin.penilaian.leger.index', [
                ...$workspaceData,
                'selectedKelas' => null,
                'kelasOptions' => new Collection,
                'rows' => [],
                'routePrefix' => 'penilaian-leger',
            ])->render();
            $pdfHtml = view('pdf.penilaian.leger', $payload)->render();
            $pdfBytes = Pdf::loadView('pdf.penilaian.leger', $payload)
                ->setPaper('a4', 'landscape')
                ->output();

            Auth::setUser($superAdmin);
            $superSidebarHtml = view('layouts.sidebar')->render();
            Auth::setUser($adminUnit);
            $adminUnitSidebarHtml = view('layouts.sidebar')->render();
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

        $this->assertStringContainsString('Ahmad Zaki', $previewHtml);
        $this->assertStringContainsString('Export Excel (.xlsx)', $previewHtml);
        $this->assertStringContainsString('Export PDF Landscape', $previewHtml);
        $this->assertStringContainsString('lg-cell-remedial', $previewHtml);
        $this->assertStringContainsString('Naik ke Kelas 6', $previewHtml);
        $this->assertStringContainsString('Belum Ada Kelas Tersedia', $emptyHtml);

        $this->assertStringContainsString('Leger Nilai &amp; Rekapitulasi Rapor Peserta Didik', $pdfHtml);
        $this->assertStringContainsString('Naik ke Kelas 6', $pdfHtml);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        $this->assertStringContainsString(route('penilaian-leger.index'), $superSidebarHtml);
        $this->assertStringContainsString(route('penilaian-leger.index'), $adminUnitSidebarHtml);
        $this->assertStringNotContainsString('/wali-kelas/leger', $waliSidebarHtml);
        $this->assertStringContainsString(route('wali-kelas.perkembangan-siswa.index'), $waliSidebarHtml);
        $this->assertStringNotContainsString('/penilaian/leger', $mapelSidebarHtml);
        $this->assertStringNotContainsString('/wali-kelas/leger', $mapelSidebarHtml);
        $this->assertStringNotContainsString('/penilaian/leger', $t2qSidebarHtml);
        $this->assertStringNotContainsString('/wali-kelas/leger', $t2qSidebarHtml);
    }

    public function test_wali_kelas_leger_route_redirects_to_perkembangan_siswa_and_shared_matrix_ranks_correctly(): void
    {
        $this->seedEmptyPermissionsCache();
        $wali = $this->makeUserWithRole(31, 'Sari Wali', 'wali kelas', 'NIPY-001');

        $mockService = $this->createMock(LegerNilaiService::class);
        $mockService->expects($this->never())->method('getWorkspaceData');
        $mockService->expects($this->once())
            ->method('normalizePeriode')
            ->with('semester')
            ->willReturn(PeriodeTp::PERIODE_SEMESTER);

        Auth::shouldUse('web');
        Auth::setUser($wali);
        $req = Request::create('/wali-kelas/leger?kelas_id=101&periode=semester', 'GET');
        $req->setUserResolver(static fn (): User => $wali);
        $req->setRouteResolver(fn () => app('router')->getRoutes()->match($req));

        $controller = new LegerController($mockService);
        $response = $controller->index($req);
        Auth::logout();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $expectedTarget = route('wali-kelas.perkembangan-siswa.index', [
            'kelas_id' => sqidParam('kelas_id', 101),
            'periode' => PeriodeTp::PERIODE_SEMESTER,
        ]);
        $this->assertSame($expectedTarget, $response->getTargetUrl());

        // Verifikasi RekapNilaiMatrixService menghitung rata_rapor 2 desimal & ranking tie-safe bersama
        $matrixService = new RekapNilaiMatrixService;
        $mp1 = MataPelajaran::make(['singkatan' => 'MTK']);
        $mp1->id = 1;
        $mp2 = MataPelajaran::make(['singkatan' => 'BIN']);
        $mp2->id = 2;
        $mp3 = MataPelajaran::make(['singkatan' => 'IPA']);
        $mp3->id = 3;

        $rekapLookup = [
            '501:1' => RekapMapel::make(['nilai_akhir_rapor' => 90, 'predikat_rapor' => 'A', 'tuntas_kkm' => true]),
            '501:2' => RekapMapel::make(['nilai_akhir_rapor' => 89, 'predikat_rapor' => 'B', 'tuntas_kkm' => true]),
            '501:3' => RekapMapel::make(['nilai_akhir_rapor' => 87, 'predikat_rapor' => 'B', 'tuntas_kkm' => true]),
            '502:1' => RekapMapel::make(['nilai_akhir_rapor' => 90, 'predikat_rapor' => 'A', 'tuntas_kkm' => true]),
            '502:2' => RekapMapel::make(['nilai_akhir_rapor' => 87.33, 'predikat_rapor' => 'B', 'tuntas_kkm' => true]),
        ];

        $sum1 = $matrixService->buildStudentScoreSummary([$mp1, $mp2, $mp3], $rekapLookup, 501, 2);
        $sum2 = $matrixService->buildStudentScoreSummary([$mp1, $mp2, $mp3], $rekapLookup, 502, 2);
        $sum3 = $matrixService->buildStudentScoreSummary([$mp1, $mp2, $mp3], $rekapLookup, 503, 2);

        $this->assertSame(88.67, $sum1['rata_rapor']);
        $this->assertSame(266.0, $sum1['jumlah_nilai']);
        $this->assertSame(88.67, $sum2['rata_rapor']);
        $this->assertNull($sum3['rata_rapor']);

        $ranked = $matrixService->assignClassRanks([
            ['rata_rapor' => $sum2['rata_rapor'], 'jumlah_nilai' => $sum2['jumlah_nilai']],
            ['rata_rapor' => $sum1['rata_rapor'], 'jumlah_nilai' => $sum1['jumlah_nilai']],
            ['rata_rapor' => $sum1['rata_rapor'], 'jumlah_nilai' => $sum1['jumlah_nilai']],
            ['rata_rapor' => $sum3['rata_rapor'], 'jumlah_nilai' => $sum3['jumlah_nilai']],
        ]);

        // Siswa dengan rata sama (88.67) tetapi jumlah lebih tinggi (266 > 177.3) unggul Rank #1 tie, urutan berikutnya Rank #3
        $this->assertSame(3, $ranked[0]['rank']);
        $this->assertSame(1, $ranked[1]['rank']);
        $this->assertSame(1, $ranked[2]['rank']);
        $this->assertNull($ranked[3]['rank']);
    }

    public function test_wali_kelas_workspace_invokes_real_resolve_scope_context_signature_without_type_error(): void
    {
        $wali = $this->makeUserWithRole(30, 'Wali Kosong', 'wali kelas', 'NIPY-001');

        $scopeSpy = $this->createMock(WaliKelasScopeService::class);
        $scopeSpy->expects($this->exactly(2))
            ->method('resolveScopeContext')
            ->willReturnCallback(static function (User $user, ?int $requestedKelasId = null, bool $withKaryawanProfile = true): array {
                // Memastikan argumen #2 adalah ?int ($requestedKelasId) dan #3 adalah bool ($withKaryawanProfile = true)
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

        $service = new LegerNilaiService(waliScopeService: $scopeSpy);
        $payloadWithId = $service->getWorkspaceData($wali, null, 101, PeriodeTp::PERIODE_MID, true);
        $payloadWithoutId = $service->getWorkspaceData($wali, null, null, PeriodeTp::PERIODE_MID, true);

        $this->assertFalse($payloadWithId['isAdminMode']);
        $this->assertSame('ok_101', $payloadWithId['ineligibleReason']);
        $this->assertSame('ok_', $payloadWithoutId['ineligibleReason']);
    }
}
