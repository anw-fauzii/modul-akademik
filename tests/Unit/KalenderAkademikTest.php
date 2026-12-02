<?php

namespace Tests\Unit;

use App\Http\Requests\Admin\Informasi\KalenderAkademikRequest;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\UserUnitScope;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Models\User;
use App\Services\Admin\Informasi\KalenderAkademikService;
use App\Services\Admin\Presensi\PresensiSiswaService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ViewErrorBag;
use ReflectionMethod;
use ReflectionProperty;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class KalenderAkademikTest extends TestCase
{
    private function seedEmptyPermissionsCache(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $permProp = new ReflectionProperty($registrar, 'permissions');
        $permProp->setAccessible(true);
        $permProp->setValue($registrar, new Collection);
    }

    private function makeUserWithRole(int $id, string $roleName, ?Sekolah $sekolah = null): User
    {
        $role = new Role;
        $role->setRawAttributes(['name' => $roleName, 'guard_name' => 'web']);
        $role->setRelation('permissions', new Collection);

        $user = new User;
        $user->setRawAttributes([
            'id' => $id,
            'name' => ucfirst($roleName).' User',
            'email' => str_replace(' ', '.', $roleName).'@primainsani.sch.id',
        ]);
        $user->setRelation('roles', new Collection([$role]));
        $user->setRelation('permissions', new Collection);

        if ($sekolah instanceof Sekolah) {
            $scope = UserUnitScope::make([
                'user_id' => $id,
                'akademik_master_sekolah_id' => $sekolah->id,
                'is_default' => true,
            ]);
            $scope->id = $id * 10;
            $scope->exists = true;
            $scope->setRelation('sekolah', $sekolah);
            $user->setRelation('unitScopes', new Collection([$scope]));
        } else {
            $user->setRelation('unitScopes', new Collection);
        }

        return $user;
    }

    private function makeSekolah(int $id, string $kodeUnit, string $jenjang): Sekolah
    {
        $sekolah = Sekolah::make([
            'kode_unit' => $kodeUnit,
            'jenjang_kelas' => $jenjang,
            'nama_sekolah' => $jenjang.' Islam Terpadu Prima Insani',
            'status' => true,
        ]);
        $sekolah->id = $id;
        $sekolah->exists = true;

        return $sekolah;
    }

    public function test_model_accessors_jam_tanggal_durasi_and_contains_date(): void
    {
        $singleTimed = KalenderAkademik::make([
            'judul' => 'Upacara & Pembinaan',
            'kategori' => KalenderAkademik::KATEGORI_KEGIATAN,
            'tanggal_mulai' => '2026-12-07',
            'tanggal_selesai' => '2026-12-07',
            'jam' => '07:30:00',
            'is_hari_libur' => false,
            'unit' => 'SD',
        ]);

        $this->assertSame('07:30', $singleTimed->jam_formatted);
        $this->assertSame(1, $singleTimed->durasi_hari);
        $this->assertTrue($singleTimed->containsDate('2026-12-07'));
        $this->assertFalse($singleTimed->containsDate('2026-12-08'));
        $this->assertSame('Kegiatan Akademik / Kesiswaan', $singleTimed->kategoriMeta()['label']);
        $this->assertArrayHasKey(KalenderAkademik::KATEGORI_LIBUR_NASIONAL, KalenderAkademik::kategoriOptions());

        $multiSameMonth = KalenderAkademik::make([
            'judul' => 'Penilaian Sumatif Akhir Semester',
            'kategori' => KalenderAkademik::KATEGORI_UJIAN,
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-12',
            'jam' => null,
            'is_hari_libur' => false,
            'unit' => 'SD',
        ]);

        $this->assertSame('-', $multiSameMonth->jam_formatted);
        $this->assertSame(5, $multiSameMonth->durasi_hari);
        $this->assertStringStartsWith('08–12 ', $multiSameMonth->tanggal_formatted);
        $this->assertTrue($multiSameMonth->containsDate('2026-12-10'));
        $this->assertFalse($multiSameMonth->containsDate('2026-12-13'));

        $crossMonth = KalenderAkademik::make([
            'judul' => 'Libur Semester Ganjil',
            'kategori' => KalenderAkademik::KATEGORI_LIBUR_SEKOLAH,
            'tanggal_mulai' => '2026-12-21',
            'tanggal_selesai' => '2027-01-03',
            'is_hari_libur' => true,
            'unit' => 'Semua Unit',
        ]);

        $this->assertSame(14, $crossMonth->durasi_hari);
        $this->assertStringContainsString('–', $crossMonth->tanggal_label);
    }

    public function test_policy_enforces_admin_crud_unit_scoping_and_teacher_read_only(): void
    {
        $this->seedEmptyPermissionsCache();

        $sd = $this->makeSekolah(10, 'SDIT', 'SD');
        $smp = $this->makeSekolah(20, 'SMPIT', 'SMP');

        $superAdmin = $this->makeUserWithRole(1, 'super admin');
        $adminSd = $this->makeUserWithRole(2, 'admin unit', $sd);
        $waliKelas = $this->makeUserWithRole(3, 'wali kelas', $sd);
        $guruMapel = $this->makeUserWithRole(4, 'guru mapel sd', $sd);
        $guruT2q = $this->makeUserWithRole(5, 'guru t2q', $sd);

        $sdEvent = KalenderAkademik::make([
            'judul' => 'MPLS SD',
            'kategori' => KalenderAkademik::KATEGORI_KEGIATAN,
            'tanggal_mulai' => '2026-12-10',
            'tanggal_selesai' => '2026-12-10',
            'unit' => 'SD',
            'akademik_master_sekolah_id' => 10,
        ]);
        $sdEvent->id = 101;
        $sdEvent->exists = true;

        $smpEvent = KalenderAkademik::make([
            'judul' => 'MPLS SMP',
            'kategori' => KalenderAkademik::KATEGORI_KEGIATAN,
            'tanggal_mulai' => '2026-12-10',
            'tanggal_selesai' => '2026-12-10',
            'unit' => 'SMP',
            'akademik_master_sekolah_id' => 20,
        ]);
        $smpEvent->id = 102;
        $smpEvent->exists = true;

        $globalEvent = KalenderAkademik::make([
            'judul' => 'Hari Natal',
            'kategori' => KalenderAkademik::KATEGORI_LIBUR_NASIONAL,
            'tanggal_mulai' => '2026-12-25',
            'tanggal_selesai' => '2026-12-25',
            'is_hari_libur' => true,
            'unit' => 'Semua Unit',
            'akademik_master_sekolah_id' => null,
        ]);
        $globalEvent->id = 103;
        $globalEvent->exists = true;

        // Super admin punya akses penuh (via BasePolicy::before pada Gate)
        $this->assertTrue(Gate::forUser($superAdmin)->allows('viewAny', KalenderAkademik::class));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('create', KalenderAkademik::class));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('update', $globalEvent));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('delete', $smpEvent));

        // Admin unit hanya boleh mengelola event miliknya sendiri, bukan unit lain atau global Yayasan
        $this->assertTrue(Gate::forUser($adminSd)->allows('viewAny', KalenderAkademik::class));
        $this->assertTrue(Gate::forUser($adminSd)->allows('create', KalenderAkademik::class));
        $this->assertTrue(Gate::forUser($adminSd)->allows('view', $sdEvent));
        $this->assertTrue(Gate::forUser($adminSd)->allows('update', $sdEvent));
        $this->assertTrue(Gate::forUser($adminSd)->allows('delete', $sdEvent));
        $this->assertFalse(Gate::forUser($adminSd)->allows('view', $smpEvent));
        $this->assertFalse(Gate::forUser($adminSd)->allows('update', $smpEvent));
        $this->assertFalse(Gate::forUser($adminSd)->allows('delete', $globalEvent));

        // Peran guru/wali kelas hanya read-only
        foreach ([$waliKelas, $guruMapel, $guruT2q] as $teacher) {
            $this->assertTrue(Gate::forUser($teacher)->allows('viewAny', KalenderAkademik::class));
            $this->assertTrue(Gate::forUser($teacher)->allows('view', $sdEvent));
            $this->assertTrue(Gate::forUser($teacher)->allows('view', $globalEvent));
            $this->assertFalse(Gate::forUser($teacher)->allows('create', KalenderAkademik::class));
            $this->assertFalse(Gate::forUser($teacher)->allows('update', $sdEvent));
            $this->assertFalse(Gate::forUser($teacher)->allows('delete', $sdEvent));
        }

        // Non-null check for SMP variable used above
        $this->assertSame(20, $smp->id);
    }

    public function test_request_validation_rules_support_optional_jam_and_date_range(): void
    {
        $request = new KalenderAkademikRequest;
        $rules = $request->rules();

        $this->assertArrayHasKey('judul', $rules);
        $this->assertArrayHasKey('kategori', $rules);
        $this->assertArrayHasKey('tanggal_mulai', $rules);
        $this->assertArrayHasKey('tanggal_selesai', $rules);
        $this->assertArrayHasKey('jam', $rules);

        $this->assertSame(['nullable', 'date_format:H:i'], $rules['jam']);
        $this->assertContains('after_or_equal:tanggal_mulai', $rules['tanggal_selesai']);
    }

    public function test_service_builds_calendar_grid_and_effective_weekdays_with_holidays(): void
    {
        $service = new KalenderAkademikService;

        $monthStart = Carbon::createFromFormat('Y-m-d', '2026-12-01')->startOfDay();
        $monthEnd = (clone $monthStart)->endOfMonth();
        $gridStart = (clone $monthStart)->startOfWeek(Carbon::MONDAY);
        $gridEnd = (clone $monthEnd)->endOfWeek(Carbon::SUNDAY);

        $ujian = KalenderAkademik::make([
            'judul' => 'Sumatif Akhir Semester',
            'kategori' => KalenderAkademik::KATEGORI_UJIAN,
            'tanggal_mulai' => '2026-12-07',
            'tanggal_selesai' => '2026-12-09',
            'jam' => '07:30:00',
            'is_hari_libur' => false,
            'unit' => 'SD',
        ]);
        $ujian->id = 1;

        $natal = KalenderAkademik::make([
            'judul' => 'Hari Raya Natal',
            'kategori' => KalenderAkademik::KATEGORI_LIBUR_NASIONAL,
            'tanggal_mulai' => '2026-12-25',
            'tanggal_selesai' => '2026-12-25',
            'is_hari_libur' => true,
            'unit' => 'Semua Unit',
        ]);
        $natal->id = 2;

        $grid = $service->buildCalendarGrid(
            $monthStart,
            $monthEnd,
            $gridStart,
            $gridEnd,
            new Collection([$ujian, $natal])
        );

        $this->assertNotEmpty($grid['weeks']);
        $this->assertSame(2, $grid['stats']['total_events']);
        $this->assertSame(1, $grid['stats']['holiday_days']);
        $this->assertSame(1, $grid['stats']['ujian_rapor_count']);
        // Desember 2026 punya 23 hari kerja (Selasa 1 Des - Kamis 31 Des), dikurangi 1 libur Natal = 22 hari efektif
        $this->assertSame(22, $grid['stats']['effective_days']);

        $holidayMap = [
            '2026-12-25' => ['judul' => 'Hari Raya Natal', 'kategori' => KalenderAkademik::KATEGORI_LIBUR_NASIONAL],
        ];
        $this->assertSame(
            22,
            $service->countEffectiveWeekdaysBetween($monthStart, $monthEnd, $holidayMap)
        );
    }

    public function test_presensi_rekap_period_deducts_kalender_holidays_via_service_integration(): void
    {
        $mockKalender = $this->createMock(KalenderAkademikService::class);
        $mockKalender->expects($this->once())
            ->method('loadHolidayDatesMapForRange')
            ->willReturn([
                '2026-12-25' => ['judul' => 'Hari Raya Natal', 'kategori' => KalenderAkademik::KATEGORI_LIBUR_NASIONAL],
                '2026-12-31' => ['judul' => 'Cuti Bersama', 'kategori' => KalenderAkademik::KATEGORI_LIBUR_SEKOLAH],
            ]);
        $mockKalender->expects($this->once())
            ->method('countEffectiveWeekdaysBetween')
            ->willReturn(21);

        $presensiService = new PresensiSiswaService(kalenderService: $mockKalender);
        $method = new ReflectionMethod($presensiService, 'resolveRekapPeriod');
        $method->setAccessible(true);

        $result = $method->invoke($presensiService, '2026-12', 10, 'SD');

        $this->assertSame('2026-12', $result['bulan']);
        $this->assertSame(21, $result['weekdays_count']);
        $this->assertSame(2, $result['holiday_days_count']);
    }

    public function test_index_create_edit_and_sidebar_views_render_without_lazy_loading(): void
    {
        $this->seedEmptyPermissionsCache();

        $sd = $this->makeSekolah(10, 'SDIT', 'SD');
        $ta = TahunAjaran::make([
            'nama_tahun_ajaran' => '2026/2027',
            'semester' => '1',
            'is_active' => true,
        ]);
        $ta->id = 1;
        $ta->exists = true;

        $event = KalenderAkademik::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_sekolah_id' => 10,
            'unit' => 'SD',
            'judul' => 'Rapat Orang Tua Murid',
            'kategori' => KalenderAkademik::KATEGORI_KEGIATAN,
            'tanggal_mulai' => '2026-12-14',
            'tanggal_selesai' => '2026-12-14',
            'jam' => '08:15:00',
            'is_hari_libur' => false,
            'keterangan' => 'Pertemuan wali murid kelas 1-6',
        ]);
        $event->id = 55;
        $event->exists = true;
        $event->setRelation('tahunAjaran', $ta);
        $event->setRelation('sekolah', $sd);

        $service = new KalenderAkademikService;
        $monthStart = Carbon::createFromFormat('Y-m-d', '2026-12-01')->startOfDay();
        $monthEnd = (clone $monthStart)->endOfMonth();
        $gridStart = (clone $monthStart)->startOfWeek(Carbon::MONDAY);
        $gridEnd = (clone $monthEnd)->endOfWeek(Carbon::SUNDAY);
        $grid = $service->buildCalendarGrid($monthStart, $monthEnd, $gridStart, $gridEnd, new Collection([$event]));

        $superAdmin = $this->makeUserWithRole(1, 'super admin');
        $waliKelas = $this->makeUserWithRole(2, 'wali kelas', $sd);

        $prev = Model::preventsLazyLoading();
        Model::preventLazyLoading(true);
        app('view')->share('errors', new ViewErrorBag);

        try {
            $baseData = [
                'events' => new Collection([$event]),
                'monthEvents' => new Collection([$event]),
                'calendarWeeks' => $grid['weeks'],
                'monthStats' => $grid['stats'],
                'bulan' => '2026-12',
                'bulanLabel' => 'Desember 2026',
                'prevBulan' => '2026-11',
                'nextBulan' => '2027-01',
                'selectedYear' => 2026,
                'filters' => ['tahun_ajaran_id' => '1', 'unit' => '', 'kategori' => '', 'bulan' => '2026-12'],
                'tahunAjaranOptions' => new Collection([$ta]),
                'activeTahunAjaran' => $ta,
                'unitOptions' => KalenderAkademik::UNIT_OPTIONS,
                'kategoriOptions' => KalenderAkademik::kategoriOptions(),
                'kategoriMeta' => KalenderAkademik::KATEGORI_META,
            ];

            Auth::setUser($superAdmin);
            $adminHtml = view('admin.informasi.kalenderAkademik.index', [
                ...$baseData,
                'canManage' => true,
            ])->render();

            $this->assertStringContainsString('Tambah Agenda / Libur', $adminHtml);
            $this->assertStringContainsString('Impor Libur Nasional 2026', $adminHtml);
            $this->assertStringContainsString('Rapat Orang Tua Murid', $adminHtml);
            $this->assertStringContainsString('08:15 WIB', $adminHtml);
            $this->assertStringContainsString('id="kaTabBtnKalender"', $adminHtml);
            $this->assertStringContainsString('id="kaTabBtnDaftar"', $adminHtml);
            $this->assertStringContainsString('id="kaPanelKalender"', $adminHtml);
            $this->assertStringContainsString('id="kaPanelDaftar"', $adminHtml);
            $this->assertStringContainsString('id="kaDaftarSearch"', $adminHtml);
            $this->assertStringNotContainsString('Lihat Saja', $adminHtml);

            $createHtml = view('admin.informasi.kalenderAkademik.create', [
                'tahunAjaran' => new Collection([$ta]),
                'unitOptions' => KalenderAkademik::UNIT_OPTIONS,
                'sekolahOptions' => new Collection([$sd]),
                'activeSekolahId' => 10,
                'canCreateGlobalUnit' => true,
                'kategoriOptions' => KalenderAkademik::kategoriOptions(),
                'kategoriMeta' => KalenderAkademik::KATEGORI_META,
                'prefillTanggal' => '2026-12-14',
            ])->render();
            $this->assertStringContainsString('name="jam"', $createHtml);

            $editHtml = view('admin.informasi.kalenderAkademik.edit', [
                'kalenderAkademik' => $event,
                'tahunAjaran' => new Collection([$ta]),
                'unitOptions' => KalenderAkademik::UNIT_OPTIONS,
                'sekolahOptions' => new Collection([$sd]),
                'activeSekolahId' => 10,
                'canCreateGlobalUnit' => true,
                'kategoriOptions' => KalenderAkademik::kategoriOptions(),
                'kategoriMeta' => KalenderAkademik::KATEGORI_META,
            ])->render();
            $this->assertStringContainsString('Rapat Orang Tua Murid', $editHtml);
            $this->assertStringContainsString('08:15', $editHtml);

            Auth::setUser($waliKelas);
            $teacherHtml = view('admin.informasi.kalenderAkademik.index', [
                ...$baseData,
                'canManage' => false,
            ])->render();

            $this->assertStringContainsString('Lihat Saja', $teacherHtml);
            $this->assertStringNotContainsString('Tambah Agenda / Libur', $teacherHtml);

            $sidebarHtml = view('layouts.sidebar')->render();
            $this->assertStringContainsString(route('kalender-akademik.index'), $sidebarHtml);
            $this->assertStringNotContainsString('agenda-sekolah', $sidebarHtml);
        } finally {
            Auth::guard()->forgetUser();
            Model::preventLazyLoading($prev);
        }
    }
}
