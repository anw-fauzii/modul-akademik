<?php

namespace App\Services\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Models\User;
use App\Services\Admin\Informasi\Concerns\ManagesInformasiTahunAjaran;
use App\Services\Admin\UnitScopeService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

class KalenderAkademikService
{
    use ManagesInformasiTahunAjaran;

    public function canManage(?User $user): bool
    {
        return $user instanceof User && ($user->hasRole('super admin') || $user->hasRole('admin unit'));
    }

    /**
     * Membangun query daftar event Kalender Akademik tanpa N+1.
     *
     * @param  array{
     *     tahun_ajaran_id?: string|int|null,
     *     unit?: string|null,
     *     kategori?: string|null
     * }  $filters
     * @return Builder<KalenderAkademik>
     */
    public function buildIndexQuery(array $filters = [], ?User $user = null): Builder
    {
        $tahunAjaranId = $this->resolveIntegerTahunAjaranId($filters['tahun_ajaran_id'] ?? null);
        $unit = trim((string) ($filters['unit'] ?? ''));
        $kategori = trim((string) ($filters['kategori'] ?? ''));

        $query = KalenderAkademik::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_master_sekolah_id',
                'unit',
                'judul',
                'kategori',
                'tanggal_mulai',
                'tanggal_selesai',
                'jam',
                'is_hari_libur',
                'keterangan',
            ])
            ->withMasterRelations()
            ->when(
                $tahunAjaranId !== null,
                static fn (Builder $scoped) => $scoped->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            )
            ->when(
                $kategori !== '' && array_key_exists($kategori, KalenderAkademik::KATEGORI_META),
                static fn (Builder $scoped) => $scoped->where('kategori', $kategori)
            );

        $this->applyInformasiUserUnitScope($query, $user);

        if ($unit !== '') {
            if (strcasecmp($unit, 'Semua Unit') === 0) {
                $query->where('unit', 'Semua Unit')
                    ->whereNull('akademik_master_sekolah_id');
            } else {
                $unitVariants = $this->buildInformasiUnitVariants($unit);
                $query->where(static function (Builder $nested) use ($unitVariants): void {
                    $nested->whereIn('unit', $unitVariants)
                        ->orWhere('unit', 'Semua Unit');
                });
            }
        }

        return $query->orderedChronologically();
    }

    /**
     * Mengambil data lengkap halaman Kalender Akademik (grid bulanan + daftar event + statistik hari efektif).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function getIndexData(array $input = [], ?User $user = null): array
    {
        $context = $this->resolveTahunAjaranContext($input);
        $bulan = $this->resolveMonth((string) ($input['bulan'] ?? ''));
        $monthStart = Carbon::createFromFormat('Y-m', $bulan)->startOfMonth();
        $monthEnd = (clone $monthStart)->endOfMonth();

        $filters = [
            'tahun_ajaran_id' => $context['tahun_ajaran_id'],
            'unit' => trim((string) ($input['unit'] ?? '')),
            'kategori' => trim((string) ($input['kategori'] ?? '')),
            'bulan' => $bulan,
        ];

        $allEvents = $this->buildIndexQuery($filters, $user)->get();

        $gridStart = (clone $monthStart)->startOfWeek(Carbon::MONDAY);
        $gridEnd = (clone $monthEnd)->endOfWeek(Carbon::SUNDAY);

        $gridEvents = $allEvents->filter(static fn (KalenderAkademik $event): bool => $event->tanggal_mulai !== null
            && ($event->tanggal_selesai ?? $event->tanggal_mulai)->gte($gridStart)
            && $event->tanggal_mulai->lte($gridEnd))->values();

        $monthEvents = $allEvents->filter(static fn (KalenderAkademik $event): bool => $event->tanggal_mulai !== null
            && ($event->tanggal_selesai ?? $event->tanggal_mulai)->gte($monthStart)
            && $event->tanggal_mulai->lte($monthEnd))->values();

        $calendarData = $this->buildCalendarGrid($monthStart, $monthEnd, $gridStart, $gridEnd, $gridEvents);
        $unitOptions = $this->resolveUnitOptionsForUser($user);

        return [
            'events' => $allEvents,
            'monthEvents' => $monthEvents,
            'calendarWeeks' => $calendarData['weeks'],
            'monthStats' => $calendarData['stats'],
            'bulan' => $bulan,
            'bulanLabel' => $monthStart->copy()->locale('id')->translatedFormat('F Y'),
            'prevBulan' => (clone $monthStart)->subMonth()->format('Y-m'),
            'nextBulan' => (clone $monthStart)->addMonth()->format('Y-m'),
            'selectedYear' => (int) $monthStart->year,
            'filters' => $filters,
            'tahunAjaranOptions' => $context['tahunAjaranOptions'],
            'activeTahunAjaran' => $context['activeTahunAjaran'],
            'unitOptions' => $unitOptions,
            'kategoriOptions' => KalenderAkademik::kategoriOptions(),
            'kategoriMeta' => KalenderAkademik::KATEGORI_META,
            'canManage' => $this->canManage($user),
        ];
    }

    /**
     * Mengambil opsi form tambah/ubah agenda Kalender Akademik.
     *
     * @return array<string, mixed>
     */
    public function getFormOptions(?User $user = null): array
    {
        $unitFormContext = $this->resolveInformasiFormUnitContext($user, KalenderAkademik::UNIT_OPTIONS);

        return [
            'tahunAjaran' => $this->getTahunAjaranOptions(),
            'unitOptions' => $unitFormContext['unitOptions'],
            'sekolahOptions' => $unitFormContext['sekolahOptions'],
            'activeSekolahId' => $unitFormContext['activeSekolahId'],
            'canCreateGlobalUnit' => $unitFormContext['canCreateGlobalUnit'],
            'kategoriOptions' => KalenderAkademik::kategoriOptions(),
            'kategoriMeta' => KalenderAkademik::KATEGORI_META,
        ];
    }

    /**
     * Menyimpan agenda Kalender Akademik baru sesuai unit scope pengguna.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): KalenderAkademik
    {
        $payload = $this->resolveInformasiPayloadWithUnitScope($data, $user);
        $payload['created_by_user_id'] = $user?->id;

        return KalenderAkademik::query()->create($payload);
    }

    /**
     * Memperbarui agenda Kalender Akademik secara aman.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(KalenderAkademik $kalender, array $data, ?User $user = null): bool
    {
        $payload = $this->resolveInformasiPayloadWithUnitScope($data, $user);

        return $kalender->update($payload);
    }

    public function delete(KalenderAkademik $kalender): bool
    {
        return (bool) $kalender->delete();
    }

    /**
     * Menambahkan hari libur nasional tetap Indonesia untuk tahun kalender tertentu secara idempoten.
     */
    public function importLiburNasionalPreset(int $tahunAjaranId, int $year, ?User $user = null): int
    {
        if ($tahunAjaranId <= 0 || $year < 2000 || $year > 2100) {
            return 0;
        }

        $unitScope = app(UnitScopeService::class);
        $context = $unitScope->resolveContext($user);

        $sekolahId = null;
        $unit = 'Semua Unit';

        if (! ($context['isSuperAdmin'] && $context['isAllUnitsMode'])) {
            $activeSekolah = $context['activeSekolah'] ?? null;
            if (! $activeSekolah instanceof Sekolah) {
                abort(403, 'Anda tidak memiliki unit aktif untuk mengimpor hari libur nasional.');
            }
            $sekolahId = (int) $activeSekolah->id;
            $unit = strtoupper(trim((string) $activeSekolah->jenjang_kelas));
        }

        $affected = 0;
        foreach (KalenderAkademik::PRESET_LIBUR_TETAP as $preset) {
            $date = Carbon::create($year, $preset['month'], $preset['day'])->format('Y-m-d');

            KalenderAkademik::query()->updateOrCreate(
                [
                    'akademik_master_tahun_ajaran_id' => $tahunAjaranId,
                    'akademik_master_sekolah_id' => $sekolahId,
                    'unit' => $unit,
                    'tanggal_mulai' => $date,
                    'tanggal_selesai' => $date,
                    'judul' => $preset['judul'],
                ],
                [
                    'kategori' => KalenderAkademik::KATEGORI_LIBUR_NASIONAL,
                    'is_hari_libur' => true,
                    'keterangan' => 'Libur nasional tetap Indonesia.',
                    'created_by_user_id' => $user?->id,
                ]
            );
            $affected++;
        }

        return $affected;
    }

    /**
     * Query bersama agenda kalender mendatang untuk seluruh Dashboard (Admin, Wali Kelas, Guru Mapel, Guru T2Q) (DRY & anti-N+1).
     *
     * @return Collection<int, KalenderAkademik>
     */
    public function getUpcomingForDashboard(
        ?int $tahunAjaranId,
        Carbon $today,
        ?User $user = null,
        ?int $sekolahId = null,
        ?string $jenjang = null,
        int $limit = 5,
        bool $fallbackToLatest = true
    ): Collection {
        if (! $this->isCalendarTableAvailable()) {
            return new Collection;
        }

        $todayStr = $today->toDateString();

        $buildBaseQuery = function () use ($tahunAjaranId, $user, $sekolahId, $jenjang): Builder {
            $query = KalenderAkademik::query()
                ->select([
                    'id',
                    'akademik_master_tahun_ajaran_id',
                    'akademik_master_sekolah_id',
                    'unit',
                    'judul',
                    'kategori',
                    'tanggal_mulai',
                    'tanggal_selesai',
                    'jam',
                    'is_hari_libur',
                ])
                ->with(['sekolah:id,kode_unit,jenjang_kelas,nama_sekolah'])
                ->when(
                    $tahunAjaranId !== null && $tahunAjaranId > 0,
                    static fn (Builder $scoped) => $scoped->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
                );

            if ($user instanceof User && $sekolahId === null && $jenjang === null) {
                $this->applyInformasiUserUnitScope($query, $user);

                return $query;
            }

            if ($sekolahId !== null || $jenjang !== null) {
                $this->applySekolahOrJenjangScope($query, $sekolahId, $jenjang);
            }

            return $query;
        };

        $upcoming = $buildBaseQuery()
            ->whereDate('tanggal_selesai', '>=', $todayStr)
            ->orderedChronologically()
            ->limit($limit)
            ->get();

        if ($upcoming->isNotEmpty() || ! $fallbackToLatest) {
            return $upcoming;
        }

        return $buildBaseQuery()
            ->orderByDesc('tanggal_mulai')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Memuat peta tanggal hari libur (`Y-m-d => list<event>`) dalam 1 query batch (anti-N+1),
     * siap dipakai bersama oleh modul Presensi Siswa.
     *
     * @return array<string, list<array{id: int, judul: string, kategori: string, unit: string}>>
     */
    public function loadHolidayDatesMapForRange(
        Carbon $start,
        Carbon $end,
        ?User $user = null,
        ?int $sekolahId = null,
        ?string $jenjang = null
    ): array {
        if (! $this->isCalendarTableAvailable()) {
            return [];
        }

        $startDate = $start->format('Y-m-d');
        $endDate = $end->format('Y-m-d');

        $query = KalenderAkademik::query()
            ->select(['id', 'akademik_master_sekolah_id', 'unit', 'judul', 'kategori', 'tanggal_mulai', 'tanggal_selesai'])
            ->where('is_hari_libur', true)
            ->overlappingRange($startDate, $endDate)
            ->orderedChronologically();

        if ($sekolahId !== null && $sekolahId > 0) {
            $this->applySekolahOrJenjangScope($query, $sekolahId, $jenjang);
        } elseif ($user instanceof User) {
            $this->applyInformasiUserUnitScope($query, $user);
        }

        $events = $query->get();

        return $this->expandHolidayEventsToDateMap($events, $startDate, $endDate);
    }

    /**
     * Menghitung jumlah hari efektif sekolah (Senin–Jumat yang tidak jatuh pada hari libur kalender).
     *
     * @param  array<string, mixed>  $holidayMap
     */
    public function countEffectiveWeekdaysBetween(
        Carbon $start,
        Carbon $end,
        array $holidayMap = [],
        bool $includeWeekend = false
    ): int {
        if ($end->lt($start)) {
            return 0;
        }

        $count = 0;
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $ymd = $date->format('Y-m-d');
            if ($includeWeekend) {
                $count++;

                continue;
            }

            if ($date->isWeekday() && ! isset($holidayMap[$ymd])) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Menyusun struktur grid kalender bulanan (Senin–Minggu) serta ringkasan statistik bulan aktif.
     *
     * @param  Collection<int, KalenderAkademik>  $events
     * @return array{
     *     weeks: list<list<array<string, mixed>>>,
     *     stats: array{total_events: int, holiday_days: int, effective_days: int, ujian_rapor_count: int}
     * }
     */
    public function buildCalendarGrid(
        Carbon $monthStart,
        Carbon $monthEnd,
        Carbon $gridStart,
        Carbon $gridEnd,
        Collection $events
    ): array {
        $eventsByDate = [];
        $holidayDatesInMonth = [];
        $monthEventsSeen = [];
        $ujianRaporSeen = [];

        $monthStartYmd = $monthStart->format('Y-m-d');
        $monthEndYmd = $monthEnd->format('Y-m-d');

        foreach ($events as $event) {
            if ($event->tanggal_mulai === null) {
                continue;
            }

            $evStart = $event->tanggal_mulai->copy()->max($gridStart);
            $evEnd = ($event->tanggal_selesai ?? $event->tanggal_mulai)->copy()->min($gridEnd);

            if ($evEnd->lt($evStart)) {
                continue;
            }

            foreach (CarbonPeriod::create($evStart, $evEnd) as $date) {
                $ymd = $date->format('Y-m-d');
                $eventsByDate[$ymd][] = $event;

                if ($ymd >= $monthStartYmd && $ymd <= $monthEndYmd) {
                    $monthEventsSeen[$event->id] = true;
                    if ($event->is_hari_libur) {
                        $holidayDatesInMonth[$ymd] = true;
                    }
                    if (in_array($event->kategori, [KalenderAkademik::KATEGORI_UJIAN, KalenderAkademik::KATEGORI_RAPOR], true)) {
                        $ujianRaporSeen[$event->id] = true;
                    }
                }
            }
        }

        $todayYmd = Carbon::now('Asia/Jakarta')->format('Y-m-d');
        $weeks = [];
        $currentWeek = [];
        $effectiveDays = 0;

        foreach (CarbonPeriod::create($gridStart, $gridEnd) as $date) {
            $ymd = $date->format('Y-m-d');
            $inMonth = $date->month === $monthStart->month && $date->year === $monthStart->year;
            $dayEvents = $eventsByDate[$ymd] ?? [];
            $holidays = array_values(array_filter(
                $dayEvents,
                static fn (KalenderAkademik $ev): bool => (bool) $ev->is_hari_libur
            ));
            $isHoliday = $holidays !== [];

            if ($inMonth && $date->isWeekday() && ! $isHoliday) {
                $effectiveDays++;
            }

            $currentWeek[] = [
                'date' => $ymd,
                'day' => (int) $date->day,
                'in_month' => $inMonth,
                'is_today' => $ymd === $todayYmd,
                'is_weekend' => $date->isWeekend(),
                'is_holiday' => $isHoliday,
                'holidays' => $holidays,
                'events' => $dayEvents,
            ];

            if (count($currentWeek) === 7) {
                $weeks[] = $currentWeek;
                $currentWeek = [];
            }
        }

        if ($currentWeek !== []) {
            $weeks[] = $currentWeek;
        }

        return [
            'weeks' => $weeks,
            'stats' => [
                'total_events' => count($monthEventsSeen),
                'holiday_days' => count($holidayDatesInMonth),
                'effective_days' => $effectiveDays,
                'ujian_rapor_count' => count($ujianRaporSeen),
            ],
        ];
    }

    /**
     * @param  Builder<KalenderAkademik>  $query
     */
    private function applySekolahOrJenjangScope(Builder $query, ?int $sekolahId, ?string $jenjang): void
    {
        $normJenjang = strtoupper(trim((string) $jenjang));

        $query->where(static function (Builder $nested) use ($sekolahId, $normJenjang): void {
            if ($sekolahId !== null && $sekolahId > 0) {
                $nested->where('akademik_master_sekolah_id', $sekolahId)
                    ->orWhere(static function (Builder $global) use ($normJenjang): void {
                        $global->whereNull('akademik_master_sekolah_id')
                            ->where(static function (Builder $unitMatch) use ($normJenjang): void {
                                $unitMatch->whereIn('unit', ['Semua Unit', 'SEMUA UNIT', 'Umum', 'UMUM'])
                                    ->orWhereNull('unit')
                                    ->orWhere('unit', '');
                                if ($normJenjang !== '') {
                                    $unitMatch->orWhereRaw('UPPER(TRIM(unit)) = ?', [$normJenjang]);
                                }
                            });
                    });

                return;
            }

            $nested->whereIn('unit', ['Semua Unit', 'SEMUA UNIT', 'Umum', 'UMUM'])
                ->orWhereNull('unit')
                ->orWhere('unit', '');
            if ($normJenjang !== '') {
                $nested->orWhereRaw('UPPER(TRIM(unit)) = ?', [$normJenjang]);
            }
        });
    }

    /**
     * @param  Collection<int, KalenderAkademik>  $events
     * @return array<string, list<array{id: int, judul: string, kategori: string, unit: string}>>
     */
    private function expandHolidayEventsToDateMap(Collection $events, string $clampStart, string $clampEnd): array
    {
        $map = [];
        $rangeStart = Carbon::createFromFormat('Y-m-d', $clampStart);
        $rangeEnd = Carbon::createFromFormat('Y-m-d', $clampEnd);

        foreach ($events as $event) {
            if ($event->tanggal_mulai === null) {
                continue;
            }

            $evStart = $event->tanggal_mulai->copy()->max($rangeStart);
            $evEnd = ($event->tanggal_selesai ?? $event->tanggal_mulai)->copy()->min($rangeEnd);

            if ($evEnd->lt($evStart)) {
                continue;
            }

            $entry = [
                'id' => (int) $event->id,
                'judul' => (string) $event->judul,
                'kategori' => (string) $event->kategori,
                'unit' => (string) ($event->unit ?: 'Semua Unit'),
            ];

            foreach (CarbonPeriod::create($evStart, $evEnd) as $date) {
                $map[$date->format('Y-m-d')][] = $entry;
            }
        }

        return $map;
    }

    private function resolveMonth(string $rawBulan): string
    {
        $trimmed = trim($rawBulan);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $trimmed) === 1) {
            return $trimmed;
        }

        return Carbon::now('Asia/Jakarta')->format('Y-m');
    }

    /**
     * @return list<string>
     */
    private function resolveUnitOptionsForUser(?User $user): array
    {
        if ($user === null || $this->canManage($user)) {
            return $this->resolveInformasiIndexUnitOptions($user, KalenderAkademik::UNIT_OPTIONS);
        }

        return KalenderAkademik::UNIT_OPTIONS;
    }

    private function isCalendarTableAvailable(): bool
    {
        try {
            return Schema::hasTable('akademik_kalender_akademik');
        } catch (\Throwable) {
            return false;
        }
    }
}
