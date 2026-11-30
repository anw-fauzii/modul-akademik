@extends('layouts.appui')

@section('title')
    <title>Cetak PDF Rapor (Identitas &amp; Nilai)</title>
@endsection

@push('css')
    <style>
        .rp-filter-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.85rem;
            align-items: end;
        }

        @media (min-width: 640px) {
            .rp-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .rp-filter-field--periode {
                grid-column: 1 / -1;
            }
        }

        @media (min-width: 1024px) {
            .rp-filter-grid {
                grid-template-columns: minmax(0, 1.15fr) minmax(0, 1.3fr) auto;
            }

            .rp-filter-field--periode {
                grid-column: auto;
            }
        }

        .rp-periode-tabs {
            display: flex;
            align-items: center;
            width: 100%;
            height: 2.5rem;
            min-height: 2.5rem;
            padding: 0.22rem;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 0.625rem;
            gap: 0.22rem;
            box-sizing: border-box;
        }

        .rp-periode-tab {
            flex: 1 1 0;
            height: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.38rem;
            padding: 0 0.85rem;
            border-radius: 0.45rem;
            border: 0;
            background: transparent;
            font-size: 0.8rem;
            font-weight: 600;
            color: #475569;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .rp-periode-tab:hover {
            color: #0f172a;
            background: rgba(255, 255, 255, 0.55);
        }

        .rp-periode-tab.is-active {
            background: #ffffff;
            color: #c2410c;
            font-weight: 700;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
        }
    </style>
@endpush

