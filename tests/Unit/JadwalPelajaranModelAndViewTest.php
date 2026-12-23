<?php

namespace Tests\Unit;

use App\Exports\Admin\Pelajaran\JadwalGuruWorkloadExport;
use App\Http\Controllers\Admin\Pelajaran\JadwalPelajaranController;
use App\Http\Requests\Admin\Pelajaran\JadwalPelajaranRequest;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Services\Admin\Pelajaran\JadwalPelajaranService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rules\RequiredIf;
use Illuminate\Validation\Rules\Unique;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use Tests\TestCase;

class JadwalPelajaranModelAndViewTest extends TestCase
{
    public function test_model_metadata_fillable_casts_hari_options_and_relations_are_configured(): void
    {
        $jadwal = new JadwalPelajaran;

        $this->assertSame('akademik_pelajaran_jadwal_pelajaran', $jadwal->getTable());
        $this->assertSame([
            'akademik_master_tahun_ajaran_id',
            'akademik_master_kelas_id',
            'akademik_pelajaran_jam_pelajaran_id',
            'akademik_pelajaran_mata_pelajaran_id',
            'karyawan_nipy',
            'hari',
            'ruang',
            'keterangan',
            'status',
        ], $jadwal->getFillable());
        $this->assertTrue($jadwal->status);
        $this->assertSame([
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
        ], JadwalPelajaran::HARI_OPTIONS);

        $casts = $jadwal->getCasts();
        $this->assertSame('integer', $casts['akademik_master_tahun_ajaran_id']);
        $this->assertSame('integer', $casts['akademik_master_kelas_id']);
        $this->assertSame('integer', $casts['akademik_pelajaran_jam_pelajaran_id']);
        $this->assertSame('integer', $casts['akademik_pelajaran_mata_pelajaran_id']);
        $this->assertSame('integer', $casts['hari']);
        $this->assertSame('boolean', $casts['status']);

        $this->assertSame('akademik_master_tahun_ajaran_id', $jadwal->tahunAjaran()->getForeignKeyName());
        $this->assertSame('akademik_master_kelas_id', $jadwal->kelas()->getForeignKeyName());
        $this->assertSame('akademik_pelajaran_jam_pelajaran_id', $jadwal->jamPelajaran()->getForeignKeyName());
        $this->assertSame('akademik_pelajaran_mata_pelajaran_id', $jadwal->mataPelajaran()->getForeignKeyName());
        $this->assertSame('karyawan_nipy', $jadwal->guru()->getForeignKeyName());
        $this->assertSame('nipy', $jadwal->guru()->getOwnerKeyName());

        $this->assertSame('akademik_pelajaran_jam_pelajaran_id', (new JamPelajaran)->jadwalPelajaran()->getForeignKeyName());
        $this->assertSame('akademik_pelajaran_mata_pelajaran_id', (new MataPelajaran)->jadwalPelajaran()->getForeignKeyName());
    }

