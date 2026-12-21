@extends('layouts.app')

@section('title', 'Jurnal Mengajar KBM (SD)')

@section('content')
    @push('css')
        <style>
            .jm-header {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 0.85rem;
                margin-bottom: 1rem;
            }

            .jm-title-wrap {
                display: flex;
                align-items: center;
                gap: 0.85rem;
            }

            .jm-icon {
                width: 44px;
                height: 44px;
                border-radius: 12px;
                background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
                color: #ffffff;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 1.1rem;
                flex-shrink: 0;
                box-shadow: 0 6px 14px -6px rgba(234, 88, 12, 0.45);
            }

            .jm-title {
                margin: 0;
                font-size: 1.18rem;
                font-weight: 800;
                color: #0f172a;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 0.45rem;
            }

            .jm-pill {
                font-size: 0.67rem;
                font-weight: 700;
                padding: 0.16rem 0.55rem;
                border-radius: 999px;
                background: #fff7ed;
                border: 1px solid #fed7aa;
                color: #c2410c;
            }

            .jm-sub {
                font-size: 0.78rem;
                color: #64748b;
                margin-top: 0.15rem;
            }

            .jm-kpi-grid {
                display: grid;
                grid-template-columns: repeat(1, minmax(0, 1fr));
                gap: 0.75rem;
                margin-bottom: 1rem;
            }

            @media (min-width: 576px) {
                .jm-kpi-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (min-width: 992px) {
                .jm-kpi-grid {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                }
            }

            .jm-kpi-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 13px;
                padding: 0.85rem 1rem;
                box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
            }

            .jm-kpi-label {
                font-size: 0.7rem;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #64748b;
            }

            .jm-kpi-val {
                margin-top: 0.2rem;
                font-size: 1.35rem;
                font-weight: 800;
                color: #0f172a;
                line-height: 1.2;
            }

            .jm-kpi-foot {
                margin-top: 0.22rem;
                font-size: 0.71rem;
                color: #64748b;
            }

            .jm-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 14px;
                box-shadow: 0 2px 10px -4px rgba(15, 23, 42, 0.05);
                margin-bottom: 1rem;
                overflow: hidden;
            }

            .jm-card-head {
                padding: 0.85rem 1.05rem;
                border-bottom: 1px solid #f1f5f9;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 0.65rem;
            }

            .jm-card-title {
                margin: 0;
                font-size: 0.92rem;
                font-weight: 800;
                color: #0f172a;
                display: flex;
                align-items: center;
                gap: 0.45rem;
            }

            .jm-filter-form {
                padding: 0.9rem 1.05rem;
                display: flex;
                flex-wrap: wrap;
                align-items: flex-end;
                gap: 0.65rem;
            }

            .jm-filter-field {
                display: flex;
                flex-direction: column;
                gap: 0.22rem;
                min-width: 145px;
                flex: 1 1 145px;
            }

            .jm-filter-label {
                font-size: 0.68rem;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.03em;
                color: #64748b;
                margin: 0;
            }

            .jm-agenda-grid {
                padding: 0.9rem 1.05rem;
                display: grid;
                grid-template-columns: repeat(1, minmax(0, 1fr));
                gap: 0.65rem;
            }

            @media (min-width: 768px) {
                .jm-agenda-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (min-width: 1200px) {
                .jm-agenda-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            .jm-agenda-item {
                border: 1px solid #e2e8f0;
                border-left: 3px solid #ea580c;
                border-radius: 11px;
                padding: 0.72rem 0.85rem;
                background: #fcfcfd;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                gap: 0.5rem;
            }

            .jm-agenda-item.is-filled {
                border-left-color: #10b981;
                background: #f8fffc;
            }

            .jm-feed {
                padding: 0.9rem 1.05rem;
                display: flex;
                flex-direction: column;
                gap: 0.75rem;
            }

            .jm-entry-card {
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                padding: 0.85rem 1rem;
                background: #ffffff;
                transition: border-color 0.15s ease, box-shadow 0.15s ease;
            }

            .jm-entry-card:hover {
                border-color: #cbd5e1;
                box-shadow: 0 4px 12px -6px rgba(15, 23, 42, 0.1);
            }

            .jm-badge-soft {
                display: inline-flex;
                align-items: center;
                gap: 0.25rem;
                padding: 0.16rem 0.48rem;
                border-radius: 999px;
                font-size: 0.67rem;
                font-weight: 700;
            }

            .jm-badge-delay {
                background: #fef2f2;
                color: #b91c1c;
                border: 1px solid #fecaca;
            }

            .jm-badge-ontime {
                background: #ecfdf5;
                color: #047857;
                border: 1px solid #a7f3d0;
            }

            .jm-badge-tp {
                background: #eff6ff;
                color: #1d4ed8;
                border: 1px solid #bfdbfe;
            }

            .jm-switcher {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 0.4rem;
                margin-bottom: 0.9rem;
            }

            .jm-class-chip {
                display: inline-flex;
                align-items: center;
                padding: 0.34rem 0.75rem;
                border-radius: 9px;
                border: 1px solid #e2e8f0;
                background: #ffffff;
                color: #475569;
                font-size: 0.76rem;
                font-weight: 700;
                text-decoration: none !important;
            }

            .jm-class-chip.is-active {
                background: #ea580c;
                border-color: #ea580c;
                color: #ffffff;
            }
        </style>
    @endpush

    @php
        $portalMode = $portalMode ?? \App\Services\Kbm\JurnalMengajarService::PORTAL_ADMIN;
        $routePrefix = $routePrefix ?? 'jurnal-mengajar';
        $isAdminPortal = $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_ADMIN;
        $isWaliPortal = $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS;
        $isGuruMapelPortal = $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_GURU_MAPEL;
        $agendaBlocks = $agendaBlocks ?? collect();
        $jurnalList = $jurnalList ?? collect();
        $summary = $summary ?? [];
        $filters = $filters ?? [];
        $selectedDateString = $selectedDateString ?? now()->toDateString();
        $selectedDateLabel = $selectedDate->copy()->locale('id')->translatedFormat('l, d M Y');
        $userNipy = trim((string) ($nipy ?? ''));
    @endphp

    <div class="app-main__inner">
        <div class="jm-header">
            <div class="jm-title-wrap">
                <div class="jm-icon">
                    <i class="fa fa-book-open"></i>
                </div>
                <div>
                    <h1 class="jm-title">
                        <span>Jurnal Mengajar KBM</span>
                        <span class="jm-pill">Unit SD &bull; {{ $peranDiKelas ?: 'Admin' }}</span>
                    </h1>
                    <div class="jm-sub">
                        @if ($selectedTahunAjaran)
                            {{ $selectedTahunAjaran->full_label }}
                        @else
                            Tahun Ajaran belum aktif
                        @endif
                        @if ($selectedKelas)
                            &bull; Kelas <strong>{{ $selectedKelas->nama_kelas }}</strong>
                        @endif
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center" style="gap: 0.45rem;">
                @if ($isWaliPortal || $isGuruMapelPortal)
                    <a href="{{ route($isGuruMapelPortal ? 'guru-mapel.dashboard' : 'wali-kelas.dashboard', $isWaliPortal && $selectedKelas ? ['kelas_id' => $selectedKelas->sqid] : []) }}"
                        class="btn btn-sm btn-light border font-weight-semibold px-3"
                        style="border-radius: 9px; color: #334155;">
                        <i class="fa fa-arrow-left mr-1"></i> Dashboard
                    </a>
                @endif

                @if ($isEligible ?? false)
                    @can('create', \App\Models\Admin\Kbm\JurnalMengajar::class)
                        <a href="{{ route($routePrefix.'.create', \App\Support\Sqid::encodeQueryParams(array_filter([
                            'kelas_id' => $selectedKelas?->id,
                            'tanggal' => $selectedDateString,
                        ]))) }}"
                            class="btn btn-sm text-white font-weight-bold px-3 shadow-sm"
                            style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%); border-radius: 9px;">
                            <i class="fa fa-plus mr-1"></i> Catat Jurnal / Inval
                        </a>
                    @endcan
                @endif
            </div>
        </div>

        @if (! ($isEligible ?? false) && $isAdminPortal)
            <div class="alert alert-warning border-0 shadow-sm" style="border-radius: 12px;">
                <i class="fa fa-info-circle mr-1"></i>
                Modul Jurnal Mengajar KBM saat ini aktif khusus jenjang <strong>SD</strong>. Pilih unit SD atau pastikan Tahun Ajaran SD tersedia.
            </div>
        @else
            @if ($isWaliPortal && $kelasOptions->count() > 1)
                <div class="jm-switcher">
                    <span class="small font-weight-bold text-muted mr-1">Kelas Binaan SD:</span>
                    @foreach ($kelasOptions as $kelasOpt)
                        <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams([
                            'kelas_id' => $kelasOpt->id,
                            'tanggal' => $filters['tanggal'] ?? $selectedDateString,
                        ])) }}"
                            class="jm-class-chip {{ (int) ($selectedKelas?->id ?? 0) === (int) $kelasOpt->id ? 'is-active' : '' }}">
                            {{ $kelasOpt->nama_kelas }}
                        </a>
                    @endforeach
                </div>
            @endif

            <!-- KPI RINGKAS -->
            <div class="jm-kpi-grid">
                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Total Jurnal KBM</div>
                    <div class="jm-kpi-val">{{ $summary['total_jurnal'] ?? 0 }}</div>
                    <div class="jm-kpi-foot">
                        {{ $summary['terlaksana'] ?? 0 }} terlaksana &bull;
                        {{ $summary['inval'] ?? 0 }} inval &bull;
                        {{ $summary['tugas_mandiri'] ?? 0 }} tugas
                    </div>
                </div>

                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Jadwal Tanggal Ini</div>
                    <div class="jm-kpi-val" style="color: #ea580c;">
                        {{ $summary['agenda_terisi'] ?? 0 }} / {{ $summary['agenda_total'] ?? 0 }}
                    </div>
                    <div class="jm-kpi-foot">
                        @if ($isAdminPortal)
                            {{ $summary['kelas_belum_jurnal'] ?? 0 }} kelas SD belum isi jurnal
                        @else
                            {{ $summary['agenda_belum'] ?? 0 }} sesi belum diisi pada {{ $selectedDate->format('d/m') }}
                        @endif
                    </div>
                </div>

                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Keterlambatan Guru</div>
                    <div class="jm-kpi-val" style="color: {{ ($summary['guru_terlambat'] ?? 0) > 0 ? '#dc2626' : '#059669' }};">
                        {{ $summary['guru_terlambat'] ?? 0 }} <span style="font-size: 0.78rem; font-weight: 600;">sesi</span>
                    </div>
                    <div class="jm-kpi-foot">
                        Akumulasi {{ $summary['total_telat_menit'] ?? 0 }} menit (khusus guru)
                    </div>
                </div>

                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Kejadian Siswa Saat KBM</div>
                    <div class="jm-kpi-val" style="color: #0284c7;">
                        {{ $summary['kejadian_siswa'] ?? 0 }}
                    </div>
                    <div class="jm-kpi-foot">
                        {{ $summary['izin_pulang'] ?? 0 }} izin pulang &bull;
                        {{ $summary['sakit_sesi'] ?? 0 }} sakit sesi &bull;
                        {{ ($summary['izin_kegiatan'] ?? 0) + ($summary['alpa_sesi'] ?? 0) }} lain
                    </div>
                </div>
            </div>

            <!-- FILTER BAR -->
            <div class="jm-card">
                <form method="GET" action="{{ route($routePrefix.'.index') }}" class="jm-filter-form">
                    @if ($isAdminPortal)
                        <div class="jm-filter-field">
                            <label class="jm-filter-label" for="jm_ta">Tahun Ajaran</label>
                            <select name="tahun_ajaran_id" id="jm_ta" class="form-control form-control-sm">
                                @foreach ($tahunAjaranOptions as $taOpt)
                                    <option value="{{ $taOpt->sqid }}" @selected((string) ($filters['tahun_ajaran_id'] ?? '') === (string) $taOpt->id)>
                                        {{ $taOpt->full_label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    @if ($isAdminPortal || $isGuruMapelPortal)
                        <div class="jm-filter-field">
                            <label class="jm-filter-label" for="jm_kelas">Kelas SD</label>
                            <select name="kelas_id" id="jm_kelas" class="form-control form-control-sm">
                                <option value="">Semua Kelas SD</option>
                                @foreach ($kelasOptions as $kelasOpt)
                                    <option value="{{ $kelasOpt->sqid }}" @selected((string) ($filters['kelas_id'] ?? '') === (string) $kelasOpt->id)>
                                        {{ $kelasOpt->nama_kelas }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($selectedKelas)
                        <input type="hidden" name="kelas_id" value="{{ $selectedKelas->sqid }}">
                    @endif

                    @if ($isAdminPortal && $guruOptions->isNotEmpty())
                        <div class="jm-filter-field">
                            <label class="jm-filter-label" for="jm_guru">Guru Pengajar</label>
                            <select name="pengajar_nipy" id="jm_guru" class="form-control form-control-sm">
                                <option value="">Semua Guru</option>
                                @foreach ($guruOptions as $guruOpt)
                                    <option value="{{ $guruOpt->nipy }}" @selected((string) ($filters['pengajar_nipy'] ?? '') === (string) $guruOpt->nipy)>
                                        {{ $guruOpt->nama_gelar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="jm-filter-field" style="max-width: 170px;">
                        <label class="jm-filter-label" for="jm_tanggal">Tanggal KBM</label>
                        <input type="date" name="tanggal" id="jm_tanggal" class="form-control form-control-sm"
                            value="{{ $selectedDateString }}">
                    </div>

                    <div class="jm-filter-field">
                        <label class="jm-filter-label" for="jm_status">Status KBM</label>
                        <select name="status_kbm" id="jm_status" class="form-control form-control-sm">
                            <option value="">Semua Status</option>
                            @foreach ($statusOptions as $stKey => $stLabel)
                                <option value="{{ $stKey }}" @selected(($filters['status_kbm'] ?? '') === $stKey)>
                                    {{ $stLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="jm-filter-field" style="min-width: 180px;">
                        <label class="jm-filter-label" for="jm_search">Cari Materi / Mapel</label>
                        <input type="text" name="search" id="jm_search" class="form-control form-control-sm"
                            placeholder="Mapel, materi, guru, catatan..." value="{{ $filters['search'] ?? '' }}">
                    </div>

                    <div class="d-flex align-items-center" style="gap: 0.45rem; padding-bottom: 0.25rem;">
                        <div class="custom-control custom-checkbox mr-2">
                            <input type="checkbox" class="custom-control-input" id="jm_telat" name="hanya_terlambat" value="1"
                                @checked(($filters['hanya_terlambat'] ?? '') === '1')>
                            <label class="custom-control-label small font-weight-semibold text-dark" for="jm_telat">
                                Guru Terlambat
                            </label>
                        </div>

                        <button type="submit" class="btn btn-sm text-white font-weight-bold px-3"
                            style="background: #ea580c; border-radius: 8px;">
                            <i class="fa fa-filter mr-1"></i> Terapkan
                        </button>
                        <a href="{{ route($routePrefix.'.index', $isWaliPortal && $selectedKelas ? ['kelas_id' => $selectedKelas->sqid] : []) }}"
                            class="btn btn-sm btn-light border font-weight-semibold" style="border-radius: 8px;">
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- AGENDA JADWAL HARI TERPILIH (1-KLIK ISI JURNAL) -->
            <div class="jm-card">
                <div class="jm-card-head">
                    <div>
                        <h2 class="jm-card-title">
                            <i class="fa fa-calendar-check" style="color: #ea580c;"></i>
                            Jadwal KBM &bull; {{ $selectedDateLabel }}
                        </h2>
                        <div class="small text-muted">
                            Jam yang berurutan pada mapel sama otomatis tergabung dalam 1 blok sesi agar cukup 1x isi jurnal.
                        </div>
                    </div>
                </div>

                @if ($selectedDate->dayOfWeekIso > 5)
                    <div class="p-4 text-center text-muted small">
                        <i class="fa fa-coffee mr-1"></i> Tanggal terpilih jatuh pada akhir pekan (Sabtu/Minggu). Pilih hari Senin–Jumat untuk melihat blok jadwal reguler, atau gunakan tombol <strong>Catat Jurnal / Inval</strong> bila ada sesi tambahan.
                    </div>
                @elseif ($agendaBlocks->isEmpty())
                    <div class="p-4 text-center text-muted small">
                        Tidak ada jadwal KBM terjadwal sesuai filter pada hari ini.
                    </div>
                @else
                    <div class="jm-agenda-grid">
                        @foreach ($agendaBlocks as $block)
                            @php
                                $slot = $block['primary'];
                                $slotJurnal = $block['jurnal'] ?? null;
                                $isOtherTeacherSlot = (bool) ($block['isOtherTeacherSlot'] ?? false);
                                $slotKelas = $slot->relationLoaded('kelas') ? $slot->kelas : null;
                                $slotGuru = $slot->relationLoaded('guru') ? $slot->guru : null;
                            @endphp
                            <div class="jm-agenda-item {{ $slotJurnal ? 'is-filled' : '' }}">
                                <div>
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                        <span class="badge badge-light border font-weight-bold text-dark" style="font-size: 0.67rem;">
                                            {{ $block['jamRangeLabel'] }} &bull; {{ $block['span'] }} JP
                                        </span>
                                        @if ($slotJurnal)
                                            <span class="badge badge-success" style="font-size: 0.64rem;">
                                                <i class="fa fa-check mr-1"></i> Sudah Diisi
                                            </span>
                                        @else
                                            <span class="badge badge-warning text-dark" style="font-size: 0.64rem;">
                                                Belum Diisi
                                            </span>
                                        @endif
                                    </div>

                                    <div class="font-weight-bold text-dark" style="font-size: 0.88rem; line-height: 1.3;">
                                        {{ $slot->judul_tampil }}
                                    </div>

                                    <div class="small text-muted mt-1" style="font-size: 0.72rem;">
                                        Kelas <strong>{{ $slotKelas?->nama_kelas ?? '-' }}</strong>
                                        &bull; {{ $block['rentangWaktu'] }}
                                        @if ($slotGuru)
                                            <br>Guru Jadwal: {{ $slotGuru->nama_gelar }}
                                        @endif
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap align-items-center justify-content-between pt-2" style="border-top: 1px dashed #e2e8f0; gap: 0.35rem;">
                                    @if ($slotJurnal)
                                        <div class="d-flex flex-wrap align-items-center" style="gap: 0.3rem;">
                                            @if ($slotJurnal->is_guru_terlambat)
                                                <span class="jm-badge-soft jm-badge-delay">
                                                    <i class="fa fa-clock"></i> Telat {{ $slotJurnal->keterlambatan_guru_menit }}m
                                                </span>
                                            @endif
                                            @if ($slotJurnal->relationLoaded('presensiSesi') && $slotJurnal->presensiSesi->isNotEmpty())
                                                <span class="jm-badge-soft jm-badge-tp">
                                                    {{ $slotJurnal->presensiSesi->count() }} kondisi siswa
                                                </span>
                                            @endif
                                        </div>

                                        <div class="d-flex align-items-center" style="gap: 0.3rem;">
                                            <a href="{{ route($routePrefix.'.show', $slotJurnal) }}"
                                                class="btn btn-xs btn-light border font-weight-semibold" style="font-size: 0.71rem;">
                                                Detail
                                            </a>
                                            @can('update', $slotJurnal)
                                                <a href="{{ route($routePrefix.'.edit', $slotJurnal) }}"
                                                    class="btn btn-xs btn-outline-warning font-weight-bold" style="font-size: 0.71rem;">
                                                    <i class="fa fa-pen"></i> Edit
                                                </a>
                                            @endcan
                                        </div>
                                    @else
                                        <span class="small text-muted" style="font-size: 0.69rem;">
                                            {{ $isOtherTeacherSlot ? 'Diampu guru mapel' : 'Siap dicatat' }}
                                        </span>

                                        @can('create', [\App\Models\Admin\Kbm\JurnalMengajar::class, $slotKelas])
                                            <a href="{{ route($routePrefix.'.create', \App\Support\Sqid::encodeQueryParams(array_filter([
                                                'jadwal_pelajaran_id' => $slot->id,
                                                'kelas_id' => $slotKelas?->id,
                                                'tanggal' => $selectedDateString,
                                                'jam_mulai_ke' => $block['jamMulaiKe'],
                                                'jam_selesai_ke' => $block['jamSelesaiKe'],
                                                'mode' => $isOtherTeacherSlot ? 'inval' : null,
                                            ]))) }}"
                                                class="btn btn-xs font-weight-bold text-white px-2"
                                                style="background: {{ $isOtherTeacherSlot ? '#d97706' : '#ea580c' }}; border-radius: 7px; font-size: 0.72rem;">
                                                <i class="fa fa-{{ $isOtherTeacherSlot ? 'user-shield' : 'edit' }} mr-1"></i>
                                                {{ $isOtherTeacherSlot ? 'Isi sebagai Inval' : 'Isi Jurnal' }}
                                            </a>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- DAFTAR / RIWAYAT JURNAL KBM -->
            <div class="jm-card">
                <div class="jm-card-head">
                    <h2 class="jm-card-title">
                        <i class="fa fa-list-alt" style="color: #0284c7;"></i>
                        Catatan Jurnal Mengajar ({{ $jurnalList->count() }})
                    </h2>
                </div>

                @if ($jurnalList->isEmpty())
                    <div class="p-4 text-center text-muted small">
                        Belum ada catatan Jurnal Mengajar sesuai filter yang dipilih.
                    </div>
                @else
                    <div class="jm-feed">
                        @foreach ($jurnalList as $jurnal)
                            @php
                                $jKelas = $jurnal->relationLoaded('kelas') ? $jurnal->kelas : null;
                                $jPengajar = $jurnal->relationLoaded('pengajar') ? $jurnal->pengajar : null;
                                $jGuruJadwal = $jurnal->relationLoaded('guruJadwal') ? $jurnal->guruJadwal : null;
                                $jTps = $jurnal->relationLoaded('tujuanPembelajaran') ? $jurnal->tujuanPembelajaran : collect();
                                $jPresensi = $jurnal->relationLoaded('presensiSesi') ? $jurnal->presensiSesi : collect();
                            @endphp
                            <div class="jm-entry-card">
                                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center" style="gap: 0.38rem;">
                                            <span class="badge badge-dark" style="font-size: 0.67rem;">
                                                {{ $jurnal->tanggal_formatted }}
                                            </span>
                                            <span class="badge badge-light border text-dark font-weight-bold" style="font-size: 0.67rem;">
                                                Kelas {{ $jKelas?->nama_kelas ?? '-' }}
                                            </span>
                                            <span class="badge badge-light border text-muted font-weight-semibold" style="font-size: 0.67rem;">
                                                {{ $jurnal->rentang_jam_label }} &bull; {{ $jurnal->jumlah_jp }} JP
                                            </span>
                                            <span class="badge {{ $jurnal->status_kbm_badge_class }}" style="font-size: 0.67rem;">
                                                {{ $jurnal->status_kbm_label }}
                                            </span>

                                            @if ($jurnal->is_guru_terlambat)
                                                <span class="jm-badge-soft jm-badge-delay">
                                                    <i class="fa fa-clock"></i> Guru {{ $jurnal->keterlambatan_label }}
                                                </span>
                                            @else
                                                <span class="jm-badge-soft jm-badge-ontime">
                                                    <i class="fa fa-check-circle"></i> Guru Tepat Waktu
                                                </span>
                                            @endif
                                        </div>

                                        <h5 class="font-weight-bold text-dark mt-2 mb-1" style="font-size: 0.96rem;">
                                            {{ $jurnal->judul_tampil }}
                                        </h5>

                                        <div class="small text-muted" style="font-size: 0.75rem;">
                                            Pengajar: <strong class="text-dark">{{ $jPengajar?->nama_gelar ?? ($jurnal->pengajar_nipy ?: '-') }}</strong>
                                            @if ($jurnal->status_kbm === \App\Models\Admin\Kbm\JurnalMengajar::STATUS_INVAL && $jGuruJadwal)
                                                <span class="ml-1">&bull; Menggantikan: <strong>{{ $jGuruJadwal->nama_gelar }}</strong></span>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center" style="gap: 0.35rem;">
                                        <a href="{{ route($routePrefix.'.show', $jurnal) }}"
                                            class="btn btn-xs btn-light border font-weight-semibold" style="border-radius: 7px;">
                                            <i class="fa fa-eye mr-1"></i> Detail
                                        </a>
                                        @can('update', $jurnal)
                                            <a href="{{ route($routePrefix.'.edit', $jurnal) }}"
                                                class="btn btn-xs btn-outline-warning font-weight-bold" style="border-radius: 7px;">
                                                <i class="fa fa-pen"></i> Edit
                                            </a>
                                        @endcan
                                        @can('delete', $jurnal)
                                            <form method="POST" action="{{ route($routePrefix.'.destroy', $jurnal) }}"
                                                class="d-inline js-jm-delete-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-xs btn-outline-danger font-weight-bold"
                                                    style="border-radius: 7px;" title="Hapus Jurnal">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </div>

                                @if ($jurnal->is_guru_terlambat && filled($jurnal->keterangan_keterlambatan_guru))
                                    <div class="small px-2 py-1 rounded mb-2" style="background: #fef2f2; color: #991b1b; border-left: 3px solid #ef4444;">
                                        <strong>Keterangan Keterlambatan Guru:</strong> {{ $jurnal->keterangan_keterlambatan_guru }}
                                    </div>
                                @endif

                                <div class="text-dark" style="font-size: 0.82rem; line-height: 1.45;">
                                    <strong>Materi:</strong> {{ $jurnal->ringkasan_materi }}
                                </div>

                                @if (filled($jurnal->tugas_pr) || filled($jurnal->catatan_kbm))
                                    <div class="small text-muted mt-1" style="font-size: 0.74rem;">
                                        @if (filled($jurnal->tugas_pr))
                                            <span class="mr-3"><strong class="text-dark">Tugas/PR:</strong> {{ $jurnal->tugas_pr }}</span>
                                        @endif
                                        @if (filled($jurnal->catatan_kbm))
                                            <span><strong class="text-dark">Catatan:</strong> {{ $jurnal->catatan_kbm }}</span>
                                        @endif
                                    </div>
                                @endif

                                @if ($jTps->isNotEmpty() || $jPresensi->isNotEmpty())
                                    <div class="d-flex flex-wrap align-items-center mt-2 pt-2" style="border-top: 1px dashed #e2e8f0; gap: 0.35rem;">
                                        @foreach ($jTps as $tp)
                                            <span class="jm-badge-soft jm-badge-tp" title="{{ $tp->tujuan_pembelajaran }}">
                                                TP: {{ $tp->kode_tp }}
                                            </span>
                                        @endforeach

                                        @foreach ($jPresensi as $ps)
                                            @php
                                                $psStudent = $ps->relationLoaded('anggotaKelas') && $ps->anggotaKelas?->relationLoaded('siswa')
                                                    ? $ps->anggotaKelas->siswa
                                                    : null;
                                            @endphp
                                            <span class="badge {{ $ps->status_sesi_badge_class }}" style="font-size: 0.67rem;"
                                                title="{{ $ps->keterangan }}">
                                                {{ $psStudent?->nama_lengkap ?? 'Siswa' }}: {{ $ps->status_sesi_label }}
                                                @if (filled($ps->keterangan))
                                                    ({{ $ps->keterangan }})
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection

@push('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.js-jm-delete-form').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Hapus Jurnal Mengajar?',
                            text: 'Catatan jurnal beserta presensi khusus sesi ini akan dihapus.',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#dc2626',
                            cancelButtonColor: '#64748b',
                            confirmButtonText: 'Ya, Hapus',
                            cancelButtonText: 'Batal'
                        }).then(function (result) {
                            if (result.isConfirmed) {
                                form.submit();
                            }
                        });
                    } else if (window.confirm('Hapus jurnal mengajar ini?')) {
                        form.submit();
                    }
                });
            });
        });
    </script>
@endpush