@section('content')
    @php
        $tahunAjaranOptions = $tahunAjaranOptions ?? collect();
        $kelasOptions = $kelasOptions ?? collect();
        $selectedTahunAjaranId = $selectedTahunAjaranId ?? null;
        $selectedKelas = $selectedKelas ?? null;
        $periodeOptions = $periodeOptions ?? \App\Models\Admin\Penilaian\PeriodeTp::PERIODE_OPTIONS;
        $periode = $periode ?? \App\Models\Admin\Penilaian\PeriodeTp::PERIODE_MID;
        $students = $students ?? collect();
        $rekapCountByAnggota = $rekapCountByAnggota ?? [];
        $ekskulCountByAnggota = $ekskulCountByAnggota ?? [];
        $t2qCountByAnggota = $t2qCountByAnggota ?? [];
        $catatanCountByAnggota = $catatanCountByAnggota ?? [];
        $presensiByAnggota = $presensiByAnggota ?? [];
        $totalSdMapels = $totalSdMapels ?? 0;
        $isSd = $isSd ?? false;
        $readiness = $readiness ?? null;
        $canPrintNilai = $readiness === null || (bool) ($readiness['is_ready'] ?? false);
        $pendingCountRapor = (int) ($readiness['pending_count'] ?? 0);
        $selectedKelasUnitLabel = $selectedKelas
            ? ($selectedKelas->relationLoaded('sekolah') && $selectedKelas->sekolah
                ? trim((string) ($selectedKelas->sekolah->kode_unit ?: $selectedKelas->jenjang_kelas))
                : strtoupper(trim((string) $selectedKelas->jenjang_kelas)))
            : '';
        $hasCustomFilter = request()->filled('tahun_ajaran_id')
            || request()->filled('kelas_id')
            || $periode !== \App\Models\Admin\Penilaian\PeriodeTp::PERIODE_MID;
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-print" style="color: white;"></i>
                    </div>
                    <div>
                        Cetak PDF Rapor Hasil Pembelajaran
                        <div class="page-title-subheading">
                            Cetak dokumen <strong>Identitas Sekolah &amp; Siswa</strong> serta <strong>Nilai Hasil Belajar</strong> secara terpisah (per siswa atau massal 1 kelas).
                        </div>
                    </div>
                </div>

                @if ($selectedKelas && $students->isNotEmpty())
                    <div class="page-title-actions d-flex flex-wrap" style="gap: 0.5rem;">
                        <a href="{{ route('penilaian-rapor.identitas.kelas', $selectedKelas) }}" target="_blank"
                            class="btn btn-light border shadow-sm font-weight-semibold"
                            style="border-radius: 9px; color: #1e293b;">
                            <i class="fa fa-id-card text-primary mr-1"></i> Cetak Identitas (1 Kelas)
                        </a>
                        @if ($isSd)
                            @if ($canPrintNilai)
                                <a href="{{ route('penilaian-rapor.nilai.kelas', ['kelas' => $selectedKelas, 'periode' => $periode]) }}" target="_blank"
                                    class="btn text-white shadow-sm font-weight-bold"
                                    style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 9px;">
                                    <i class="fa fa-file-pdf mr-1"></i> Cetak Nilai Rapor (1 Kelas)
                                </a>
                            @else
                                <button type="button"
                                    class="btn btn-secondary shadow-sm font-weight-bold"
                                    style="border-radius: 9px; opacity: 0.85;"
                                    onclick="if (window.toastr) { window.toastr.error('Cetak Nilai Rapor diblokir: masih ada {{ $pendingCountRapor }} komponen belum Final pada periode ini.', 'Cetak Diblokir'); }"
                                    title="Diblokir: masih ada {{ $pendingCountRapor }} komponen belum Final pada periode ini.">
                                    <i class="fa fa-lock mr-1"></i> Cetak Nilai Rapor ({{ $pendingCountRapor }} Belum Final)
                                </button>
                            @endif
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <!-- FILTER KONTEKS -->
        <div class="filter-card">
            <div class="filter-card-header">
                <div class="filter-card-title">
                    <span class="filter-card-icon"><i class="fa fa-sliders-h"></i></span>
                    <span>Filter Konteks Cetak Rapor</span>
                    @if ($selectedKelas)
                        <span class="badge {{ $isSd ? 'badge-primary' : 'badge-info' }}">
                            {{ $selectedKelasUnitLabel }}
                        </span>
                    @endif
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="filter-count-pill">
                        @if ($selectedKelas)
                            <i class="fa fa-users text-primary"></i>
                            Kelas <strong>{{ $selectedKelas->nama_kelas }}</strong> &bull;
                            <strong>{{ $students->count() }}</strong> Siswa
                        @else
                            <i class="fa fa-info-circle text-muted"></i>
                            Belum ada kelas terpilih
                        @endif
                    </span>
                    @if ($hasCustomFilter)
                        <a href="{{ route('penilaian-rapor.index') }}"
                            class="filter-btn filter-btn-secondary"
                            style="height: 1.9rem; min-height: 1.9rem; padding: 0 0.7rem; font-size: 0.75rem;">
                            <i class="fa fa-undo"></i> Reset
                        </a>
                    @endif
                </div>
            </div>
            <div class="filter-card-body">
                <form method="GET" action="{{ route('penilaian-rapor.index') }}" id="raporContextFilterForm"
                    class="rp-filter-grid">
                    <input type="hidden" name="periode" id="rapor_periode" value="{{ $periode }}">

                    <div>
                        <label for="rapor_ta" class="filter-label">Tahun Ajaran / Semester</label>
                        <select name="tahun_ajaran_id" id="rapor_ta" class="filter-control"
                            onchange="var k=document.getElementById('rapor_kelas'); if(k){k.disabled=true;} this.form.submit()">
                            @forelse ($tahunAjaranOptions as $ta)
                                <option value="{{ $ta->sqid }}" @selected((int) $selectedTahunAjaranId === (int) $ta->id)>
                                    {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                </option>
                            @empty
                                <option value="">Belum ada tahun ajaran</option>
                            @endforelse
                        </select>
                    </div>

                    <div>
                        <label for="rapor_kelas" class="filter-label">Kelas / Unit</label>
                        <select name="kelas_id" id="rapor_kelas" class="filter-control" onchange="this.form.submit()">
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
                                <option value="">Belum ada kelas di TA ini</option>
                            @endforelse
                        </select>
                    </div>

                    <div class="rp-filter-field--periode">
                        <span class="filter-label">Periode Nilai Rapor</span>
                        <div class="rp-periode-tabs" role="group" aria-label="Periode Nilai Rapor">
                            @foreach ($periodeOptions as $kode => $label)
                                @php
                                    $isActivePeriode = $periode === $kode;
                                @endphp
                                <button type="button"
                                    class="rp-periode-tab {{ $isActivePeriode ? 'is-active' : '' }}"
                                    aria-pressed="{{ $isActivePeriode ? 'true' : 'false' }}"
                                    onclick="var p=document.getElementById('rapor_periode'); if(p){p.value='{{ $kode }}';} this.form.submit();">
                                    <i class="fa {{ $kode === 'mid' ? 'fa-clock' : 'fa-calendar-check' }}"
                                        style="font-size: 0.72rem; opacity: {{ $isActivePeriode ? '1' : '0.65' }};"></i>
                                    <span>{{ $label }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if ($selectedKelas)
            @if ($isSd && $readiness !== null)
                @include('admin.penilaian.partials._rapor_readiness_panel', [
                    'readiness' => $readiness,
                    'routePrefix' => 'penilaian-finalisasi',
                    'periode' => $periode,
                ])
            @endif

            <!-- STATUS KELENGKAPAN MASTER DATA (SEKOLAH & TITIMANGSA) -->
            <div class="row mb-3">
                <div class="col-md-6 mb-2 mb-md-0">
                    <div class="card border shadow-sm h-100" style="border-radius: 12px;">
                        <div class="card-body py-3 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="small text-muted font-weight-bold text-uppercase">Identitas Sekolah ({{ strtoupper((string) $selectedKelas->jenjang_kelas) }})</div>
                                @if ($sekolah)
                                    <div class="font-weight-bold text-dark mt-1">{{ $sekolah->nama_sekolah }}</div>
                                    <div class="small text-muted">NPSN: {{ $sekolah->npsn ?: '-' }}</div>
                                @else
                                    <div class="text-danger small font-weight-bold mt-1">
                                        Belum diatur untuk jenjang {{ strtoupper((string) $selectedKelas->jenjang_kelas) }}
                                    </div>
                                @endif
                            </div>
                            <a href="{{ $sekolah ? route('sekolah.edit', $sekolah) : route('sekolah.create') }}"
                                class="btn btn-sm btn-outline-primary font-weight-semibold" style="border-radius: 8px;">
                                {{ $sekolah ? 'Ubah' : 'Atur Sekolah' }}
                            </a>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card border shadow-sm h-100" style="border-radius: 12px;">
                        <div class="card-body py-3 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="small text-muted font-weight-bold text-uppercase">
                                    Titimangsa &amp; Kepsek ({{ $periodeOptions[$periode] ?? $periode }})
                                </div>
                                @if ($titimangsa)
                                    <div class="font-weight-bold text-dark mt-1">{{ $titimangsa->titimangsa_label }}</div>
                                    <div class="small text-muted">
                                        {{ $titimangsa->kepala_sekolah_nama_tampil }} ({{ $titimangsa->tingkatan_label }})
                                    </div>
                                @else
                                    <div class="text-danger small font-weight-bold mt-1">
                                        Belum diatur untuk {{ $selectedKelas->jenjang_kelas }} tingkat {{ $selectedKelas->tingkatan_kelas }}
                                    </div>
                                @endif
                            </div>
                            <a href="{{ $titimangsa ? route('titimangsa.edit', $titimangsa) : route('titimangsa.create') }}"
                                class="btn btn-sm btn-outline-primary font-weight-semibold" style="border-radius: 8px;">
                                {{ $titimangsa ? 'Ubah' : 'Atur Titimangsa' }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- DAFTAR SISWA & AKSI CETAK TERPISAH -->
            <div class="main-card card mb-3 shadow-sm border-0" style="border-radius: 14px;">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center" style="border-bottom: 1px solid #f1f5f9;">
                    <div>
                        <h6 class="font-weight-bold text-dark mb-0">
                            Daftar Siswa Kelas {{ $selectedKelas->nama_kelas }}
                        </h6>
                        <div class="small text-muted">
                            Wali Kelas: <strong>{{ $selectedKelas->waliKelas?->nama_gelar ?? ($selectedKelas->karyawan_nipy ?: '-') }}</strong>
                            &bull; {{ $students->count() }} siswa
                            &bull; Catatan Wali: <strong>{{ count($catatanCountByAnggota) }}/{{ $students->count() }}</strong> terisi
                        </div>
                    </div>
                    @if (! $isSd)
                        <span class="badge badge-info px-2 py-1">
                            Jenjang {{ strtoupper((string) $selectedKelas->jenjang_kelas) }}: Cetak Identitas tersedia (Cetak Nilai khusus SD)
                        </span>
                    @endif
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="mb-0 table table-hover align-middle" id="myTable3"
                            data-search-placeholder="Cari nama siswa...">
                            <thead>
                                <tr>
                                    <th style="width: 5%;">No</th>
                                    <th style="width: 14%;">NIS / NISN</th>
                                    <th>Nama Siswa</th>
                                    @if ($isSd)
                                        <th class="text-center" style="width: 14%;">Mapel Dinilai</th>
                                    @endif
                                    <th class="text-center" style="width: 14%;">Ekskul / T2Q</th>
                                    <th class="text-center" style="width: 16%;">Absensi (S/I/A)</th>
                                    <th class="text-right" style="width: 24%;">Cetak PDF</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($students as $anggota)
                                    @php
                                        $siswa = $anggota->siswa;
                                        $dinilai = $rekapCountByAnggota[$anggota->id] ?? 0;
                                        $ekskulCount = $ekskulCountByAnggota[$anggota->id] ?? 0;
                                        $t2qCount = $t2qCountByAnggota[$anggota->id] ?? 0;
                                        $absen = $presensiByAnggota[$anggota->id] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                                    @endphp
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td>
                                            <div class="font-weight-bold text-dark">{{ $anggota->siswa_nis }}</div>
                                            <div class="small text-muted">{{ $siswa?->nisn ?: '-' }}</div>
                                        </td>
                                        <td class="font-weight-bold text-slate-800">
                                            {{ $siswa?->nama_lengkap ?? $anggota->siswa_nis }}
                                        </td>
                                        @if ($isSd)
                                            <td class="text-center">
                                                <span class="badge {{ $dinilai > 0 ? 'badge-success' : 'badge-light border text-muted' }} px-2 py-1">
                                                    {{ $dinilai }} / {{ $totalSdMapels }}
                                                </span>
                                            </td>
                                        @endif
                                        <td class="text-center small text-muted">
                                            {{ $ekskulCount }} Ekskul &bull; {{ $t2qCount > 0 ? 'Ada T2Q' : 'Non-T2Q' }}
                                            @if (! empty($catatanCountByAnggota[$anggota->id]))
                                                <div><span class="badge badge-info mt-1">Catatan Wali ✓</span></div>
                                            @endif
                                        </td>
                                        <td class="text-center small">
                                            S: <strong>{{ $absen['sakit'] }}</strong> &bull;
                                            I: <strong>{{ $absen['izin'] }}</strong> &bull;
                                            A: <strong>{{ $absen['alpa'] }}</strong>
                                        </td>
                                        <td class="text-right text-nowrap">
                                            <a href="{{ route('penilaian-rapor.identitas.siswa', $anggota) }}" target="_blank"
                                                class="btn btn-sm btn-outline-primary font-weight-semibold mr-1"
                                                style="border-radius: 7px;" title="Cetak Cover, Data Sekolah &amp; Biodata Siswa">
                                                <i class="fa fa-id-card mr-1"></i> Identitas
                                            </a>
                                            @if ($isSd)
                                                @if ($canPrintNilai)
                                                    <a href="{{ route('penilaian-rapor.nilai.siswa', ['anggota_kelas' => $anggota, 'periode' => $periode]) }}" target="_blank"
                                                        class="btn btn-sm text-white font-weight-semibold"
                                                        style="background: #ea580c; border-radius: 7px;" title="Cetak Nilai Hasil Belajar">
                                                        <i class="fa fa-file-pdf mr-1"></i> Nilai
                                                    </a>
                                                @else
                                                    <button type="button"
                                                        class="btn btn-sm btn-secondary font-weight-semibold"
                                                        style="border-radius: 7px; opacity: 0.85;"
                                                        onclick="if (window.toastr) { window.toastr.error('Cetak Nilai Rapor diblokir: masih ada {{ $pendingCountRapor }} komponen belum Final.', 'Cetak Diblokir'); }"
                                                        title="Diblokir: masih ada {{ $pendingCountRapor }} komponen belum Final">
                                                        <i class="fa fa-lock mr-1"></i> Nilai
                                                    </button>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @else
            <div class="main-card card mb-3 shadow-sm border-0" style="border-radius: 14px;">
                <div class="card-body py-4 text-center">
                    <div class="d-inline-flex align-items-center justify-content-center mb-2"
                        style="width: 44px; height: 44px; border-radius: 12px; background: #fff7ed; color: #ea580c;">
                        <i class="fa fa-folder-open"></i>
                    </div>
                    <div class="font-weight-bold text-dark">Belum ada data kelas pada Tahun Ajaran ini</div>
                    <div class="small text-muted mt-1">
                        Pilih Tahun Ajaran lain atau tambahkan rombongan belajar terlebih dahulu pada menu Data Kelas.
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