    #[TestWith([1, 'Senin', 'badge-primary', true, 'Aktif', 'badge-success'])]
    #[TestWith([5, 'Jumat', 'badge-dark', false, 'Nonaktif', 'badge-secondary'])]
    public function test_accessors_format_hari_status_and_non_mapel_safely_without_lazy_loading(
        int $hari,
        string $expectedHariLabel,
        string $expectedHariBadge,
        bool $status,
        string $expectedStatusLabel,
        string $expectedStatusBadge
    ): void {
        Model::preventLazyLoading(true);

        try {
            $nonMapel = JadwalPelajaran::make([
                'hari' => $hari,
                'akademik_pelajaran_mata_pelajaran_id' => null,
                'keterangan' => 'Istirahat & Makan Siang',
                'status' => $status,
            ]);

            $this->assertSame($expectedHariLabel, $nonMapel->hari_label);
            $this->assertSame($expectedHariBadge, $nonMapel->hari_badge_class);
            $this->assertTrue($nonMapel->is_non_mapel);
            $this->assertSame('Istirahat & Makan Siang', $nonMapel->judul_tampil);
            $this->assertSame($expectedStatusLabel, $nonMapel->status_label);
            $this->assertSame($expectedStatusBadge, $nonMapel->status_badge_class);

            $mapel = MataPelajaran::make([
                'singkatan' => 'MTK',
                'nama_mata_pelajaran' => 'Matematika',
                'unit' => 'SD',
            ]);
            $mapel->id = 10;

            $slotMapel = JadwalPelajaran::make([
                'hari' => $hari,
                'akademik_pelajaran_mata_pelajaran_id' => 10,
                'status' => $status,
            ]);
            $slotMapel->setRelation('mataPelajaran', $mapel);

            $this->assertFalse($slotMapel->is_non_mapel);
            $this->assertSame('Matematika', $slotMapel->judul_tampil);
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    #[TestWith(['07:30', '08:00', '07:35', '08:10', true])]
    #[TestWith(['07:00', '07:35', '07:35', '08:10', false])]
    #[TestWith(['08:10', '08:45', '07:35', '08:10', false])]
    #[TestWith(['07:30', '08:30', '07:45', '08:00', true])]
    public function test_time_overlap_helper_detects_exact_overlapping_and_back_to_back_windows(
        string $startA,
        string $endA,
        string $startB,
        string $endB,
        bool $expected
    ): void {
        $this->assertSame($expected, JadwalPelajaranService::hasTimeOverlap($startA, $endA, $startB, $endB));
    }

    public function test_service_index_query_selects_minimal_columns_and_eager_loads_all_relations(): void
    {
        $service = new JadwalPelajaranService;
        $builder = $service->buildIndexQuery([
            'tahun_ajaran_id' => '3',
            'unit' => 'sd',
            'kelas_id' => '9',
            'hari' => '2',
            'status' => '1',
            'search' => '100%_Istirahat',
        ]);

        $query = $builder->getQuery();
        $this->assertSame([
            'id',
            'akademik_master_tahun_ajaran_id',
            'akademik_master_kelas_id',
            'akademik_pelajaran_jam_pelajaran_id',
            'akademik_pelajaran_mata_pelajaran_id',
            'karyawan_nipy',
            'hari',
            'ruang',
            'keterangan',
            'status',
            'created_at',
        ], $query->columns);

        $sql = strtolower($builder->toSql());
        $this->assertStringContainsString('akademik_master_tahun_ajaran_id', $sql);
        $this->assertStringContainsString('akademik_master_kelas_id', $sql);
        $this->assertStringContainsString('hari', $sql);
        $this->assertStringContainsString('status', $sql);
        $this->assertStringContainsString('order by', $sql);

        $eagerLoads = $builder->getEagerLoads();
        $this->assertArrayHasKey('tahunAjaran', $eagerLoads);
        $this->assertArrayHasKey('kelas', $eagerLoads);
        $this->assertArrayHasKey('jamPelajaran', $eagerLoads);
        $this->assertArrayHasKey('mataPelajaran', $eagerLoads);
        $this->assertArrayHasKey('guru', $eagerLoads);
    }

    public function test_request_normalizes_nullable_fields_and_requires_keterangan_for_non_mapel(): void
    {
        $request = JadwalPelajaranRequest::create('/pelajaran/jadwal-pelajaran', 'POST', [
            'akademik_master_tahun_ajaran_id' => ' 1 ',
            'akademik_master_kelas_id' => ' 4 ',
            'akademik_pelajaran_jam_pelajaran_id' => ' 2 ',
            'akademik_pelajaran_mata_pelajaran_id' => '   ',
            'karyawan_nipy' => '',
            'hari' => ' 5 ',
            'ruang' => '  Lapangan   Utama ',
            'keterangan' => '  Upacara   Bendera  ',
            'status' => '0',
        ]);

        $prepareMethod = new ReflectionMethod(JadwalPelajaranRequest::class, 'prepareForValidation');
        $prepareMethod->invoke($request);

        $this->assertSame('1', $request->input('akademik_master_tahun_ajaran_id'));
        $this->assertSame('4', $request->input('akademik_master_kelas_id'));
        $this->assertSame('2', $request->input('akademik_pelajaran_jam_pelajaran_id'));
        $this->assertNull($request->input('akademik_pelajaran_mata_pelajaran_id'));
        $this->assertNull($request->input('karyawan_nipy'));
        $this->assertSame('5', $request->input('hari'));
        $this->assertSame('Lapangan Utama', $request->input('ruang'));
        $this->assertSame('Upacara Bendera', $request->input('keterangan'));
        $this->assertFalse($request->input('status'));

        $rules = $request->rules();
        $hasUniqueClassSlot = false;
        foreach ($rules['akademik_pelajaran_jam_pelajaran_id'] as $rule) {
            if ($rule instanceof Unique) {
                $hasUniqueClassSlot = true;
            }
        }
        $this->assertTrue($hasUniqueClassSlot);

        $hasRequiredIfKeterangan = false;
        foreach ($rules['keterangan'] as $rule) {
            if ($rule instanceof RequiredIf) {
                $hasRequiredIfKeterangan = true;
            }
        }
        $this->assertTrue($hasRequiredIfKeterangan);
    }

    public function test_thin_controller_delegates_crud_and_toggle_status_to_service(): void
    {
        $ta = TahunAjaran::make([
            'nama_tahun_ajaran' => '2026/2027',
            'semester' => '1',
            'is_active' => true,
        ]);
        $ta->id = 1;

        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'nama_kelas' => '1A',
            'jenjang_kelas' => 'SD',
            'tingkatan_kelas' => '1',
        ]);
        $kelas->id = 2;

        $jam = JamPelajaran::make([
            'jam_ke' => 1,
            'unit' => 'SD',
            'jam_mulai' => '07:00',
            'jam_selesai' => '07:35',
        ]);
        $jam->id = 3;

        $jadwal = JadwalPelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 2,
            'akademik_pelajaran_jam_pelajaran_id' => 3,
            'akademik_pelajaran_mata_pelajaran_id' => null,
            'karyawan_nipy' => null,
            'hari' => 1,
            'keterangan' => 'Pembiasaan Pagi',
            'status' => true,
        ]);
        $jadwal->id = 15;

        $service = $this->createMock(JadwalPelajaranService::class);
        $service->expects($this->once())
            ->method('getIndexData')
            ->willReturn([
                'jadwalPelajaran' => new Collection([$jadwal]),
                'summary' => ['total' => 1, 'aktif' => 1, 'nonaktif' => 0, 'per_hari' => [1 => 1, 2 => 0, 3 => 0, 4 => 0, 5 => 0]],
                'filters' => ['tahun_ajaran_id' => '1', 'unit' => '', 'kelas_id' => '', 'hari' => '', 'status' => 'all', 'search' => ''],
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas]),
                'unitOptions' => JamPelajaran::UNIT_OPTIONS,
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'selectedKelas' => null,
                'weeklyMatrix' => null,
            ]);
        $service->expects($this->exactly(2))
            ->method('getFormOptions')
            ->willReturn([
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas]),
                'jamPelajaranOptions' => new Collection([$jam]),
                'mataPelajaranOptions' => new Collection,
                'guruOptions' => new Collection,
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'nonMapelPresets' => JadwalPelajaran::NON_MAPEL_PRESETS,
                'defaults' => ['tahun_ajaran_id' => '1', 'kelas_id' => '', 'jam_pelajaran_id' => '', 'hari' => ''],
            ]);
        $service->expects($this->once())->method('store')->willReturn($jadwal);
        $service->expects($this->once())->method('update')->with($jadwal, $this->isArray())->willReturn(true);
        $service->expects($this->once())->method('delete')->with($jadwal)->willReturn(true);
        $service->expects($this->once())->method('toggleStatus')->with($jadwal)->willReturn(true);

        $controller = new JadwalPelajaranController($service);

        $this->assertSame('admin.pelajaran.jadwalPelajaran.index', $controller->index(Request::create('/pelajaran/jadwal-pelajaran', 'GET'))->name());
        $this->assertSame('admin.pelajaran.jadwalPelajaran.create', $controller->create(Request::create('/pelajaran/jadwal-pelajaran/create', 'GET'))->name());
        $this->assertSame('admin.pelajaran.jadwalPelajaran.edit', $controller->edit(Request::create('/pelajaran/jadwal-pelajaran/1/edit', 'GET'), $jadwal)->name());

        $formRequest = JadwalPelajaranRequest::create('/pelajaran/jadwal-pelajaran', 'POST', [
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 2,
            'akademik_pelajaran_jam_pelajaran_id' => 3,
            'hari' => 1,
            'keterangan' => 'Pembiasaan Pagi',
            'status' => true,
        ]);
        $validator = app('validator')->make($formRequest->all(), [
            'akademik_master_tahun_ajaran_id' => 'required|integer',
            'akademik_master_kelas_id' => 'required|integer',
            'akademik_pelajaran_jam_pelajaran_id' => 'required|integer',
            'hari' => 'required|integer',
            'keterangan' => 'nullable|string',
            'status' => 'required|boolean',
        ]);
        $validator->validate();
        $formRequest->setValidator($validator);

        $this->assertStringContainsString(
            route('jadwal-pelajaran.index'),
            $controller->store($formRequest)->getTargetUrl()
        );
        $this->assertStringContainsString(
            route('jadwal-pelajaran.index'),
            $controller->update($formRequest, $jadwal)->getTargetUrl()
        );
        $this->assertTrue($controller->destroy($jadwal)->isRedirect(route('jadwal-pelajaran.index')));
        $this->assertTrue($controller->toggleStatus($jadwal)->isRedirect(route('jadwal-pelajaran.index')));
    }

    public function test_index_matrix_and_form_views_render_without_lazy_loading(): void
    {
        view()->share('errors', new ViewErrorBag);

        $ta = TahunAjaran::make([
            'nama_tahun_ajaran' => '2026/2027',
            'semester' => '1',
            'is_active' => true,
        ]);
        $ta->id = 1;

        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'nama_kelas' => '1A',
            'jenjang_kelas' => 'SD',
            'tingkatan_kelas' => '1',
        ]);
        $kelas->id = 2;

        $jam = JamPelajaran::make([
            'jam_ke' => 1,
            'unit' => 'SD',
            'jam_mulai' => '07:00',
            'jam_selesai' => '07:35',
        ]);
        $jam->id = 3;

        $mapel = MataPelajaran::make([
            'singkatan' => 'MTK',
            'nama_mata_pelajaran' => 'Matematika',
            'unit' => 'SD',
            'status' => true,
        ]);
        $mapel->id = 4;

        $guru = Karyawan::make([
            'nipy' => '19900101-1',
            'nama_lengkap' => 'Budi Santoso',
            'gelar' => 'S.Pd',
        ]);

        $jadwalMapel = JadwalPelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 2,
            'akademik_pelajaran_jam_pelajaran_id' => 3,
            'akademik_pelajaran_mata_pelajaran_id' => 4,
            'karyawan_nipy' => '19900101-1',
            'hari' => 1,
            'ruang' => 'R. 1A',
            'status' => true,
        ]);
        $jadwalMapel->id = 101;
        $jadwalMapel->setRelation('tahunAjaran', $ta);
        $jadwalMapel->setRelation('kelas', $kelas);
        $jadwalMapel->setRelation('jamPelajaran', $jam);
        $jadwalMapel->setRelation('mataPelajaran', $mapel);
        $jadwalMapel->setRelation('guru', $guru);

        $jadwalNonMapel = JadwalPelajaran::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'akademik_master_kelas_id' => 2,
            'akademik_pelajaran_jam_pelajaran_id' => 3,
            'akademik_pelajaran_mata_pelajaran_id' => null,
            'karyawan_nipy' => null,
            'hari' => 2,
            'keterangan' => 'Istirahat Pertama',
            'status' => true,
        ]);
        $jadwalNonMapel->id = 102;
        $jadwalNonMapel->setRelation('tahunAjaran', $ta);
        $jadwalNonMapel->setRelation('kelas', $kelas);
        $jadwalNonMapel->setRelation('jamPelajaran', $jam);
        $jadwalNonMapel->setRelation('mataPelajaran', null);
        $jadwalNonMapel->setRelation('guru', null);

        Model::preventLazyLoading(true);

        try {
            $indexHtml = view('admin.pelajaran.jadwalPelajaran.index', [
                'jadwalPelajaran' => new Collection([$jadwalMapel, $jadwalNonMapel]),
                'summary' => ['total' => 2, 'aktif' => 2, 'nonaktif' => 0, 'per_hari' => [1 => 1, 2 => 1, 3 => 0, 4 => 0, 5 => 0]],
                'filters' => ['tahun_ajaran_id' => '1', 'unit' => '', 'kelas_id' => '2', 'hari' => '', 'status' => 'all', 'search' => ''],
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas]),
                'unitOptions' => JamPelajaran::UNIT_OPTIONS,
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'selectedKelas' => $kelas,
                'weeklyMatrix' => [
                    'jamSlots' => new Collection([$jam]),
                    'grid' => [
                        3 => [
                            1 => $jadwalMapel,
                            2 => $jadwalNonMapel,
                        ],
                    ],
                ],
            ])->render();

            $createHtml = view('admin.pelajaran.jadwalPelajaran.create', [
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas]),
                'jamPelajaranOptions' => new Collection([$jam]),
                'mataPelajaranOptions' => new Collection([$mapel]),
                'guruOptions' => new Collection([$guru]),
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'nonMapelPresets' => JadwalPelajaran::NON_MAPEL_PRESETS,
                'defaults' => ['tahun_ajaran_id' => '1', 'kelas_id' => '2', 'jam_pelajaran_id' => '3', 'hari' => '1'],
            ])->render();

            $editHtml = view('admin.pelajaran.jadwalPelajaran.edit', [
                'jadwalPelajaran' => $jadwalMapel,
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas]),
                'jamPelajaranOptions' => new Collection([$jam]),
                'mataPelajaranOptions' => new Collection([$mapel]),
                'guruOptions' => new Collection([$guru]),
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'nonMapelPresets' => JadwalPelajaran::NON_MAPEL_PRESETS,
                'defaults' => ['tahun_ajaran_id' => '', 'kelas_id' => '', 'jam_pelajaran_id' => '', 'hari' => ''],
            ])->render();

            $classPickerHtml = view('admin.pelajaran.jadwalPelajaran.index', [
                'jadwalPelajaran' => new Collection([$jadwalMapel]),
                'summary' => ['total' => 1, 'aktif' => 1, 'nonaktif' => 0, 'per_hari' => [1 => 1, 2 => 0, 3 => 0, 4 => 0, 5 => 0]],
                'filters' => ['tahun_ajaran_id' => '1', 'unit' => '', 'kelas_id' => '', 'hari' => '', 'status' => 'all', 'search' => ''],
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas]),
                'unitOptions' => JamPelajaran::UNIT_OPTIONS,
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'selectedKelas' => null,
                'weeklyMatrix' => null,
            ])->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('Matriks Jadwal Mingguan', $indexHtml);
        $this->assertStringContainsString('Matematika', $indexHtml);
        $this->assertStringContainsString('Istirahat Pertama', $indexHtml);
        $this->assertStringContainsString('Budi Santoso, S.Pd', $indexHtml);
        $this->assertStringContainsString('Isi Slot', $indexHtml);
        $this->assertStringContainsString('jp-matrix-table', $indexHtml);
        $this->assertStringContainsString(route('jadwal-pelajaran.toggle-status', sqidFor('jadwal-pelajaran.toggle-status', 101)), $indexHtml);
        $this->assertStringContainsString(route('jadwal-pelajaran.edit', sqidFor('jadwal-pelajaran.edit', 101)), $indexHtml);
        $this->assertStringContainsString(route('jadwal-pelajaran.destroy', sqidFor('jadwal-pelajaran.destroy', 101)), $indexHtml);
        $this->assertStringContainsString('Pilih kelas untuk menampilkan tampilan grid Senin', $classPickerHtml);
        $this->assertStringContainsString('1A', $classPickerHtml);

        $this->assertStringContainsString(route('jadwal-pelajaran.store'), $createHtml);
        $this->assertStringContainsString('name="akademik_master_tahun_ajaran_id"', $createHtml);
        $this->assertStringContainsString('name="akademik_master_kelas_id"', $createHtml);
        $this->assertStringContainsString('name="akademik_pelajaran_jam_pelajaran_id"', $createHtml);
        $this->assertStringContainsString('name="akademik_pelajaran_mata_pelajaran_id"', $createHtml);
        $this->assertStringContainsString('name="karyawan_nipy"', $createHtml);
        $this->assertStringContainsString('name="hari"', $createHtml);
        $this->assertStringContainsString('Istirahat', $createHtml);

        $this->assertStringContainsString(route('jadwal-pelajaran.update', sqidFor('jadwal-pelajaran.update', 101)), $editHtml);
        $this->assertStringContainsString('R. 1A', $editHtml);
        $this->assertStringContainsString(route('jadwal-pelajaran.index'), view('layouts.sidebar')->render());
    }

    public function test_build_merged_matrix_cells_and_admin_view_merge_identical_consecutive_slots_cleanly(): void
    {
        view()->share('errors', new ViewErrorBag);

        $ta = TahunAjaran::make(['nama_tahun_ajaran' => '2026/2027', 'semester' => '1', 'is_active' => true]);
        $ta->id = 1;

        $kelas = Kelas::make([
            'akademik_master_tahun_ajaran_id' => 1,
            'nama_kelas' => '1A',
            'jenjang_kelas' => 'SD',
            'tingkatan_kelas' => '1',
        ]);
        $kelas->id = 2;

        $jam4 = JamPelajaran::make(['jam_ke' => 4, 'unit' => 'SD', 'jam_mulai' => '08:40:00', 'jam_selesai' => '08:45:00']);
        $jam4->id = 40;
        $jam5 = JamPelajaran::make(['jam_ke' => 5, 'unit' => 'SD', 'jam_mulai' => '08:45:00', 'jam_selesai' => '09:15:00']);
        $jam5->id = 41;
        $jam6 = JamPelajaran::make(['jam_ke' => 6, 'unit' => 'SD', 'jam_mulai' => '09:15:00', 'jam_selesai' => '09:50:00']);
        $jam6->id = 42;
        $jamGap = JamPelajaran::make(['jam_ke' => 7, 'unit' => 'SD', 'jam_mulai' => '10:05:00', 'jam_selesai' => '10:40:00']);
        $jamGap->id = 43;

        $mapelPai = MataPelajaran::make(['singkatan' => 'PAI', 'nama_mata_pelajaran' => 'Pendidikan Agama Islam', 'unit' => 'SD', 'status' => true]);
        $mapelPai->id = 10;
        $mapelMtk = MataPelajaran::make(['singkatan' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'unit' => 'SD', 'status' => true]);
        $mapelMtk->id = 11;

        $guru1 = Karyawan::make(['nipy' => 'NIPY-PAI-1', 'nama_lengkap' => 'Akbar Al Firdaus', 'gelar' => 'M.Pd.']);
        $guru2 = Karyawan::make(['nipy' => 'NIPY-PAI-2', 'nama_lengkap' => 'Budi Santoso', 'gelar' => 'S.Pd.']);

        $makeSlot = static function (int $id, JamPelajaran $jam, int $hari, MataPelajaran $mapel, Karyawan $guru, string $room = 'R. 1A') use ($ta, $kelas): JadwalPelajaran {
            $slot = JadwalPelajaran::make([
                'akademik_master_tahun_ajaran_id' => 1,
                'akademik_master_kelas_id' => 2,
                'akademik_pelajaran_jam_pelajaran_id' => $jam->id,
                'akademik_pelajaran_mata_pelajaran_id' => $mapel->id,
                'karyawan_nipy' => $guru->nipy,
                'hari' => $hari,
                'ruang' => $room,
                'status' => true,
            ]);
            $slot->id = $id;
            $slot->setRelation('tahunAjaran', $ta);
            $slot->setRelation('kelas', $kelas);
            $slot->setRelation('jamPelajaran', $jam);
            $slot->setRelation('mataPelajaran', $mapel);
            $slot->setRelation('guru', $guru);

            return $slot;
        };

        // Senin: Jam 4 + Jam 5 PAI identik (harus gabung), Jam 6 berbeda, Jam 7 jeda istirahat 15 menit (tidak gabung)
        $seninJam4 = $makeSlot(204, $jam4, 1, $mapelPai, $guru1);
        $seninJam5 = $makeSlot(205, $jam5, 1, $mapelPai, $guru1);
        $seninJam6 = $makeSlot(206, $jam6, 1, $mapelMtk, $guru1);
        $seninJam7 = $makeSlot(207, $jamGap, 1, $mapelMtk, $guru1);

        // Selasa: Jam 4 + Jam 5 PAI tetapi beda guru (tidak boleh gabung)
        $selasaJam4 = $makeSlot(214, $jam4, 2, $mapelPai, $guru1);
        $selasaJam5 = $makeSlot(215, $jam5, 2, $mapelPai, $guru2);

        $jamSlots = new Collection([$jam4, $jam5, $jam6, $jamGap]);
        $grid = [
            40 => [1 => $seninJam4, 2 => $selasaJam4],
            41 => [1 => $seninJam5, 2 => $selasaJam5],
            42 => [1 => $seninJam6],
            43 => [1 => $seninJam7],
        ];

        $mergedCells = JadwalPelajaranService::buildMergedMatrixCells($jamSlots, $grid, array_keys(JadwalPelajaran::HARI_OPTIONS));

        $this->assertTrue($mergedCells[40][1]['isMerged']);
        $this->assertSame(2, $mergedCells[40][1]['rowspan']);
        $this->assertSame('08:40 - 09:15', $mergedCells[40][1]['rentangWaktu']);
        $this->assertTrue($mergedCells[41][1]['skip']);
        $this->assertFalse($mergedCells[42][1]['isMerged']);
        $this->assertSame(1, $mergedCells[42][1]['rowspan']);
        $this->assertFalse($mergedCells[43][1]['isMerged']);
        $this->assertFalse($mergedCells[40][2]['isMerged']);
        $this->assertFalse($mergedCells[41][2]['skip']);

        Model::preventLazyLoading(true);
        try {
            $html = view('admin.pelajaran.jadwalPelajaran.index', [
                'jadwalPelajaran' => new Collection([$seninJam4, $seninJam5, $seninJam6, $seninJam7, $selasaJam4, $selasaJam5]),
                'summary' => ['total' => 6, 'aktif' => 6, 'nonaktif' => 0, 'per_hari' => [1 => 4, 2 => 2, 3 => 0, 4 => 0, 5 => 0]],
                'filters' => ['tahun_ajaran_id' => '1', 'unit' => '', 'kelas_id' => '2', 'hari' => '', 'status' => 'all', 'search' => ''],
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas]),
                'unitOptions' => JamPelajaran::UNIT_OPTIONS,
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'selectedKelas' => $kelas,
                'weeklyMatrix' => [
                    'jamSlots' => $jamSlots,
                    'grid' => $grid,
                    'mergedCells' => $mergedCells,
                ],
            ])->render();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertStringContainsString('rowspan="2"', $html);
        $this->assertStringContainsString('08:40 - 09:15 &bull; 2 JP', $html);
        $this->assertStringContainsString(route('jadwal-pelajaran.edit', sqidFor('jadwal-pelajaran.edit', 204)), $html);
        $this->assertStringContainsString(route('jadwal-pelajaran.edit', sqidFor('jadwal-pelajaran.edit', 205)), $html);
        $this->assertStringContainsString('Jam 4', $html);
        $this->assertStringContainsString('Jam 5', $html);
    }

    public function test_teacher_workload_summary_view_pdf_and_excel_export_work_without_lazy_loading(): void
    {
        view()->share('errors', new ViewErrorBag);

        $sekolah = Sekolah::make([
            'nama_yayasan' => 'Yayasan Prima Insani',
            'nama_sekolah' => 'SD Garut Islamic School Prima Insani',
            'kode_unit' => 'SD',
            'jenjang_kelas' => 'SD',
        ]);
        $sekolah->id = 1;

        $ta = TahunAjaran::make([
            'nama_tahun_ajaran' => '2026/2027',
            'semester' => '1',
            'is_active' => true,
        ]);
        $ta->id = 1;

        $kelas1a = Kelas::make(['akademik_master_tahun_ajaran_id' => 1, 'nama_kelas' => '1A', 'jenjang_kelas' => 'SD', 'tingkatan_kelas' => '1']);
        $kelas1a->id = 10;
        $kelas1b = Kelas::make(['akademik_master_tahun_ajaran_id' => 1, 'nama_kelas' => '1B', 'jenjang_kelas' => 'SD', 'tingkatan_kelas' => '1']);
        $kelas1b->id = 11;

        $jam4 = JamPelajaran::make(['unit' => 'SD', 'jam_ke' => 4, 'jam_mulai' => '08:40:00', 'jam_selesai' => '08:45:00']);
        $jam4->id = 40;
        $jam5 = JamPelajaran::make(['unit' => 'SD', 'jam_ke' => 5, 'jam_mulai' => '08:45:00', 'jam_selesai' => '09:15:00']);
        $jam5->id = 41;
        $jam6 = JamPelajaran::make(['unit' => 'SD', 'jam_ke' => 6, 'jam_mulai' => '09:15:00', 'jam_selesai' => '09:45:00']);
        $jam6->id = 42;

        $pai = MataPelajaran::make(['singkatan' => 'PAI', 'nama_mata_pelajaran' => 'Pendidikan Agama Islam', 'unit' => 'SD', 'status' => true]);
        $pai->id = 50;
        $mtk = MataPelajaran::make(['singkatan' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'unit' => 'SD', 'status' => true]);
        $mtk->id = 51;

        $guru1 = Karyawan::make(['nipy' => '1110', 'nama_lengkap' => 'Nurwidya Yuliastini', 'gelar' => '']);
        $guru2 = Karyawan::make(['nipy' => '1111', 'nama_lengkap' => 'Budi Santoso', 'gelar' => 'S.Pd']);

        $makeSlot = static function (int $id, Kelas $kls, JamPelajaran $jm, int $hari, ?MataPelajaran $mp, ?Karyawan $gr, bool $status = true) use ($ta): JadwalPelajaran {
            $slot = JadwalPelajaran::make([
                'akademik_master_tahun_ajaran_id' => $ta->id,
                'akademik_master_kelas_id' => $kls->id,
                'akademik_pelajaran_jam_pelajaran_id' => $jm->id,
                'akademik_pelajaran_mata_pelajaran_id' => $mp?->id,
                'karyawan_nipy' => $gr?->nipy,
                'hari' => $hari,
                'status' => $status,
                'keterangan' => $mp ? null : 'Istirahat',
            ]);
            $slot->id = $id;
            $slot->setRelation('tahunAjaran', $ta);
            $slot->setRelation('kelas', $kls);
            $slot->setRelation('jamPelajaran', $jm);
            $slot->setRelation('mataPelajaran', $mp);
            $slot->setRelation('guru', $gr);

            return $slot;
        };

        // Guru 1110: Senin 1A Jam 4+5 PAI (1 Mengajar, 2 JP) + Selasa 1B Jam 6 MTK (1 Mengajar, 1 JP) => 2 Mengajar, 3 JP, 2 Kelas, 2 Hari
        $s1 = $makeSlot(301, $kelas1a, $jam4, 1, $pai, $guru1);
        $s2 = $makeSlot(302, $kelas1a, $jam5, 1, $pai, $guru1);
        $s3 = $makeSlot(303, $kelas1b, $jam6, 2, $mtk, $guru1);
        // Guru 1111: Senin 1B Jam 4 MTK => 1 Mengajar, 1 JP, 1 Kelas, 1 Hari
        $s4 = $makeSlot(304, $kelas1b, $jam4, 1, $mtk, $guru2);
        // Nonaktif & tanpa guru harus diabaikan
        $sInactive = $makeSlot(305, $kelas1a, $jam6, 1, $mtk, $guru2, false);
        $sNoTeacher = $makeSlot(306, $kelas1a, $jam5, 2, null, null, true);

        $slots = new Collection([$s1, $s2, $s3, $s4, $sInactive, $sNoTeacher]);

        Model::preventLazyLoading(true);
        try {
            $workload = JadwalPelajaranService::summarizeTeacherWorkload($slots);

            $this->assertSame(2, $workload['totals']['guru']);
            $this->assertSame(3, $workload['totals']['mengajar']);
            $this->assertSame(4, $workload['totals']['jp']);
            $this->assertSame(2, $workload['totals']['kelas']);
            $this->assertSame(2, $workload['totals']['hari']);

            $row1 = $workload['rows']->firstWhere('nipy', '1110');
            $this->assertSame(2, $row1['mengajar_count']);
            $this->assertSame(3, $row1['jp_count']);
            $this->assertSame(2, $row1['kelas_count']);
            $this->assertSame(['1A', '1B'], $row1['kelas_names']);
            $this->assertSame(2, $row1['hari_count']);
            $this->assertSame(['Senin', 'Selasa'], $row1['hari_names']);

            $row2 = $workload['rows']->firstWhere('nipy', '1111');
            $this->assertSame(1, $row2['mengajar_count']);
            $this->assertSame(1, $row2['jp_count']);
            $this->assertSame(1, $row2['kelas_count']);

            $filters = ['tahun_ajaran_id' => '1', 'unit' => 'SD', 'kelas_id' => '', 'hari' => '', 'status' => 'all', 'search' => ''];
            $payload = [
                'jadwalPelajaran' => $slots,
                'summary' => ['total' => 6, 'aktif' => 5, 'nonaktif' => 1, 'per_hari' => [1 => 4, 2 => 2, 3 => 0, 4 => 0, 5 => 0]],
                'teacherWorkload' => $workload,
                'filters' => $filters,
                'tahunAjaranOptions' => new Collection([$ta]),
                'kelasOptions' => new Collection([$kelas1a, $kelas1b]),
                'unitOptions' => JamPelajaran::UNIT_OPTIONS,
                'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
                'selectedKelas' => null,
                'weeklyMatrix' => null,
                'selectedTahunAjaran' => $ta,
                'sekolah' => $sekolah,
                'kelas' => null,
                'logoDataUri' => null,
                'printedAt' => '22 Desember 2026 07:05',
                'printedBy' => 'Super Admin',
            ];

            $indexHtml = view('admin.pelajaran.jadwalPelajaran.index', $payload)->render();
            $this->assertStringContainsString('id="jpTabBtnJadwal"', $indexHtml);
            $this->assertStringContainsString('id="jpTabBtnRekap"', $indexHtml);
            $this->assertStringContainsString('id="jpPaneJadwal"', $indexHtml);
            $this->assertStringContainsString('id="jpPaneRekap"', $indexHtml);
            $this->assertStringContainsString('Jadwal &amp; Daftar Slot', $indexHtml);
            $this->assertStringContainsString('Rekap Beban Mengajar Guru (Per Minggu)', $indexHtml);
            $this->assertStringContainsString('Nurwidya Yuliastini', $indexHtml);
            $this->assertStringContainsString('1110', $indexHtml);
            $this->assertStringContainsString(route('jadwal-pelajaran.export-guru-pdf'), $indexHtml);
            $this->assertStringContainsString(route('jadwal-pelajaran.export-guru-excel'), $indexHtml);
            $this->assertStringNotContainsString('Asistensi', $indexHtml);

            $rekapTabHtml = view('admin.pelajaran.jadwalPelajaran.index', [...$payload, 'tab' => 'rekap'])->render();
            $this->assertStringContainsString('value="rekap"', $rekapTabHtml);
            $this->assertStringContainsString('id="jpPaneJadwal" role="tabpanel" aria-labelledby="jpTabBtnJadwal"'."\n            ".'class="jp-tab-pane is-hidden"', $rekapTabHtml);
            $this->assertStringContainsString('id="jpPaneRekap" role="tabpanel" aria-labelledby="jpTabBtnRekap"'."\n            ".'class="jp-tab-pane "', $rekapTabHtml);

            $pdfHtml = view('pdf.pelajaran.jadwal-guru-rekap', $payload)->render();
            $this->assertStringContainsString('Rekap Beban Mengajar Guru (Jadwal Pelajaran)', $pdfHtml);
            $this->assertStringContainsString('01 Juli 2026 - 31 Desember 2026', $pdfHtml);
            $this->assertStringContainsString('Nurwidya Yuliastini', $pdfHtml);
            $this->assertStringContainsString('Total Keseluruhan (2 Guru)', $pdfHtml);

            $export = new JadwalGuruWorkloadExport($payload);
            $sheets = $export->sheets();
            $this->assertCount(2, $sheets);
            $this->assertSame('Beban Mengajar Guru', $sheets[0]->title());
            $this->assertSame('Rincian Slot Aktif', $sheets[1]->title());
            $sheet1Array = $sheets[0]->array();
            $this->assertSame(['No', 'NIPY', 'Nama Guru', 'Mengajar', 'JP', 'Kelas', 'Hari', 'Daftar Kelas', 'Daftar Hari'], $sheet1Array[4]);
            $this->assertSame('TOTAL', end($sheet1Array)[0]);
            $this->assertSame(4, end($sheet1Array)[4]);
            $this->assertCount(9, $sheets[1]->array()); // 5 heading/meta/header rows + 4 active slots w/ teacher
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertNotEmpty(route('jadwal-pelajaran.export-guru-excel'));
        $this->assertNotEmpty(route('jadwal-pelajaran.export-guru-pdf'));
    }
}
