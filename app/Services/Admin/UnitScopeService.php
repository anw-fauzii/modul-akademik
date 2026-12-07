<?php

namespace App\Services\Admin;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\KomentarRapor;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\SiswaMutasi;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Models\Admin\Informasi\Pengumuman;
use App\Models\Admin\Komunikasi\WaLog;
use App\Models\Admin\Komunikasi\WaSetting;
use App\Models\Admin\Komunikasi\WaTemplate;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\AspekTp;
use App\Models\Admin\Penilaian\CatatanRaporWali;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PenilaianFinalisasi;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\Admin\Penilaian\SumatifBab;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\Admin\Prestasi\PrestasiSiswa;
use App\Models\Admin\T2q\YaumiyahTahfizh;
use App\Models\Admin\T2q\YaumiyahTahsin;
use App\Models\Admin\TujuanPembelajaran\TujuanPembelajaran;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class UnitScopeService
{
    public const string ROLE_SUPER_ADMIN = 'super admin';

    public const string ROLE_ADMIN_UNIT = 'admin unit';

    public const string SESSION_ACTIVE_SEKOLAH_ID = 'active_sekolah_id';

    public const int EMPTY_SCOPE_SENTINEL = -1;

    /**
     * Menyelesaikan konteks unit/sekolah aktif untuk user saat ini secara aman & anti-N+1.
     *
     * @return array{
     *     user: ?User,
     *     isSuperAdmin: bool,
     *     isAdminUnit: bool,
     *     isAllUnitsMode: bool,
     *     allowedSchools: EloquentCollection<int, Sekolah>,
     *     allowedSekolahIds: list<int>,
     *     allowedJenjangs: list<string>,
     *     activeSekolah: ?Sekolah,
     *     activeSekolahId: ?int,
     *     activeJenjang: ?string,
     *     activeKodeUnit: ?string,
     *     canSwitchUnit: bool
     * }
     */
    public function resolveContext(?User $user = null): array
    {
        $resolvedUser = $user ?? Auth::user();

        if (! $resolvedUser instanceof User) {
            return $this->defaultGlobalContext(null, false);
        }

        if ($resolvedUser->hasRole(self::ROLE_SUPER_ADMIN)) {
            $schools = $this->loadActiveSchoolsSafe();
            $requestedId = $this->readSessionSekolahId();
            $activeSekolah = $requestedId !== null
                ? $schools->first(static fn (Sekolah $s): bool => (int) $s->id === $requestedId)
                : null;

            return [
                'user' => $resolvedUser,
                'isSuperAdmin' => true,
                'isAdminUnit' => false,
                'isAllUnitsMode' => $activeSekolah === null,
                'allowedSchools' => $schools,
                'allowedSekolahIds' => $schools->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
                'allowedJenjangs' => $this->extractJenjangList($schools),
                'activeSekolah' => $activeSekolah,
                'activeSekolahId' => $activeSekolah !== null ? (int) $activeSekolah->id : null,
                'activeJenjang' => $activeSekolah !== null ? strtoupper(trim((string) $activeSekolah->jenjang_kelas)) : null,
                'activeKodeUnit' => $activeSekolah !== null ? strtoupper(trim((string) ($activeSekolah->kode_unit ?: $activeSekolah->jenjang_kelas))) : null,
                'canSwitchUnit' => $schools->isNotEmpty(),
            ];
        }

        if ($resolvedUser->hasRole(self::ROLE_ADMIN_UNIT)) {
            $allowedSchools = $this->loadAssignedSchoolsForUser($resolvedUser);
            $allowedIds = $allowedSchools->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
            $allowedJenjangs = $this->extractJenjangList($allowedSchools);

            if ($allowedSchools->isEmpty()) {
                return [
                    'user' => $resolvedUser,
                    'isSuperAdmin' => false,
                    'isAdminUnit' => true,
                    'isAllUnitsMode' => false,
                    'allowedSchools' => $allowedSchools,
                    'allowedSekolahIds' => [],
                    'allowedJenjangs' => [],
                    'activeSekolah' => null,
                    'activeSekolahId' => self::EMPTY_SCOPE_SENTINEL,
                    'activeJenjang' => '__EMPTY__',
                    'activeKodeUnit' => null,
                    'canSwitchUnit' => false,
                ];
            }

            $sessionId = $this->readSessionSekolahId();
            $activeSekolah = $sessionId !== null
                ? $allowedSchools->first(static fn (Sekolah $s): bool => (int) $s->id === $sessionId)
                : null;

            if (! $activeSekolah instanceof Sekolah) {
                $activeSekolah = $this->resolveDefaultSchool($resolvedUser, $allowedSchools);
            }

            return [
                'user' => $resolvedUser,
                'isSuperAdmin' => false,
                'isAdminUnit' => true,
                'isAllUnitsMode' => false,
                'allowedSchools' => $allowedSchools,
                'allowedSekolahIds' => $allowedIds,
                'allowedJenjangs' => $allowedJenjangs,
                'activeSekolah' => $activeSekolah,
                'activeSekolahId' => (int) $activeSekolah->id,
                'activeJenjang' => strtoupper(trim((string) $activeSekolah->jenjang_kelas)),
                'activeKodeUnit' => strtoupper(trim((string) ($activeSekolah->kode_unit ?: $activeSekolah->jenjang_kelas))),
                'canSwitchUnit' => $allowedSchools->count() > 1,
            ];
        }

        return $this->defaultGlobalContext($resolvedUser, false);
    }

    /**
     * Mengubah sekolah/unit aktif di session sesuai kewenangan user (tolak 403 bila di luar scope).
     */
    public function switchActiveSekolah(User $user, int|string|null $target): ?Sekolah
    {
        $context = $this->resolveContext($user);

        if ($user->hasRole(self::ROLE_SUPER_ADMIN)) {
            $normalizedTarget = is_string($target) ? trim($target) : $target;
            if ($normalizedTarget === null || $normalizedTarget === '' || $normalizedTarget === 'all') {
                $this->forgetSessionSekolahId();

                return null;
            }

            $targetId = (int) $normalizedTarget;
            $matched = $context['allowedSchools']->first(static fn (Sekolah $s): bool => (int) $s->id === $targetId);
            if (! $matched instanceof Sekolah) {
                abort(403, 'Unit sekolah yang dipilih tidak ditemukan atau sedang nonaktif.');
            }

            $this->writeSessionSekolahId((int) $matched->id);

            return $matched;
        }

        if ($user->hasRole(self::ROLE_ADMIN_UNIT)) {
            $targetId = (int) $target;
            $matched = $context['allowedSchools']->first(static fn (Sekolah $s): bool => (int) $s->id === $targetId);
            if (! $matched instanceof Sekolah) {
                abort(403, 'Anda tidak memiliki hak akses ke unit sekolah tersebut.');
            }

            $this->writeSessionSekolahId((int) $matched->id);

            return $matched;
        }

        abort(403, 'Akun Anda tidak memiliki akses switcher unit.');
    }

    /**
     * Mengembalikan daftar Sekolah aktif yang dapat dipilih untuk filter/form berdasarkan konteks user.
     *
     * @return EloquentCollection<int, Sekolah>
     */
    public function getSelectableSchools(?User $user = null): EloquentCollection
    {
        $context = $this->resolveContext($user);

        if ($context['isAdminUnit']) {
            if ($context['activeSekolah'] instanceof Sekolah) {
                return $context['allowedSchools'];
            }

            return new EloquentCollection;
        }

        return $context['allowedSchools'];
    }

    /**
     * Mengembalikan daftar guru/karyawan untuk dropdown dengan memprioritaskan unit/jenjang terkait di atas,
     * namun tetap memungkinkan penugasan guru lintas unit Yayasan.
     *
     * @return EloquentCollection<int, Karyawan>
     */
    public function getOrderedEmployees(?User $user = null, ?string $priorityJenjang = null): EloquentCollection
    {
        $context = $this->resolveContext($user);
        $activeSekolahId = $context['activeSekolahId'] ?? null;
        $jenjang = strtoupper(trim((string) ($priorityJenjang ?? $context['activeJenjang'] ?? '')));

        $query = Karyawan::query()
            ->select(['nipy', 'nama_lengkap', 'gelar', 'jabatan', 'akademik_master_sekolah_id'])
            ->with('sekolah:id,kode_unit,jenjang_kelas,nama_sekolah');

        if ($activeSekolahId !== null && $activeSekolahId > 0) {
            if ($jenjang !== '' && $jenjang !== '__EMPTY__') {
                $query->orderByRaw(
                    'CASE WHEN akademik_master_sekolah_id = ? THEN 0 WHEN EXISTS (SELECT 1 FROM akademik_master_sekolah s WHERE s.id = kepegawaian_master_karyawan.akademik_master_sekolah_id AND UPPER(TRIM(s.jenjang_kelas)) = ?) THEN 1 ELSE 2 END',
                    [$activeSekolahId, $jenjang]
                );
            } else {
                $query->orderByRaw(
                    'CASE WHEN akademik_master_sekolah_id = ? THEN 0 ELSE 1 END',
                    [$activeSekolahId]
                );
            }
        } elseif ($jenjang !== '' && $jenjang !== '__EMPTY__') {
            $query->orderByRaw(
                'CASE WHEN EXISTS (SELECT 1 FROM akademik_master_sekolah s WHERE s.id = kepegawaian_master_karyawan.akademik_master_sekolah_id AND UPPER(TRIM(s.jenjang_kelas)) = ?) THEN 0 ELSE 1 END',
                [$jenjang]
            );
        }

        return $query->orderBy('nama_lengkap')->get();
    }

    /**
     * Mengembalikan opsi Kelas terfilter unit kerja aktif (`null` jika Super Admin mode Semua Unit).
     *
     * @return ?EloquentCollection<int, Kelas>
     */
    public function getScopedKelasOptionsForUser(?User $user = null, ?int $tahunAjaranId = null): ?EloquentCollection
    {
        $context = $this->resolveContext($user);
        $activeSekolahId = $context['activeSekolahId'];

        if ($activeSekolahId === null) {
            return null;
        }

        if ($activeSekolahId === self::EMPTY_SCOPE_SENTINEL) {
            return new EloquentCollection;
        }

        return Kelas::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_master_sekolah_id',
                'nama_kelas',
                'jenjang_kelas',
                'tingkatan_kelas',
            ])
            ->with([
                'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
            ])
            ->where('akademik_master_sekolah_id', $activeSekolahId)
            ->when(
                $tahunAjaranId !== null && $tahunAjaranId > 0,
                static fn (Builder $q) => $q->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            )
            ->orderByDesc('akademik_master_tahun_ajaran_id')
            ->orderBy('jenjang_kelas')
            ->orderBy('tingkatan_kelas')
            ->orderBy('nama_kelas')
            ->get();
    }

    /**
     * Mengembalikan daftar ID kelas dalam cakupan unit aktif user (`null` jika mode Semua Unit).
     *
     * @return list<int>|null
     */
    public function getAllowedKelasIdsForUser(?User $user = null, ?int $tahunAjaranId = null): ?array
    {
        $context = $this->resolveContext($user);
        $activeSekolahId = $context['activeSekolahId'];

        if ($activeSekolahId === null) {
            return null;
        }

        if ($activeSekolahId === self::EMPTY_SCOPE_SENTINEL) {
            return [self::EMPTY_SCOPE_SENTINEL];
        }

        $ids = Kelas::query()
            ->where('akademik_master_sekolah_id', $activeSekolahId)
            ->when(
                $tahunAjaranId !== null && $tahunAjaranId > 0,
                static fn (Builder $q) => $q->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            )
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        return $ids !== [] ? $ids : [self::EMPTY_SCOPE_SENTINEL];
    }

    /**
     * Menyaring query langsung berdasarkan `akademik_master_sekolah_id` sesuai unit aktif user.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeBySekolah(
        Builder $query,
        ?User $user = null,
        string $column = 'akademik_master_sekolah_id',
        bool $includeGlobalNull = false
    ): Builder {
        $context = $this->resolveContext($user);
        $activeSekolahId = $context['activeSekolahId'];

        if ($activeSekolahId === null) {
            return $query;
        }

        if ($activeSekolahId === self::EMPTY_SCOPE_SENTINEL) {
            return $query->whereRaw('1 = 0');
        }

        $qualified = $query->qualifyColumn($column);

        if ($includeGlobalNull) {
            return $query->where(static function (Builder $nested) use ($qualified, $activeSekolahId): void {
                $nested->where($qualified, $activeSekolahId)
                    ->orWhereNull($qualified);
            });
        }

        return $query->where($qualified, $activeSekolahId);
    }

    /**
     * Menyaring query model anak yang terhubung ke Kelas (`kelas.akademik_master_sekolah_id`).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeByKelasSekolah(
        Builder $query,
        ?User $user = null,
        string $kelasRelation = 'kelas'
    ): Builder {
        $context = $this->resolveContext($user);
        $activeSekolahId = $context['activeSekolahId'];

        if ($activeSekolahId === null) {
            return $query;
        }

        if ($activeSekolahId === self::EMPTY_SCOPE_SENTINEL) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas($kelasRelation, static function (Builder $kelasQuery) use ($activeSekolahId): void {
            $kelasQuery->where($kelasQuery->qualifyColumn('akademik_master_sekolah_id'), $activeSekolahId);
        });
    }

    /**
     * Menyaring query Siswa berdasarkan sekolah langsung maupun sekolah kelas aktifnya.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeSiswaQuery(Builder $query, ?User $user = null): Builder
    {
        $context = $this->resolveContext($user);
        $activeSekolahId = $context['activeSekolahId'];

        if ($activeSekolahId === null) {
            return $query;
        }

        if ($activeSekolahId === self::EMPTY_SCOPE_SENTINEL) {
            return $query->whereRaw('1 = 0');
        }

        $col = $query->qualifyColumn('akademik_master_sekolah_id');

        return $query->where(static function (Builder $nested) use ($col, $activeSekolahId): void {
            $nested->where($col, $activeSekolahId)
                ->orWhere(static function (Builder $fallback) use ($col, $activeSekolahId): void {
                    $fallback->whereNull($col)
                        ->whereHas('kelas', static function (Builder $kelasQuery) use ($activeSekolahId): void {
                            $kelasQuery->where($kelasQuery->qualifyColumn('akademik_master_sekolah_id'), $activeSekolahId);
                        });
                });
        });
    }

    /**
     * Menyaring query kurikulum/data bersama per jenjang (PG/TK/SD/SMP) mengikuti jenjang unit aktif.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeByJenjang(
        Builder $query,
        ?User $user = null,
        string $column = 'unit',
        bool $includeSemuaUnit = false
    ): Builder {
        $context = $this->resolveContext($user);
        $activeJenjang = $context['activeJenjang'];

        if ($activeJenjang === null) {
            return $query;
        }

        if ($activeJenjang === '__EMPTY__') {
            return $query->whereRaw('1 = 0');
        }

        $qualified = $query->qualifyColumn($column);

        if ($includeSemuaUnit) {
            return $query->whereIn($qualified, [$activeJenjang, 'Semua Unit', 'SEMUA UNIT']);
        }

        return $query->where($qualified, $activeJenjang);
    }

    /**
     * Menyaring ID sekolah tujuan saat create/update agar Admin Unit tidak dapat memalsukan `akademik_master_sekolah_id`.
     */
    public function resolveWritableSekolahId(?User $user, mixed $submittedSekolahId, ?string $fallbackJenjang = null): ?int
    {
        $context = $this->resolveContext($user);
        $parsedId = is_scalar($submittedSekolahId) && ctype_digit((string) $submittedSekolahId) && (int) $submittedSekolahId > 0
            ? (int) $submittedSekolahId
            : null;

        if ($context['isAdminUnit']) {
            if ($context['allowedSekolahIds'] === []) {
                abort(403, 'Akun Admin Unit Anda belum ditugaskan ke unit sekolah mana pun.');
            }

            if ($parsedId !== null) {
                if (! in_array($parsedId, $context['allowedSekolahIds'], true)) {
                    abort(403, 'Anda tidak berwenang menyimpan data pada unit sekolah tersebut.');
                }

                return $parsedId;
            }

            return $context['activeSekolahId'] > 0
                ? $context['activeSekolahId']
                : $context['allowedSekolahIds'][0];
        }

        if ($parsedId !== null) {
            return $parsedId;
        }

        if ($context['activeSekolahId'] !== null && $context['activeSekolahId'] > 0) {
            return $context['activeSekolahId'];
        }

        $normJenjang = strtoupper(trim((string) ($fallbackJenjang ?? '')));
        if ($normJenjang !== '' && $context['allowedSchools']->isNotEmpty()) {
            $matched = $context['allowedSchools']->first(
                static fn (Sekolah $s): bool => strtoupper(trim((string) $s->jenjang_kelas)) === $normJenjang
            );
            if ($matched instanceof Sekolah) {
                return (int) $matched->id;
            }
        }

        return null;
    }

    /**
     * Memastikan user (khususnya Admin Unit) memiliki akses terhadap sekolah target atau melempar HTTP 403.
     */
    public function authorizeSekolahId(?User $user, ?int $targetSekolahId, ?string $fallbackJenjang = null): void
    {
        $context = $this->resolveContext($user);

        if ($context['isSuperAdmin'] && $context['isAllUnitsMode']) {
            return;
        }

        if ($context['isSuperAdmin'] && ! $context['isAllUnitsMode']) {
            if ($targetSekolahId !== null && $targetSekolahId !== $context['activeSekolahId']) {
                abort(403, 'Data ini berada di luar unit sekolah yang sedang Anda pilih di switcher.');
            }

            return;
        }

        if (! $context['isAdminUnit']) {
            abort(403, 'Akses ditolak.');
        }

        if ($context['allowedSekolahIds'] === []) {
            abort(403, 'Akun Admin Unit Anda belum ditugaskan ke unit sekolah mana pun.');
        }

        if ($targetSekolahId !== null && $targetSekolahId > 0) {
            if (! in_array($targetSekolahId, $context['allowedSekolahIds'], true)) {
                abort(403, 'Anda tidak memiliki akses ke data milik unit sekolah lain.');
            }

            return;
        }

        $normJenjang = strtoupper(trim((string) ($fallbackJenjang ?? '')));
        if ($normJenjang !== '' && in_array($normJenjang, $context['allowedJenjangs'], true)) {
            return;
        }

        abort(403, 'Unit sekolah untuk data ini tidak sesuai dengan kewenangan Anda.');
    }

    /**
     * Memastikan Admin Unit hanya mengakses jenjang kurikulum miliknya.
     */
    public function authorizeJenjang(User $user, ?string $jenjang, bool $allowGlobalSemuaUnit = false): void
    {
        if ($user->hasRole(self::ROLE_SUPER_ADMIN)) {
            return;
        }

        $context = $this->resolveContext($user);
        if (! $context['isAdminUnit'] || $context['allowedJenjangs'] === []) {
            abort(403, 'Anda tidak memiliki akses pada jenjang pendidikan ini.');
        }

        $norm = strtoupper(trim((string) ($jenjang ?? '')));
        if ($allowGlobalSemuaUnit && ($norm === '' || $norm === 'SEMUA UNIT' || $norm === '__UMUM__')) {
            return;
        }

        if ($norm === '' || ! in_array($norm, $context['allowedJenjangs'], true)) {
            abort(403, 'Data kurikulum ini berada di luar jenjang unit sekolah Anda.');
        }
    }

    /**
     * Memastikan modul khusus jenjang tertentu (misal KKM & Penilaian TP khusus SD) tidak diakses Admin Unit jenjang lain.
     */
    public function ensureAllowedJenjang(?User $user, string $requiredJenjang, ?string $message = null): void
    {
        if ($user === null) {
            return;
        }

        $required = strtoupper(trim($requiredJenjang));
        $context = $this->resolveContext($user);

        if ($context['isSuperAdmin'] && $context['isAllUnitsMode']) {
            return;
        }

        if ($context['isSuperAdmin'] && ! $context['isAllUnitsMode']) {
            if ($context['activeJenjang'] !== null && $context['activeJenjang'] !== $required) {
                abort(403, $message ?? "Modul ini dikhususkan untuk jenjang {$required}. Ubah unit switcher atau kembali ke mode Semua Unit.");
            }

            return;
        }

        if (! $context['isAdminUnit'] || ! in_array($required, $context['allowedJenjangs'], true)) {
            abort(403, $message ?? "Akses ditolak. Modul ini dikhususkan untuk jenjang {$required}.");
        }

        if ($context['activeJenjang'] !== null && $context['activeJenjang'] !== $required) {
            abort(403, $message ?? "Silakan pilih unit jenjang {$required} pada switcher untuk mengakses modul ini.");
        }
    }

    /**
     * Mengevaluasi otorisasi berbasis model untuk Admin Unit (digunakan oleh Policy, anti-IDOR).
     */
    public function authorizeModelForAdminUnit(User $user, Model $model): bool
    {
        if ($user->hasRole(self::ROLE_SUPER_ADMIN)) {
            return true;
        }

        if (! $user->hasRole(self::ROLE_ADMIN_UNIT)) {
            return false;
        }

        $context = $this->resolveContext($user);
        if ($context['allowedSekolahIds'] === []) {
            return false;
        }

        $allowedSekolahIds = $context['allowedSekolahIds'];
        $allowedJenjangs = $context['allowedJenjangs'];

        if ($model instanceof Kelas) {
            return $this->matchesSekolahOrJenjang($model->akademik_master_sekolah_id, $model->jenjang_kelas, $allowedSekolahIds, $allowedJenjangs);
        }

        if ($model instanceof Titimangsa || $model instanceof JamPelajaran) {
            $jenjang = $model instanceof Titimangsa ? $model->jenjang_kelas : $model->unit;

            return $this->matchesSekolahOrJenjang($model->akademik_master_sekolah_id, $jenjang, $allowedSekolahIds, $allowedJenjangs);
        }

        if ($model instanceof KalenderAkademik) {
            if ($model->akademik_master_sekolah_id === null && strtoupper(trim((string) $model->unit)) === 'SEMUA UNIT') {
                return false;
            }

            return $this->matchesSekolahOrJenjang($model->akademik_master_sekolah_id, $model->unit, $allowedSekolahIds, $allowedJenjangs);
        }

        if ($model instanceof Pengumuman) {
            $normUnit = strtoupper(trim((string) ($model->unit ?? '')));
            if ($model->akademik_master_sekolah_id === null && in_array($normUnit, ['', 'SEMUA UNIT', 'UMUM'], true)) {
                return false;
            }

            return $this->matchesSekolahOrJenjang($model->akademik_master_sekolah_id, $model->unit, $allowedSekolahIds, $allowedJenjangs);
        }

        if ($model instanceof SiswaMutasi) {
            $model->loadMissing(['kelasAsal:id,akademik_master_sekolah_id,jenjang_kelas', 'kelasTujuan:id,akademik_master_sekolah_id,jenjang_kelas']);
            $sekolahId = $model->akademik_master_sekolah_id
                ?? $model->kelasAsal?->akademik_master_sekolah_id
                ?? $model->kelasTujuan?->akademik_master_sekolah_id;

            return $this->matchesSekolahOrJenjang($sekolahId, $model->unit, $allowedSekolahIds, $allowedJenjangs);
        }

        if ($model instanceof Siswa) {
            $model->loadMissing([
                'kelas:id,akademik_master_sekolah_id,jenjang_kelas',
            ]);

            if ($model->akademik_master_sekolah_id !== null) {
                return in_array((int) $model->akademik_master_sekolah_id, $allowedSekolahIds, true);
            }

            if ($model->kelas instanceof Kelas) {
                return $this->matchesSekolahOrJenjang($model->kelas->akademik_master_sekolah_id, $model->kelas->jenjang_kelas, $allowedSekolahIds, $allowedJenjangs);
            }

            return false;
        }

        if ($model instanceof PrestasiSiswa) {
            $model->loadMissing([
                'siswa:nis,akademik_master_kelas_id,akademik_master_sekolah_id',
                'siswa.kelas:id,akademik_master_sekolah_id,jenjang_kelas',
            ]);

            return $model->siswa->contains(function (Siswa $siswa) use ($allowedSekolahIds, $allowedJenjangs): bool {
                $sekolahId = $siswa->akademik_master_sekolah_id ?? $siswa->kelas?->akademik_master_sekolah_id;

                return $this->matchesSekolahOrJenjang(
                    $sekolahId,
                    $siswa->kelas?->jenjang_kelas,
                    $allowedSekolahIds,
                    $allowedJenjangs
                );
            });
        }

        if ($model instanceof AnggotaKelas || $model instanceof JadwalPelajaran || $model instanceof PenilaianFinalisasi) {
            $model->loadMissing('kelas:id,akademik_master_sekolah_id,jenjang_kelas');
            $kelas = $model->kelas;

            return $kelas instanceof Kelas
                && $this->matchesSekolahOrJenjang($kelas->akademik_master_sekolah_id, $kelas->jenjang_kelas, $allowedSekolahIds, $allowedJenjangs);
        }

        if ($model instanceof PresensiSiswa || $model instanceof AnggotaEkstrakurikuler || $model instanceof AnggotaT2q || $model instanceof CatatanRaporWali || $model instanceof RekapMapel) {
            $model->loadMissing('anggotaKelas.kelas:id,akademik_master_sekolah_id,jenjang_kelas');
            $kelas = $model->anggotaKelas?->kelas;

            return $kelas instanceof Kelas
                && $this->matchesSekolahOrJenjang($kelas->akademik_master_sekolah_id, $kelas->jenjang_kelas, $allowedSekolahIds, $allowedJenjangs);
        }

        if ($model instanceof YaumiyahTahsin || $model instanceof YaumiyahTahfizh) {
            $model->loadMissing('anggotaT2q.anggotaKelas.kelas:id,akademik_master_sekolah_id,jenjang_kelas');
            $kelas = $model->anggotaT2q?->anggotaKelas?->kelas;

            return $kelas instanceof Kelas
                && $this->matchesSekolahOrJenjang($kelas->akademik_master_sekolah_id, $kelas->jenjang_kelas, $allowedSekolahIds, $allowedJenjangs);
        }

        // Kurikulum bersama per jenjang (sama jenjang -> shared antar kampus di jenjang tsb)
        if ($model instanceof MataPelajaran) {
            return in_array(strtoupper(trim((string) $model->unit)), $allowedJenjangs, true);
        }

        if ($model instanceof Ekstrakurikuler) {
            return in_array(strtoupper(trim((string) $model->unit)), $allowedJenjangs, true);
        }

        if ($model instanceof KomentarRapor) {
            $j = strtoupper(trim((string) ($model->jenjang ?? '')));

            return $j !== '' && in_array($j, $allowedJenjangs, true);
        }

        if ($model instanceof TujuanPembelajaran || $model instanceof Kkm || $model instanceof SumatifBab) {
            $model->loadMissing('mataPelajaran:id,unit');
            $unit = strtoupper(trim((string) ($model->mataPelajaran?->unit ?? '')));

            return $unit !== '' && in_array($unit, $allowedJenjangs, true);
        }

        if ($model instanceof AspekTp) {
            $model->loadMissing('tujuanPembelajaran.mataPelajaran:id,unit');
            $unit = strtoupper(trim((string) ($model->tujuanPembelajaran?->mataPelajaran?->unit ?? '')));

            return $unit !== '' && in_array($unit, $allowedJenjangs, true);
        }

        if ($model instanceof WaSetting || $model instanceof WaTemplate || $model instanceof WaLog) {
            return $model->akademik_master_sekolah_id !== null
                && in_array((int) $model->akademik_master_sekolah_id, $allowedSekolahIds, true);
        }

        return false;
    }

    /**
     * Menyediakan konteks ringkas untuk view sidebar tanpa menyebabkan crash saat mode uji tanpa DB.
     *
     * @return array<string, mixed>
     */
    public function getSidebarContext(?User $user = null): array
    {
        return $this->resolveContext($user);
    }

    /**
     * @param  list<int>  $allowedSekolahIds
     * @param  list<string>  $allowedJenjangs
     */
    private function matchesSekolahOrJenjang(
        ?int $sekolahId,
        ?string $jenjang,
        array $allowedSekolahIds,
        array $allowedJenjangs
    ): bool {
        if ($sekolahId !== null && $sekolahId > 0) {
            return in_array((int) $sekolahId, $allowedSekolahIds, true);
        }

        $norm = strtoupper(trim((string) ($jenjang ?? '')));

        return $norm !== '' && in_array($norm, $allowedJenjangs, true);
    }

    /**
     * @return array{
     *     user: ?User,
     *     isSuperAdmin: bool,
     *     isAdminUnit: bool,
     *     isAllUnitsMode: bool,
     *     allowedSchools: EloquentCollection<int, Sekolah>,
     *     allowedSekolahIds: list<int>,
     *     allowedJenjangs: list<string>,
     *     activeSekolah: ?Sekolah,
     *     activeSekolahId: ?int,
     *     activeJenjang: ?string,
     *     activeKodeUnit: ?string,
     *     canSwitchUnit: bool
     * }
     */
    private function defaultGlobalContext(?User $user, bool $canSwitchUnit): array
    {
        return [
            'user' => $user,
            'isSuperAdmin' => $user?->hasRole(self::ROLE_SUPER_ADMIN) ?? false,
            'isAdminUnit' => false,
            'isAllUnitsMode' => true,
            'allowedSchools' => new EloquentCollection,
            'allowedSekolahIds' => [],
            'allowedJenjangs' => [],
            'activeSekolah' => null,
            'activeSekolahId' => null,
            'activeJenjang' => null,
            'activeKodeUnit' => null,
            'canSwitchUnit' => $canSwitchUnit,
        ];
    }

    /**
     * @return EloquentCollection<int, Sekolah>
     */
    private function loadActiveSchoolsSafe(): EloquentCollection
    {
        try {
            return Sekolah::query()
                ->select(['id', 'kode_unit', 'urutan', 'jenjang_kelas', 'nama_sekolah', 'status'])
                ->active()
                ->orderedForDropdown()
                ->get();
        } catch (\Throwable) {
            return new EloquentCollection;
        }
    }

    /**
     * @return EloquentCollection<int, Sekolah>
     */
    private function loadAssignedSchoolsForUser(User $user): EloquentCollection
    {
        if ($user->relationLoaded('scopedSekolahs')) {
            /** @var EloquentCollection<int, Sekolah> $loaded */
            $loaded = $user->scopedSekolahs;

            return new EloquentCollection(
                $loaded
                    ->filter(static fn (Sekolah $s): bool => (bool) $s->status)
                    ->sortBy(static fn (Sekolah $s): string => sprintf('%04d_%s_%06d', (int) ($s->urutan ?? 50), $s->nama_sekolah, $s->id))
                    ->values()
                    ->all()
            );
        }

        if ($user->relationLoaded('unitScopes')) {
            $schools = new EloquentCollection;
            foreach ($user->unitScopes as $scope) {
                if ($scope->relationLoaded('sekolah') && $scope->sekolah instanceof Sekolah && (bool) $scope->sekolah->status) {
                    $schools->push($scope->sekolah);
                }
            }

            return new EloquentCollection(
                $schools
                    ->unique('id')
                    ->sortBy(static fn (Sekolah $s): string => sprintf('%04d_%s_%06d', (int) ($s->urutan ?? 50), $s->nama_sekolah, $s->id))
                    ->values()
                    ->all()
            );
        }

        try {
            return Sekolah::query()
                ->select(['id', 'kode_unit', 'urutan', 'jenjang_kelas', 'nama_sekolah', 'status'])
                ->whereHas('userUnitScopes', static fn (Builder $q) => $q->where('user_id', $user->id))
                ->active()
                ->orderedForDropdown()
                ->get();
        } catch (\Throwable) {
            return new EloquentCollection;
        }
    }

    /**
     * @param  EloquentCollection<int, Sekolah>  $allowedSchools
     */
    private function resolveDefaultSchool(User $user, EloquentCollection $allowedSchools): Sekolah
    {
        if ($user->relationLoaded('scopedSekolahs')) {
            $default = $allowedSchools->first(static fn (Sekolah $s): bool => (bool) ($s->pivot?->is_default ?? false));
            if ($default instanceof Sekolah) {
                return $default;
            }
        }

        if ($user->relationLoaded('unitScopes')) {
            $defaultScope = $user->unitScopes->firstWhere('is_default', true);
            if ($defaultScope !== null) {
                $matched = $allowedSchools->firstWhere('id', (int) $defaultScope->akademik_master_sekolah_id);
                if ($matched instanceof Sekolah) {
                    return $matched;
                }
            }
        } else {
            try {
                $defaultId = $user->unitScopes()->where('is_default', true)->value('akademik_master_sekolah_id');
                if ($defaultId !== null) {
                    $matched = $allowedSchools->firstWhere('id', (int) $defaultId);
                    if ($matched instanceof Sekolah) {
                        return $matched;
                    }
                }
            } catch (\Throwable) {
                // Abaikan bila tabel belum tersedia di mode uji unit.
            }
        }

        /** @var Sekolah $first */
        $first = $allowedSchools->first();

        return $first;
    }

    /**
     * @param  EloquentCollection<int, Sekolah>  $schools
     * @return list<string>
     */
    private function extractJenjangList(EloquentCollection $schools): array
    {
        return $schools
            ->map(static fn (Sekolah $s): string => strtoupper(trim((string) $s->jenjang_kelas)))
            ->filter(static fn (string $j): bool => $j !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function readSessionSekolahId(): ?int
    {
        try {
            if (! app()->bound('session') || ! request()->hasSession()) {
                return null;
            }

            $raw = request()->session()->get(self::SESSION_ACTIVE_SEKOLAH_ID);

            return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function writeSessionSekolahId(int $sekolahId): void
    {
        try {
            if (app()->bound('session') && request()->hasSession()) {
                request()->session()->put(self::SESSION_ACTIVE_SEKOLAH_ID, $sekolahId);
            }
        } catch (\Throwable) {
        }
    }

    private function forgetSessionSekolahId(): void
    {
        try {
            if (app()->bound('session') && request()->hasSession()) {
                request()->session()->forget(self::SESSION_ACTIVE_SEKOLAH_ID);
            }
        } catch (\Throwable) {
        }
    }
}
