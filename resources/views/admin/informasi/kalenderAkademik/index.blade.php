@extends('layouts.appui')

@section('title')
    <title>Kalender Akademik &amp; Agenda Sekolah - PION Yayasan Prima Insani</title>
@endsection

@push('css')
    <style>
        .ka-filter-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.85rem;
            align-items: end;
        }

        @media (min-width: 768px) {
            .ka-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1120px) {
            .ka-filter-grid {
                grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr) minmax(0, 1.1fr) minmax(0, 0.85fr);
            }
        }

        .ka-kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 992px) {
            .ka-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .ka-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 0.9rem 1.05rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .ka-kpi-label {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .ka-kpi-value {
            font-size: 1.38rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
            margin-top: 0.2rem;
            font-variant-numeric: tabular-nums;
        }

        .ka-kpi-icon {
            width: 40px;
            height: 40px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }

        .ka-calendar-card {
            background: #ffffff;
            border: 1px solid #e2e8f0 !important;
            border-radius: 16px;
            overflow: hidden;
            margin-bottom: 1rem;
        }

        .ka-calendar-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.95rem 1.2rem;
            border-bottom: 1px solid #f1f5f9;
        }

        .ka-legend-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            padding: 0.65rem 1.2rem;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.72rem;
        }

        .ka-legend-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.2rem 0.55rem;
            border-radius: 999px;
            font-weight: 600;
            border: 1px solid transparent;
        }

        .ka-legend-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .ka-grid-scroll {
            overflow-x: auto;
        }

        .ka-grid {
            width: 100%;
            min-width: 720px;
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
        }

        .ka-weekday-head {
            padding: 0.55rem 0.6rem;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            text-align: center;
            color: #475569;
            background: #f8fafc;
            border-right: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
        }

        .ka-weekday-head.is-weekend {
            color: #be123c;
            background: #fff5f5;
        }

        .ka-weekday-head:nth-child(7n) {
            border-right: 0;
        }

        .ka-day-cell {
            min-height: 102px;
            padding: 0.45rem;
            border-right: 1px solid #f1f5f9;
            border-bottom: 1px solid #f1f5f9;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            gap: 0.28rem;
            transition: background 0.12s ease;
        }

        .ka-day-cell:nth-child(7n) {
            border-right: 0;
        }

        .ka-day-cell.is-outside {
            background: #f8fafc;
            opacity: 0.58;
        }

        .ka-day-cell.is-weekend {
            background: #fffafa;
        }

        .ka-day-cell.is-holiday {
            background: #fff5f5;
        }

        .ka-day-cell.is-today {
            box-shadow: inset 0 0 0 2px #ea580c;
        }

        .ka-day-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0.1rem;
        }

        .ka-day-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 24px;
            padding: 0 5px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
            color: #334155;
        }

        .ka-day-cell.is-weekend .ka-day-num,
        .ka-day-cell.is-holiday .ka-day-num {
            color: #be123c;
        }

        .ka-day-cell.is-today .ka-day-num {
            background: #ea580c;
            color: #ffffff;
        }

        .ka-add-btn {
            opacity: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            border-radius: 6px;
            background: #fff7ed;
            color: #ea580c !important;
            border: 1px solid #fed7aa;
            font-size: 0.65rem;
            text-decoration: none !important;
            transition: opacity 0.12s ease;
        }

        .ka-day-cell:hover .ka-add-btn {
            opacity: 1;
        }

        .ka-event-chip {
            display: block;
            padding: 0.2rem 0.4rem;
            border-radius: 6px;
            border-left: 3px solid transparent;
            font-size: 0.68rem;
            font-weight: 600;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            text-decoration: none !important;
        }

        .ka-more-link {
            display: inline-block;
            border: 0;
            background: transparent;
            padding: 0.1rem 0.25rem;
            color: #c2410c;
            font-size: 0.66rem;
            font-weight: 700;
            cursor: pointer;
            text-align: left;
        }

        .ka-more-link:hover {
            text-decoration: underline;
        }

        .ka-workspace-card {
            background: #ffffff;
            border: 1px solid #e2e8f0 !important;
            border-radius: 16px;
            overflow: hidden;
        }

        .ka-tab-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.9rem 1.2rem;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
        }

        .ka-seg-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
            padding: 0.28rem;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
        }

        .ka-seg-btn {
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

        .ka-seg-btn:hover {
            color: #0f172a;
        }

        .ka-seg-btn.is-active {
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(234, 88, 12, 0.28);
        }

        .ka-tab-count {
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

        .ka-seg-btn.is-active .ka-tab-count {
            background: rgba(255, 255, 255, 0.24);
            color: #ffffff;
        }

        .ka-search-wrap {
            position: relative;
            min-width: 220px;
            flex: 0 1 280px;
        }

        .ka-search-wrap i {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.78rem;
            pointer-events: none;
        }

        .ka-search-input {
            width: 100%;
            padding: 0.42rem 0.75rem 0.42rem 2rem;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            font-size: 0.8rem;
            color: #0f172a;
            background: #f8fafc;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        .ka-search-input:focus {
            outline: none;
            background: #ffffff;
            border-color: #ea580c;
            box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.12);
        }

        .ka-tab-panel[hidden] {
            display: none !important;
        }
    </style>
@endpush

@section('content')
    @php
        $allTaKey = \App\Services\Admin\Informasi\KalenderAkademikService::FILTER_TAHUN_AJARAN_ALL;
        $activeFilters = $filters ?? ['tahun_ajaran_id' => $allTaKey, 'unit' => '', 'kategori' => '', 'bulan' => now()->format('Y-m')];
        $canManage = (bool) ($canManage ?? false);
        $monthStats = $monthStats ?? ['total_events' => 0, 'holiday_days' => 0, 'effective_days' => 0, 'ujian_rapor_count' => 0];
        $presetTaId = is_numeric($activeFilters['tahun_ajaran_id'] ?? null)
            ? (int) $activeFilters['tahun_ajaran_id']
            : ($activeTahunAjaran?->id ?? $tahunAjaranOptions->first()?->id);
        $currentMonthYmd = \Carbon\Carbon::now('Asia/Jakarta')->format('Y-m');
        $activeTab = request()->query('tab') === 'daftar' ? 'daftar' : 'kalender';
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-date" style="color: white;"></i>
                    </div>
                    <div>
                        Kalender Akademik &amp; Agenda Sekolah
                        @if (! $canManage)
                            <span class="badge badge-light border text-muted ml-1 align-middle" style="font-size: 0.7rem;">
                                <i class="fa fa-eye mr-1"></i> Lihat Saja
                            </span>
                        @endif
                        <div class="page-title-subheading">
                            Jadwal kegiatan sekolah, asesmen STS/SAS, pembagian rapor, serta penetapan hari libur yang terintegrasi dengan Presensi Siswa &amp; Dashboard.
                        </div>
                    </div>
                </div>

                @if ($canManage)
                    <div class="page-title-actions d-flex flex-wrap gap-2">
                        @if ($presetTaId)
                            <form method="POST" action="{{ route('kalender-akademik.preset-libur') }}" class="d-inline">
                                @csrf
                                <input type="hidden" name="tahun_ajaran_id" value="{{ $presetTaId }}">
                                <input type="hidden" name="year" value="{{ $selectedYear }}">
                                <input type="hidden" name="bulan" value="{{ $bulan }}">
                                <button type="submit" class="btn btn-light border shadow-sm font-weight-semibold"
                                    style="border-radius: 10px;"
                                    onclick="return confirm('Tambahkan daftar hari libur nasional tetap tahun {{ $selectedYear }} ke kalender?')">
                                    <i class="fa fa-magic text-danger mr-1"></i> Impor Libur Nasional {{ $selectedYear }}
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('kalender-akademik.create') }}"
                            class="btn text-white shadow-sm font-weight-semibold"
                            style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 10px;">
                            <i class="fa fa-plus mr-1"></i> Tambah Agenda / Libur
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <!-- FILTER BAR -->
        <div class="filter-card">
            <div class="filter-card-header">
                <div class="filter-card-title">
                    <span class="filter-card-icon"><i class="fa fa-sliders-h"></i></span>
                    <span>Filter Kalender Akademik</span>
                    <span class="badge" style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa;">
                        {{ $bulanLabel }}
                    </span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="filter-count-pill">
                        <i class="fa fa-calendar-check text-primary"></i>
                        <strong>{{ $events->count() }}</strong> Agenda Terdaftar
                    </span>
                </div>
            </div>
            <div class="filter-card-body">
                <form method="GET" action="{{ route('kalender-akademik.index') }}" class="ka-filter-grid">
                    <input type="hidden" name="tab" id="ka_active_tab" value="{{ $activeTab }}">
                    <div>
                        <label for="ka_ta" class="filter-label">Tahun Ajaran</label>
                        <select name="tahun_ajaran_id" id="ka_ta" class="filter-control" onchange="this.form.submit()">
                            <option value="{{ $allTaKey }}" @selected(($activeFilters['tahun_ajaran_id'] ?? '') === $allTaKey)>
                                Semua Tahun Ajaran
                            </option>
                            @foreach ($tahunAjaranOptions as $ta)
                                <option value="{{ $ta->id }}" @selected((string) ($activeFilters['tahun_ajaran_id'] ?? '') === (string) $ta->id)>
                                    {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="ka_bulan" class="filter-label">Bulan Kalender</label>
                        <input type="month" name="bulan" id="ka_bulan" value="{{ $bulan }}"
                            class="filter-control" onchange="this.form.submit()">
                    </div>

                    <div>
                        <label for="ka_kategori" class="filter-label">Kategori</label>
                        <select name="kategori" id="ka_kategori" class="filter-control" onchange="this.form.submit()">
                            <option value="">Semua Kategori</option>
                            @foreach ($kategoriOptions as $kode => $label)
                                <option value="{{ $kode }}" @selected(($activeFilters['kategori'] ?? '') === $kode)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="ka_unit" class="filter-label">Unit</label>
                        <select name="unit" id="ka_unit" class="filter-control" onchange="this.form.submit()">
                            <option value="">Semua Tampilan Unit</option>
                            @foreach ($unitOptions as $unitOpt)
                                <option value="{{ $unitOpt }}" @selected(($activeFilters['unit'] ?? '') === $unitOpt)>
                                    {{ $unitOpt }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <!-- KPI BULANAN -->
        <div class="ka-kpi-grid">
            <div class="ka-kpi-card">
                <div>
                    <div class="ka-kpi-label">Hari Efektif ({{ $bulanLabel }})</div>
                    <div class="ka-kpi-value" style="color: #2563eb;">{{ $monthStats['effective_days'] }} Hari</div>
                </div>
                <span class="ka-kpi-icon" style="background: #eff6ff; color: #2563eb;"><i class="fa fa-school"></i></span>
            </div>
            <div class="ka-kpi-card">
                <div>
                    <div class="ka-kpi-label">Hari Libur ({{ $bulanLabel }})</div>
                    <div class="ka-kpi-value" style="color: #dc2626;">{{ $monthStats['holiday_days'] }} Hari</div>
                </div>
                <span class="ka-kpi-icon" style="background: #fef2f2; color: #dc2626;"><i class="fa fa-umbrella-beach"></i></span>
            </div>
            <div class="ka-kpi-card">
                <div>
                    <div class="ka-kpi-label">Agenda Bulan Ini</div>
                    <div class="ka-kpi-value" style="color: #059669;">{{ $monthStats['total_events'] }} Agenda</div>
                </div>
                <span class="ka-kpi-icon" style="background: #ecfdf5; color: #059669;"><i class="fa fa-calendar-alt"></i></span>
            </div>
            <div class="ka-kpi-card">
                <div>
                    <div class="ka-kpi-label">Asesmen &amp; Rapor</div>
                    <div class="ka-kpi-value" style="color: #ea580c;">{{ $monthStats['ujian_rapor_count'] }} Jadwal</div>
                </div>
                <span class="ka-kpi-icon" style="background: #fff7ed; color: #ea580c;"><i class="fa fa-file-signature"></i></span>
            </div>
        </div>

        <!-- TABBED WORKSPACE: KALENDER BULANAN & DAFTAR AGENDA -->
        <div class="ka-workspace-card shadow-sm">
            <div class="ka-tab-bar">
                <div class="ka-seg-tabs" role="tablist" aria-label="Tampilan Kalender Akademik">
                    <button type="button"
                        role="tab"
                        id="kaTabBtnKalender"
                        aria-selected="{{ $activeTab === 'kalender' ? 'true' : 'false' }}"
                        aria-controls="kaPanelKalender"
                        data-ka-tab="kalender"
                        class="ka-seg-btn {{ $activeTab === 'kalender' ? 'is-active' : '' }}">
                        <i class="fa fa-calendar-alt"></i>
                        <span>Kalender Bulanan</span>
                        <span class="ka-tab-count">{{ $monthEvents->count() }}</span>
                    </button>
                    <button type="button"
                        role="tab"
                        id="kaTabBtnDaftar"
                        aria-selected="{{ $activeTab === 'daftar' ? 'true' : 'false' }}"
                        aria-controls="kaPanelDaftar"
                        data-ka-tab="daftar"
                        class="ka-seg-btn {{ $activeTab === 'daftar' ? 'is-active' : '' }}">
                        <i class="fa fa-list-ul"></i>
                        <span>Daftar Agenda &amp; Libur</span>
                        <span class="ka-tab-count">{{ $events->count() }}</span>
                    </button>
                </div>

                <div class="ka-search-wrap {{ $activeTab === 'daftar' ? '' : 'd-none' }}" id="kaSearchWrap">
                    <i class="fa fa-search"></i>
                    <input type="search" id="kaDaftarSearch" class="ka-search-input"
                        placeholder="Cari judul, unit, atau kategori...">
                </div>
            </div>

            <!-- PANEL 1: KALENDER BULANAN INTERAKTIF -->
            <div id="kaPanelKalender"
                role="tabpanel"
                aria-labelledby="kaTabBtnKalender"
                class="ka-tab-panel"
                @if ($activeTab !== 'kalender') hidden @endif>
                <div class="ka-calendar-toolbar">
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center"
                            style="width: 34px; height: 34px; border-radius: 10px; background: #fff7ed; color: #ea580c;">
                            <i class="fa fa-calendar"></i>
                        </span>
                        <div>
                            <h6 class="mb-0 font-weight-bold text-dark">{{ $bulanLabel }}</h6>
                            <small class="text-muted">Klik ikon <strong>+</strong> pada tanggal (Admin) untuk menambah agenda atau hari libur.</small>
                        </div>
                    </div>

                    <div class="btn-group btn-group-sm">
                        <a href="{{ route('kalender-akademik.index', array_merge(request()->query(), ['bulan' => $prevBulan, 'tab' => 'kalender'])) }}"
                            class="btn btn-light border font-weight-semibold">
                            <i class="fa fa-chevron-left mr-1"></i> Sebelumnya
                        </a>
                        <a href="{{ route('kalender-akademik.index', array_merge(request()->query(), ['bulan' => $currentMonthYmd, 'tab' => 'kalender'])) }}"
                            class="btn btn-light border font-weight-semibold">
                            Bulan Ini
                        </a>
                        <a href="{{ route('kalender-akademik.index', array_merge(request()->query(), ['bulan' => $nextBulan, 'tab' => 'kalender'])) }}"
                            class="btn btn-light border font-weight-semibold">
                            Berikutnya <i class="fa fa-chevron-right ml-1"></i>
                        </a>
                    </div>
                </div>

                <div class="ka-legend-strip">
                    @foreach ($kategoriMeta as $meta)
                        <span class="ka-legend-pill"
                            style="background: {{ $meta['bg'] }}; border-color: {{ $meta['border'] }}; color: {{ $meta['text'] }};">
                            <span class="ka-legend-dot" style="background: {{ $meta['dot'] }};"></span>
                            {{ $meta['short'] }}
                        </span>
                    @endforeach
                </div>

                <div class="ka-grid-scroll">
                    <div class="ka-grid">
                        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $idx => $dayName)
                            <div class="ka-weekday-head {{ $idx >= 5 ? 'is-weekend' : '' }}">{{ $dayName }}</div>
                        @endforeach

                        @foreach ($calendarWeeks as $week)
                            @foreach ($week as $cell)
                                @php
                                    $cellClasses = array_filter([
                                        'ka-day-cell',
                                        ! $cell['in_month'] ? 'is-outside' : null,
                                        $cell['is_weekend'] ? 'is-weekend' : null,
                                        $cell['is_holiday'] ? 'is-holiday' : null,
                                        $cell['is_today'] ? 'is-today' : null,
                                    ]);
                                    $visibleEvents = array_slice($cell['events'], 0, 3);
                                    $remainingCount = max(0, count($cell['events']) - 3);
                                @endphp
                                <div class="{{ implode(' ', $cellClasses) }}">
                                    <div class="ka-day-head">
                                        <span class="ka-day-num">{{ $cell['day'] }}</span>
                                        @if ($canManage)
                                            <a href="{{ route('kalender-akademik.create', ['tanggal' => $cell['date']]) }}"
                                                class="ka-add-btn" title="Tambah agenda pada {{ $cell['date'] }}">
                                                <i class="fa fa-plus"></i>
                                            </a>
                                        @endif
                                    </div>

                                    @foreach ($visibleEvents as $ev)
                                        @php
                                            $meta = $ev->kategoriMeta();
                                            $canEditEv = $canManage && (auth()->user() === null || auth()->user()->can('update', $ev));
                                            $jamSuffix = $ev->jam_formatted !== '-' ? ' • '.$ev->jam_formatted.' WIB' : '';
                                        @endphp
                                        @if ($canEditEv)
                                            <a href="{{ route('kalender-akademik.edit', $ev) }}"
                                                class="ka-event-chip"
                                                title="{{ $ev->judul }} ({{ $meta['short'] }} • {{ $ev->unit }}{{ $jamSuffix }})"
                                                style="background: {{ $meta['bg'] }}; border-left-color: {{ $meta['dot'] }}; color: {{ $meta['text'] }};">
                                                {{ $ev->jam_formatted !== '-' ? $ev->jam_formatted.' ' : '' }}{{ $ev->judul }}
                                            </a>
                                        @else
                                            <span class="ka-event-chip"
                                                title="{{ $ev->judul }} ({{ $meta['short'] }} • {{ $ev->unit }}{{ $jamSuffix }})"
                                                style="background: {{ $meta['bg'] }}; border-left-color: {{ $meta['dot'] }}; color: {{ $meta['text'] }};">
                                                {{ $ev->jam_formatted !== '-' ? $ev->jam_formatted.' ' : '' }}{{ $ev->judul }}
                                            </span>
                                        @endif
                                    @endforeach

                                    @if ($remainingCount > 0)
                                        <button type="button" class="ka-more-link" data-open-daftar="true">
                                            +{{ $remainingCount }} agenda lainnya
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- PANEL 2: DAFTAR AGENDA & HARI LIBUR -->
            <div id="kaPanelDaftar"
                role="tabpanel"
                aria-labelledby="kaTabBtnDaftar"
                class="ka-tab-panel"
                @if ($activeTab !== 'daftar') hidden @endif>
                <div class="px-4 py-2 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <small class="text-muted">Menampilkan seluruh jadwal sesuai filter Tahun Ajaran, Kategori, &amp; Unit.</small>
                    <span class="badge badge-light border text-dark px-2 py-1" id="kaDaftarCountBadge">{{ $events->count() }} Data</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 5%;" class="text-center">No</th>
                                <th style="width: 19%;">Tanggal &amp; Jam</th>
                                <th style="width: 26%;">Judul Kegiatan / Libur</th>
                                <th style="width: 17%;">Kategori</th>
                                <th style="width: 11%;">Unit</th>
                                <th style="width: 12%;" class="text-center">Status Libur</th>
                                @if ($canManage)
                                    <th style="width: 10%;" class="text-center">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody id="kaDaftarBody">
                            @forelse ($events as $item)
                                @php
                                    $meta = $item->kategoriMeta();
                                    $schoolLabel = $item->relationLoaded('sekolah') && $item->sekolah
                                        ? ($item->sekolah->kode_unit ?: $item->sekolah->nama_sekolah)
                                        : ($item->unit ?: 'Semua Unit');
                                    $searchHaystack = mb_strtolower(implode(' ', array_filter([
                                        $item->judul,
                                        $item->keterangan,
                                        $meta['label'] ?? '',
                                        $meta['short'] ?? '',
                                        $schoolLabel,
                                        $item->tanggal_label,
                                    ])));
                                @endphp
                                <tr data-ka-search="{{ $searchHaystack }}">
                                    <td class="text-center text-muted font-weight-semibold">{{ $loop->iteration }}</td>
                                    <td>
                                        <div class="font-weight-bold text-dark">{{ $item->tanggal_label }}</div>
                                        <div class="small text-muted">
                                            @if ($item->durasi_hari > 1)
                                                {{ $item->durasi_hari }} hari
                                            @endif
                                            @if ($item->jam_formatted !== '-')
                                                {{ $item->durasi_hari > 1 ? ' • ' : '' }}{{ $item->jam_formatted }} WIB
                                            @elseif ($item->durasi_hari <= 1)
                                                Seharian
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="font-weight-bold text-dark">{{ $item->judul }}</div>
                                        @if (filled($item->keterangan))
                                            <small class="text-muted d-block">{{ \Illuminate\Support\Str::limit($item->keterangan, 75) }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $meta['badge_class'] }} px-2 py-1">
                                            {{ $meta['short'] }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-light border text-dark px-2 py-1">{{ $schoolLabel }}</span>
                                    </td>
                                    <td class="text-center">
                                        @if ($item->is_hari_libur)
                                            <span class="badge badge-danger px-2 py-1">Hari Libur</span>
                                        @else
                                            <span class="badge badge-light border text-muted px-2 py-1">Hari Efektif</span>
                                        @endif
                                    </td>
                                    @if ($canManage)
                                        <td class="text-center">
                                            @php
                                                $canEditItem = auth()->user() === null || auth()->user()->can('update', $item);
                                                $canDeleteItem = auth()->user() === null || auth()->user()->can('delete', $item);
                                            @endphp
                                            @if ($canEditItem || $canDeleteItem)
                                                <x-action-dropdown>
                                                    @if ($canEditItem)
                                                        <a href="{{ route('kalender-akademik.edit', $item) }}" class="action-dropdown-item" role="menuitem">
                                                            <i class="fa fa-edit text-primary action-item-icon"></i>
                                                            <span>Ubah Agenda</span>
                                                        </a>
                                                    @endif
                                                    @if ($canEditItem && $canDeleteItem)
                                                        <div class="action-dropdown-divider"></div>
                                                    @endif
                                                    @if ($canDeleteItem)
                                                        <form action="{{ route('kalender-akademik.destroy', $item) }}" method="POST" class="delete-form">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="button" class="action-dropdown-item action-dropdown-item--danger delete-button" role="menuitem">
                                                                <i class="fa fa-trash action-item-icon"></i>
                                                                <span>Hapus Agenda</span>
                                                            </button>
                                                        </form>
                                                    @endif
                                                </x-action-dropdown>
                                            @else
                                                <span class="badge badge-light border text-muted" title="Agenda global hanya dapat diubah oleh Super Admin Yayasan">
                                                    <i class="fa fa-globe mr-1"></i>Global
                                                </span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canManage ? 7 : 6 }}" class="text-center py-5 text-muted">
                                        <div class="d-inline-flex align-items-center justify-content-center mb-2"
                                            style="width: 44px; height: 44px; border-radius: 12px; background: #fff7ed; color: #ea580c;">
                                            <i class="fa fa-calendar-times"></i>
                                        </div>
                                        <div class="font-weight-bold text-dark">Belum Ada Agenda Kalender Akademik</div>
                                        <div class="small text-muted">Tambahkan hari libur nasional, libur semester, atau agenda asesmen sekolah.</div>
                                    </td>
                                </tr>
                            @endforelse
                            @if ($events->isNotEmpty())
                                <tr id="kaDaftarSearchEmpty" class="d-none">
                                    <td colspan="{{ $canManage ? 7 : 6 }}" class="text-center py-4 text-muted">
                                        <i class="fa fa-search mr-1"></i> Tidak ada agenda yang cocok dengan kata kunci pencarian.
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('js')
    <script>
        (function () {
            const tabButtons = document.querySelectorAll('[data-ka-tab]');
            const panelKalender = document.getElementById('kaPanelKalender');
            const panelDaftar = document.getElementById('kaPanelDaftar');
            const searchWrap = document.getElementById('kaSearchWrap');
            const activeTabInput = document.getElementById('ka_active_tab');
            const searchInput = document.getElementById('kaDaftarSearch');
            const countBadge = document.getElementById('kaDaftarCountBadge');
            const emptySearchRow = document.getElementById('kaDaftarSearchEmpty');

            function switchTab(target) {
                const normalized = target === 'daftar' ? 'daftar' : 'kalender';

                tabButtons.forEach(function (btn) {
                    const isActive = btn.getAttribute('data-ka-tab') === normalized;
                    btn.classList.toggle('is-active', isActive);
                    btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });

                if (panelKalender) {
                    panelKalender.hidden = normalized !== 'kalender';
                }
                if (panelDaftar) {
                    panelDaftar.hidden = normalized !== 'daftar';
                }
                if (searchWrap) {
                    searchWrap.classList.toggle('d-none', normalized !== 'daftar');
                }
                if (activeTabInput) {
                    activeTabInput.value = normalized;
                }

                try {
                    const url = new URL(window.location.href);
                    if (normalized === 'daftar') {
                        url.searchParams.set('tab', 'daftar');
                    } else {
                        url.searchParams.delete('tab');
                    }
                    window.history.replaceState({}, '', url.toString());
                } catch (_) {}
            }

            tabButtons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    switchTab(btn.getAttribute('data-ka-tab'));
                });
            });

            document.querySelectorAll('[data-open-daftar]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    switchTab('daftar');
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    const q = searchInput.value.trim().toLowerCase();
                    const rows = document.querySelectorAll('#kaDaftarBody tr[data-ka-search]');
                    let visible = 0;

                    rows.forEach(function (row) {
                        const haystack = row.getAttribute('data-ka-search') || '';
                        const match = q === '' || haystack.indexOf(q) !== -1;
                        row.classList.toggle('d-none', !match);
                        if (match) {
                            visible++;
                        }
                    });

                    if (countBadge) {
                        countBadge.textContent = visible + ' Data';
                    }
                    if (emptySearchRow) {
                        emptySearchRow.classList.toggle('d-none', visible > 0);
                    }
                });
            }
        })();
    </script>
@endpush

