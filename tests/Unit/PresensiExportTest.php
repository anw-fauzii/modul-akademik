<?php

namespace Tests\Unit;

use App\Exports\Admin\Presensi\PresensiRekapExport;
use App\Exports\Admin\Presensi\PresensiTahunanExport;
use App\Http\Controllers\Admin\Presensi\PresensiSiswaController as AdminPresensiController;
use App\Http\Controllers\WaliKelas\PresensiSiswaController as WaliKelasPresensiController;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\User;
use App\Services\Admin\Presensi\PresensiSiswaService;
use App\Services\Admin\UnitScopeService;
use App\Services\WaliKelas\WaliKelasPresensiService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PresensiExportTest extends TestCase
{
    private function seedPermissionsAndUser(string $roleName): User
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
            'id' => 10,
            'name' => 'Tester',
            'email' => 'tester@primainsani.sch.id',
            'no_induk' => 'NIPY-001',
        ]);
        $user->setRelation('roles', new EloquentCollection([$role]));
        $user->setRelation('permissions', new EloquentCollection);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSampleCounts(int $hadir = 18, int $telat = 1, int $izin = 0, int $sakit = 1, int $alpa = 0, float $pct = 95.0): array
    {
        return [
            'hadir' => $hadir,
            'terlambat' => $telat,
            'izin' => $izin,
            'sakit' => $sakit,
            'alpa' => $alpa,
            'total_telat_menit' => $telat * 8,
            'total_catatan' => $hadir + $telat + $izin + $sakit + $alpa,
            'hadir_efektif' => $hadir + $telat,
            'persentase_hadir' => $pct,
            'persentase_tepat_waktu' => $hadir > 0 ? round(($hadir / max(1, $hadir + $telat + $izin + $sakit + $alpa)) * 100, 1) : 0.0,
            'persentase_terlambat' => $telat > 0 ? 5.0 : 0.0,
            'persentase_alpa' => $alpa > 0 ? 5.0 : 0.0,
            'predikat' => ['label' => $pct >= 95 ? 'Sangat Baik' : 'Baik', 'class' => 'bg-emerald-50'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSamplePayload(string $mode = 'class_detail', bool $withSchool = true): array
    {
        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta->id = 1;

        $sekolah = $withSchool ? Sekolah::make([
            'kode_unit' => 'SDIT',
            'jenjang_kelas' => 'SD',
            'nama_sekolah' => 'SD Islam Terpadu Prima Insani',
            'kabupaten' => 'Garut',
        ]) : null;
        if ($sekolah) {
            $sekolah->id = 10;
        }

        $wali = Karyawan::make(['nipy' => 'NIPY-001', 'nama_lengkap' => 'Sari Wulandari', 'gelar' => 'S.Pd']);
        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'karyawan_nipy' => 'NIPY-001',
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5 Al-Fatih',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas->id = 101;
        $kelas->setRelation('tahunAjaran', $ta);
        $kelas->setRelation('waliKelas', $wali);
        $kelas->setRelation('sekolah', $sekolah);

        $siswa1 = Siswa::make(['nis' => '1001', 'nama_lengkap' => 'Ahmad Zaki', 'jenis_kelamin' => 'L']);
        $anggota1 = AnggotaKelas::make(['siswa_nis' => '1001', 'akademik_master_kelas_id' => 101]);
        $anggota1->id = 501;
        $anggota1->setRelation('siswa', $siswa1);

        $titimangsa = Titimangsa::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'jenjang_kelas' => 'SD',
            'tingkatan_kelas' => '5',
            'periode' => 'semester',
            'tempat' => 'Garut',
            'tanggal_titimangsa' => '2026-12-19',
            'nama_kepala_sekolah_snapshot' => 'Drs. H. Ahmad',
            'kepala_sekolah_nipy' => 'NIPY-KS',
        ]);
        $titimangsa->setRelation('kepalaSekolah', null);

        $summary = $this->buildSampleCounts(18, 1, 0, 1, 0, 95.0);
        $summary['siswa'] = 1;
        $summary['jumlah_kelas'] = 1;

        $isClassDetail = $mode === 'class_detail';

        return [
            'mode' => $mode,
            'selectedKelas' => $isClassDetail ? $kelas : null,
            'kelas' => $isClassDetail ? $kelas : null,
            'sekolah' => $sekolah,
            'titimangsa' => $isClassDetail ? $titimangsa : null,
            'logoDataUri' => null,
            'printedAt' => '03 Desember 2026 13:50',
            'tahunAjaranOptions' => new EloquentCollection([$ta]),
            'kelasOptions' => new EloquentCollection([$kelas]),
            'filters' => [
                'tahun_ajaran_id' => 1,
                'kelas_id' => $isClassDetail ? 101 : null,
                'bulan' => '2026-11',
                'nama_tahun_ajaran' => '2026/2027',
                'semester' => '1',
                'jenjang' => null,
                'include_weekend' => false,
            ],
            'period' => [
                'bulan' => '2026-11',
                'label' => 'November 2026',
                'nama_tahun_ajaran' => '2026/2027',
                'semester' => '1',
                'weekdays_count' => 20,
            ],
            'summary' => $summary,
            'highlights' => [
                'total_hari_sekolah' => 20,
                'bulan_aktif_count' => 1,
                'rata_kehadiran_bulanan' => 95.0,
                'rata_menit_telat' => 8.0,
                'bulan_terbaik' => ['bulan' => '2026-11', 'label' => 'November 2026', 'persentase_hadir' => 95.0, 'total_catatan' => 20],
                'bulan_telat_tertinggi' => ['bulan' => '2026-11', 'label' => 'November 2026', 'terlambat' => 1, 'total_telat_menit' => 8, 'persentase_terlambat' => 5.0],
            ],
            'monthlyRows' => [
                [
                    'bulan' => '2026-11',
                    'label' => 'November 2026',
                    'short_label' => 'Nov',
                    'weekdays_count' => 20,
                    'counts' => $this->buildSampleCounts(18, 1, 0, 1, 0, 95.0),
                ],
            ],
            'studentRows' => $isClassDetail ? [
                [
                    'anggota' => $anggota1,
                    'counts' => $this->buildSampleCounts(18, 1, 0, 1, 0, 95.0),
                ],
            ] : [],
            'classRows' => ! $isClassDetail ? [
                [
                    'kelas' => $kelas,
                    'siswa_count' => 1,
                    'counts' => $this->buildSampleCounts(18, 1, 0, 1, 0, 95.0),
                ],
            ] : [],
            'semesterRows' => ! $isClassDetail ? [
                [
                    'tahun_ajaran_id' => 1,
                    'semester' => '1',
                    'semester_label' => 'Semester 1',
                    'nama_tahun_ajaran' => '2026/2027',
                    'kelas_count' => 1,
                    'siswa_count' => 1,
                    'counts' => $this->buildSampleCounts(18, 1, 0, 1, 0, 95.0),
                ],
            ] : [],
            'jenjangRows' => ! $isClassDetail ? [
                [
                    'jenjang' => 'SD',
                    'kelas_count' => 1,
                    'siswa_count' => 1,
                    'counts' => $this->buildSampleCounts(18, 1, 0, 1, 0, 95.0),
                ],
            ] : [],
        ];
    }

    public function test_excel_exports_build_valid_xlsx_for_rekap_and_tahunan_modes(): void
    {
        $rekapClassPayload = $this->buildSamplePayload('class_detail');
        $rekapExport = new PresensiRekapExport($rekapClassPayload);
        $rekapRows = $rekapExport->array();

        $this->assertSame('Rekap 5 Al-Fatih', $rekapExport->title());
        $this->assertSame('Ahmad Zaki', $rekapRows[5][2]);
        $this->assertSame(0, $rekapRows[5][6]); // Izin = 0 strictly preserved
        $this->assertSame(0, $rekapRows[5][8]); // Alpa = 0 strictly preserved
        $this->assertSame(95.0, $rekapRows[5][11]);
        $this->assertSame('Total Kelas (1 Siswa)', $rekapRows[6][0]);

        $spreadsheet = new Spreadsheet;
        $styles = $rekapExport->styles($spreadsheet->getActiveSheet());
        $this->assertArrayHasKey('A5:N5', $styles);
        $this->assertArrayHasKey('A7:N7', $styles);
        $this->assertStringStartsWith('PK', Excel::raw($rekapExport, ExcelWriter::XLSX));

        $rekapAllExport = new PresensiRekapExport($this->buildSamplePayload('all_classes', false));
        $rekapAllRows = $rekapAllExport->array();
        $this->assertSame('5 Al-Fatih', $rekapAllRows[5][1]);
        $this->assertStringStartsWith('PK', Excel::raw($rekapAllExport, ExcelWriter::XLSX));

        // Tahunan Export: class_detail -> 2 sheets; all_classes -> 4 sheets
        $tahunanClass = new PresensiTahunanExport($rekapClassPayload);
        $classSheets = $tahunanClass->sheets();
        $this->assertCount(2, $classSheets);
        $this->assertSame('Ringkasan Bulanan', $classSheets[0]->title());
        $this->assertSame('Rincian Siswa', $classSheets[1]->title());
        $this->assertStringStartsWith('PK', Excel::raw($tahunanClass, ExcelWriter::XLSX));

        $tahunanAll = new PresensiTahunanExport($this->buildSamplePayload('all_classes', false));
        $allSheets = $tahunanAll->sheets();
        $this->assertCount(4, $allSheets);
        $this->assertSame('Ringkasan Bulanan', $allSheets[0]->title());
        $this->assertSame('Per Kelas', $allSheets[1]->title());
        $this->assertSame('Per Semester', $allSheets[2]->title());
        $this->assertSame('Per Jenjang', $allSheets[3]->title());
        $this->assertStringStartsWith('PK', Excel::raw($tahunanAll, ExcelWriter::XLSX));
    }

    public function test_pdf_templates_and_web_views_render_cleanly_without_lazy_loading(): void
    {
        $classPayload = $this->buildSamplePayload('class_detail', true);
        $allClassesNoSchoolPayload = $this->buildSamplePayload('all_classes', false);

        Model::preventLazyLoading(true);
        try {
            $pdfRekapClassHtml = view('pdf.presensi.rekap', $classPayload)->render();
            $pdfRekapAllHtml = view('pdf.presensi.rekap', $allClassesNoSchoolPayload)->render();
            $pdfTahunanClassHtml = view('pdf.presensi.tahunan', $classPayload)->render();
            $pdfTahunanAllHtml = view('pdf.presensi.tahunan', $allClassesNoSchoolPayload)->render();

            $pdfBytesRekap = Pdf::loadView('pdf.presensi.rekap', $classPayload)->setPaper('a4', 'landscape')->output();
            $pdfBytesTahunan = Pdf::loadView('pdf.presensi.tahunan', $allClassesNoSchoolPayload)->setPaper('a4', 'landscape')->output();

            $webRekapHtml = view('admin.presensi.presensiSiswa.rekap', [
                ...$classPayload,
                'hasExplicitFilter' => true,
                'presensiRoutePrefix' => 'presensi-siswa',
                'isWaliKelasScope' => false,
            ])->render();

            $webWaliTahunanHtml = view('admin.presensi.presensiSiswa.tahunan', [
                ...$classPayload,
                'hasExplicitFilter' => true,
                'presensiRoutePrefix' => 'wali-kelas.presensi-siswa',
                'isWaliKelasScope' => true,
                'namaTahunAjaranOptions' => collect(['2026/2027']),
                'activeTahunAjaran' => $classPayload['tahunAjaranOptions']->first(),
                'semesterOptions' => ['1' => 'Semester 1'],
                'jenjangOptions' => collect(['SD']),
            ])->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('Ahmad Zaki', $pdfRekapClassHtml);
        $this->assertStringContainsString('SD Islam Terpadu Prima Insani', $pdfRekapClassHtml);
        $this->assertStringContainsString('Yayasan Prima Insani', $pdfRekapAllHtml);
        $this->assertStringContainsString('Statistik Presensi Tahunan Peserta Didik', $pdfTahunanClassHtml);
        $this->assertStringContainsString('Rincian Kehadiran Per Kelas', $pdfTahunanAllHtml);
        $this->assertStringStartsWith('%PDF-', $pdfBytesRekap);
        $this->assertStringStartsWith('%PDF-', $pdfBytesTahunan);

        $this->assertStringContainsString(route('presensi-siswa.rekap.export-excel'), $webRekapHtml);
        $this->assertStringContainsString(route('presensi-siswa.rekap.export-pdf'), $webRekapHtml);
        $this->assertStringContainsString(route('wali-kelas.presensi-siswa.tahunan.export-excel'), $webWaliTahunanHtml);
        $this->assertStringContainsString(route('wali-kelas.presensi-siswa.tahunan.export-pdf'), $webWaliTahunanHtml);
    }

    public function test_routes_controllers_filename_builder_and_ineligible_guard(): void
    {
        $this->assertSame('/presensi/presensi-siswa/rekap/export-excel', parse_url(route('presensi-siswa.rekap.export-excel'), PHP_URL_PATH));
        $this->assertSame('/presensi/presensi-siswa/rekap/export-pdf', parse_url(route('presensi-siswa.rekap.export-pdf'), PHP_URL_PATH));
        $this->assertSame('/presensi/presensi-siswa/tahunan/export-excel', parse_url(route('presensi-siswa.tahunan.export-excel'), PHP_URL_PATH));
        $this->assertSame('/presensi/presensi-siswa/tahunan/export-pdf', parse_url(route('presensi-siswa.tahunan.export-pdf'), PHP_URL_PATH));

        $this->assertSame('/wali-kelas/presensi-siswa/rekap/export-excel', parse_url(route('wali-kelas.presensi-siswa.rekap.export-excel'), PHP_URL_PATH));
        $this->assertSame('/wali-kelas/presensi-siswa/rekap/export-pdf', parse_url(route('wali-kelas.presensi-siswa.rekap.export-pdf'), PHP_URL_PATH));
        $this->assertSame('/wali-kelas/presensi-siswa/tahunan/export-excel', parse_url(route('wali-kelas.presensi-siswa.tahunan.export-excel'), PHP_URL_PATH));
        $this->assertSame('/wali-kelas/presensi-siswa/tahunan/export-pdf', parse_url(route('wali-kelas.presensi-siswa.tahunan.export-pdf'), PHP_URL_PATH));

        $payload = $this->buildSamplePayload('class_detail', true);
        $presensiService = new PresensiSiswaService;
        $this->assertSame('rekap-presensi-5-al-fatih-2026-11.xlsx', $presensiService->buildExportFilename('rekap', $payload, 'xlsx'));
        $this->assertSame('rekap-presensi-tahunan-5-al-fatih-2026-2027.pdf', $presensiService->buildExportFilename('tahunan', $payload, 'pdf'));

        $adminUser = $this->seedPermissionsAndUser('super admin');
        $unitMock = $this->createMock(UnitScopeService::class);
        $unitMock->expects($this->exactly(2))
            ->method('getScopedKelasOptionsForUser')
            ->with($adminUser)
            ->willReturn(new EloquentCollection);
        $this->app->instance(UnitScopeService::class, $unitMock);

        $adminServiceMock = $this->createMock(PresensiSiswaService::class);
        $adminServiceMock->expects($this->once())->method('getRekapData')->willReturn($payload);
        $adminServiceMock->expects($this->once())->method('getTahunanData')->willReturn($payload);
        $adminServiceMock->expects($this->exactly(2))->method('enrichExportPayload')->willReturn($payload);
        $adminServiceMock->expects($this->exactly(2))
            ->method('buildExportFilename')
            ->willReturnOnConsecutiveCalls('rekap.xlsx', 'tahunan.pdf');

        $adminController = new AdminPresensiController($adminServiceMock);
        $req = Request::create('/presensi/presensi-siswa/rekap/export-excel', 'GET');
        $req->setUserResolver(static fn (): User => $adminUser);

        $excelResp = $adminController->rekapExportExcel($req);
        $pdfResp = $adminController->tahunanExportPdf($req);
        $this->assertInstanceOf(BinaryFileResponse::class, $excelResp);
        $this->assertInstanceOf(Response::class, $pdfResp);
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // Wali Kelas ineligible ditolak 403, sedangkan eligible mengembalikan response PDF
        $waliUser = $this->seedPermissionsAndUser('wali kelas');
        Auth::shouldUse('web');
        Auth::setUser($waliUser);

        $waliServiceMock = $this->createMock(WaliKelasPresensiService::class);
        $waliServiceMock->expects($this->once())
            ->method('getRekapPageData')
            ->willReturn(['isEligible' => false, 'ineligibleReason' => 'Belum ada kelas aktif.']);
        $waliServiceMock->expects($this->once())
            ->method('getTahunanPageData')
            ->willReturn([...$payload, 'isEligible' => true]);
        $waliServiceMock->expects($this->once())->method('enrichExportPayload')->willReturn($payload);
        $waliServiceMock->expects($this->once())->method('buildExportFilename')->willReturn('wali-tahunan.xlsx');

        $waliController = new WaliKelasPresensiController($waliServiceMock);
        $waliReq = Request::create('/wali-kelas/presensi-siswa/rekap/export-pdf', 'GET');
        $waliReq->setUserResolver(static fn (): User => $waliUser);

        try {
            $waliController->rekapExportPdf($waliReq);
            $this->fail('Wali kelas tidak eligible harus mendapat HTTP 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            Auth::logout();
        }

        $waliExcelResp = $waliController->tahunanExportExcel($waliReq);
        $this->assertInstanceOf(BinaryFileResponse::class, $waliExcelResp);
    }
}
