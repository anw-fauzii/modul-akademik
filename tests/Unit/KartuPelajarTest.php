<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\DataMaster\SiswaController;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Services\Admin\DataMaster\KartuPelajarService;
use App\Services\Admin\DataMaster\SiswaService;
use App\Services\Admin\DataMaster\SiswaStatistikService;
use App\Support\QrCodeGenerator;
use App\Support\Sqid;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class KartuPelajarTest extends TestCase
{
    private function makeUserWithRole(string $roleName): User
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
            'id' => 20,
            'name' => 'Admin Tester',
            'email' => 'admin@primainsani.sch.id',
            'no_induk' => 'ADM-01',
        ]);
        $user->setRelation('roles', new EloquentCollection([$role]));
        $user->setRelation('permissions', new EloquentCollection);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSampleCardPayload(string $format = KartuPelajarService::FORMAT_A4_GRID, string $side = KartuPelajarService::SIDE_FOLD): array
    {
        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta->id = 1;

        $sekolah = Sekolah::make([
            'kode_unit' => 'SDIT',
            'jenjang_kelas' => 'SD',
            'nama_yayasan' => 'Yayasan Prima Insani',
            'nama_sekolah' => 'SD Islam Terpadu Prima Insani',
            'alamat' => 'Jl. Cimanuk No. 12',
            'kabupaten' => 'Garut',
            'telepon' => '(0262) 234567',
            'website' => 'https://primainsani.sch.id',
        ]);
        $sekolah->id = 10;

        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'tingkatan_kelas' => '5',
            'nama_kelas' => '5 Al-Fatih',
            'jenjang_kelas' => 'SD',
        ]);
        $kelas->id = 101;
        $kelas->setRelation('tahunAjaran', $ta);

        $siswa1 = Siswa::make([
            'nis' => '202601001',
            'nisn' => '0123456789',
            'nama_lengkap' => 'Ahmad Zaki',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Garut',
            'tanggal_lahir' => '2016-05-12',
            'alamat' => 'Jl. Merdeka No. 10',
            'kecamatan' => 'Tarogong Kidul',
            'kabupaten' => 'Garut',
            'status' => 'Aktif',
            'akademik_master_kelas_id' => 101,
            'akademik_master_sekolah_id' => 10,
        ]);
        $siswa1->setRelation('kelas', $kelas);
        $siswa1->setRelation('sekolah', $sekolah);

        $siswa2 = Siswa::make([
            'nis' => '202601002',
            'nisn' => '0123456790',
            'nama_lengkap' => 'Aisyah Putri',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Garut',
            'tanggal_lahir' => '2016-08-21',
            'alamat' => 'Jl. Pembangunan No. 4',
            'status' => 'Aktif',
            'akademik_master_kelas_id' => 101,
            'akademik_master_sekolah_id' => 10,
        ]);
        $siswa2->setRelation('kelas', $kelas);
        $siswa2->setRelation('sekolah', $sekolah);

        $cards = collect([$siswa1, $siswa2])->map(static fn (Siswa $s): array => [
            'siswa' => $s,
            'kelas' => $kelas,
            'sekolah' => $sekolah,
            'tahun_ajaran' => $ta,
            'jenjang' => 'SD',
            'theme' => [
                'primary' => '#c2410c',
                'secondary' => '#ea580c',
                'accent' => '#f97316',
                'light' => '#fff7ed',
                'badge' => '#ffedd5',
            ],
            'avatar_data_uri' => null,
            'logo_data_uri' => null,
            'qr_data_uri' => QrCodeGenerator::toPngDataUri((string) $s->nis, 4, 2),
            'qr_svg' => QrCodeGenerator::toSvg((string) $s->nis, 2),
            'ttl_label' => 'Garut, 12 Mei 2016',
            'alamat_singkat' => $s->alamat ?: '-',
            'kepsek_nama' => 'Drs. H. Ahmad, M.Pd',
            'kepsek_nipy' => 'NIPY-KS',
            'kepsek_jabatan' => 'Kepala Sekolah',
            'issued_line' => 'Garut, 08 Desember 2026',
        ]);

        return [
            'ta' => $ta,
            'sekolah' => $sekolah,
            'kelas' => $kelas,
            'siswa1' => $siswa1,
            'siswa2' => $siswa2,
            'cards' => $cards,
            'format' => $format,
            'side' => $side,
            'contextKelas' => $kelas,
            'printedAt' => '08 Desember 2026 13:00',
        ];
    }

    public function test_qr_code_generator_produces_valid_iso_matrices_svg_and_png_data_uri(): void
    {
        // Version 1 (21x21) for typical NIS
        $m1 = QrCodeGenerator::encodeMatrix('202601001');
        $this->assertCount(21, $m1);
        $this->assertSame(1, $m1[0][0]); // TL outer
        $this->assertSame(1, $m1[3][3]); // TL center
        $this->assertSame(0, $m1[1][1]); // TL white ring
        $this->assertSame(1, $m1[0][20]); // TR outer
        $this->assertSame(1, $m1[20][0]); // BL outer
        $this->assertSame(1, $m1[13][8]); // Dark module (4*1 + 9 = 13)

        // Version 2 (25x25) & Version 4 (33x33)
        $m2 = QrCodeGenerator::encodeMatrix('202601001-SD-PRIMA-INSANI');
        $this->assertCount(25, $m2);

        $m4 = QrCodeGenerator::encodeMatrix('0123456789ABCDEF0123456789ABCDEF0123456789ABCDEF');
        $this->assertCount(33, $m4);

        // PNG Data URI & SVG output
        $pngUri = QrCodeGenerator::toPngDataUri('202601001');
        $this->assertStringStartsWith('data:image/png;base64,', $pngUri);
        $pngBinary = base64_decode(substr($pngUri, strlen('data:image/png;base64,')), true);
        $this->assertIsString($pngBinary);
        $this->assertStringStartsWith("\x89PNG", $pngBinary);

        $svg = QrCodeGenerator::toSvg('202601001');
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<path', $svg);

        $this->expectException(InvalidArgumentException::class);
        QrCodeGenerator::encodeMatrix('');
    }

    public function test_admin_only_routes_middlewares_and_sidebar_visibility(): void
    {
        $fx = $this->buildSampleCardPayload();
        $siswaToken = Sqid::encodeFor(Siswa::class, '202601001');

        $this->assertStringEndsWith('/data-master/kartu-pelajar', route('siswa.kartu-pelajar.index'));
        $this->assertStringEndsWith('/data-master/kartu-pelajar/pdf', route('siswa.kartu-pelajar.pdf'));
        $this->assertStringEndsWith("/data-master/siswa/{$siswaToken}/kartu-pelajar", route('siswa.kartu-pelajar.single', $fx['siswa1']));

        $middlewares = collect(app()->make(SiswaController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|admin unit', $middlewares);

        // Super Admin sidebar contains Kartu Pelajar
        $admin = $this->makeUserWithRole('super admin');
        $admin->setRelation('karyawan', null);
        Auth::shouldUse('web');
        Auth::setUser($admin);
        $adminSidebarHtml = view('layouts.sidebar')->render();
        $this->assertStringContainsString(route('siswa.kartu-pelajar.index'), $adminSidebarHtml);

        // Wali Kelas sidebar does NOT contain Kartu Pelajar ("hanya admin")
        $wali = $this->makeUserWithRole('wali kelas');
        $wali->setRelation('karyawan', Karyawan::make(['nipy' => 'NIPY-WK', 'nama_lengkap' => 'Wali']));
        Auth::setUser($wali);
        $waliSidebarHtml = view('layouts.sidebar')->render();
        $this->assertStringNotContainsString(route('siswa.kartu-pelajar.index'), $waliSidebarHtml);

        // Reset auth user
        Auth::setUser($admin);
    }

    public function test_workspace_view_and_all_pdf_card_layouts_render_cleanly_without_lazy_loading(): void
    {
        $payloadFold = $this->buildSampleCardPayload(KartuPelajarService::FORMAT_A4_GRID, KartuPelajarService::SIDE_FOLD);
        $payloadDuplex = $this->buildSampleCardPayload(KartuPelajarService::FORMAT_A4_GRID, KartuPelajarService::SIDE_DUPLEX);
        $payloadFront = $this->buildSampleCardPayload(KartuPelajarService::FORMAT_A4_GRID, KartuPelajarService::SIDE_FRONT);
        $payloadCr80 = $this->buildSampleCardPayload(KartuPelajarService::FORMAT_CR80, KartuPelajarService::SIDE_DUPLEX);

        Model::preventLazyLoading(true);
        try {
            $emptyWorkspaceHtml = view('admin.dataMaster.siswa.kartu-pelajar', [
                'tahunAjaranOptions' => new EloquentCollection([$payloadFold['ta']]),
                'activeTahunAjaran' => $payloadFold['ta'],
                'kelasOptions' => new EloquentCollection([$payloadFold['kelas']]),
                'selectedKelas' => null,
                'jenjangOptions' => ['SD'],
                'students' => new EloquentCollection,
                'hasExplicitFilter' => false,
                'previewCard' => null,
                'formatOptions' => KartuPelajarService::FORMAT_OPTIONS,
                'sideOptions' => KartuPelajarService::SIDE_OPTIONS,
                'filters' => ['tahun_ajaran_id' => '1', 'kelas_id' => '', 'jenjang' => '', 'status' => 'Aktif', 'search' => '', 'show_all' => false, 'format' => 'a4_grid', 'side' => 'fold'],
            ])->render();

            $populatedWorkspaceHtml = view('admin.dataMaster.siswa.kartu-pelajar', [
                'tahunAjaranOptions' => new EloquentCollection([$payloadFold['ta']]),
                'activeTahunAjaran' => $payloadFold['ta'],
                'kelasOptions' => new EloquentCollection([$payloadFold['kelas']]),
                'selectedKelas' => $payloadFold['kelas'],
                'jenjangOptions' => ['SD'],
                'students' => new EloquentCollection([$payloadFold['siswa1'], $payloadFold['siswa2']]),
                'hasExplicitFilter' => true,
                'previewCard' => $payloadFold['cards']->first(),
                'formatOptions' => KartuPelajarService::FORMAT_OPTIONS,
                'sideOptions' => KartuPelajarService::SIDE_OPTIONS,
                'filters' => ['tahun_ajaran_id' => '1', 'kelas_id' => '101', 'jenjang' => '', 'status' => 'Aktif', 'search' => '', 'show_all' => false, 'format' => 'a4_grid', 'side' => 'fold'],
            ])->render();

            $foldHtml = view('pdf.siswa.kartu_pelajar', $payloadFold)->render();
            $duplexHtml = view('pdf.siswa.kartu_pelajar', $payloadDuplex)->render();

            $longNameStudent = clone $payloadFold['siswa1'];
            $longNameStudent->nama_lengkap = 'Muhammad Arkananta Rizky Wijaya Pratama';
            $longSchool = clone $payloadFold['sekolah'];
            $longSchool->nama_sekolah = 'SD GARUT ISLAMIC SCHOOL PRIMA INSANI';
            $longPayload = $payloadFold;
            $longCard = $payloadFold['cards']->first();
            $longCard['siswa'] = $longNameStudent;
            $longCard['sekolah'] = $longSchool;
            $longPayload['cards'] = collect([$longCard]);
            $longCardHtml = view('pdf.siswa.kartu_pelajar', $longPayload)->render();
            $longCardPdf = Pdf::loadView('pdf.siswa.kartu_pelajar', $longPayload)->setPaper('a4', 'portrait')->output();

            $pdfFold = Pdf::loadView('pdf.siswa.kartu_pelajar', $payloadFold)->setPaper('a4', 'portrait')->output();
            $pdfDuplex = Pdf::loadView('pdf.siswa.kartu_pelajar', $payloadDuplex)->setPaper('a4', 'portrait')->output();
            $pdfFront = Pdf::loadView('pdf.siswa.kartu_pelajar', $payloadFront)->setPaper('a4', 'portrait')->output();
            $pdfCr80 = Pdf::loadView('pdf.siswa.kartu_pelajar', $payloadCr80)->setPaper([0, 0, 242.65, 153.07])->output();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('Pilih Kelas atau Filter Siswa Terlebih Dahulu', $emptyWorkspaceHtml);
        $this->assertStringContainsString('Pratinjau Desain Kartu', $populatedWorkspaceHtml);
        $this->assertStringContainsString('Ahmad Zaki', $populatedWorkspaceHtml);
        $this->assertStringContainsString('Aisyah Putri', $populatedWorkspaceHtml);
        $this->assertStringContainsString(route('siswa.kartu-pelajar.single', $payloadFold['siswa1']), $populatedWorkspaceHtml);

        $this->assertStringContainsString('A4 Siap Lipat/Potong', $foldHtml);
        $this->assertStringContainsString('Sisi Belakang Mirrored', $duplexHtml);
        $this->assertStringContainsString('Ahmad Zaki', $foldHtml);
        $this->assertStringContainsString('SD ISLAM TERPADU PRIMA INSANI', $foldHtml);
        $this->assertStringContainsString('font-size: 5.2pt;', $longCardHtml);
        $this->assertStringContainsString('font-size: 5.5pt;', $longCardHtml);
        $this->assertStringContainsString('kp-photo-fallback-tbl', $longCardHtml);

        $this->assertStringStartsWith('%PDF-', $pdfFold);
        $this->assertStringStartsWith('%PDF-', $pdfDuplex);
        $this->assertStringStartsWith('%PDF-', $pdfFront);
        $this->assertStringStartsWith('%PDF-', $pdfCr80);
        $this->assertStringStartsWith('%PDF-', $longCardPdf);
    }

    public function test_siswa_controller_executes_kartu_pelajar_workspace_single_and_batch_actions(): void
    {
        $payloadCr80 = $this->buildSampleCardPayload(KartuPelajarService::FORMAT_CR80, KartuPelajarService::SIDE_DUPLEX);
        $admin = $this->makeUserWithRole('super admin');
        $siswaToken = Sqid::encodeFor(Siswa::class, '202601001');

        $siswaService = $this->createMock(SiswaService::class);
        $statService = $this->createMock(SiswaStatistikService::class);
        $kpService = $this->createMock(KartuPelajarService::class);

        $kpService->expects($this->once())
            ->method('getWorkspaceData')
            ->with($admin, $this->arrayHasKey('jenjang'))
            ->willReturn([
                'tahunAjaranOptions' => new EloquentCollection([$payloadCr80['ta']]),
                'activeTahunAjaran' => $payloadCr80['ta'],
                'kelasOptions' => new EloquentCollection([$payloadCr80['kelas']]),
                'selectedKelas' => null,
                'jenjangOptions' => ['SD'],
                'students' => new EloquentCollection,
                'hasExplicitFilter' => false,
                'previewCard' => null,
                'formatOptions' => KartuPelajarService::FORMAT_OPTIONS,
                'sideOptions' => KartuPelajarService::SIDE_OPTIONS,
                'filters' => ['tahun_ajaran_id' => '1', 'kelas_id' => '', 'jenjang' => 'SD', 'status' => 'Aktif', 'search' => '', 'show_all' => false, 'format' => 'a4_grid', 'side' => 'fold'],
            ]);

        $kpService->expects($this->once())
            ->method('streamSinglePdf')
            ->with($payloadCr80['siswa1'], $admin, ['format' => 'cr80'])
            ->willReturn(new Response('%PDF-single', 200, ['Content-Type' => 'application/pdf']));

        $kpService->expects($this->once())
            ->method('streamBatchPdf')
            ->with(['202601001', '202601002'], $admin, ['format' => 'a4_grid', 'side' => 'duplex'], 101)
            ->willReturn(new Response('%PDF-batch', 200, ['Content-Type' => 'application/pdf']));

        $controller = new SiswaController($siswaService, $statService, $kpService);

        $indexRequest = Request::create('/data-master/kartu-pelajar?jenjang=SD', 'GET');
        $indexRequest->setUserResolver(static fn (): User => $admin);
        $indexView = $controller->kartuPelajarIndex($indexRequest);
        $this->assertSame('admin.dataMaster.siswa.kartu-pelajar', $indexView->name());

        $singleRequest = Request::create('/data-master/siswa/x/kartu-pelajar?format=cr80', 'GET');
        $singleRequest->setUserResolver(static fn (): User => $admin);
        $singleResp = $controller->kartuPelajarSinglePdf($payloadCr80['siswa1'], $singleRequest);
        $this->assertSame('%PDF-single', $singleResp->getContent());

        // Mix Sqid token + raw NIS string cleanly resolved before calling service
        $batchRequest = Request::create('/data-master/kartu-pelajar/pdf', 'POST', [
            'nis' => [$siswaToken, '202601002'],
            'kelas_id' => '101',
            'format' => 'a4_grid',
            'side' => 'duplex',
        ]);
        $batchRequest->setUserResolver(static fn (): User => $admin);
        $batchResp = $controller->kartuPelajarBatchPdf($batchRequest);
        $this->assertSame('%PDF-batch', $batchResp->getContent());
    }
}
