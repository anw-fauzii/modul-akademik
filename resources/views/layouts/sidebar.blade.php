<!-- Mobile Backdrop -->
<div id="mobileSidebarBackdrop"
    class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs transition-opacity duration-300 hidden opacity-0 lg:hidden"
    aria-hidden="true"></div>

<!-- Sidebar Container -->
<aside id="appSidebar"
    class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-slate-900 border-r border-slate-800/90 text-slate-300 transition-all duration-300 ease-in-out -translate-x-full lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:w-68 shrink-0 shadow-2xl lg:shadow-none">

    <!-- Sidebar Header / Logo (Pinned Top) -->
    <div class="flex h-16 shrink-0 items-center justify-between px-5 border-b border-slate-800/80 bg-slate-950/40">
        <a href="{{ route('home') }}" class="flex items-center gap-3">
            <img src="{{ asset('storage/logo/samping.png') }}" class="h-9 w-auto object-contain brightness-110 logo-full"
                alt="Logo PION Yayasan Prima Insani" onerror="this.src='{{ asset('logo.png') }}'; this.onerror=null;">
            <img src="{{ asset('logo.png') }}" class="h-9 w-9 object-contain brightness-110 logo-mini hidden"
                alt="Logo Mini" onerror="this.src='{{ asset('storage/logo/samping.png') }}'; this.onerror=null;">
        </a>
        <!-- Close button on mobile -->
        <button type="button" id="closeMobileSidebarBtn"
            class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden"
            aria-label="Tutup Menu">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    <!-- Navigation Menu (Scrolls ONLY if items overflow screen height) -->
    <div class="flex-1 overflow-y-auto min-h-0 px-4 py-4 space-y-6 sidebar-scroll">
        @php
            $authUser = Auth::user();
            $isSuperAdmin = $authUser?->hasRole('super admin') ?? false;
            $isAdminUnit = ! $isSuperAdmin && ($authUser?->hasRole('admin unit') ?? false);
            $isGlobalSuperAdminView = $authUser === null || $isSuperAdmin;
            $isWaliKelas = $authUser?->hasRole('wali kelas') ?? false;
            $isGuruMapelSd = $authUser?->hasRole('guru mapel sd') ?? false;
            $isGuruT2q = $authUser?->hasRole('guru t2q') ?? false;
            $showAdminMenus = $isGlobalSuperAdminView || $isAdminUnit;
            $showWaliMenus = ! $isSuperAdmin && ! $isAdminUnit && $isWaliKelas;
            $showGuruMapelMenus = ! $isSuperAdmin && ! $isAdminUnit && ! $isWaliKelas && $isGuruMapelSd;
            $showGuruT2qMenus = ! $isSuperAdmin && ! $isAdminUnit && ! $isWaliKelas && ! $isGuruMapelSd && $isGuruT2q;

            $unitCtx = $showAdminMenus && $authUser !== null
                ? app(\App\Services\Admin\UnitScopeService::class)->getSidebarContext($authUser)
                : [
                    'isAllUnitsMode' => true,
                    'allowedSchools' => collect(),
                    'activeSekolah' => null,
                    'activeSekolahId' => null,
                    'activeJenjang' => null,
                    'activeKodeUnit' => null,
                    'canSwitchUnit' => false,
                ];
            $sidebarActiveJenjang = $unitCtx['activeJenjang'] ?? null;

            $resolveUnitBadgeStyle = static function (?string $jenjang, bool $isAllUnits = false): array {
                if ($isAllUnits) {
                    return [
                        'avatar' => 'background: linear-gradient(135deg, #10b981 0%, #059669 100%); box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);',
                        'dot' => 'background: #34d399;',
                        'pill' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                    ];
                }

                return match (strtoupper(trim((string) ($jenjang ?? '')))) {
                    'PG', 'PAUD' => [
                        'avatar' => 'background: linear-gradient(135deg, #06b6d4 0%, #0284c7 100%); box-shadow: 0 4px 12px rgba(6, 182, 212, 0.3);',
                        'dot' => 'background: #22d3ee;',
                        'pill' => 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
                    ],
                    'TK' => [
                        'avatar' => 'background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);',
                        'dot' => 'background: #fbbf24;',
                        'pill' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
                    ],
                    'SMP' => [
                        'avatar' => 'background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);',
                        'dot' => 'background: #60a5fa;',
                        'pill' => 'bg-blue-500/15 text-blue-300 border-blue-500/30',
                    ],
                    default => [
                        'avatar' => 'background: linear-gradient(135deg, #f97316 0%, #ea580c 100%); box-shadow: 0 4px 12px rgba(234, 88, 12, 0.35);',
                        'dot' => 'background: #fb923c;',
                        'pill' => 'bg-orange-500/15 text-orange-300 border-orange-500/30',
                    ],
                };
            };
        @endphp

        @if ($showAdminMenus && $authUser !== null && (($unitCtx['canSwitchUnit'] ?? false) || $isAdminUnit))
            @php
                $allowedSchoolsList = $unitCtx['allowedSchools'] ?? collect();
                $activeSekolahModel = $unitCtx['activeSekolah'] ?? null;
                $isAllUnitsActive = (bool) ($unitCtx['isAllUnitsMode'] ?? false) && $activeSekolahModel === null;
                $activeUnitCode = $isAllUnitsActive
                    ? 'YYS'
                    : strtoupper(trim((string) ($unitCtx['activeKodeUnit'] ?? $unitCtx['activeJenjang'] ?? 'UNIT')));
                $activeUnitTheme = $resolveUnitBadgeStyle($unitCtx['activeJenjang'] ?? null, $isAllUnitsActive);
                $activeUnitTitle = $isAllUnitsActive
                    ? 'Semua Unit Yayasan'
                    : ($activeSekolahModel?->nama_sekolah ?? $activeUnitCode);
                $activeUnitSubtitle = $isAllUnitsActive
                    ? $allowedSchoolsList->count() . ' Unit Sekolah'
                    : 'Jenjang ' . strtoupper((string) ($activeSekolahModel?->jenjang_kelas ?? $unitCtx['activeJenjang'] ?? '-'));
                $activeTooltipText = $isAllUnitsActive
                    ? 'Semua Unit (Yayasan)'
                    : ($activeSekolahModel?->display_label ?? $activeUnitTitle);
            @endphp

            <!-- Workspace / Unit Switcher -->
            <div class="pb-4 border-b border-slate-800/80">
                @if ($isAdminUnit && $allowedSchoolsList->isEmpty())
                    <div class="group/tooltip relative">
                        <div class="pion-unit-card border-rose-500/40 bg-rose-950/30">
                            <span class="pion-unit-avatar bg-rose-600/90 text-white">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
                                </svg>
                            </span>
                            <div class="menu-text min-w-0 flex-1">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-rose-300">Akses Unit Kosong</div>
                                <div class="text-[11px] text-rose-200/80 truncate">Belum ditugaskan ke sekolah</div>
                            </div>
                        </div>
                        <div class="sidebar-tooltip">Belum ditugaskan ke unit sekolah</div>
                    </div>
                @elseif ($isAdminUnit && $allowedSchoolsList->count() === 1)
                    @php
                        $onlySchool = $allowedSchoolsList->first();
                        $onlyCode = strtoupper(trim((string) ($onlySchool?->kode_unit ?: $onlySchool?->jenjang_kelas ?? 'UNIT')));
                        $onlyTheme = $resolveUnitBadgeStyle($onlySchool?->jenjang_kelas);
                    @endphp
                    <div class="group/tooltip relative">
                        <div class="pion-unit-card" title="{{ $onlySchool?->display_label }}">
                            <span class="pion-unit-avatar" style="{{ $onlyTheme['avatar'] }}">
                                <span>{{ \Illuminate\Support\Str::limit($onlyCode, 4, '') }}</span>
                                <span class="pion-unit-avatar-dot" style="{{ $onlyTheme['dot'] }}"></span>
                            </span>
                            <div class="menu-text min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-1.5 mb-0.5">
                                    <span class="text-[9px] font-bold uppercase tracking-wider text-slate-400">Unit Kerja</span>
                                    <span class="px-1.5 py-0.2 rounded border text-[9px] font-bold uppercase {{ $onlyTheme['pill'] }}">
                                        {{ $onlyCode }}
                                    </span>
                                </div>
                                <div class="text-xs font-bold text-white truncate">
                                    {{ $onlySchool?->nama_sekolah ?? $onlySchool?->display_label }}
                                </div>
                                <div class="text-[10px] text-slate-400 truncate">
                                    Jenjang {{ strtoupper((string) ($onlySchool?->jenjang_kelas ?? '-')) }}
                                </div>
                            </div>
                        </div>
                        <div class="sidebar-tooltip">{{ $onlySchool?->display_label }}</div>
                    </div>
                @else
                    <div id="pionUnitSwitcher" class="pion-unit-switcher group/tooltip">
                        <button type="button" id="pionUnitTrigger" aria-expanded="false" aria-haspopup="true"
                            aria-label="Pilih Unit Kerja Aktif"
                            class="pion-unit-card pion-unit-card--interactive">
                            <span class="pion-unit-avatar" style="{{ $activeUnitTheme['avatar'] }}">
                                <span>{{ \Illuminate\Support\Str::limit($activeUnitCode, 4, '') }}</span>
                                <span class="pion-unit-avatar-dot" style="{{ $activeUnitTheme['dot'] }}"></span>
                            </span>

                            <div class="menu-text min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 mb-0.5">
                                    <span class="text-[9px] font-bold uppercase tracking-wider text-slate-400">
                                        Unit Aktif
                                    </span>
                                    <span class="px-1.5 rounded border text-[9px] font-bold uppercase leading-4 {{ $activeUnitTheme['pill'] }}">
                                        {{ $isAllUnitsActive ? 'Yayasan' : $activeUnitCode }}
                                    </span>
                                </div>
                                <div class="text-xs font-bold text-white truncate">
                                    {{ $activeUnitTitle }}
                                </div>
                                <div class="text-[10px] text-slate-400 truncate">
                                    {{ $activeUnitSubtitle }}
                                </div>
                            </div>

                            <span class="menu-text pion-unit-chevron inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-800/80 text-slate-400 transition-colors">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 9l4-4 4 4m0 6l-4 4-4-4" />
                                </svg>
                            </span>
                        </button>

                        <div class="sidebar-tooltip">{{ $activeTooltipText }}</div>

                        <div id="pionUnitMenu" class="pion-unit-menu" role="menu" aria-label="Daftar Unit Sekolah">
                            <div class="px-3 py-2.5 border-b border-slate-800 bg-slate-950/60 flex items-center justify-between gap-2">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    Pindah Ruang Kerja
                                </span>
                                <span class="px-1.5 py-0.5 rounded bg-slate-800 text-[10px] font-semibold text-slate-300">
                                    {{ $allowedSchoolsList->count() }} Unit
                                </span>
                            </div>

                            @if ($allowedSchoolsList->count() >= 5)
                                <div class="p-2 border-b border-slate-800/80">
                                    <input type="text" data-unit-filter autocomplete="off"
                                        placeholder="Cari nama / kode unit..."
                                        class="w-full rounded-lg bg-slate-900 border border-slate-700/80 px-2.5 py-1.5 text-xs text-slate-200 placeholder-slate-500 focus:outline-none focus:border-orange-500">
                                </div>
                            @endif

                            <form action="{{ route('unit-context.switch') }}" method="POST">
                                @csrf
                                <div class="pion-unit-list space-y-1">
                                    @if ($isSuperAdmin)
                                        @php $yayasanTheme = $resolveUnitBadgeStyle(null, true); @endphp
                                        <button type="submit" name="sekolah_id" value="all" data-unit-option
                                            data-unit-search="semua unit yayasan global"
                                            class="pion-unit-option {{ $isAllUnitsActive ? 'is-active' : '' }}">
                                            <span class="pion-unit-avatar" style="width: 1.95rem; height: 1.95rem; border-radius: 0.55rem; font-size: 0.62rem; {{ $yayasanTheme['avatar'] }}">
                                                YYS
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block text-xs font-semibold text-white truncate">
                                                    Semua Unit (Yayasan)
                                                </span>
                                                <span class="block text-[10px] text-slate-400 truncate">
                                                    Akses lintas seluruh unit
                                                </span>
                                            </span>
                                            @if ($isAllUnitsActive)
                                                <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-orange-500/20 text-orange-400">
                                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                </span>
                                            @endif
                                        </button>

                                        @if ($allowedSchoolsList->isNotEmpty())
                                            <div class="px-2 pt-1.5 pb-0.5 text-[9px] font-bold uppercase tracking-wider text-slate-500">
                                                Unit Sekolah
                                            </div>
                                        @endif
                                    @endif

                                    @foreach ($allowedSchoolsList as $unitSchool)
                                        @php
                                            $optCode = strtoupper(trim((string) ($unitSchool->kode_unit ?: $unitSchool->jenjang_kelas)));
                                            $optJenjang = strtoupper(trim((string) $unitSchool->jenjang_kelas));
                                            $optTheme = $resolveUnitBadgeStyle($optJenjang);
                                            $isOptSelected = (int) ($unitCtx['activeSekolahId'] ?? 0) === (int) $unitSchool->id;
                                        @endphp
                                        <button type="submit" name="sekolah_id" value="{{ $unitSchool->sqid }}"
                                            data-unit-option
                                            data-unit-search="{{ strtolower($unitSchool->nama_sekolah . ' ' . $optCode . ' ' . $optJenjang) }}"
                                            class="pion-unit-option {{ $isOptSelected ? 'is-active' : '' }}">
                                            <span class="pion-unit-avatar" style="width: 1.95rem; height: 1.95rem; border-radius: 0.55rem; font-size: 0.62rem; {{ $optTheme['avatar'] }}">
                                                {{ \Illuminate\Support\Str::limit($optCode, 4, '') }}
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block text-xs font-semibold text-white truncate">
                                                    {{ $unitSchool->nama_sekolah }}
                                                </span>
                                                <span class="block text-[10px] text-slate-400 truncate">
                                                    {{ $optCode }} &bull; Jenjang {{ $optJenjang }}
                                                </span>
                                            </span>
                                            @if ($isOptSelected)
                                                <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-orange-500/20 text-orange-400">
                                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                </span>
                                            @endif
                                        </button>
                                    @endforeach

                                    <div data-unit-empty class="hidden px-3 py-3 text-center text-[11px] text-slate-500">
                                        Unit tidak ditemukan.
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <!-- Section 1: Menu Utama -->
        <div>
            <p class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 menu-heading">
                Menu Utama
            </p>
            @php
                $isDashboardActive = request()->routeIs('home')
                    || ($showWaliMenus && request()->routeIs('wali-kelas.dashboard'))
                    || ($showGuruMapelMenus && request()->routeIs('guru-mapel.dashboard'))
                    || ($showGuruT2qMenus && request()->routeIs('guru-t2q.dashboard'));
                $isGuruT2qTahsinActive = request()->routeIs('guru-t2q.yaumiyah-tahsin.index');
                $isGuruT2qTahfizhActive = request()->routeIs('guru-t2q.yaumiyah-tahfizh.index');
                $isGuruT2qMatriksActive = request()->routeIs('guru-t2q.yaumiyah-*.matriks');
                $isGuruT2qStatistikActive = request()->routeIs('guru-t2q.yaumiyah-*.statistik');
                $isGuruT2qRaporActive = request()->routeIs('guru-t2q.rapor.*');
                $isGuruT2qCatatanActive = request()->routeIs('guru-t2q.catatan-rapor.*');
                $isGuruT2qEkskulActive = request()->routeIs('guru-t2q.ekstrakurikuler.*');
                $isGuruMapelJadwalActive = request()->routeIs('guru-mapel.jadwal-pelajaran.*');
                $isGuruMapelJurnalActive = request()->routeIs('guru-mapel.jurnal-mengajar.*');
                $isGuruMapelPerkembanganActive = request()->routeIs('guru-mapel.perkembangan-siswa.*');
                $isGuruMapelPenilaianActive = request()->routeIs('guru-mapel.penilaian-tp.*', 'guru-mapel.penilaian-rekap.*');
                $isGuruMapelEkskulActive = request()->routeIs('guru-mapel.ekstrakurikuler.*');
                $isWaliAnggotaActive = request()->routeIs('wali-kelas.anggota-kelas.*');
                $isWaliJadwalActive = request()->routeIs('wali-kelas.jadwal-pelajaran.*');
                $isWaliJurnalActive = request()->routeIs('wali-kelas.jurnal-mengajar.*');
                $isWaliPerkembanganActive = request()->routeIs('wali-kelas.perkembangan-siswa.*');
                $isWaliCatatanActive = request()->routeIs('wali-kelas.catatan-rapor.*');
                $isWaliKenaikanActive = request()->routeIs('wali-kelas.kenaikan-kelas.*');
                $isWaliPresensiActive = request()->routeIs('wali-kelas.presensi-siswa.*');
                $isWaliPenilaianActive = request()->routeIs('wali-kelas.penilaian-tp.*', 'wali-kelas.penilaian-rekap.*');
                $isWaliEkskulActive = request()->routeIs('wali-kelas.ekstrakurikuler.*');
                $isWaliT2qActive = request()->routeIs('wali-kelas.t2q.*');
                $isMasterSekolahActive = request()->is('data-master/sekolah*', 'data-master/tahun-ajaran*', 'data-master/titimangsa*', 'data-master/unit-akses*');
                $isMasterSdmActive = request()->is('data-master/siswa', 'data-master/siswa/*', 'data-master/angkatan*', 'data-master/kartu-pelajar*', 'data-master/siswa-mutasi*', 'data-master/karyawan*');
                $isMasterProgramActive = request()->is(
                    'data-master/kelas*',
                    'data-master/anggota-kelas*',
                    'data-master/ekstrakurikuler*',
                    'data-master/anggota-ekstrakurikuler*',
                    'data-master/jemputan*',
                    'data-master/anggota-jemputan*'
                );
                $isMasterT2qActive = request()->is('data-master/anggota-t2q*', 'data-master/daftar-jilid*', 'data-master/target-capaian*', 'data-master/bank-komentar*');
                $isDataPelengkapActive = request()->is('data-pelengkap*');
                $isKalenderAkademikActive = request()->is('informasi/kalender-akademik*');
                $isPengumumanActive = request()->is('informasi/pengumuman*');
                $isPelajaranActive = request()->is('pelajaran*');
                $isKbmJurnalActive = request()->is('kbm/jurnal-mengajar*') || request()->routeIs('jurnal-mengajar.*');
                $isTujuanPembelajaranActive = request()->is('tujuan-pembelajaran*');
                $isPenilaianActive = request()->is('penilaian*') && ! request()->routeIs('penilaian-kenaikan-kelas.*', 'penilaian-leger.*', 'penilaian-kesiapan-rapor.*');
                $isKesiapanRaporActive = request()->routeIs('penilaian-kesiapan-rapor.*');
                $isKenaikanKelasActive = request()->routeIs('penilaian-kenaikan-kelas.*');
                $isLegerActive = request()->routeIs('penilaian-leger.*');
                $isPresensiActive = request()->is('presensi*');
                $isT2qActive = request()->is('t2q*');
                $isPrestasiActive = request()->is('prestasi*');
                $menuActiveClass = 'bg-gradient-to-r from-orange-600 to-amber-600 text-white shadow-md shadow-orange-600/30';
                $menuInactiveClass = 'text-slate-300 hover:text-white hover:bg-slate-800/80';
                $menuIconActiveClass = 'text-white';
                $menuIconInactiveClass = 'text-slate-400 group-hover:text-orange-400';
            @endphp
            <nav class="space-y-1">
                <!-- Dashboard -->
                <div class="relative group/tooltip">
                    <a href="{{ route('home') }}"
                        class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isDashboardActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isDashboardActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            <span class="menu-text">Dashboard</span>
                        </div>
                    </a>
                    <div class="sidebar-tooltip">Dashboard</div>
                </div>

                @if ($showAdminMenus || $showWaliMenus || $showGuruMapelMenus || $showGuruT2qMenus)
                    <!-- Kalender Akademik -->
                    <div class="relative group/tooltip">
                        <a href="{{ route('kalender-akademik.index') }}"
                            class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isKalenderAkademikActive ? $menuActiveClass : $menuInactiveClass }}">
                            <div class="flex items-center gap-3">
                                <svg class="h-4 w-4 shrink-0 {{ $isKalenderAkademikActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 4H5a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2V6a2 2 0 00-2-2zM16 2v4M8 2v4M3 10h18M9 14h.01M12 14h.01M15 14h.01M9 17h.01M12 17h.01" />
                                </svg>
                                <span class="menu-text">Kalender Akademik</span>
                            </div>
                        </a>
                        <div class="sidebar-tooltip">Kalender Akademik</div>
                    </div>
                @endif

                @if ($showAdminMenus)
                    <!-- Pengumuman -->
                    <div class="relative group/tooltip">
                        <a href="{{ route('pengumuman.index') }}"
                            class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isPengumumanActive ? $menuActiveClass : $menuInactiveClass }}">
                            <div class="flex items-center gap-3">
                                <svg class="h-4 w-4 shrink-0 {{ $isPengumumanActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <span class="menu-text">Pengumuman</span>
                            </div>
                        </a>
                        <div class="sidebar-tooltip">Pengumuman</div>
                    </div>
                @endif

                @if ($showGuruMapelMenus)
                    @php
                        $guruMapelSingleLinks = [
                            [
                                'label' => 'Jadwal Mengajar Saya',
                                'route' => 'guru-mapel.jadwal-pelajaran.index',
                                'active' => $isGuruMapelJadwalActive,
                                'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                            ],
                            [
                                'label' => 'Jurnal Mengajar KBM',
                                'route' => 'guru-mapel.jurnal-mengajar.index',
                                'active' => $isGuruMapelJurnalActive,
                                'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
                            ],
                            [
                                'label' => 'Perkembangan Siswa',
                                'route' => 'guru-mapel.perkembangan-siswa.index',
                                'active' => $isGuruMapelPerkembanganActive,
                                'icon' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6',
                            ],
                            [
                                'label' => 'Penilaian Ekstrakurikuler',
                                'route' => 'guru-mapel.ekstrakurikuler.index',
                                'active' => $isGuruMapelEkskulActive,
                                'icon' => 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z',
                            ],
                        ];
                    @endphp
                    @foreach ($guruMapelSingleLinks as $gmLink)
                        <div class="relative group/tooltip">
                            <a href="{{ route($gmLink['route']) }}"
                                class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $gmLink['active'] ? $menuActiveClass : $menuInactiveClass }}">
                                <div class="flex items-center gap-3">
                                    <svg class="h-4 w-4 shrink-0 {{ $gmLink['active'] ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="{{ $gmLink['icon'] }}" />
                                    </svg>
                                    <span class="menu-text">{{ $gmLink['label'] }}</span>
                                </div>
                            </a>
                            <div class="sidebar-tooltip">{{ $gmLink['label'] }}</div>
                        </div>
                    @endforeach

                    <div class="has-submenu relative group/submenu">
                        <button type="button" data-sidebar-toggle="submenu-guru-mapel-penilaian"
                            aria-expanded="{{ $isGuruMapelPenilaianActive ? 'true' : 'false' }}"
                            class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isGuruMapelPenilaianActive ? $menuActiveClass : $menuInactiveClass }}">
                            <div class="flex items-center gap-3">
                                <svg class="h-4 w-4 shrink-0 {{ $isGuruMapelPenilaianActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span class="menu-text">Penilaian (SD)</span>
                            </div>
                            <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $isGuruMapelPenilaianActive ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div id="submenu-guru-mapel-penilaian"
                            class="{{ $isGuruMapelPenilaianActive ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                            <div class="flyout-header hidden">
                                <span>Penilaian (SD)</span>
                            </div>
                            <a href="{{ route('guru-mapel.penilaian-tp.index') }}"
                                class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('guru-mapel.penilaian-tp.*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                Input Nilai TP
                            </a>
                            <a href="{{ route('guru-mapel.penilaian-rekap.index') }}"
                                class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('guru-mapel.penilaian-rekap.*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                Rekap &amp; Deskripsi
                            </a>
                        </div>
                    </div>
                @endif
            </nav>
        </div>

        @if ($showWaliMenus)
            @php
                $waliSections = [
                    [
                        'heading' => 'Kelas & Pembelajaran',
                        'items' => [
                            [
                                'label' => 'Anggota Kelas',
                                'route' => 'wali-kelas.anggota-kelas.index',
                                'active' => $isWaliAnggotaActive,
                                'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
                            ],
                            [
                                'label' => 'Jadwal Pelajaran',
                                'route' => 'wali-kelas.jadwal-pelajaran.index',
                                'active' => $isWaliJadwalActive,
                                'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                            ],
                            [
                                'label' => 'Jurnal Mengajar (SD)',
                                'route' => 'wali-kelas.jurnal-mengajar.index',
                                'active' => $isWaliJurnalActive,
                                'icon' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',
                            ],
                            [
                                'id' => 'submenu-wali-presensi',
                                'label' => 'Presensi Siswa',
                                'active' => $isWaliPresensiActive,
                                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
                                'children' => [
                                    [
                                        'label' => 'Input Presensi Massal',
                                        'route' => 'wali-kelas.presensi-siswa.bulk',
                                        'active' => request()->routeIs('wali-kelas.presensi-siswa.bulk*'),
                                    ],
                                    [
                                        'label' => 'Matriks & Log Presensi',
                                        'route' => 'wali-kelas.presensi-siswa.index',
                                        'active' => request()->routeIs('wali-kelas.presensi-siswa.index', 'wali-kelas.presensi-siswa.edit'),
                                    ],
                                    [
                                        'label' => 'Rekap & Persentase',
                                        'route' => 'wali-kelas.presensi-siswa.rekap',
                                        'active' => request()->routeIs('wali-kelas.presensi-siswa.rekap'),
                                    ],
                                    [
                                        'label' => 'Statistik Tahunan',
                                        'route' => 'wali-kelas.presensi-siswa.tahunan',
                                        'active' => request()->routeIs('wali-kelas.presensi-siswa.tahunan'),
                                    ],
                                ],
                            ],
                            [
                                'id' => 'submenu-wali-t2q',
                                'label' => 'Yaumiyah T2Q',
                                'active' => $isWaliT2qActive,
                                'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
                                'children' => [
                                    [
                                        'label' => 'Matriks (Sen–Kam)',
                                        'route' => 'wali-kelas.t2q.yaumiyah-tahsin.matriks',
                                        'active' => request()->routeIs('wali-kelas.t2q.yaumiyah-tahsin.matriks', 'wali-kelas.t2q.yaumiyah-tahfizh.matriks'),
                                    ],
                                    [
                                        'label' => 'Statistik Tahun Ajaran',
                                        'route' => 'wali-kelas.t2q.yaumiyah-tahsin.statistik',
                                        'active' => request()->routeIs('wali-kelas.t2q.yaumiyah-tahsin.statistik', 'wali-kelas.t2q.yaumiyah-tahfizh.statistik'),
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'heading' => 'Penilaian & Rapor',
                        'items' => [
                            [
                                'id' => 'submenu-wali-penilaian',
                                'label' => 'Penilaian (SD)',
                                'active' => $isWaliPenilaianActive,
                                'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
                                'children' => [
                                    [
                                        'label' => 'Input Nilai TP',
                                        'route' => 'wali-kelas.penilaian-tp.index',
                                        'active' => request()->routeIs('wali-kelas.penilaian-tp.*'),
                                    ],
                                    [
                                        'label' => 'Rekap & Deskripsi',
                                        'route' => 'wali-kelas.penilaian-rekap.index',
                                        'active' => request()->routeIs('wali-kelas.penilaian-rekap.*'),
                                    ],
                                ],
                            ],
                            [
                                'label' => 'Nilai Ekstrakurikuler',
                                'route' => 'wali-kelas.ekstrakurikuler.index',
                                'active' => $isWaliEkskulActive,
                                'icon' => 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z',
                            ],
                            [
                                'label' => 'Perkembangan Siswa',
                                'route' => 'wali-kelas.perkembangan-siswa.index',
                                'active' => $isWaliPerkembanganActive,
                                'icon' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6',
                            ],
                            [
                                'label' => 'Catatan Rapor',
                                'route' => 'wali-kelas.catatan-rapor.index',
                                'active' => $isWaliCatatanActive,
                                'icon' => 'M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z',
                            ],
                            [
                                'label' => 'Kenaikan Kelas',
                                'route' => 'wali-kelas.kenaikan-kelas.index',
                                'active' => $isWaliKenaikanActive,
                                'icon' => 'M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z',
                            ],
                        ],
                    ],
                ];
            @endphp

            @foreach ($waliSections as $waliSection)
                <div>
                    <p class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 menu-heading">
                        {{ $waliSection['heading'] }}
                    </p>
                    <nav class="space-y-1">
                        @foreach ($waliSection['items'] as $waliItem)
                            @if (! empty($waliItem['children']))
                                <div class="has-submenu relative group/submenu">
                                    <button type="button" data-sidebar-toggle="{{ $waliItem['id'] }}"
                                        aria-expanded="{{ $waliItem['active'] ? 'true' : 'false' }}"
                                        class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $waliItem['active'] ? $menuActiveClass : $menuInactiveClass }}">
                                        <div class="flex items-center gap-3">
                                            <svg class="h-4 w-4 shrink-0 {{ $waliItem['active'] ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="{{ $waliItem['icon'] }}" />
                                            </svg>
                                            <span class="menu-text">{{ $waliItem['label'] }}</span>
                                        </div>
                                        <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $waliItem['active'] ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                    <div id="{{ $waliItem['id'] }}"
                                        class="{{ $waliItem['active'] ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                                        <div class="flyout-header hidden">
                                            <span>{{ $waliItem['label'] }}</span>
                                        </div>
                                        @foreach ($waliItem['children'] as $submenuItem)
                                            <a href="{{ route($submenuItem['route']) }}"
                                                class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ $submenuItem['active'] ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                                {{ $submenuItem['label'] }}
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <div class="relative group/tooltip">
                                    <a href="{{ route($waliItem['route']) }}"
                                        class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $waliItem['active'] ? $menuActiveClass : $menuInactiveClass }}">
                                        <div class="flex items-center gap-3">
                                            <svg class="h-4 w-4 shrink-0 {{ $waliItem['active'] ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="{{ $waliItem['icon'] }}" />
                                            </svg>
                                            <span class="menu-text">{{ $waliItem['label'] }}</span>
                                        </div>
                                    </a>
                                    <div class="sidebar-tooltip">{{ $waliItem['label'] }}</div>
                                </div>
                            @endif
                        @endforeach
                    </nav>
                </div>
            @endforeach
        @endif

        @if ($showGuruT2qMenus)
            @php
                $guruT2qSections = [
                    [
                        'heading' => 'Yaumiyah T2Q',
                        'items' => [
                            [
                                'label' => 'Input Tahsin',
                                'route' => 'guru-t2q.yaumiyah-tahsin.index',
                                'active' => $isGuruT2qTahsinActive,
                                'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
                            ],
                            [
                                'label' => 'Input Tahfizh',
                                'route' => 'guru-t2q.yaumiyah-tahfizh.index',
                                'active' => $isGuruT2qTahfizhActive,
                                'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
                            ],
                            [
                                'label' => 'Matriks Pekanan (Sen–Kam)',
                                'route' => 'guru-t2q.yaumiyah-tahsin.matriks',
                                'active' => $isGuruT2qMatriksActive,
                                'icon' => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z',
                            ],
                            [
                                'label' => 'Statistik & Target',
                                'route' => 'guru-t2q.yaumiyah-tahsin.statistik',
                                'active' => $isGuruT2qStatistikActive,
                                'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
                            ],
                        ],
                    ],
                    [
                        'heading' => 'Rapor & Ekstrakurikuler',
                        'items' => [
                            [
                                'label' => 'Rekap Rapor T2Q',
                                'route' => 'guru-t2q.rapor.index',
                                'active' => $isGuruT2qRaporActive,
                                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
                            ],
                            [
                                'label' => 'Catatan Rapor',
                                'route' => 'guru-t2q.catatan-rapor.index',
                                'active' => $isGuruT2qCatatanActive,
                                'icon' => 'M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z',
                            ],
                            [
                                'label' => 'Nilai Ekstrakurikuler',
                                'route' => 'guru-t2q.ekstrakurikuler.index',
                                'active' => $isGuruT2qEkskulActive,
                                'icon' => 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z',
                            ],
                        ],
                    ],
                ];
            @endphp

            @foreach ($guruT2qSections as $t2qSection)
                <div>
                    <p class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 menu-heading">
                        {{ $t2qSection['heading'] }}
                    </p>
                    <nav class="space-y-1">
                        @foreach ($t2qSection['items'] as $gtLink)
                            <div class="relative group/tooltip">
                                <a href="{{ route($gtLink['route']) }}"
                                    class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $gtLink['active'] ? $menuActiveClass : $menuInactiveClass }}">
                                    <div class="flex items-center gap-3">
                                        <svg class="h-4 w-4 shrink-0 {{ $gtLink['active'] ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="{{ $gtLink['icon'] }}" />
                                        </svg>
                                        <span class="menu-text">{{ $gtLink['label'] }}</span>
                                    </div>
                                </a>
                                <div class="sidebar-tooltip">{{ $gtLink['label'] }}</div>
                            </div>
                        @endforeach
                    </nav>
                </div>
            @endforeach
        @endif

        @if ($showAdminMenus)
            @php
                $dataMasterGroups = [
                    [
                        'id' => 'submenu-master-sekolah',
                        'label' => 'Sekolah & Pengaturan',
                        'active' => $isMasterSekolahActive,
                        'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
                        'items' => [
                            [
                                'label' => 'Identitas Sekolah',
                                'route' => 'sekolah.index',
                                'active' => request()->is('data-master/sekolah*'),
                                'visible' => $isGlobalSuperAdminView,
                            ],
                            [
                                'label' => 'Tahun Ajaran',
                                'route' => 'tahun-ajaran.index',
                                'active' => request()->is('data-master/tahun-ajaran*'),
                                'visible' => $isGlobalSuperAdminView,
                            ],
                            [
                                'label' => 'Akses Admin Unit',
                                'route' => 'unit-scope.index',
                                'active' => request()->is('data-master/unit-akses*'),
                                'visible' => $isGlobalSuperAdminView,
                            ],
                            [
                                'label' => 'Titimangsa Rapor',
                                'route' => 'titimangsa.index',
                                'active' => request()->is('data-master/titimangsa*'),
                            ],
                        ],
                    ],
                    [
                        'id' => 'submenu-master-sdm',
                        'label' => 'Siswa & SDM',
                        'active' => $isMasterSdmActive,
                        'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
                        'items' => [
                            [
                                'label' => 'Siswa',
                                'route' => 'siswa.index',
                                'active' => request()->is('data-master/siswa', 'data-master/siswa/*'),
                            ],
                            [
                                'label' => 'Angkatan Siswa',
                                'route' => 'angkatan.index',
                                'active' => request()->is('data-master/angkatan*'),
                            ],
                            [
                                'label' => 'Kartu Pelajar',
                                'route' => 'siswa.kartu-pelajar.index',
                                'active' => request()->is('data-master/kartu-pelajar*'),
                            ],
                            [
                                'label' => 'Mutasi & Kelulusan',
                                'route' => 'siswa-mutasi.index',
                                'active' => request()->is('data-master/siswa-mutasi*'),
                            ],
                            [
                                'label' => 'Guru & Karyawan',
                                'route' => 'karyawan.index',
                                'active' => request()->is('data-master/karyawan*'),
                                'visible' => $isGlobalSuperAdminView,
                            ],
                        ],
                    ],
                    [
                        'id' => 'submenu-master-program',
                        'label' => 'Kelas & Program',
                        'active' => $isMasterProgramActive,
                        'icon' => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z',
                        'items' => [
                            [
                                'label' => 'Kelas',
                                'route' => 'kelas.index',
                                'active' => request()->is('data-master/kelas*') || request()->is('data-master/anggota-kelas*'),
                            ],
                            [
                                'label' => 'Ekstrakurikuler',
                                'route' => 'ekstrakurikuler.index',
                                'active' => request()->is('data-master/ekstrakurikuler*') || request()->is('data-master/anggota-ekstrakurikuler*'),
                            ],
                            [
                                'label' => 'Jemputan',
                                'route' => 'jemputan.index',
                                'active' => request()->is('data-master/jemputan*') || request()->is('data-master/anggota-jemputan*'),
                                'visible' => $isGlobalSuperAdminView,
                            ],
                        ],
                    ],
                    [
                        'id' => 'submenu-master-t2q',
                        'label' => 'Master T2Q',
                        'active' => $isMasterT2qActive,
                        'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
                        'items' => [
                            [
                                'label' => 'Daftar Jilid',
                                'route' => 'daftar-jilid.index',
                                'active' => request()->is('data-master/daftar-jilid*'),
                                'visible' => $isGlobalSuperAdminView,
                            ],
                            [
                                'label' => 'Target Capaian',
                                'route' => 'target-capaian.index',
                                'active' => request()->is('data-master/target-capaian*'),
                                'visible' => $isGlobalSuperAdminView,
                            ],
                            [
                                'label' => 'Anggota T2Q',
                                'route' => 'anggota-t2q.index',
                                'active' => request()->is('data-master/anggota-t2q*'),
                            ],
                            [
                                'label' => 'Bank Komentar Rapor',
                                'route' => 'bank-komentar.index',
                                'active' => request()->is('data-master/bank-komentar*'),
                            ],
                        ],
                    ],
                ];
            @endphp

            <!-- Section 2: Data Master (Dikategorikan) -->
            <div>
                <p class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 menu-heading">
                    Data Master
                </p>
                <nav class="space-y-1">
                    @foreach ($dataMasterGroups as $masterGroup)
                        @php
                            $visibleMasterItems = array_values(array_filter(
                                $masterGroup['items'],
                                static fn (array $item): bool => $item['visible'] ?? true
                            ));
                        @endphp
                        @if ($visibleMasterItems !== [])
                        <div class="has-submenu relative group/submenu">
                            <button type="button" data-sidebar-toggle="{{ $masterGroup['id'] }}"
                                aria-expanded="{{ $masterGroup['active'] ? 'true' : 'false' }}"
                                class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $masterGroup['active'] ? $menuActiveClass : $menuInactiveClass }}">
                                <div class="flex items-center gap-3">
                                    <svg class="h-4 w-4 shrink-0 {{ $masterGroup['active'] ? $menuIconActiveClass : $menuIconInactiveClass }}" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="{{ $masterGroup['icon'] }}" />
                                    </svg>
                                    <span class="menu-text">{{ $masterGroup['label'] }}</span>
                                </div>
                                <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $masterGroup['active'] ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                            <div id="{{ $masterGroup['id'] }}"
                                class="{{ $masterGroup['active'] ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                                <div class="flyout-header hidden">
                                    <span>{{ $masterGroup['label'] }}</span>
                                </div>
                                @foreach ($visibleMasterItems as $masterItem)
                                    <a href="{{ route($masterItem['route']) }}"
                                        class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ $masterItem['active'] ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                        {{ $masterItem['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                        @endif
                    @endforeach

                    @if ($isGlobalSuperAdminView)
                    <!-- Data Pelengkap Dropdown -->
                <div class="has-submenu relative group/submenu">
                    <button type="button" data-sidebar-toggle="submenu-data-pelengkap"
                        aria-expanded="{{ $isDataPelengkapActive ? 'true' : 'false' }}"
                        class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isDataPelengkapActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isDataPelengkapActive ? $menuIconActiveClass : $menuIconInactiveClass }}" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span class="menu-text">Data Pelengkap</span>
                        </div>
                        <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $isDataPelengkapActive ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <!-- Submenu list & flyout popup container -->
                    <div id="submenu-data-pelengkap"
                        class="{{ $isDataPelengkapActive ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                        <div class="flyout-header hidden">
                            <span>Data Pelengkap</span>
                        </div>
                        <a href="{{ route('berkebutuhan-khusus.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('data-pelengkap/berkebutuhan-khusus*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Berkebutuhan Khusus
                        </a>
                        <a href="{{ route('jenjang-pendidikan.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('data-pelengkap/jenjang-pendidikan*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Jenjang Pendidikan
                        </a>
                        <a href="{{ route('pekerjaan.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('data-pelengkap/pekerjaan*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Pekerjaan
                        </a>
                        <a href="{{ route('penghasilan.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('data-pelengkap/penghasilan*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Penghasilan
                        </a>
                        <a href="{{ route('transportasi.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('data-pelengkap/transportasi*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Transportasi
                        </a>
                    </div>
                </div>
                    @endif
                </nav>
            </div>

            <!-- Section 3: Akademik & Kesiswaan -->
            <div>
                <p class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 menu-heading">
                    Akademik &amp; Kesiswaan
                </p>
                <nav class="space-y-1">

                <!-- Pelajaran Dropdown -->
                <div class="has-submenu relative group/submenu">
                    <button type="button" data-sidebar-toggle="submenu-pelajaran"
                        aria-expanded="{{ $isPelajaranActive ? 'true' : 'false' }}"
                        class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isPelajaranActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isPelajaranActive ? $menuIconActiveClass : $menuIconInactiveClass }}" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                            </svg>
                            <span class="menu-text">Pelajaran</span>
                        </div>
                        <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $isPelajaranActive ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <div id="submenu-pelajaran"
                        class="{{ $isPelajaranActive ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                        <div class="flyout-header hidden">
                            <span>Pelajaran</span>
                        </div>
                        @if ($isGlobalSuperAdminView)
                        <a href="{{ route('kelompok-pelajaran.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('pelajaran/kelompok-pelajaran*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Kelompok Pelajaran
                        </a>
                        @endif
                        <a href="{{ route('mata-pelajaran.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('pelajaran/mata-pelajaran*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Mata Pelajaran
                        </a>
                        <a href="{{ route('jam-pelajaran.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('pelajaran/jam-pelajaran*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Jam Pelajaran
                        </a>
                        <a href="{{ route('jadwal-pelajaran.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('pelajaran/jadwal-pelajaran*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Jadwal Pelajaran
                        </a>
                    </div>
                </div>

                @if ($sidebarActiveJenjang === null || $sidebarActiveJenjang === 'SD')
                <!-- Jurnal Mengajar KBM (SD) -->
                <div class="relative group/tooltip">
                    <a href="{{ route('jurnal-mengajar.index') }}"
                        class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isKbmJurnalActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isKbmJurnalActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span class="menu-text">Jurnal Mengajar (SD)</span>
                        </div>
                    </a>
                    <div class="sidebar-tooltip">Jurnal Mengajar (SD)</div>
                </div>

                <!-- Tujuan Pembelajaran Dropdown -->
                <div class="has-submenu relative group/submenu">
                    <button type="button" data-sidebar-toggle="submenu-tujuan-pembelajaran"
                        aria-expanded="{{ $isTujuanPembelajaranActive ? 'true' : 'false' }}"
                        class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isTujuanPembelajaranActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isTujuanPembelajaranActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="menu-text">Tujuan Pembelajaran</span>
                        </div>
                        <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $isTujuanPembelajaranActive ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <div id="submenu-tujuan-pembelajaran"
                        class="{{ $isTujuanPembelajaranActive ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                        <div class="flyout-header hidden">
                            <span>Tujuan Pembelajaran</span>
                        </div>
                        <a href="{{ route('tujuan-pembelajaran.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('tujuan-pembelajaran/tp*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Daftar TP
                        </a>
                    </div>
                </div>

                <!-- Penilaian TP (SD) Dropdown -->
                <div class="has-submenu relative group/submenu">
                    <button type="button" data-sidebar-toggle="submenu-penilaian"
                        aria-expanded="{{ $isPenilaianActive ? 'true' : 'false' }}"
                        class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isPenilaianActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isPenilaianActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="menu-text">Penilaian (SD)</span>
                        </div>
                        <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $isPenilaianActive ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <div id="submenu-penilaian"
                        class="{{ $isPenilaianActive ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                        <div class="flyout-header hidden">
                            <span>Penilaian (SD)</span>
                        </div>
                        <a href="{{ route('penilaian-kkm.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('penilaian/kkm*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            KKM &amp; Predikat
                        </a>
                        <a href="{{ route('penilaian-tp.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('penilaian/nilai-tp*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Input Nilai TP
                        </a>
                        <a href="{{ route('penilaian-rekap.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('penilaian/rekap*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Rekap &amp; Deskripsi
                        </a>
                        <a href="{{ route('penilaian-rapor.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->is('penilaian/rapor*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Cetak Rapor PDF
                        </a>
                    </div>
                </div>
                @endif

                <!-- Presensi Dropdown -->
                <div class="has-submenu relative group/submenu">
                    <button type="button" data-sidebar-toggle="submenu-presensi"
                        aria-expanded="{{ $isPresensiActive ? 'true' : 'false' }}"
                        class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isPresensiActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isPresensiActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                            </svg>
                            <span class="menu-text">Presensi Siswa</span>
                        </div>
                        <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $isPresensiActive ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <div id="submenu-presensi"
                        class="{{ $isPresensiActive ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                        <div class="flyout-header hidden">
                            <span>Presensi Siswa</span>
                        </div>
                        <a href="{{ route('presensi-siswa.bulk') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('presensi-siswa.bulk*') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Input Presensi Massal
                        </a>
                        <a href="{{ route('presensi-siswa.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('presensi-siswa.index', 'presensi-siswa.edit') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Matriks &amp; Log Presensi
                        </a>
                        <a href="{{ route('presensi-siswa.rekap') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('presensi-siswa.rekap') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Rekap &amp; Persentase
                        </a>
                        <a href="{{ route('presensi-siswa.tahunan') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('presensi-siswa.tahunan') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Statistik Tahunan
                        </a>
                    </div>
                </div>

                <!-- T2Q Yaumiyah Dropdown -->
                <div class="has-submenu relative group/submenu">
                    <button type="button" data-sidebar-toggle="submenu-t2q"
                        aria-expanded="{{ $isT2qActive ? 'true' : 'false' }}"
                        class="w-full group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isT2qActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isT2qActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                            </svg>
                            <span class="menu-text">Yaumiyah T2Q</span>
                        </div>
                        <svg class="menu-chevron h-3.5 w-3.5 transition-transform duration-200 {{ $isT2qActive ? 'text-white rotate-180' : 'text-slate-400 group-hover:text-white' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <div id="submenu-t2q"
                        class="{{ $isT2qActive ? '' : 'hidden' }} submenu-flyout mt-1 space-y-1 pl-4 border-l border-slate-800 ml-5 py-1">
                        <div class="flyout-header hidden">
                            <span>Yaumiyah T2Q</span>
                        </div>
                        <a href="{{ route('t2q.yaumiyah-tahsin.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('t2q.yaumiyah-tahsin.index') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Input Tahsin
                        </a>
                        <a href="{{ route('t2q.yaumiyah-tahfizh.index') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('t2q.yaumiyah-tahfizh.index') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Input Tahfizh
                        </a>
                        <a href="{{ route('t2q.yaumiyah-tahsin.matriks') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('t2q.yaumiyah-*.matriks') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Matriks (Sen–Kam)
                        </a>
                        <a href="{{ route('t2q.yaumiyah-tahsin.statistik') }}"
                            class="block px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ request()->routeIs('t2q.yaumiyah-*.statistik') ? 'text-orange-400 bg-orange-500/10 font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                            Statistik Tahun Ajaran
                        </a>
                    </div>
                </div>

                <!-- Prestasi Siswa -->
                <div class="relative group/tooltip">
                    <a href="{{ route('prestasi-siswa.index') }}"
                        class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isPrestasiActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isPrestasiActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                            </svg>
                            <span class="menu-text">Prestasi Siswa</span>
                        </div>
                    </a>
                    <div class="sidebar-tooltip">Prestasi Siswa</div>
                </div>

                <!-- Kesiapan Rapor -->
                <div class="relative group/tooltip">
                    <a href="{{ route('penilaian-kesiapan-rapor.index') }}"
                        class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isKesiapanRaporActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isKesiapanRaporActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                            </svg>
                            <span class="menu-text">Kesiapan Rapor</span>
                        </div>
                    </a>
                    <div class="sidebar-tooltip">Kesiapan Rapor</div>
                </div>

                <!-- Kenaikan Kelas -->
                <div class="relative group/tooltip">
                    <a href="{{ route('penilaian-kenaikan-kelas.index') }}"
                        class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isKenaikanKelasActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isKenaikanKelasActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" />
                            </svg>
                            <span class="menu-text">Kenaikan Kelas</span>
                        </div>
                    </a>
                    <div class="sidebar-tooltip">Kenaikan Kelas</div>
                </div>

                <!-- Leger & Rekap Rapor -->
                <div class="relative group/tooltip">
                    <a href="{{ route('penilaian-leger.index') }}"
                        class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition-all {{ $isLegerActive ? $menuActiveClass : $menuInactiveClass }}">
                        <div class="flex items-center gap-3">
                            <svg class="h-4 w-4 shrink-0 {{ $isLegerActive ? $menuIconActiveClass : $menuIconInactiveClass }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            <span class="menu-text">Leger &amp; Rekap Rapor</span>
                        </div>
                    </a>
                    <div class="sidebar-tooltip">Leger &amp; Rekap Rapor</div>
                </div>
                </nav>
            </div>
        @endif
    </div>

    <!-- Section 2: Akun & Logout (Pinned Bottom) -->
    <div class="shrink-0 p-3 border-t border-slate-800/80 bg-slate-950/40 relative group/tooltip">
        <a href="{{ route('logout') }}"
            onclick="event.preventDefault(); document.getElementById('sidebar-logout-form').submit();"
            class="group flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold text-rose-400 hover:text-rose-300 hover:bg-rose-500/10 transition-all">
            <div class="flex items-center gap-3">
                <svg class="h-4 w-4 shrink-0 text-rose-400 group-hover:text-rose-300" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                </svg>
                <span class="menu-text">Keluar Sistem</span>
            </div>
        </a>
        <div class="sidebar-tooltip">Keluar Sistem</div>
        <form id="sidebar-logout-form" action="{{ route('logout') }}" method="POST" class="hidden">
            @csrf
        </form>
    </div>
</aside>
