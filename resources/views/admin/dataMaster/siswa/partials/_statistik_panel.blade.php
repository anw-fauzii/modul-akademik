@php
    $payload = $statistikPayload ?? null;
    $siswaStat = $payload['siswa'] ?? ($siswa ?? null);
    $periodeStat = $payload['periode'] ?? \App\Models\Admin\Penilaian\PeriodeTp::PERIODE_SEMESTER;
    $timelineRows = $payload['timelineRows'] ?? collect();
    $cumulative = $payload['cumulativeSummary'] ?? [];
    $selectedPeriod = $payload['selectedPeriod'] ?? null;
    $hasHistory = (bool) ($payload['hasHistory'] ?? false);
    $presensiCum = $cumulative['presensi'] ?? [];
    $selectedAnggotaSqid = $selectedPeriod['anggota']?->sqid ?? '';
    $pdfLink = $statistikPdfUrl ?? null;
    if ($pdfLink && $selectedAnggotaSqid !== '') {
        $pdfLink = $pdfLink.'?'.http_build_query([
            'riwayat_anggota_id' => $selectedAnggotaSqid,
            'periode' => $periodeStat,
        ]);
    }
    $raporBaseLink = $statistikRaporUrl ?? null;
    $raporStatus = $selectedPeriod['rapor_print_status'] ?? null;
    $canPrintNilai = (bool) ($raporStatus['can_print_nilai'] ?? ($selectedPeriod['is_sd'] ?? false));
    $raporBlockedReason = $raporStatus['blocked_reason'] ?? (($selectedPeriod['is_sd'] ?? false) ? null : 'Cetak PDF Nilai Rapor saat ini tersedia khusus untuk jenjang SD.');
    $raporStatusLabel = $raporStatus['status_label'] ?? ($canPrintNilai ? 'Siap Cetak' : 'Khusus SD');
    $raporBadgeClass = $raporStatus['badge_class'] ?? ($canPrintNilai ? 'badge-success' : 'badge-secondary');
    $raporNilaiLink = null;
    $raporIdentitasLink = null;
    if ($raporBaseLink && $selectedAnggotaSqid !== '') {
        $raporNilaiLink = $raporBaseLink.'?'.http_build_query([
            'riwayat_anggota_id' => $selectedAnggotaSqid,
            'periode' => $periodeStat,
            'jenis' => 'nilai',
        ]);
        $raporIdentitasLink = $raporBaseLink.'?'.http_build_query([
            'riwayat_anggota_id' => $selectedAnggotaSqid,
            'periode' => $periodeStat,
            'jenis' => 'identitas',
        ]);
    }
@endphp

