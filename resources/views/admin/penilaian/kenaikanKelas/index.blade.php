@extends('layouts.appui')

@section('title')
    <title>Keputusan Kenaikan Kelas / Kelulusan - PION Yayasan Prima Insani</title>
@endsection

@push('css')
    <style>
        .kk-filter-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.85rem;
            align-items: end;
        }

        @media (min-width: 768px) {
            .kk-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .kk-kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 992px) {
            .kk-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .kk-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 0.85rem 1rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .kk-kpi-label {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .kk-kpi-value {
            font-size: 1.35rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
            margin-top: 0.2rem;
            font-variant-numeric: tabular-nums;
        }

        .kk-kpi-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
    </style>
@endpush

@section('content')
    @php
        $isAdminMode = (bool) ($isAdminMode ?? true);
        $routePrefix = $routePrefix ?? 'penilaian-kenaikan-kelas';
        $tahunAjaranOptions = $tahunAjaranOptions ?? collect();
        $kelasOptions = $kelasOptions ?? collect();
        $selectedTahunAjaran = $selectedTahunAjaran ?? null;
        $selectedTahunAjaranId = $selectedTahunAjaranId ?? null;
        $selectedKelas = $selectedKelas ?? null;
        $isSemesterDua = (bool) ($isSemesterDua ?? false);
        $isFinalGrade = (bool) ($isFinalGrade ?? false);
        $statusOptions = $statusOptions ?? \App\Models\Admin\Penilaian\KeputusanKenaikanKelas::allowedStatusesForKelas($selectedKelas);
        $defaultStatus = $defaultStatus ?? ($isFinalGrade ? \App\Models\Admin\Penilaian\KeputusanKenaikanKelas::STATUS_LULUS : \App\Models\Admin\Penilaian\KeputusanKenaikanKelas::STATUS_NAIK);
        $suggestedTarget = $suggestedTarget ?? '';
        $students = $students ?? collect();
        $decisionsByAnggota = $decisionsByAnggota ?? [];
        $rekapSummaryByAnggota = $rekapSummaryByAnggota ?? [];
        $presensiByAnggota = $presensiByAnggota ?? [];
        $stats = $stats ?? ['total' => 0, 'decided' => 0, 'pending' => 0, 'positive' => 0, 'retained' => 0];
        $peranDiKelas = $peranDiKelas ?? null;

        $selectedKelasUnitLabel = $selectedKelas
            ? ($selectedKelas->relationLoaded('sekolah') && $selectedKelas->sekolah
                ? trim((string) ($selectedKelas->sekolah->kode_unit ?: $selectedKelas->jenjang_kelas))
                : strtoupper(trim((string) $selectedKelas->jenjang_kelas)))
            : '';

        $targetSuggestionsByStatus = [];
        if ($selectedKelas) {
            foreach (array_keys($statusOptions) as $stCode) {
                $targetSuggestionsByStatus[$stCode] = \App\Models\Admin\Penilaian\KeputusanKenaikanKelas::suggestTargetTingkat($selectedKelas, $stCode);
            }
        }
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-medal" style="color: white;"></i>
                    </div>
                    <div>
                        Keputusan {{ $isFinalGrade ? 'Kelulusan' : 'Kenaikan Kelas' }}
                        @if ($peranDiKelas)
                            <span class="badge badge-warning text-dark ml-1 align-middle" style="font-size: 0.7rem;">{{ $peranDiKelas }}</span>
                        @endif
                        <div class="page-title-subheading">
                            Penetapan status {{ $isFinalGrade ? 'kelulusan siswa tingkat akhir' : 'kenaikan kelas siswa' }} khusus pada <strong>Semester 2</strong> sebagai bagian resmi dokumen Rapor Semester 2.
                        </div>
                    </div>
                </div>

                @if ($selectedKelas && $isAdminMode)
                    <div class="page-title-actions d-flex flex-wrap gap-2">
                        <a href="{{ route('penilaian-rapor.index', \App\Support\Sqid::encodeQueryParams(array_filter(['tahun_ajaran_id' => $selectedTahunAjaranId, 'kelas_id' => $selectedKelas->id, 'periode' => 'semester']))) }}"
                            class="btn btn-light border shadow-sm font-weight-semibold" style="border-radius: 9px;">
                            <i class="fa fa-file-pdf text-primary mr-1"></i> Cetak Rapor PDF
                        </a>
                    </div>
                @elseif ($selectedKelas)
                    <div class="page-title-actions d-flex flex-wrap gap-2">
                        <a href="{{ route('wali-kelas.perkembangan-siswa.index', \App\Support\Sqid::encodeQueryParams(array_filter(['kelas_id' => $selectedKelas->id, 'periode' => 'semester']))) }}"
                            class="btn btn-light border shadow-sm font-weight-semibold" style="border-radius: 9px;">
                            <i class="fa fa-chart-line text-primary mr-1"></i> Perkembangan Siswa
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <!-- FILTER KONTEKS -->
        <div class="filter-card">
            <div class="filter-card-header">
                <div class="filter-card-title">
                    <span class="filter-card-icon"><i class="fa fa-sliders-h"></i></span>
                    <span>Filter Konteks Kelas (Semester 2)</span>
                    @if ($selectedKelasUnitLabel !== '')
                        <span class="badge badge-primary">{{ $selectedKelasUnitLabel }}</span>
                    @endif
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    @if ($selectedTahunAjaran)
                        <span class="filter-count-pill">
                            <i class="fa fa-calendar-alt text-primary"></i>
                            {{ $selectedTahunAjaran->full_label }}
                            <span class="badge {{ $isSemesterDua ? 'badge-success' : 'badge-warning text-dark' }}">
                                {{ $isSemesterDua ? 'Semester 2' : 'Semester '.strtoupper((string) $selectedTahunAjaran->semester) }}
                            </span>
                        </span>
                    @endif
                </div>
            </div>
            <div class="filter-card-body">
                <form method="GET" action="{{ route($routePrefix.'.index') }}" class="kk-filter-grid">
                    @if ($isAdminMode)
                        <div>
                            <label for="kk_ta" class="filter-label">Tahun Ajaran / Semester</label>
                            <select name="tahun_ajaran_id" id="kk_ta" class="filter-control"
                                onchange="var k=document.getElementById('kk_kelas'); if(k){k.disabled=true;} this.form.submit()">
                                @forelse ($tahunAjaranOptions as $ta)
                                    <option value="{{ $ta->sqid }}" @selected((int) $selectedTahunAjaranId === (int) $ta->id)>
                                        {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                    </option>
                                @empty
                                    <option value="">Belum ada tahun ajaran</option>
                                @endforelse
                            </select>
                        </div>
                    @endif

                    <div>
                        <label for="kk_kelas" class="filter-label">Kelas / Rombel</label>
                        <select name="kelas_id" id="kk_kelas" class="filter-control" onchange="this.form.submit()">
                            @forelse ($kelasOptions as $kls)
                                @php
                                    $klsUnitTag = $kls->relationLoaded('sekolah') && $kls->sekolah
                                        ? trim((string) ($kls->sekolah->kode_unit ?: $kls->jenjang_kelas))
                                        : strtoupper(trim((string) $kls->jenjang_kelas));
                                @endphp
                                <option value="{{ $kls->sqid }}" @selected($selectedKelas && (int) $selectedKelas->id === (int) $kls->id)>
                                    [{{ $klsUnitTag }}] {{ $kls->nama_kelas }}@if (! empty($kls->tingkatan_kelas)) (Tingkat {{ $kls->tingkatan_kelas }})@endif
                                </option>
                            @empty
                                <option value="">Belum ada kelas tersedia</option>
                            @endforelse
                        </select>
                    </div>
                </form>
            </div>
        </div>

        @if (! $selectedKelas)
            <div class="main-card card shadow-sm border-0" style="border-radius: 14px;">
                <div class="card-body py-4 text-center">
                    <div class="font-weight-bold text-dark">Belum ada data kelas yang dapat dipilih</div>
                    <div class="small text-muted mt-1">Pilih Tahun Ajaran lain atau pastikan rombongan belajar sudah tersedia.</div>
                </div>
            </div>
        @elseif (! $isSemesterDua)
            <!-- GUARD KHUSUS SEMESTER 2 -->
            <div class="main-card card mb-3 shadow-sm border-0" style="border-radius: 14px; border: 1px solid #fde68a !important; background: #fffbeb;">
                <div class="card-body py-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="d-flex align-items-start gap-3">
                        <div class="d-inline-flex align-items-center justify-content-center flex-shrink-0"
                            style="width: 44px; height: 44px; border-radius: 12px; background: #fef3c7; color: #b45309;">
                            <i class="fa fa-calendar-times"></i>
                        </div>
                        <div>
                            <h6 class="font-weight-bold text-dark mb-1">
                                Pengisian Keputusan Kenaikan Kelas Hanya Aktif pada Semester 2
                            </h6>
                            <div class="small text-muted">
                                Tahun Ajaran yang sedang dipilih adalah <strong>{{ $selectedTahunAjaran?->full_label ?? '-' }}</strong>.
                                Silakan beralih ke Tahun Ajaran <strong>Semester 2</strong> untuk menetapkan kenaikan kelas atau kelulusan siswa kelas <strong>{{ $selectedKelas->nama_kelas }}</strong>.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @else
            <!-- KPI RINGKAS -->
            <div class="kk-kpi-grid">
                <div class="kk-kpi-card">
                    <div>
                        <div class="kk-kpi-label">Total Siswa</div>
                        <div class="kk-kpi-value">{{ $stats['total'] }}</div>
                    </div>
                    <span class="kk-kpi-icon" style="background: #eff6ff; color: #2563eb;"><i class="fa fa-users"></i></span>
                </div>
                <div class="kk-kpi-card">
                    <div>
                        <div class="kk-kpi-label">Sudah Ditetapkan</div>
                        <div class="kk-kpi-value" style="color: #047857;">{{ $stats['decided'] }}</div>
                    </div>
                    <span class="kk-kpi-icon" style="background: #ecfdf5; color: #059669;"><i class="fa fa-check-circle"></i></span>
                </div>
                <div class="kk-kpi-card">
                    <div>
                        <div class="kk-kpi-label">{{ $isFinalGrade ? 'Lulus' : 'Naik Kelas' }}</div>
                        <div class="kk-kpi-value" style="color: #ea580c;">{{ $stats['positive'] }}</div>
                    </div>
                    <span class="kk-kpi-icon" style="background: #fff7ed; color: #ea580c;"><i class="fa fa-level-up-alt"></i></span>
                </div>
                <div class="kk-kpi-card">
                    <div>
                        <div class="kk-kpi-label">{{ $isFinalGrade ? 'Tidak Lulus' : 'Tinggal Kelas' }}</div>
                        <div class="kk-kpi-value" style="color: #b91c1c;">{{ $stats['retained'] }}</div>
                    </div>
                    <span class="kk-kpi-icon" style="background: #fef2f2; color: #dc2626;"><i class="fa fa-exclamation-circle"></i></span>
                </div>
            </div>

            <!-- FORM BATCH KEPUTUSAN -->
            <form method="POST" action="{{ route($routePrefix.'.store') }}" id="kenaikanKelasForm">
                @csrf
                <input type="hidden" name="kelas_id" value="{{ $selectedKelas->sqid }}">
                @if ($isAdminMode && $selectedTahunAjaran)
                    <input type="hidden" name="tahun_ajaran_id" value="{{ $selectedTahunAjaran->sqid }}">
                @endif

                <div class="main-card card mb-3 shadow-sm border-0" style="border-radius: 14px; overflow: hidden;">
                    <div class="card-header bg-white py-3 d-flex flex-wrap align-items-center justify-content-between gap-2" style="border-bottom: 1px solid #f1f5f9;">
                        <div>
                            <h6 class="font-weight-bold text-dark mb-0">
                                Daftar Keputusan Siswa — Kelas {{ $selectedKelas->nama_kelas }}
                            </h6>
                            <div class="small text-muted">
                                Wali Kelas: <strong>{{ $selectedKelas->waliKelas?->nama_gelar ?? ($selectedKelas->karyawan_nipy ?: '-') }}</strong>
                                &bull; {{ $isFinalGrade ? 'Mode Kelulusan Tingkat Akhir' : 'Mode Kenaikan Tingkat' }}
                            </div>
                        </div>

                        @if ($students->isNotEmpty())
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <button type="button" id="btnSetAllPositive"
                                    class="btn btn-sm btn-outline-primary font-weight-semibold"
                                    style="border-radius: 8px;"
                                    data-status="{{ $defaultStatus }}"
                                    data-target="{{ $suggestedTarget }}">
                                    <i class="fa fa-check-double mr-1"></i>
                                    {{ $isFinalGrade ? 'Tetapkan Semua Lulus' : 'Tetapkan Semua Naik Kelas' }}
                                </button>
                                <button type="submit" class="btn btn-sm text-white font-weight-bold shadow-sm px-3"
                                    style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%); border-radius: 8px;">
                                    <i class="fa fa-save mr-1"></i> Simpan Keputusan
                                </button>
                            </div>
                        @endif
                    </div>

                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="mb-0 table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th style="width: 5%;">No</th>
                                        <th style="width: 24%;">Nama Siswa</th>
                                        <th style="width: 21%;">Ringkasan Nilai &amp; Presensi</th>
                                        <th style="width: 20%;">Status Keputusan</th>
                                        <th style="width: 15%;">Kelas Tujuan / Ket.</th>
                                        <th style="width: 15%;">Catatan Opsional</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($students as $anggota)
                                        @php
                                            $siswa = $anggota->siswa;
                                            $decision = $decisionsByAnggota[$anggota->id] ?? null;
                                            $rekap = $rekapSummaryByAnggota[$anggota->id] ?? null;
                                            $presensi = $presensiByAnggota[$anggota->id] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                                            $currentStatus = old("status_keputusan.{$anggota->sqid}", $decision?->status_keputusan ?? '');
                                            $currentTarget = old("target_tingkat_kelas.{$anggota->sqid}", $decision?->target_tingkat_kelas ?? '');
                                            $currentCatatan = old("catatan_keputusan.{$anggota->sqid}", $decision?->catatan_keputusan ?? '');
                                        @endphp
                                        <tr class="js-kk-row">
                                            <td>{{ $loop->iteration }}</td>
                                            <td>
                                                <div class="font-weight-bold text-dark">
                                                    {{ $siswa?->nama_lengkap ?? $anggota->siswa_nis }}
                                                </div>
                                                <div class="small text-muted">
                                                    NIS: {{ $anggota->siswa_nis }}@if ($siswa?->nisn) &bull; NISN: {{ $siswa->nisn }}@endif
                                                </div>
                                            </td>
                                            <td class="small">
                                                @if ($rekap)
                                                    <div>
                                                        Rata-rata: <strong>{{ $rekap['rata_rapor'] ?? '-' }}</strong>
                                                        <span class="text-muted">({{ $rekap['mapel_count'] }} mapel)</span>
                                                    </div>
                                                    @if ($rekap['belum_tuntas'] > 0)
                                                        <div class="text-danger font-weight-semibold">
                                                            {{ $rekap['belum_tuntas'] }} mapel belum tuntas KKM
                                                        </div>
                                                    @else
                                                        <div class="text-success font-weight-semibold">Semua mapel tuntas</div>
                                                    @endif
                                                @endif
                                                <div class="text-muted">
                                                    S: {{ $presensi['sakit'] }} &bull; I: {{ $presensi['izin'] }} &bull; A: {{ $presensi['alpa'] }}
                                                </div>
                                            </td>
                                            <td>
                                                <select name="status_keputusan[{{ $anggota->sqid }}]"
                                                    class="form-control form-control-sm js-kk-status"
                                                    data-default-targets='@json($targetSuggestionsByStatus)'>
                                                    <option value="">-- Belum Ditetapkan --</option>
                                                    @foreach ($statusOptions as $stCode => $stLabel)
                                                        <option value="{{ $stCode }}" @selected($currentStatus === $stCode)>
                                                            {{ $stLabel }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if ($decision && $decision->updated_by_name)
                                                    <div class="text-muted mt-1" style="font-size: 11px;">
                                                        Oleh: {{ $decision->updated_by_name }} ({{ $decision->updated_by_role_label ?? '-' }})
                                                    </div>
                                                @endif
                                            </td>
                                            <td>
                                                <input type="text"
                                                    name="target_tingkat_kelas[{{ $anggota->sqid }}]"
                                                    value="{{ $currentTarget }}"
                                                    maxlength="100"
                                                    placeholder="{{ $suggestedTarget }}"
                                                    class="form-control form-control-sm js-kk-target">
                                            </td>
                                            <td>
                                                <input type="text"
                                                    name="catatan_keputusan[{{ $anggota->sqid }}]"
                                                    value="{{ $currentCatatan }}"
                                                    maxlength="1000"
                                                    placeholder="Catatan rapat..."
                                                    class="form-control form-control-sm">
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">
                                                Belum ada siswa terdaftar di kelas {{ $selectedKelas->nama_kelas }}.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if ($students->isNotEmpty())
                        <div class="card-footer bg-white py-3 d-flex justify-content-end" style="border-top: 1px solid #f1f5f9;">
                            <button type="submit" class="btn text-white font-weight-bold shadow-sm px-4"
                                style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%); border-radius: 9px;">
                                <i class="fa fa-save mr-1"></i> Simpan Keputusan Kelas {{ $selectedKelas->nama_kelas }}
                            </button>
                        </div>
                    @endif
                </div>
            </form>
        @endif
    </div>
@endsection

@push('js')
    <script>
        (function () {
            const btnAll = document.getElementById('btnSetAllPositive');
            const rows = document.querySelectorAll('.js-kk-row');

            rows.forEach(function (row) {
                const select = row.querySelector('.js-kk-status');
                const targetInput = row.querySelector('.js-kk-target');
                if (!select || !targetInput) {
                    return;
                }

                select.addEventListener('change', function () {
                    let suggestions = {};
                    try {
                        suggestions = JSON.parse(select.dataset.defaultTargets || '{}');
                    } catch (e) {
                        suggestions = {};
                    }
                    const nextStatus = select.value;
                    if (!nextStatus) {
                        targetInput.value = '';
                        return;
                    }
                    if (!targetInput.value.trim() || Object.values(suggestions).includes(targetInput.value.trim())) {
                        targetInput.value = suggestions[nextStatus] || '';
                    }
                });
            });

            if (btnAll) {
                btnAll.addEventListener('click', function () {
                    const statusVal = btnAll.dataset.status || '';
                    const targetVal = btnAll.dataset.target || '';
                    rows.forEach(function (row) {
                        const select = row.querySelector('.js-kk-status');
                        const targetInput = row.querySelector('.js-kk-target');
                        if (select && !select.value) {
                            select.value = statusVal;
                            if (targetInput && !targetInput.value.trim()) {
                                targetInput.value = targetVal;
                            }
                        }
                    });
                });
            }
        })();
    </script>
@endpush

