@extends('layouts.appui')

@section('title')
    <title>Monitoring Kesiapan Rapor - PION Yayasan Prima Insani</title>
@endsection

@push('css')
    <style>
        .kr-filter-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.85rem;
            align-items: end;
        }

        @media (min-width: 768px) {
            .kr-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1120px) {
            .kr-filter-grid {
                grid-template-columns: minmax(0, 1.15fr) minmax(0, 1.1fr) minmax(0, 0.9fr) minmax(0, 0.95fr);
            }
        }

        .kr-periode-tabs {
            display: inline-flex;
            width: 100%;
            gap: 0.3rem;
            padding: 0.25rem;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }

        .kr-periode-btn {
            flex: 1 1 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            padding: 0.45rem 0.7rem;
            border: 0;
            border-radius: 7px;
            background: transparent;
            color: #475569;
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .kr-periode-btn.is-active {
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
            color: #ffffff;
            box-shadow: 0 2px 5px rgba(234, 88, 12, 0.25);
        }

        .kr-deadline-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem 1rem;
            padding: 0.85rem 1.15rem;
            border-radius: 14px;
            border: 1px solid #fed7aa;
            background: linear-gradient(135deg, #fff7ed 0%, #fffbeb 65%, #ffffff 100%);
            margin-bottom: 1rem;
        }

        .kr-deadline-banner.is-urgent {
            border-color: #fecaca;
            background: linear-gradient(135deg, #fef2f2 0%, #fff7ed 65%, #ffffff 100%);
        }

        .kr-kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 992px) {
            .kr-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .kr-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 0.95rem 1.05rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .kr-kpi-label {
            font-size: 0.69rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .kr-kpi-value {
            font-size: 1.32rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
            margin-top: 0.2rem;
            font-variant-numeric: tabular-nums;
        }

        .kr-kpi-sub {
            font-size: 0.72rem;
            color: #64748b;
            margin-top: 0.2rem;
        }

        .kr-kpi-icon {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }

        .kr-workspace-card {
            background: #ffffff;
            border: 1px solid #e2e8f0 !important;
            border-radius: 16px;
            overflow: hidden;
        }

        .kr-tab-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.9rem 1.2rem;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
        }

        .kr-seg-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
            padding: 0.28rem;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
        }

        .kr-seg-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.48rem 0.9rem;
            border: 0;
            border-radius: 9px;
            background: transparent;
            color: #475569;
            font-size: 0.8125rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .kr-seg-btn:hover {
            color: #0f172a;
        }

        .kr-seg-btn.is-active {
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(234, 88, 12, 0.28);
        }

        .kr-tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 22px;
            height: 20px;
            padding: 0 0.45rem;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            background: #e2e8f0;
            color: #334155;
            font-variant-numeric: tabular-nums;
        }

        .kr-seg-btn.is-active .kr-tab-count {
            background: rgba(255, 255, 255, 0.24);
            color: #ffffff;
        }

        .kr-search-wrap {
            position: relative;
            min-width: 220px;
            flex: 0 1 280px;
        }

        .kr-search-wrap i {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.78rem;
            pointer-events: none;
        }

        .kr-search-input {
            width: 100%;
            padding: 0.42rem 0.75rem 0.42rem 2rem;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            font-size: 0.8rem;
            color: #0f172a;
            background: #f8fafc;
        }

        .kr-search-input:focus {
            outline: none;
            background: #ffffff;
            border-color: #ea580c;
            box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.12);
        }

        .kr-tab-panel[hidden] {
            display: none !important;
        }

        .kr-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.28rem;
            padding: 0.2rem 0.55rem;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            line-height: 1.3;
            white-space: nowrap;
        }

        .kr-pill-final {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .kr-pill-draft {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .kr-pill-danger {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .kr-pill-na {
            background: #f1f5f9;
            color: #64748b;
            border: 1px solid #e2e8f0;
        }

        .kr-progress-track {
            width: 84px;
            height: 7px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
        }

        .kr-progress-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.25s ease;
        }

        .kr-owner-card {
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            background: #ffffff;
            overflow: hidden;
            margin-bottom: 0.85rem;
        }

        .kr-owner-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem 0.85rem;
            padding: 0.75rem 1rem;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }

        .kr-detail-modal {
            position: fixed;
            inset: 0;
            z-index: 99980;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(2px);
        }

        .kr-detail-box {
            width: 100%;
            max-width: 780px;
            max-height: 88vh;
            display: flex;
            flex-direction: column;
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 20px 50px -12px rgba(15, 23, 42, 0.35);
            overflow: hidden;
        }
    </style>
@endpush

@section('content')
    @php
        $activeTab = match (request()->query('tab')) {
            'guru' => 'guru',
            'audit' => 'audit',
            default => 'kelas',
        };
        $countdownEvent = $raporCountdown['event'] ?? null;
        $hasTitimangsaGap = ($summary['titimangsa_missing_classes'] ?? 0) > 0;
        $auditLogs = $auditLogs ?? [];
        $auditSummary = $auditSummary ?? [
            'total_events' => 0,
            'unlock_events_count' => 0,
            'finalize_events_count' => 0,
            'multi_unlock_count' => 0,
        ];
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-check" style="color: white;"></i>
                    </div>
                    <div>
                        Monitoring Kesiapan Rapor
                        <div class="page-title-subheading">
                            Pantau progres finalisasi nilai, T2Q, ekstrakurikuler, presensi, catatan wali kelas, dan titimangsa lintas kelas dalam satu layar.
                        </div>
                    </div>
                </div>

                <div class="page-title-actions d-flex flex-wrap gap-2">
                    <a href="{{ route('penilaian-leger.index', \App\Support\Sqid::encodeQueryParams(array_filter(['tahun_ajaran_id' => $selectedTahunAjaranId, 'periode' => $periode]))) }}"
                        class="btn btn-light border shadow-sm font-weight-semibold" style="border-radius: 10px;">
                        <i class="fa fa-table text-info mr-1"></i> Leger Nilai
                    </a>
                    <a href="{{ route('penilaian-rapor.index', \App\Support\Sqid::encodeQueryParams(array_filter(['tahun_ajaran_id' => $selectedTahunAjaranId, 'periode' => $periode]))) }}"
                        class="btn text-white shadow-sm font-weight-semibold"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 10px;">
                        <i class="fa fa-print mr-1"></i> Pusat Cetak Rapor PDF
                    </a>
                </div>
            </div>
        </div>

        <!-- BANNER COUNTDOWN KALENDER AKADEMIK -->
        <div class="kr-deadline-banner {{ ($raporCountdown['is_urgent'] ?? false) ? 'is-urgent' : '' }}">
            <div class="d-flex align-items-center" style="gap: 0.75rem;">
                <span class="d-inline-flex align-items-center justify-content-center flex-shrink-0"
                    style="width: 38px; height: 38px; border-radius: 10px; background: {{ ($raporCountdown['is_urgent'] ?? false) ? '#fee2e2' : '#ffedd5' }}; color: {{ ($raporCountdown['is_urgent'] ?? false) ? '#dc2626' : '#c2410c' }};">
                    <i class="fa fa-calendar-check"></i>
                </span>
                <div>
                    @if ($countdownEvent)
                        <div class="d-flex flex-wrap align-items-center" style="gap: 0.45rem;">
                            <span class="font-weight-bold text-dark" style="font-size: 0.88rem;">
                                Target Pembagian Rapor: {{ $countdownEvent->judul }}
                            </span>
                            <span class="badge px-2 py-1 font-weight-bold"
                                style="border-radius: 999px; font-size: 0.7rem; background: {{ ($raporCountdown['is_urgent'] ?? false) ? '#dc2626' : '#ea580c' }}; color: #ffffff;">
                                {{ $raporCountdown['badge_label'] }}
                            </span>
                        </div>
                        <div class="small text-muted mt-1">
                            Jadwal: <strong>{{ $countdownEvent->tanggal_formatted }}</strong>
                            @if ($countdownEvent->jam_formatted !== '-')
                                • {{ $countdownEvent->jam_formatted }} WIB
                            @endif
                            @if (($raporCountdown['effective_days'] ?? null) !== null && ($raporCountdown['days_remaining'] ?? 0) > 0)
                                • Tersisa sekitar <strong>{{ $raporCountdown['effective_days'] }} hari efektif sekolah</strong>
                            @endif
                        </div>
                    @else
                        <div class="font-weight-bold text-dark" style="font-size: 0.86rem;">
                            Target Pembagian Rapor Belum Dijadwalkan di Kalender Akademik
                        </div>
                        <div class="small text-muted">
                            Tambahkan event berkategori <em>Pembagian Rapor</em> di Kalender Akademik untuk memunculkan countdown hari efektif otomatis.
                        </div>
                    @endif
                </div>
            </div>

            <a href="{{ $countdownEvent ? route('kalender-akademik.index') : route('kalender-akademik.create') }}"
                class="btn btn-sm btn-light border font-weight-semibold" style="border-radius: 9px;">
                <i class="fa fa-calendar-alt text-warning mr-1"></i>
                {{ $countdownEvent ? 'Lihat Kalender Akademik' : 'Jadwalkan di Kalender' }}
            </a>
        </div>

        <!-- FILTER BAR -->
        <div class="filter-card">
            <div class="filter-card-header">
                <div class="filter-card-title">
                    <span class="filter-card-icon"><i class="fa fa-sliders-h"></i></span>
                    <span>Filter Pemantauan Rapor</span>
                    @if ($selectedTahunAjaran)
                        <span class="badge" style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa;">
                            {{ $selectedTahunAjaran->full_label }} • {{ $periodeLabel }}
                        </span>
                    @endif
                </div>
                <span class="filter-count-pill">
                    <i class="fa fa-layer-group text-primary"></i>
                    <strong>{{ $allRowsCount }}</strong> Kelas Terpantau
                </span>
            </div>
            <div class="filter-card-body">
                <form method="GET" action="{{ route('penilaian-kesiapan-rapor.index') }}" class="kr-filter-grid">
                    <input type="hidden" name="tab" id="kr_active_tab" value="{{ $activeTab }}">
                    <input type="hidden" name="periode" id="kr_periode_input" value="{{ $periode }}">

                    <div>
                        <label for="kr_ta" class="filter-label">Tahun Ajaran</label>
                        <select name="tahun_ajaran_id" id="kr_ta" class="filter-control" onchange="this.form.submit()">
                            @forelse ($tahunAjaranOptions as $ta)
                                <option value="{{ \App\Support\Sqid::encodeFor(\App\Models\Admin\DataMaster\TahunAjaran::class, $ta->id) }}"
                                    @selected((int) $selectedTahunAjaranId === (int) $ta->id)>
                                    {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                </option>
                            @empty
                                <option value="">Belum ada Tahun Ajaran</option>
                            @endforelse
                        </select>
                    </div>

                    <div>
                        <span class="filter-label d-block">Periode Rapor</span>
                        <div class="kr-periode-tabs" role="group" aria-label="Pilih periode rapor">
                            @foreach ($periodeOptions as $kode => $label)
                                <button type="button"
                                    class="kr-periode-btn {{ $periode === $kode ? 'is-active' : '' }}"
                                    onclick="document.getElementById('kr_periode_input').value='{{ $kode }}'; this.form.submit();">
                                    <i class="fa {{ $kode === 'mid' ? 'fa-clock' : 'fa-calendar-check' }}"></i>
                                    <span>{{ $label }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        @if ($canFilterJenjang)
                            <label for="kr_jenjang" class="filter-label">Jenjang Unit</label>
                            <select name="jenjang" id="kr_jenjang" class="filter-control" onchange="this.form.submit()">
                                <option value="">Semua Jenjang</option>
                                @foreach ($jenjangOptions as $jenjangOpt)
                                    <option value="{{ $jenjangOpt }}" @selected($jenjangFilter === $jenjangOpt)>
                                        Jenjang {{ $jenjangOpt }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <label class="filter-label">Unit Sekolah Aktif</label>
                            <div class="filter-control d-flex align-items-center bg-light text-muted font-weight-semibold">
                                <i class="fa fa-school mr-2 text-warning"></i>
                                <span>{{ $unitContext['activeSekolah']?->nama_sekolah ?? ('Jenjang '.($unitContext['activeJenjang'] ?? '-')) }}</span>
                            </div>
                        @endif
                    </div>

                    <div>
                        <label for="kr_status" class="filter-label">Filter Status</label>
                        <select name="status" id="kr_status" class="filter-control" onchange="this.form.submit()">
                            @foreach ($statusOptions as $sKey => $sLabel)
                                <option value="{{ $sKey }}" @selected($statusFilter === $sKey)>
                                    {{ $sLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <!-- 4 KPI KARTU RINGKASAN -->
        <div class="kr-kpi-grid">
            <div class="kr-kpi-card">
                <div>
                    <div class="kr-kpi-label">Kelas Siap Cetak Penuh</div>
                    <div class="kr-kpi-value" style="color: #059669;">
                        {{ $summary['fully_ready_count'] }} / {{ $summary['total_classes'] }} Kelas
                    </div>
                    <div class="kr-kpi-sub">
                        {{ $summary['finalisasi_ready_count'] }} kelas lulus kunci finalisasi PDF
                    </div>
                </div>
                <span class="kr-kpi-icon" style="background: #ecfdf5; color: #059669;">
                    <i class="fa fa-check-double"></i>
                </span>
            </div>

            <div class="kr-kpi-card">
                <div>
                    <div class="kr-kpi-label">Rata-Rata Finalisasi</div>
                    <div class="kr-kpi-value" style="color: #2563eb;">
                        {{ $summary['avg_progress_pct'] }}%
                    </div>
                    <div class="kr-kpi-sub">
                        {{ $summary['total_finalized'] }} dari {{ $summary['total_components'] }} komponen final
                    </div>
                </div>
                <span class="kr-kpi-icon" style="background: #eff6ff; color: #2563eb;">
                    <i class="fa fa-tasks"></i>
                </span>
            </div>

            <div class="kr-kpi-card">
                <div>
                    <div class="kr-kpi-label">Hambatan Utama</div>
                    <div class="kr-kpi-value" style="font-size: 1.02rem; color: {{ ($summary['top_bottleneck_count'] ?? 0) > 0 ? '#dc2626' : '#059669' }};">
                        {{ $summary['top_bottleneck_label'] }}
                    </div>
                    <div class="kr-kpi-sub">
                        {{ $summary['pending_owners_count'] }} pengampu perlu melengkapi tugas
                    </div>
                </div>
                <span class="kr-kpi-icon" style="background: {{ ($summary['top_bottleneck_count'] ?? 0) > 0 ? '#fef2f2' : '#ecfdf5' }}; color: {{ ($summary['top_bottleneck_count'] ?? 0) > 0 ? '#dc2626' : '#059669' }};">
                    <i class="fa {{ ($summary['top_bottleneck_count'] ?? 0) > 0 ? 'fa-hourglass-half' : 'fa-shield-alt' }}"></i>
                </span>
            </div>

            <div class="kr-kpi-card">
                <div>
                    <div class="kr-kpi-label">Kelengkapan Titimangsa</div>
                    <div class="kr-kpi-value" style="color: {{ $hasTitimangsaGap ? '#d97706' : '#059669' }};">
                        {{ $summary['titimangsa_ready_classes'] }} / {{ $summary['total_classes'] }} Kelas
                    </div>
                    <div class="kr-kpi-sub">
                        @if ($hasTitimangsaGap)
                            <a href="{{ route('titimangsa.index') }}" class="text-danger font-weight-bold">
                                Atur titimangsa yang belum lengkap →
                            </a>
                        @else
                            Titimangsa unit periode {{ $periodeLabel }} siap
                        @endif
                    </div>
                </div>
                <span class="kr-kpi-icon" style="background: #fff7ed; color: #ea580c;">
                    <i class="fa fa-stamp"></i>
                </span>
            </div>
        </div>

        <!-- TABBED WORKSPACE: MATRIKS KELAS VS DAFTAR TUNGGU GURU -->
        <div class="kr-workspace-card shadow-sm">
            <div class="kr-tab-bar">
                <div class="kr-seg-tabs" role="tablist" aria-label="Mode tampilan monitoring rapor">
                    <button type="button"
                        role="tab"
                        id="krTabBtnKelas"
                        aria-selected="{{ $activeTab === 'kelas' ? 'true' : 'false' }}"
                        aria-controls="krPanelKelas"
                        data-kr-tab="kelas"
                        class="kr-seg-btn {{ $activeTab === 'kelas' ? 'is-active' : '' }}">
                        <i class="fa fa-th-list"></i>
                        <span>Matriks Kesiapan Kelas</span>
                        <span class="kr-tab-count">{{ count($rows) }}</span>
                    </button>
                    <button type="button"
                        role="tab"
                        id="krTabBtnGuru"
                        aria-selected="{{ $activeTab === 'guru' ? 'true' : 'false' }}"
                        aria-controls="krPanelGuru"
                        data-kr-tab="guru"
                        class="kr-seg-btn {{ $activeTab === 'guru' ? 'is-active' : '' }}">
                        <i class="fa fa-user-clock"></i>
                        <span>Daftar Tunggu Pengampu</span>
                        <span class="kr-tab-count">{{ count($pendingByOwner) }}</span>
                    </button>
                    <button type="button"
                        role="tab"
                        id="krTabBtnAudit"
                        aria-selected="{{ $activeTab === 'audit' ? 'true' : 'false' }}"
                        aria-controls="krPanelAudit"
                        data-kr-tab="audit"
                        class="kr-seg-btn {{ $activeTab === 'audit' ? 'is-active' : '' }}">
                        <i class="fa fa-history"></i>
                        <span>Riwayat &amp; Audit Kunci</span>
                        <span class="kr-tab-count">{{ $auditSummary['total_events'] }}</span>
                    </button>
                </div>

                <div class="d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                    <div class="kr-search-wrap">
                        <i class="fa fa-search"></i>
                        <input type="search" id="krSearchInput" class="kr-search-input"
                            placeholder="Cari kelas, wali kelas, atau guru...">
                    </div>

                    @if ($pendingByOwner !== [])
                        <button type="button"
                            class="btn btn-sm btn-outline-success font-weight-bold js-copy-wa"
                            style="border-radius: 9px;"
                            data-copy-text="{{ $bulkWaMessage }}">
                            <i class="fa fa-copy mr-1"></i> Salin Rekap WA Semua
                        </button>
                    @endif
                </div>
            </div>

            <!-- PANEL 1: MATRIKS PER KELAS -->
            <div id="krPanelKelas"
                role="tabpanel"
                aria-labelledby="krTabBtnKelas"
                class="kr-tab-panel"
                @if ($activeTab !== 'kelas') hidden @endif>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead style="background: #f8fafc;">
                            <tr>
                                <th class="text-center" style="width: 4%;">No</th>
                                <th style="width: 19%;">Kelas &amp; Wali</th>
                                <th class="text-center" style="width: 10%;">Mapel</th>
                                <th class="text-center" style="width: 10%;">Ekskul</th>
                                <th class="text-center" style="width: 8%;">T2Q</th>
                                <th class="text-center" style="width: 9%;">Presensi</th>
                                <th style="width: 17%;">Catatan, Kenaikan &amp; Titimangsa</th>
                                <th style="width: 11%;">Progres</th>
                                <th class="text-right pr-3" style="width: 12%;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="krKelasBody">
                            @forelse ($rows as $row)
                                @php
                                    $modalId = 'krModalKelas_'.$row['kelas_id'];
                                    $barColor = $row['is_fully_ready']
                                        ? '#059669'
                                        : ($row['is_finalisasi_ready'] ? '#2563eb' : ($row['progress_pct'] >= 60 ? '#d97706' : '#dc2626'));
                                @endphp
                                <tr data-kr-row="{{ $row['search_haystack'] }}">
                                    <td class="text-center text-muted font-weight-semibold">{{ $loop->iteration }}</td>
                                    <td>
                                        <div class="d-flex align-items-center" style="gap: 0.4rem;">
                                            <span class="font-weight-bold text-dark">{{ $row['kelas']->nama_kelas }}</span>
                                            <span class="badge badge-light border text-muted" style="font-size: 0.66rem;">
                                                {{ $row['school_label'] }}
                                            </span>
                                        </div>
                                        <div class="small text-muted">
                                            {{ $row['wali_label'] }} • {{ $row['student_count'] }} siswa
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        @if (! $row['mapel_summary']['applicable'])
                                            <span class="kr-pill kr-pill-na">N/A</span>
                                        @elseif ($row['mapel_summary']['has_placeholder'])
                                            <span class="kr-pill kr-pill-danger" title="Belum ada mapel dijadwalkan/dinilai">
                                                Kosong
                                            </span>
                                        @elseif ($row['mapel_summary']['is_complete'])
                                            <span class="kr-pill kr-pill-final">
                                                <i class="fa fa-check"></i> {{ $row['mapel_summary']['final'] }}/{{ $row['mapel_summary']['total'] }}
                                            </span>
                                        @else
                                            <span class="kr-pill kr-pill-draft">
                                                {{ $row['mapel_summary']['final'] }}/{{ $row['mapel_summary']['total'] }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if ($row['ekskul_summary']['is_complete'])
                                            <span class="kr-pill kr-pill-final">
                                                <i class="fa fa-check"></i> {{ $row['ekskul_summary']['final'] }}/{{ $row['ekskul_summary']['total'] }}
                                            </span>
                                        @else
                                            <span class="kr-pill kr-pill-draft">
                                                {{ $row['ekskul_summary']['final'] }}/{{ $row['ekskul_summary']['total'] }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if (! $row['t2q_summary']['applicable'])
                                            <span class="kr-pill kr-pill-na" title="Tidak ada peserta T2Q">N/A</span>
                                        @elseif ($row['t2q_summary']['is_final'])
                                            <span class="kr-pill kr-pill-final"><i class="fa fa-lock"></i> Final</span>
                                        @else
                                            <span class="kr-pill kr-pill-draft">Draft</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if ($row['presensi_summary']['is_final'])
                                            <span class="kr-pill kr-pill-final"><i class="fa fa-lock"></i> Final</span>
                                        @else
                                            <span class="kr-pill kr-pill-draft">Draft</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap" style="gap: 0.25rem;">
                                            <span class="kr-pill {{ $row['catatan_wali']['is_complete'] ? 'kr-pill-final' : 'kr-pill-draft' }}"
                                                title="Catatan Wali Kelas terisi">
                                                Catatan {{ $row['catatan_wali']['filled'] }}/{{ $row['catatan_wali']['total'] }}
                                            </span>
                                            @if ($row['kenaikan_kelas']['applicable'])
                                                <span class="kr-pill {{ $row['kenaikan_kelas']['is_complete'] ? 'kr-pill-final' : 'kr-pill-danger' }}"
                                                    title="Keputusan Kenaikan Kelas / Kelulusan">
                                                    Kenaikan {{ $row['kenaikan_kelas']['filled'] }}/{{ $row['kenaikan_kelas']['total'] }}
                                                </span>
                                            @endif
                                            <span class="kr-pill {{ $row['titimangsa_complete'] ? 'kr-pill-final' : 'kr-pill-danger' }}"
                                                title="{{ $row['titimangsa']?->titimangsa_label ?? 'Titimangsa belum diatur' }}">
                                                <i class="fa {{ $row['titimangsa_complete'] ? 'fa-check' : 'fa-times' }}"></i> Titimangsa
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center" style="gap: 0.45rem;">
                                            <div class="kr-progress-track">
                                                <div class="kr-progress-fill"
                                                    style="width: {{ $row['progress_pct'] }}%; background: {{ $barColor }};"></div>
                                            </div>
                                            <span class="font-weight-bold small" style="color: {{ $barColor }}; font-variant-numeric: tabular-nums;">
                                                {{ $row['progress_pct'] }}%
                                            </span>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.67rem;">
                                            {{ $row['finalisasi_final'] }}/{{ $row['finalisasi_total'] }} final
                                        </div>
                                    </td>
                                    <td class="text-right pr-3 text-nowrap">
                                        <button type="button"
                                            class="btn btn-sm btn-light border font-weight-semibold js-open-kr-modal"
                                            style="border-radius: 8px; font-size: 0.72rem;"
                                            data-modal-id="{{ $modalId }}">
                                            <i class="fa {{ $row['finalisasi_pending'] > 0 ? 'fa-exclamation-circle text-warning' : 'fa-check-circle text-success' }} mr-1"></i>
                                            Detail
                                        </button>

                                        @if ($row['is_finalisasi_ready'])
                                            <a href="{{ $row['rapor_pdf_route'] }}" target="_blank"
                                                class="btn btn-sm text-white font-weight-bold shadow-sm"
                                                style="background: linear-gradient(135deg, #059669 0%, #047857 100%); border-radius: 8px; font-size: 0.72rem;"
                                                title="Cetak PDF Nilai Rapor Kelas {{ $row['kelas']->nama_kelas }}">
                                                <i class="fa fa-print"></i>
                                            </a>
                                        @else
                                            <a href="{{ $row['rapor_route'] }}"
                                                class="btn btn-sm btn-light border text-muted"
                                                style="border-radius: 8px; font-size: 0.72rem;"
                                                title="Buka halaman Rapor Kelas {{ $row['kelas']->nama_kelas }}">
                                                <i class="fa fa-external-link-alt"></i>
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <div class="d-inline-flex align-items-center justify-content-center mb-2"
                                            style="width: 44px; height: 44px; border-radius: 12px; background: #fff7ed; color: #ea580c;">
                                            <i class="fa fa-check-circle"></i>
                                        </div>
                                        <div class="font-weight-bold text-dark">Tidak Ada Data Kelas Sesuai Filter</div>
                                        <div class="small text-muted">Ubah Tahun Ajaran, Jenjang, atau Filter Status di atas.</div>
                                    </td>
                                </tr>
                            @endforelse
                            @if ($rows !== [])
                                <tr id="krKelasSearchEmpty" class="d-none">
                                    <td colspan="9" class="text-center py-4 text-muted">
                                        <i class="fa fa-search mr-1"></i> Tidak ada kelas yang cocok dengan kata kunci pencarian.
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- PANEL 2: DAFTAR TUNGGU PER GURU / PEMBINA -->
            <div id="krPanelGuru"
                role="tabpanel"
                aria-labelledby="krTabBtnGuru"
                class="kr-tab-panel p-3 p-md-4"
                @if ($activeTab !== 'guru') hidden @endif>
                @forelse ($pendingByOwner as $owner)
                    <div class="kr-owner-card shadow-xs" data-kr-owner="{{ $owner['search_haystack'] }}">
                        <div class="kr-owner-head">
                            <div>
                                <div class="d-flex flex-wrap align-items-center" style="gap: 0.45rem;">
                                    <span class="font-weight-bold text-dark" style="font-size: 0.9rem;">
                                        {{ $owner['owner_name'] }}
                                    </span>
                                    <span class="badge px-2 py-1 font-weight-bold"
                                        style="border-radius: 999px; font-size: 0.68rem; background: #fef3c7; color: #92400e;">
                                        {{ $owner['total_tasks'] }} Belum Selesai
                                    </span>
                                </div>
                                <div class="small text-muted">
                                    Terkait kelas: {{ implode(', ', $owner['class_names']) }}
                                </div>
                            </div>

                            <button type="button"
                                class="btn btn-sm btn-light border font-weight-semibold js-copy-wa"
                                style="border-radius: 8px; font-size: 0.74rem;"
                                data-copy-text="{{ $owner['wa_message'] }}">
                                <i class="fa fa-comment-dots text-success mr-1"></i> Salin Pengingat WA
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm mb-0" style="font-size: 0.79rem;">
                                <tbody>
                                    @foreach ($owner['finalisasi_items'] as $item)
                                        @php $c = $item['component']; @endphp
                                        <tr>
                                            <td class="pl-3 align-middle" style="width: 16%;">
                                                <span class="badge badge-light border text-dark font-weight-semibold">
                                                    {{ $item['jenis_label'] }}
                                                </span>
                                            </td>
                                            <td class="align-middle font-weight-semibold text-dark">
                                                {{ $item['nama'] }}
                                            </td>
                                            <td class="align-middle text-muted" style="width: 24%;">
                                                Kelas {{ $item['kelas_label'] }}
                                            </td>
                                            <td class="text-right pr-3 align-middle" style="width: 20%;">
                                                @if ($c['is_owned_by_user'])
                                                    <button type="button"
                                                        class="btn btn-xs btn-sm text-white font-weight-bold js-open-finalize-modal"
                                                        style="background: #059669; border-radius: 7px; font-size: 0.7rem; padding: 0.2rem 0.55rem;"
                                                        data-action="{{ route('penilaian-finalisasi.finalize') }}"
                                                        data-jenis="{{ $c['jenis_komponen'] }}"
                                                        data-ta="{{ $c['tahun_ajaran_sqid'] }}"
                                                        data-kelas="{{ $c['kelas_sqid'] }}"
                                                        data-mapel="{{ $c['mapel_sqid'] }}"
                                                        data-ekskul="{{ $c['ekskul_sqid'] }}"
                                                        data-periode="{{ $c['periode'] }}"
                                                        data-title="{{ $c['nama'] }} — Kelas {{ $item['kelas_label'] }} ({{ $periodeLabel }})"
                                                        data-note="Komponen ini akan ditandai Final dan terkunci pada periode {{ $periodeLabel }}.">
                                                        <i class="fa fa-lock mr-1"></i> Finalkan
                                                    </button>
                                                @else
                                                    <span class="kr-pill kr-pill-draft">Menunggu Guru</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach

                                    @foreach ($owner['admin_items'] as $adm)
                                        <tr>
                                            <td class="pl-3 align-middle">
                                                <span class="badge badge-light border text-warning font-weight-semibold">
                                                    Administrasi Wali
                                                </span>
                                            </td>
                                            <td class="align-middle font-weight-semibold text-dark">
                                                {{ $adm['label'] }}
                                            </td>
                                            <td class="align-middle text-muted">
                                                Kelas {{ $adm['kelas_nama'] }}
                                            </td>
                                            <td class="text-right pr-3 align-middle">
                                                <span class="kr-pill kr-pill-danger">Belum Lengkap</span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-5 text-muted">
                        <div class="d-inline-flex align-items-center justify-content-center mb-2"
                            style="width: 48px; height: 48px; border-radius: 14px; background: #ecfdf5; color: #059669;">
                            <i class="fa fa-check-double fa-lg"></i>
                        </div>
                        <div class="font-weight-bold text-dark">Semua Pengampu Telah Menyelesaikan Tugasnya</div>
                        <div class="small text-muted">Tidak ada komponen penilaian berstatus Draft maupun catatan/keputusan kelas yang tertunda.</div>
                    </div>
                @endforelse

                @if ($pendingByOwner !== [])
                    <div id="krGuruSearchEmpty" class="text-center py-4 text-muted d-none">
                        <i class="fa fa-search mr-1"></i> Tidak ada pengampu yang cocok dengan kata kunci pencarian.
                    </div>
                @endif
            </div>

            <!-- PANEL 3: RIWAYAT & AUDIT LOG FINALISASI / BUKA KUNCI -->
            <div id="krPanelAudit"
                role="tabpanel"
                aria-labelledby="krTabBtnAudit"
                class="kr-tab-panel"
                @if ($activeTab !== 'audit') hidden @endif>
                <div class="px-4 py-2 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.5rem;">
                    <div class="d-flex flex-wrap align-items-center" style="gap: 0.35rem;">
                        <button type="button"
                            class="btn btn-sm font-weight-semibold js-audit-action-filter btn-dark"
                            style="border-radius: 999px; font-size: 0.72rem;"
                            data-audit-filter="all">
                            Semua ({{ $auditSummary['total_events'] }})
                        </button>
                        <button type="button"
                            class="btn btn-sm font-weight-semibold js-audit-action-filter btn-light border text-danger"
                            style="border-radius: 999px; font-size: 0.72rem;"
                            data-audit-filter="unlock">
                            <i class="fa fa-unlock-alt mr-1"></i> Buka Kunci ({{ $auditSummary['unlock_events_count'] }})
                        </button>
                        <button type="button"
                            class="btn btn-sm font-weight-semibold js-audit-action-filter btn-light border text-success"
                            style="border-radius: 999px; font-size: 0.72rem;"
                            data-audit-filter="finalize">
                            <i class="fa fa-lock mr-1"></i> Finalisasi ({{ $auditSummary['finalize_events_count'] }})
                        </button>
                    </div>
                    <small class="text-muted">
                        Merekam kronologis setiap aksi kunci &amp; buka kunci nilai periode <strong>{{ $periodeLabel }}</strong>.
                    </small>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead style="background: #f8fafc;">
                            <tr>
                                <th style="width: 15%;" class="pl-4">Waktu (WIB)</th>
                                <th style="width: 15%;">Aksi</th>
                                <th style="width: 24%;">Kelas &amp; Komponen</th>
                                <th style="width: 18%;">Pelaku</th>
                                <th style="width: 28%;">Catatan / Alasan Buka Kunci</th>
                            </tr>
                        </thead>
                        <tbody id="krAuditBody">
                            @forelse ($auditLogs as $logEntry)
                                <tr data-kr-audit="{{ $logEntry['search_haystack'] }}"
                                    data-kr-audit-action="{{ $logEntry['action'] }}">
                                    <td class="pl-4 text-nowrap small text-muted font-weight-semibold">
                                        {{ $logEntry['created_at_formatted'] }}
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap align-items-center" style="gap: 0.3rem;">
                                            @if ($logEntry['is_unlock'])
                                                <span class="kr-pill kr-pill-danger">
                                                    <i class="fa fa-unlock-alt"></i> Buka Kunci
                                                </span>
                                            @else
                                                <span class="kr-pill kr-pill-final">
                                                    <i class="fa fa-lock"></i> Finalisasi
                                                </span>
                                            @endif
                                            @if ($logEntry['unlock_count'] > 1)
                                                <span class="badge badge-warning text-dark" style="font-size: 0.65rem;"
                                                    title="Komponen ini sudah pernah dibuka kuncinya {{ $logEntry['unlock_count'] }} kali pada periode ini">
                                                    {{ $logEntry['unlock_count'] }}x unlock
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="font-weight-bold text-dark">{{ $logEntry['komponen_label'] }}</div>
                                        <div class="small text-muted">
                                            {{ $logEntry['kelas_label'] }} • {{ $logEntry['school_label'] }}
                                        </div>
                                    </td>
                                    <td>
                                        <div class="font-weight-semibold text-dark">{{ $logEntry['actor_name'] }}</div>
                                        <div class="small text-muted">{{ $logEntry['actor_role_label'] }}</div>
                                    </td>
                                    <td>
                                        @if ($logEntry['reason'] !== null)
                                            <div class="px-2 py-1 small"
                                                style="border-radius: 8px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e;">
                                                "{{ $logEntry['reason'] }}"
                                            </div>
                                        @else
                                            <span class="small text-muted font-italic">Penguncian nilai rapor</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center py-5 text-muted">
                                        <div class="d-inline-flex align-items-center justify-content-center mb-2"
                                            style="width: 44px; height: 44px; border-radius: 12px; background: #fff7ed; color: #ea580c;">
                                            <i class="fa fa-history"></i>
                                        </div>
                                        <div class="font-weight-bold text-dark">Belum Ada Riwayat Finalisasi atau Buka Kunci</div>
                                        <div class="small text-muted">Setiap aksi Finalisasi dan Buka Kunci pada periode ini akan tercatat otomatis di sini.</div>
                                    </td>
                                </tr>
                            @endforelse
                            @if ($auditLogs !== [])
                                <tr id="krAuditSearchEmpty" class="d-none">
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <i class="fa fa-search mr-1"></i> Tidak ada riwayat yang cocok dengan filter atau pencarian.
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL RINCIAN PER KELAS -->
    @foreach ($rows as $row)
        @php $modalId = 'krModalKelas_'.$row['kelas_id']; @endphp
        <div id="{{ $modalId }}" class="kr-detail-modal" role="dialog" aria-modal="true">
            <div class="kr-detail-box">
                <div class="d-flex align-items-center justify-content-between px-4 py-3"
                    style="border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
                    <div>
                        <h5 class="mb-0 font-weight-bold text-dark" style="font-size: 0.98rem;">
                            Rincian Kesiapan Rapor — Kelas {{ $row['kelas']->nama_kelas }}
                        </h5>
                        <small class="text-muted">
                            Wali: {{ $row['wali_label'] }} • {{ $row['student_count'] }} siswa • Periode {{ $periodeLabel }}
                        </small>
                    </div>
                    <button type="button" class="btn btn-sm btn-light border js-close-kr-modal" data-modal-id="{{ $modalId }}">
                        &times;
                    </button>
                </div>

                <div class="p-3 p-md-4" style="overflow-y: auto;">
                    @if ($row['admin_gaps'] !== [])
                        <div class="p-3 mb-3 small" style="border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e;">
                            <div class="font-weight-bold mb-1">
                                <i class="fa fa-info-circle mr-1"></i> Kelengkapan Administrasi yang Perlu Diperhatikan:
                            </div>
                            <ul class="mb-0 pl-3">
                                @foreach ($row['admin_gaps'] as $gap)
                                    <li>{{ $gap }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="table-responsive border" style="border-radius: 12px;">
                        <table class="table table-sm table-hover mb-0" style="font-size: 0.79rem;">
                            <thead style="background: #f8fafc;">
                                <tr>
                                    <th class="pl-3">Kategori</th>
                                    <th>Komponen</th>
                                    <th>Penanggung Jawab</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-right pr-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($row['components'] as $comp)
                                    <tr>
                                        <td class="pl-3 align-middle">
                                            <span class="badge badge-light border text-dark">{{ $comp['jenis_label'] }}</span>
                                        </td>
                                        <td class="align-middle font-weight-semibold text-dark">{{ $comp['nama'] }}</td>
                                        <td class="align-middle text-muted">{{ $comp['owner_label'] }}</td>
                                        <td class="text-center align-middle">
                                            @if ($comp['is_final'])
                                                <span class="kr-pill kr-pill-final"><i class="fa fa-lock"></i> Final</span>
                                            @else
                                                <span class="kr-pill kr-pill-draft"><i class="fa fa-clock"></i> Draft</span>
                                            @endif
                                        </td>
                                        <td class="text-right pr-3 align-middle text-nowrap">
                                            @if ($comp['is_placeholder'])
                                                <span class="small text-muted font-italic">Atur jadwal/nilai mapel</span>
                                            @elseif ($comp['is_owned_by_user'] && ! $comp['is_final'])
                                                <button type="button"
                                                    class="btn btn-xs btn-sm text-white font-weight-bold js-open-finalize-modal"
                                                    style="background: #059669; border-radius: 7px; font-size: 0.7rem; padding: 0.2rem 0.55rem;"
                                                    data-action="{{ route('penilaian-finalisasi.finalize') }}"
                                                    data-jenis="{{ $comp['jenis_komponen'] }}"
                                                    data-ta="{{ $comp['tahun_ajaran_sqid'] }}"
                                                    data-kelas="{{ $comp['kelas_sqid'] }}"
                                                    data-mapel="{{ $comp['mapel_sqid'] }}"
                                                    data-ekskul="{{ $comp['ekskul_sqid'] }}"
                                                    data-periode="{{ $comp['periode'] }}"
                                                    data-title="{{ $comp['nama'] }} — Kelas {{ $row['kelas']->nama_kelas }} ({{ $periodeLabel }})"
                                                    data-note="Komponen ini akan ditandai Final dan terkunci pada periode {{ $periodeLabel }}.">
                                                    <i class="fa fa-lock mr-1"></i> Finalkan
                                                </button>
                                            @elseif ($comp['is_owned_by_user'] && $comp['is_final'])
                                                <button type="button"
                                                    class="btn btn-xs btn-sm font-weight-semibold js-open-unlock-modal"
                                                    style="border-radius: 7px; font-size: 0.7rem; padding: 0.18rem 0.5rem; background: #ffffff; color: #dc2626; border: 1px solid #fca5a5;"
                                                    data-action="{{ route('penilaian-finalisasi.unlock') }}"
                                                    data-jenis="{{ $comp['jenis_komponen'] }}"
                                                    data-ta="{{ $comp['tahun_ajaran_sqid'] }}"
                                                    data-kelas="{{ $comp['kelas_sqid'] }}"
                                                    data-mapel="{{ $comp['mapel_sqid'] }}"
                                                    data-ekskul="{{ $comp['ekskul_sqid'] }}"
                                                    data-periode="{{ $comp['periode'] }}"
                                                    data-title="{{ $comp['nama'] }} — Kelas {{ $row['kelas']->nama_kelas }} ({{ $periodeLabel }})">
                                                    <i class="fa fa-unlock-alt mr-1"></i> Buka Kunci
                                                </button>
                                            @else
                                                <span class="small text-muted">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center px-4 py-3"
                    style="gap: 0.5rem; background: #f8fafc; border-top: 1px solid #e2e8f0;">
                    <div class="d-flex flex-wrap" style="gap: 0.45rem;">
                        <a href="{{ $row['leger_route'] }}" class="btn btn-sm btn-light border font-weight-semibold" style="border-radius: 8px;">
                            <i class="fa fa-table text-info mr-1"></i> Buka Leger Nilai
                        </a>
                        @if ($row['is_finalisasi_ready'])
                            <a href="{{ $row['rapor_pdf_route'] }}" target="_blank"
                                class="btn btn-sm text-white font-weight-bold"
                                style="background: #059669; border-radius: 8px;">
                                <i class="fa fa-print mr-1"></i> Cetak Nilai PDF
                            </a>
                        @endif
                    </div>
                    <button type="button" class="btn btn-sm btn-light border font-weight-semibold js-close-kr-modal"
                        data-modal-id="{{ $modalId }}" style="border-radius: 8px;">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endforeach

    @include('admin.penilaian.partials._finalisasi_modals')
@endsection

@push('js')
    <script>
        (function () {
            const tabButtons = document.querySelectorAll('[data-kr-tab]');
            const panelKelas = document.getElementById('krPanelKelas');
            const panelGuru = document.getElementById('krPanelGuru');
            const panelAudit = document.getElementById('krPanelAudit');
            const activeTabInput = document.getElementById('kr_active_tab');
            const searchInput = document.getElementById('krSearchInput');
            const emptyKelasRow = document.getElementById('krKelasSearchEmpty');
            const emptyGuruBox = document.getElementById('krGuruSearchEmpty');
            const emptyAuditRow = document.getElementById('krAuditSearchEmpty');
            const auditFilterBtns = document.querySelectorAll('.js-audit-action-filter');
            let currentAuditActionFilter = 'all';

            function switchTab(target) {
                const normalized = (target === 'guru' || target === 'audit') ? target : 'kelas';

                tabButtons.forEach(function (btn) {
                    const isActive = btn.getAttribute('data-kr-tab') === normalized;
                    btn.classList.toggle('is-active', isActive);
                    btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });

                if (panelKelas) panelKelas.hidden = normalized !== 'kelas';
                if (panelGuru) panelGuru.hidden = normalized !== 'guru';
                if (panelAudit) panelAudit.hidden = normalized !== 'audit';
                if (activeTabInput) activeTabInput.value = normalized;

                try {
                    const url = new URL(window.location.href);
                    if (normalized === 'guru' || normalized === 'audit') {
                        url.searchParams.set('tab', normalized);
                    } else {
                        url.searchParams.delete('tab');
                    }
                    window.history.replaceState({}, '', url.toString());
                } catch (_) {}
            }

            tabButtons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    switchTab(btn.getAttribute('data-kr-tab'));
                });
            });

            function applyAllSearchFilters() {
                const q = searchInput ? searchInput.value.trim().toLowerCase() : '';

                const kelasRows = document.querySelectorAll('#krKelasBody tr[data-kr-row]');
                let visibleKelas = 0;
                kelasRows.forEach(function (row) {
                    const hay = row.getAttribute('data-kr-row') || '';
                    const match = q === '' || hay.indexOf(q) !== -1;
                    row.classList.toggle('d-none', !match);
                    if (match) visibleKelas++;
                });
                if (emptyKelasRow) emptyKelasRow.classList.toggle('d-none', visibleKelas > 0);

                const ownerCards = document.querySelectorAll('#krPanelGuru .kr-owner-card[data-kr-owner]');
                let visibleOwners = 0;
                ownerCards.forEach(function (card) {
                    const hay = card.getAttribute('data-kr-owner') || '';
                    const match = q === '' || hay.indexOf(q) !== -1;
                    card.classList.toggle('d-none', !match);
                    if (match) visibleOwners++;
                });
                if (emptyGuruBox) emptyGuruBox.classList.toggle('d-none', visibleOwners > 0);

                const auditRows = document.querySelectorAll('#krAuditBody tr[data-kr-audit]');
                let visibleAudit = 0;
                auditRows.forEach(function (row) {
                    const hay = row.getAttribute('data-kr-audit') || '';
                    const act = row.getAttribute('data-kr-audit-action') || '';
                    const matchText = q === '' || hay.indexOf(q) !== -1;
                    const matchAction = currentAuditActionFilter === 'all' || act === currentAuditActionFilter;
                    const match = matchText && matchAction;
                    row.classList.toggle('d-none', !match);
                    if (match) visibleAudit++;
                });
                if (emptyAuditRow) emptyAuditRow.classList.toggle('d-none', visibleAudit > 0);
            }

            if (searchInput) {
                searchInput.addEventListener('input', applyAllSearchFilters);
            }

            auditFilterBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    currentAuditActionFilter = btn.getAttribute('data-audit-filter') || 'all';
                    auditFilterBtns.forEach(function (b) {
                        const isSel = b === btn;
                        b.classList.toggle('btn-dark', isSel);
                        b.classList.toggle('btn-light', !isSel);
                        b.classList.toggle('border', !isSel);
                    });
                    applyAllSearchFilters();
                });
            });

            document.addEventListener('click', function (e) {
                const openBtn = e.target.closest('.js-open-kr-modal');
                if (openBtn) {
                    const modal = document.getElementById(openBtn.getAttribute('data-modal-id'));
                    if (modal) {
                        if (modal.parentElement !== document.body) {
                            document.body.appendChild(modal);
                        }
                        modal.style.display = 'flex';
                    }
                    return;
                }

                const closeBtn = e.target.closest('.js-close-kr-modal');
                if (closeBtn) {
                    const modal = document.getElementById(closeBtn.getAttribute('data-modal-id'));
                    if (modal) modal.style.display = 'none';
                    return;
                }

                const modalBackdrop = e.target.classList && e.target.classList.contains('kr-detail-modal') ? e.target : null;
                if (modalBackdrop) {
                    modalBackdrop.style.display = 'none';
                    return;
                }

                const copyBtn = e.target.closest('.js-copy-wa');
                if (copyBtn) {
                    const text = copyBtn.getAttribute('data-copy-text') || '';
                    const originalHtml = copyBtn.innerHTML;
                    const done = function () {
                        copyBtn.innerHTML = '<i class="fa fa-check mr-1"></i> Tersalin!';
                        setTimeout(function () {
                            copyBtn.innerHTML = originalHtml;
                        }, 1800);
                    };

                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).then(done).catch(function () {});
                    } else {
                        const tmp = document.createElement('textarea');
                        tmp.value = text;
                        document.body.appendChild(tmp);
                        tmp.select();
                        try { document.execCommand('copy'); done(); } catch (_) {}
                        document.body.removeChild(tmp);
                    }
                }
            });
        })();
    </script>
@endpush