<div class="ss-wrap" data-statistik-url="{{ $statistikEndpointUrl ?? '' }}"
    data-selected-riwayat="{{ $selectedAnggotaSqid }}"
    data-selected-periode="{{ $periodeStat }}">
    <!-- HEADER TOOLBAR -->
    <div class="ss-toolbar">
        <div class="ss-toolbar-heading">
            <div class="ss-toolbar-title">
                <i class="fa fa-chart-line" style="color: #ea580c;"></i>
                <span>Statistik &amp; Perkembangan Terpadu Siswa</span>
            </div>
            <div class="ss-toolbar-sub">
                Rekam jejak gabungan nilai rapor, presensi, T2Q (Tahsin &amp; Tahfizh), ekstrakurikuler, dan prestasi lintas semester.
            </div>
        </div>

        <div class="ss-toolbar-controls">
            <div class="ss-toolbar-filters">
                <div class="ss-segment" role="group" aria-label="Periode Penilaian">
                    <button type="button"
                        class="ss-seg-btn {{ $periodeStat === 'mid' ? 'is-active' : '' }}"
                        data-statistik-periode="mid">
                        Mid Semester
                    </button>
                    <button type="button"
                        class="ss-seg-btn {{ $periodeStat === 'semester' ? 'is-active' : '' }}"
                        data-statistik-periode="semester">
                        Semester
                    </button>
                </div>

                @if ($timelineRows->isNotEmpty())
                    <select class="ss-period-select no-select2" data-no-select2="true" data-searchable="false"
                        data-statistik-riwayat aria-label="Pilih periode semester siswa">
                        @foreach ($timelineRows->reverse() as $tRow)
                            <option value="{{ $tRow['anggota']->sqid }}" @selected($tRow['is_selected'])>
                                {{ $tRow['periode_label'] }} — {{ $tRow['kelas']?->nama_kelas ?? '-' }}{{ $tRow['is_active_ta'] ? ' (Aktif)' : '' }}
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>

            @if ($pdfLink || ($raporIdentitasLink && $selectedPeriod !== null))
                <div class="ss-toolbar-actions">
                    @if ($pdfLink)
                        <a href="{{ $pdfLink }}" target="_blank" rel="noopener" class="ss-pdf-btn">
                            <i class="fa fa-file-pdf"></i> Cetak PDF Profil
                        </a>
                    @endif

                    @if ($raporIdentitasLink && $selectedPeriod !== null)
                        <div class="action-dropdown ss-rapor-dropdown">
                            <button type="button" class="action-dropdown-toggle ss-rapor-btn"
                                aria-haspopup="true" aria-expanded="false">
                                <i class="fa fa-print"></i>
                                <span>Cetak Rapor PDF</span>
                                <i class="fa fa-chevron-down" style="font-size: 0.65rem; opacity: 0.88;"></i>
                            </button>
                            <div class="action-dropdown-menu ss-rapor-menu" role="menu">
                                <div class="ss-rapor-menu-header">
                                    {{ $selectedPeriod['periode_label'] }} &bull; {{ $selectedPeriod['kelas']?->nama_kelas ?? '-' }}
                                </div>

                                @if ($canPrintNilai && $raporNilaiLink)
                                    <a href="{{ $raporNilaiLink }}" target="_blank" rel="noopener"
                                        class="action-dropdown-item ss-rapor-item" role="menuitem">
                                        <span class="ss-rapor-item-label">
                                            <i class="fa fa-file-pdf action-item-icon text-danger"></i>
                                            <span>Nilai Rapor ({{ $periodeStat === 'mid' ? 'Mid Semester' : 'Semester' }})</span>
                                        </span>
                                        <span class="badge {{ $raporBadgeClass }}">{{ $raporStatusLabel }}</span>
                                    </a>
                                @else
                                    <button type="button"
                                        class="action-dropdown-item ss-rapor-item is-locked"
                                        role="menuitem"
                                        data-rapor-blocked-reason="{{ $raporBlockedReason ?: 'Rapor semester ini belum siap dicetak.' }}">
                                        <span class="ss-rapor-item-label">
                                            <i class="fa fa-lock action-item-icon"></i>
                                            <span>Nilai Rapor ({{ $periodeStat === 'mid' ? 'Mid Semester' : 'Semester' }})</span>
                                        </span>
                                        <span class="badge {{ $raporBadgeClass }}">{{ $raporStatusLabel }}</span>
                                    </button>
                                @endif

                                <div class="action-dropdown-divider"></div>

                                <a href="{{ $raporIdentitasLink }}" target="_blank" rel="noopener"
                                    class="action-dropdown-item ss-rapor-item" role="menuitem">
                                    <span class="ss-rapor-item-label">
                                        <i class="fa fa-id-card action-item-icon text-info"></i>
                                        <span>Identitas Rapor (Biodata)</span>
                                    </span>
                                    <span class="badge badge-secondary">Semua Jenjang</span>
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- 1. KPI KUMULATIF KARIR SISWA -->
    <div class="ss-kpi-grid">
        <div class="ss-kpi-card">
            <div class="ss-kpi-top">
                <span class="ss-kpi-label">Rata Nilai Kumulatif (SD)</span>
                <span class="ss-kpi-badge" style="background: #fff7ed; color: #c2410c;">
                    <i class="fa fa-graduation-cap"></i>
                </span>
            </div>
            <div class="ss-kpi-value" style="color: #c2410c;">
                {{ ($cumulative['avg_nilai'] ?? null) !== null ? number_format((float) $cumulative['avg_nilai'], 2) : '-' }}
            </div>
            <div class="ss-kpi-sub">
                Berdasarkan {{ (int) ($cumulative['semester_count'] ?? 0) }} semester tercatat ({{ $periodeStat === 'mid' ? 'Mid' : 'Semester' }})
            </div>
        </div>

        <div class="ss-kpi-card">
            <div class="ss-kpi-top">
                <span class="ss-kpi-label">Kehadiran Kumulatif</span>
                <span class="ss-kpi-badge" style="background: #ecfdf5; color: #047857;">
                    <i class="fa fa-calendar-check"></i>
                </span>
            </div>
            <div class="ss-kpi-value" style="color: #047857;">
                {{ (int) ($presensiCum['total_catatan'] ?? 0) > 0 ? number_format((float) ($presensiCum['persentase_hadir'] ?? 0), 1).'%' : '-' }}
            </div>
            <div class="ss-kpi-sub">
                H:{{ (int) ($presensiCum['hadir'] ?? 0) }} &bull;
                T:{{ (int) ($presensiCum['terlambat'] ?? 0) }} &bull;
                I:{{ (int) ($presensiCum['izin'] ?? 0) }} &bull;
                S:{{ (int) ($presensiCum['sakit'] ?? 0) }} &bull;
                A:{{ (int) ($presensiCum['alpa'] ?? 0) }}
            </div>
        </div>

        <div class="ss-kpi-card">
            <div class="ss-kpi-top">
                <span class="ss-kpi-label">Rata Yaumiyah T2Q</span>
                <span class="ss-kpi-badge" style="background: #eff6ff; color: #1d4ed8;">
                    <i class="fa fa-quran"></i>
                </span>
            </div>
            <div class="ss-kpi-value" style="color: #1d4ed8;">
                {{ ($cumulative['avg_t2q'] ?? null) !== null ? number_format((float) $cumulative['avg_t2q'], 1) : '-' }}
            </div>
            <div class="ss-kpi-sub">
                @if (! empty($cumulative['latest_t2q_tingkat']))
                    Tingkat Terakhir: <strong>{{ $cumulative['latest_t2q_tingkat'] }}</strong>
                @else
                    Belum terdaftar bimbingan T2Q
                @endif
            </div>
        </div>

        <div class="ss-kpi-card">
            <div class="ss-kpi-top">
                <span class="ss-kpi-label">Prestasi &amp; Ekskul</span>
                <span class="ss-kpi-badge" style="background: #fefce8; color: #a16207;">
                    <i class="fa fa-trophy"></i>
                </span>
            </div>
            <div class="ss-kpi-value" style="color: #a16207;">
                {{ (int) ($cumulative['total_prestasi'] ?? 0) }}
                <span style="font-size: 0.78rem; font-weight: 600; color: #64748b;">Prestasi</span>
            </div>
            <div class="ss-kpi-sub">
                {{ (int) ($cumulative['total_ekskul_unik'] ?? 0) }} ekskul pernah diikuti
            </div>
        </div>
    </div>

    @if (! $hasHistory)
        <div class="ss-section-card text-center" style="border-style: dashed;">
            <i class="fa fa-history text-muted mb-2" style="font-size: 1.7rem;"></i>
            <div style="font-weight: 700; color: #334155; font-size: 0.88rem;">Belum Ada Riwayat Penempatan Kelas</div>
            <div class="text-muted" style="font-size: 0.78rem; margin-top: 0.25rem;">
                Statistik nilai, presensi, T2Q, dan perkembangan semester akan muncul otomatis setelah siswa ditempatkan di kelas.
            </div>
        </div>
    @else
        <!-- 2. TREN & TIMELINE LINTAS SEMESTER -->
        <div class="ss-section-card">
            <div class="ss-section-header">
                <div>
                    <div class="ss-section-title">
                        <i class="fa fa-chart-bar mr-1" style="color: #ea580c;"></i> Tren Perkembangan Lintas Semester
                    </div>
                    <div class="ss-toolbar-sub">
                        Klik salah satu periode pada grafik atau tabel di bawah untuk melihat rincian semester tersebut.
                    </div>
                </div>
                <div class="ss-legend">
                    <span><i class="ss-dot" style="background: #ea580c;"></i> Nilai Rapor</span>
                    <span><i class="ss-dot" style="background: #10b981;"></i> % Hadir</span>
                    <span><i class="ss-dot" style="background: #2563eb;"></i> Rata T2Q</span>
                </div>
            </div>

            <!-- CSS Multi-Series Bar Chart -->
            <div class="ss-chart-scroll">
                <div class="ss-chart-row">
                    @foreach ($timelineRows as $tRow)
                        @php
                            $valNilai = $tRow['akademik']['avg_focus'];
                            $valHadir = (int) ($tRow['presensi']['total_catatan'] ?? 0) > 0
                                ? (float) ($tRow['presensi']['persentase_hadir'] ?? 0)
                                : null;
                            $valT2q = $tRow['t2q']['avg_yaumiyah'];

                            $hNilai = $valNilai !== null ? max(6, min(100, (float) $valNilai)) : 0;
                            $hHadir = $valHadir !== null ? max(6, min(100, $valHadir)) : 0;
                            $hT2q = $valT2q !== null ? max(6, min(100, (float) $valT2q)) : 0;
                        @endphp
                        <button type="button"
                            class="ss-chart-col {{ $tRow['is_selected'] ? 'is-selected' : '' }}"
                            data-statistik-pick="{{ $tRow['anggota']->sqid }}"
                            title="Lihat detail {{ $tRow['periode_label'] }} ({{ $tRow['kelas']?->nama_kelas ?? '-' }})">
                            <div class="ss-chart-bars">
                                <div class="ss-bar-wrap">
                                    <span class="ss-bar-val">{{ $valNilai !== null ? number_format((float) $valNilai, 1) : '-' }}</span>
                                    <div class="ss-bar-track">
                                        <div class="ss-bar ss-bar-nilai" style="height: {{ $hNilai }}%;"></div>
                                    </div>
                                </div>
                                <div class="ss-bar-wrap">
                                    <span class="ss-bar-val">{{ $valHadir !== null ? number_format($valHadir, 0).'%' : '-' }}</span>
                                    <div class="ss-bar-track">
                                        <div class="ss-bar ss-bar-hadir" style="height: {{ $hHadir }}%;"></div>
                                    </div>
                                </div>
                                <div class="ss-bar-wrap">
                                    <span class="ss-bar-val">{{ $valT2q !== null ? number_format((float) $valT2q, 1) : '-' }}</span>
                                    <div class="ss-bar-track">
                                        <div class="ss-bar ss-bar-t2q" style="height: {{ $hT2q }}%;"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="ss-chart-label">{{ $tRow['short_label'] }}</div>
                            <div class="ss-chart-sub">{{ $tRow['kelas']?->nama_kelas ?? '-' }}</div>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Tabel Timeline Per Semester -->
            <div class="ss-table-wrap mt-3">
                <table class="ss-table">
                    <thead>
                        <tr>
                            <th>Periode / TA</th>
                            <th>Kelas &amp; Wali</th>
                            <th class="text-center">Nilai Rapor</th>
                            <th class="text-center">Kehadiran</th>
                            <th class="text-center">T2Q (Tahsin / Tahfizh)</th>
                            <th class="text-center">Ekskul &amp; Prestasi</th>
                            <th class="text-center">Keputusan</th>
                            <th class="text-center">Rincian</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($timelineRows as $tRow)
                            @php
                                $akItem = $tRow['akademik'];
                                $prItem = $tRow['presensi'];
                                $t2qItem = $tRow['t2q'];
                                $kepItem = $tRow['keputusan'];
                            @endphp
                            <tr class="{{ $tRow['is_selected'] ? 'is-row-active' : '' }}">
                                <td style="white-space: nowrap;">
                                    <div style="font-weight: 700; color: #0f172a;">{{ $tRow['periode_label'] }}</div>
                                    @if ($tRow['is_active_ta'])
                                        <span class="badge badge-success mt-1" style="font-size: 0.65rem;">TA Aktif</span>
                                    @endif
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0f172a;">
                                        {{ $tRow['kelas']?->nama_kelas ?? '-' }}
                                        @if ($tRow['kelas']?->jenjang_kelas)
                                            <span class="badge badge-light ml-1">{{ $tRow['kelas']->jenjang_kelas }}</span>
                                        @endif
                                    </div>
                                    <div style="font-size: 0.72rem; color: #64748b;">{{ $tRow['wali_label'] }}</div>
                                </td>
                                <td class="text-center" style="white-space: nowrap;">
                                    @if ($akItem['is_sd'] && ($akItem['avg_mid'] !== null || $akItem['avg_semester'] !== null))
                                        <div style="font-weight: 700; color: #0f172a;">
                                            {{ $akItem['avg_focus'] !== null ? number_format((float) $akItem['avg_focus'], 2) : '-' }}
                                        </div>
                                        <div style="font-size: 0.69rem; color: #64748b;">
                                            Mid: {{ $akItem['avg_mid'] ?? '-' }} | Sem: {{ $akItem['avg_semester'] ?? '-' }}
                                        </div>
                                    @else
                                        <span style="color: #94a3b8;">-</span>
                                    @endif
                                </td>
                                <td class="text-center" style="white-space: nowrap;">
                                    @if ((int) $prItem['total_catatan'] > 0)
                                        <span style="font-weight: 700; color: #047857;">{{ number_format((float) $prItem['persentase_hadir'], 1) }}%</span>
                                        <div style="font-size: 0.69rem; color: #64748b;">
                                            H:{{ $prItem['hadir'] }} T:{{ $prItem['terlambat'] }} I:{{ $prItem['izin'] }} S:{{ $prItem['sakit'] }} A:{{ $prItem['alpa'] }}
                                        </div>
                                    @else
                                        <span style="color: #94a3b8;">-</span>
                                    @endif
                                </td>
                                <td class="text-center" style="white-space: nowrap;">
                                    @if ($t2qItem['has_t2q'])
                                        <span class="badge badge-info" style="font-size: 0.66rem;">Tingkat {{ $t2qItem['tingkat'] }}</span>
                                        <div style="font-size: 0.69rem; color: #64748b; margin-top: 2px;">
                                            Ths: {{ $t2qItem['tahsin_avg'] ?? '-' }} ({{ $t2qItem['tahsin_count'] }}x) |
                                            Thf: {{ $t2qItem['tahfizh_avg'] ?? '-' }} ({{ $t2qItem['tahfizh_count'] }}x)
                                        </div>
                                    @else
                                        <span style="color: #94a3b8;">-</span>
                                    @endif
                                </td>
                                <td class="text-center" style="white-space: nowrap;">
                                    <div style="font-weight: 600;">{{ (int) $tRow['ekskul_count'] }} Ekskul</div>
                                    <div style="font-size: 0.69rem; color: #64748b;">{{ (int) $tRow['prestasi_count'] }} Prestasi</div>
                                </td>
                                <td class="text-center">
                                    @if ($kepItem !== null)
                                        <span class="badge badge-primary" style="font-size: 0.68rem;">{{ $kepItem['label'] }}</span>
                                        @if (! empty($kepItem['target_tingkat']))
                                            <div style="font-size: 0.68rem; color: #64748b; margin-top: 2px;">Tingkat {{ $kepItem['target_tingkat'] }}</div>
                                        @endif
                                    @else
                                        <span style="color: #94a3b8;">-</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <button type="button"
                                        class="ss-pick-btn {{ $tRow['is_selected'] ? 'is-active' : '' }}"
                                        data-statistik-pick="{{ $tRow['anggota']->sqid }}">
                                        {{ $tRow['is_selected'] ? 'Ditampilkan' : 'Lihat' }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. RINCIAN PERIODE TERPILIH -->
        @if ($selectedPeriod !== null)
            @php
                $selPres = $selectedPeriod['presensi_summary'];
                $selMonthly = $selectedPeriod['presensi_monthly'];
                $selT2q = $selectedPeriod['t2q'];
                $selT2qMember = $selT2q['anggota_t2q'];
                $selEkskuls = $selectedPeriod['ekstrakurikuler'];
                $selPrestasi = $selectedPeriod['prestasi'];
            @endphp
            <div class="ss-focus-banner">
                <div>
                    <div style="font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #ea580c;">
                        Fokus Periode Terpilih
                    </div>
                    <div style="font-size: 0.98rem; font-weight: 800; color: #0f172a; margin-top: 2px;">
                        {{ $selectedPeriod['periode_label'] }} &bull;
                        Kelas {{ $selectedPeriod['kelas']?->nama_kelas ?? '-' }} ({{ $selectedPeriod['kelas']?->jenjang_kelas ?? '-' }})
                    </div>
                    <div style="font-size: 0.77rem; color: #64748b; margin-top: 2px;">
                        Wali Kelas: <strong style="color: #0f172a;">{{ $selectedPeriod['wali_label'] }}</strong>
                        &bull; Pendaftaran: {{ $selectedPeriod['anggota']->pendaftaran ?: '-' }}
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2" style="gap: 0.45rem;">
                    @if ($raporIdentitasLink)
                        @if ($canPrintNilai && $raporNilaiLink)
                            <a href="{{ $raporNilaiLink }}" target="_blank" rel="noopener"
                                class="badge badge-success text-white text-decoration-none"
                                style="font-size: 0.74rem; padding: 0.38rem 0.7rem;"
                                title="Cetak ulang PDF Nilai Rapor {{ $periodeStat === 'mid' ? 'Mid Semester' : 'Semester' }}">
                                <i class="fa fa-print mr-1"></i> Rapor {{ $periodeStat === 'mid' ? 'Mid' : 'Semester' }}: {{ $raporStatusLabel }}
                            </a>
                        @elseif ($selectedPeriod['is_sd'])
                            <button type="button"
                                class="badge {{ $raporBadgeClass }} border-0"
                                style="font-size: 0.74rem; padding: 0.38rem 0.7rem; cursor: pointer;"
                                data-rapor-blocked-reason="{{ $raporBlockedReason ?: 'Rapor semester ini belum final.' }}">
                                <i class="fa fa-lock mr-1"></i> Rapor {{ $periodeStat === 'mid' ? 'Mid' : 'Semester' }}: {{ $raporStatusLabel }}
                            </button>
                        @endif
                    @endif

                    @if ($selectedPeriod['keputusan'])
                        <span class="badge badge-info" style="font-size: 0.76rem; padding: 0.38rem 0.75rem;">
                            Keputusan: {{ \App\Models\Admin\Penilaian\KeputusanKenaikanKelas::STATUS_LABELS[$selectedPeriod['keputusan']->status_keputusan] ?? $selectedPeriod['keputusan']->status_keputusan }}
                        </span>
                    @endif
                </div>
            </div>

            <div class="siswa-grid-2 mt-3">
                <!-- KARTU NILAI AKADEMIK PER MAPEL -->
                <div class="siswa-subcard">
                    <div class="siswa-subcard-title">
                        <i class="fa fa-book-open"></i> Nilai Akademik per Mata Pelajaran
                    </div>

                    @if (! $selectedPeriod['is_sd'])
                        <div class="small text-muted py-2">
                            Rekap nilai berbasis Tujuan Pembelajaran (TP) &amp; Rapor SD tersedia khusus jenjang <strong>SD</strong>. Untuk jenjang {{ $selectedPeriod['kelas']?->jenjang_kelas ?? '-' }}, statistik berfokus pada Presensi, T2Q, Ekstrakurikuler, dan Prestasi.
                        </div>
                    @elseif ($selectedPeriod['subject_rows']->isEmpty())
                        <div class="small text-muted py-2">
                            Belum ada nilai mata pelajaran yang terekam pada periode ini.
                        </div>
                    @else
                        <div class="ss-table-wrap">
                            <table class="ss-table">
                                <thead>
                                    <tr>
                                        <th>Mata Pelajaran</th>
                                        <th class="text-center">KKM</th>
                                        <th class="text-center">Mid</th>
                                        <th class="text-center">Sem</th>
                                        <th class="text-center">Predikat</th>
                                        <th class="text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($selectedPeriod['subject_rows'] as $sRow)
                                        @php($focusRekap = $sRow['focus'])
                                        <tr>
                                            <td style="font-weight: 600;">{{ $sRow['nama_mapel'] }}</td>
                                            <td class="text-center" style="color: #64748b;">{{ number_format((float) $sRow['kkm'], 0) }}</td>
                                            <td class="text-center">{{ $sRow['mid']?->nilai_akhir_rapor !== null ? number_format((float) $sRow['mid']->nilai_akhir_rapor, 1) : '-' }}</td>
                                            <td class="text-center" style="font-weight: 700;">{{ $sRow['semester']?->nilai_akhir_rapor !== null ? number_format((float) $sRow['semester']->nilai_akhir_rapor, 1) : '-' }}</td>
                                            <td class="text-center" style="font-weight: 700;">{{ $focusRekap?->predikat_rapor ?? '-' }}</td>
                                            <td class="text-center">
                                                @if ($focusRekap?->tuntas_kkm === true)
                                                    <span class="badge badge-success">Tuntas</span>
                                                @elseif ($focusRekap?->tuntas_kkm === false)
                                                    <span class="badge badge-danger">Belum</span>
                                                @else
                                                    <span style="color: #94a3b8;">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <!-- KARTU PRESENSI BULANAN PERIODE -->
                <div class="siswa-subcard">
                    <div class="siswa-subcard-title" style="justify-content: space-between;">
                        <span><i class="fa fa-calendar-check mr-1"></i> Rekap Presensi Semester Ini</span>
                        <span class="badge {{ $selPres['predikat']['badge_class'] ?? 'badge-secondary' }}">
                            {{ $selPres['predikat']['label'] ?? 'Belum Ada Data' }}
                        </span>
                    </div>

                    <div class="d-flex flex-wrap mb-2 gap-1" style="font-size: 0.75rem;">
                        <span class="badge badge-success">Hadir: {{ $selPres['hadir'] }}</span>
                        <span class="badge badge-warning">Telat: {{ $selPres['terlambat'] }} ({{ $selPres['total_telat_menit'] }} mnt)</span>
                        <span class="badge badge-info">Izin: {{ $selPres['izin'] }}</span>
                        <span class="badge badge-secondary">Sakit: {{ $selPres['sakit'] }}</span>
                        <span class="badge badge-danger">Alpa: {{ $selPres['alpa'] }}</span>
                    </div>

                    @if ($selMonthly->isEmpty())
                        <div class="small text-muted py-2">Belum ada catatan presensi pada semester ini.</div>
                    @else
                        <div class="ss-table-wrap">
                            <table class="ss-table">
                                <thead>
                                    <tr>
                                        <th>Bulan</th>
                                        <th class="text-center">H</th>
                                        <th class="text-center">T</th>
                                        <th class="text-center">I</th>
                                        <th class="text-center">S</th>
                                        <th class="text-center">A</th>
                                        <th class="text-center">Telat</th>
                                        <th class="text-center">% Hadir</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($selMonthly as $mRow)
                                        @php($mc = $mRow['counts'])
                                        <tr>
                                            <td style="font-weight: 600;">{{ $mRow['label'] }}</td>
                                            <td class="text-center" style="color: #047857; font-weight: 600;">{{ $mc['hadir'] }}</td>
                                            <td class="text-center" style="color: #b45309; font-weight: 700;">{{ $mc['terlambat'] }}</td>
                                            <td class="text-center" style="color: #0369a1;">{{ $mc['izin'] }}</td>
                                            <td class="text-center">{{ $mc['sakit'] }}</td>
                                            <td class="text-center" style="color: #b91c1c; font-weight: 600;">{{ $mc['alpa'] }}</td>
                                            <td class="text-center" style="white-space: nowrap;">{{ $mc['total_telat_menit'] > 0 ? $mc['total_telat_menit'].' mnt' : '-' }}</td>
                                            <td class="text-center" style="font-weight: 700;">{{ $mc['persentase_hadir'] }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <!-- KARTU T2Q (TAHSIN & TAHFIZH) -->
                <div class="siswa-subcard">
                    <div class="siswa-subcard-title">
                        <i class="fa fa-quran"></i> Capaian T2Q (Tahsin &amp; Tahfizh)
                    </div>

                    @if ($selT2qMember === null)
                        <div class="small text-muted py-2">Siswa belum terdaftar pada kelompok bimbingan T2Q pada periode ini.</div>
                    @else
                        <div style="font-size: 0.8rem; color: #334155; margin-bottom: 0.65rem;">
                            Tingkat: <span class="badge badge-info">{{ $selT2qMember->tingkat ?: '-' }}</span>
                            &bull; Guru Pembimbing:
                            <strong style="color: #0f172a;">{{ $selT2qMember->relationLoaded('guruT2q') ? ($selT2qMember->guruT2q?->nama_gelar ?? '-') : '-' }}</strong>
                        </div>

                        <div class="ss-t2q-grid">
                            <div class="ss-t2q-box">
                                <div style="font-weight: 700; color: #1d4ed8;">Yaumiyah Tahsin</div>
                                @if ($selT2q['tahsin_stat'])
                                    <div class="mt-1">
                                        <strong>{{ $selT2q['tahsin_stat']['total_setoran'] }}x</strong> setoran &bull;
                                        Rata: <strong>{{ $selT2q['tahsin_stat']['rata_nilai'] ?? '-' }}</strong>
                                    </div>
                                    <div style="font-size: 0.71rem; color: #64748b;">
                                        {{ $selT2q['tahsin_stat']['predikat_label'] }}
                                    </div>
                                @else
                                    <div class="mt-1" style="color: #94a3b8;">Belum ada setoran</div>
                                @endif
                                @if ($selT2q['summary']['tahsin_materi'] || $selT2q['summary']['tahsin_rapor_nilai'] !== null)
                                    <div class="mt-1" style="font-size: 0.72rem; color: #0f172a;">
                                        Rapor: <strong>{{ $selT2q['summary']['tahsin_rapor_nilai'] ?? '-' }}</strong>
                                        ({{ $selT2q['summary']['tahsin_rapor_predikat'] ?? '-' }})
                                        @if ($selT2q['summary']['tahsin_materi'])
                                            &mdash; {{ $selT2q['summary']['tahsin_materi'] }}
                                        @endif
                                    </div>
                                @endif
                            </div>

                            <div class="ss-t2q-box">
                                <div style="font-weight: 700; color: #047857;">Yaumiyah Tahfizh</div>
                                @if ($selT2q['tahfizh_stat'])
                                    <div class="mt-1">
                                        <strong>{{ $selT2q['tahfizh_stat']['total_setoran'] }}x</strong> setoran &bull;
                                        Rata: <strong>{{ $selT2q['tahfizh_stat']['rata_nilai'] ?? '-' }}</strong>
                                    </div>
                                    <div style="font-size: 0.71rem; color: #64748b;">
                                        {{ $selT2q['tahfizh_stat']['predikat_label'] }}
                                    </div>
                                @else
                                    <div class="mt-1" style="color: #94a3b8;">Belum ada setoran</div>
                                @endif
                                @if ($selT2q['summary']['tahfizh_materi'] || $selT2q['summary']['tahfizh_rapor_nilai'] !== null)
                                    <div class="mt-1" style="font-size: 0.72rem; color: #0f172a;">
                                        Rapor: <strong>{{ $selT2q['summary']['tahfizh_rapor_nilai'] ?? '-' }}</strong>
                                        ({{ $selT2q['summary']['tahfizh_rapor_predikat'] ?? '-' }})
                                        @if ($selT2q['summary']['tahfizh_materi'])
                                            &mdash; {{ $selT2q['summary']['tahfizh_materi'] }}
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if ($selT2q['recent_tahsin']->isNotEmpty() || $selT2q['recent_tahfizh']->isNotEmpty())
                            <div style="font-size: 0.76rem; font-weight: 700; color: #334155; margin-bottom: 0.25rem;">
                                Setoran Terakhir Periode Ini
                            </div>
                            <ul class="ss-recent-list">
                                @foreach ($selT2q['recent_tahsin']->take(3) as $ts)
                                    <li class="ss-recent-item">
                                        <span><span class="badge badge-info mr-1">Tahsin</span> {{ $ts->ringkasan_capaian }}</span>
                                        <span style="white-space: nowrap; color: #64748b;">
                                            {{ $ts->tanggal?->format('d/m/Y') }} &bull;
                                            <span class="badge {{ $ts->nilai_badge_class }}">{{ $ts->nilai_formatted }}</span>
                                        </span>
                                    </li>
                                @endforeach
                                @foreach ($selT2q['recent_tahfizh']->take(3) as $tf)
                                    <li class="ss-recent-item">
                                        <span><span class="badge badge-success mr-1">Tahfizh</span> {{ $tf->ringkasan_capaian }}</span>
                                        <span style="white-space: nowrap; color: #64748b;">
                                            {{ $tf->tanggal?->format('d/m/Y') }} &bull;
                                            <span class="badge {{ $tf->nilai_badge_class }}">{{ $tf->nilai_formatted }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>

                <!-- KARTU EKSTRAKURIKULER, PRESTASI & CATATAN WALI -->
                <div class="siswa-subcard">
                    <div class="siswa-subcard-title">
                        <i class="fa fa-award"></i> Ekstrakurikuler, Prestasi &amp; Catatan Wali
                    </div>

                    <div>
                        <div style="font-size: 0.77rem; font-weight: 700; color: #334155; margin-bottom: 0.35rem;">
                            Ekstrakurikuler Diikuti
                        </div>
                        @if ($selEkskuls->isEmpty())
                            <div class="small text-muted">Belum mengikuti ekstrakurikuler pada periode ini.</div>
                        @else
                            <div class="ss-table-wrap">
                                <table class="ss-table">
                                    <thead>
                                        <tr>
                                            <th>Ekstrakurikuler</th>
                                            <th class="text-center">Nilai</th>
                                            <th class="text-center">Predikat</th>
                                            <th>Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($selEkskuls as $eks)
                                            <tr>
                                                <td style="font-weight: 600;">
                                                    {{ $eks->ekstrakurikuler?->nama_ekstrakurikuler ?? '-' }}
                                                </td>
                                                <td class="text-center">{{ $eks->nilai ?? '-' }}</td>
                                                <td class="text-center" style="font-weight: 700;">{{ $eks->predikat ?: '-' }}</td>
                                                <td>{{ $eks->keterangan ?: '-' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div class="ss-subblock">
                        <div style="font-size: 0.77rem; font-weight: 700; color: #334155; margin-bottom: 0.35rem;">
                            Prestasi pada Tahun Ajaran Ini ({{ $selPrestasi->count() }})
                        </div>
                        @if ($selPrestasi->isEmpty())
                            <div class="small text-muted">Tidak ada prestasi tercatat pada Tahun Ajaran ini.</div>
                        @else
                            <ul class="ss-recent-list">
                                @foreach ($selPrestasi as $pr)
                                    <li class="ss-recent-item">
                                        <span>
                                            <span class="badge {{ $pr->peringkat ? 'badge-warning' : 'badge-secondary' }} mr-1">{{ $pr->peringkat ?: $pr->kategori_label }}</span>
                                            <strong>{{ $pr->nama_prestasi }}</strong>
                                        </span>
                                        <span style="white-space: nowrap; color: #64748b;">
                                            {{ $pr->tingkat }} &bull; {{ $pr->tanggal_formatted }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="ss-subblock">
                        <div style="font-size: 0.77rem; font-weight: 700; color: #334155; margin-bottom: 0.35rem;">
                            Catatan Wali Kelas
                        </div>
                        @if ($selectedPeriod['catatan_wali'] && filled($selectedPeriod['catatan_wali']->catatan))
                            <div class="ss-note-box">
                                {{ $selectedPeriod['catatan_wali']->catatan }}
                            </div>
                        @else
                            <div class="small text-muted">Belum ada catatan wali kelas pada periode ini.</div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>
