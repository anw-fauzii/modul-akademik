<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel master `akademik_master_angkatan` per unit sekolah,
     * menambahkan `akademik_master_angkatan_id` pada `akademik_master_siswa`,
     * serta melakukan backfill otomatis dari tahun ajaran terawal siswa secara anti-N+1.
     */
    public function up(): void
    {
        if (! Schema::hasTable('akademik_master_angkatan')) {
            Schema::create('akademik_master_angkatan', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('akademik_master_sekolah_id')->nullable();
                $table->unsignedSmallInteger('tahun_masuk');
                $table->string('kode_angkatan', 30)->nullable();
                $table->string('nama_angkatan', 100);
                $table->boolean('status')->default(true);
                $table->text('keterangan')->nullable();
                $table->timestamps();

                $table->unique(['akademik_master_sekolah_id', 'tahun_masuk'], 'uq_angkatan_sekolah_tahun');
                $table->index(['akademik_master_sekolah_id', 'status', 'tahun_masuk'], 'idx_angkatan_sekolah_status');

                if (Schema::hasTable('akademik_master_sekolah')) {
                    $table->foreign('akademik_master_sekolah_id', 'fk_angkatan_sekolah')
                        ->references('id')
                        ->on('akademik_master_sekolah')
                        ->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('akademik_master_siswa')) {
            Schema::table('akademik_master_siswa', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_master_siswa', 'akademik_master_angkatan_id')) {
                    $table->unsignedBigInteger('akademik_master_angkatan_id')
                        ->nullable()
                        ->after('akademik_master_sekolah_id');
                }
            });

            Schema::table('akademik_master_siswa', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_master_siswa', 'idx_siswa_sekolah_angkatan_status')) {
                    $table->index(
                        ['akademik_master_sekolah_id', 'akademik_master_angkatan_id', 'status'],
                        'idx_siswa_sekolah_angkatan_status'
                    );
                }

                if (! $this->hasForeignKey('akademik_master_siswa', 'fk_siswa_angkatan')) {
                    $table->foreign('akademik_master_angkatan_id', 'fk_siswa_angkatan')
                        ->references('id')
                        ->on('akademik_master_angkatan')
                        ->nullOnDelete();
                }
            });

            $this->backfillSiswaAngkatan();
        }
    }

    /**
     * Menghapus kolom & relasi `akademik_master_angkatan_id` serta tabel `akademik_master_angkatan`.
     */
    public function down(): void
    {
        if (Schema::hasTable('akademik_master_siswa')) {
            Schema::table('akademik_master_siswa', function (Blueprint $table): void {
                if ($this->hasForeignKey('akademik_master_siswa', 'fk_siswa_angkatan')) {
                    $table->dropForeign('fk_siswa_angkatan');
                }
                if (Schema::hasIndex('akademik_master_siswa', 'idx_siswa_sekolah_angkatan_status')) {
                    $table->dropIndex('idx_siswa_sekolah_angkatan_status');
                }
                if (Schema::hasColumn('akademik_master_siswa', 'akademik_master_angkatan_id')) {
                    $table->dropColumn('akademik_master_angkatan_id');
                }
            });
        }

        Schema::dropIfExists('akademik_master_angkatan');
    }

    /**
     * Mengisi `akademik_master_angkatan_id` untuk siswa lama berdasarkan Tahun Ajaran paling awal
     * di `akademik_master_anggota_kelas` (atau kelas aktif) secara batched tanpa N+1.
     */
    private function backfillSiswaAngkatan(): void
    {
        if (! Schema::hasTable('akademik_master_tahun_ajaran') || ! Schema::hasTable('akademik_master_sekolah')) {
            return;
        }

        $schools = DB::table('akademik_master_sekolah')
            ->select(['id', 'kode_unit', 'jenjang_kelas'])
            ->get()
            ->keyBy('id');

        if ($schools->isEmpty()) {
            return;
        }

        $tahunById = DB::table('akademik_master_tahun_ajaran')
            ->select(['id', 'nama_tahun_ajaran', 'is_active'])
            ->get();

        $taYearMap = [];
        $activeYear = null;
        foreach ($tahunById as $ta) {
            $yr = $this->extractStartYear((string) $ta->nama_tahun_ajaran);
            if ($yr !== null) {
                $taYearMap[(int) $ta->id] = $yr;
                if ((bool) $ta->is_active) {
                    $activeYear = $yr;
                }
            }
        }
        $activeYear ??= $taYearMap !== [] ? max($taYearMap) : (int) date('Y');

        $kelasInfo = Schema::hasTable('akademik_master_kelas')
            ? DB::table('akademik_master_kelas')
                ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                ->get()
                ->keyBy('id')
            : collect();

        $schoolByJenjang = [];
        foreach ($schools as $school) {
            $jenjang = strtoupper(trim((string) $school->jenjang_kelas));
            if ($jenjang !== '' && ! isset($schoolByJenjang[$jenjang])) {
                $schoolByJenjang[$jenjang] = (int) $school->id;
            }
        }

        // 1. Cari Tahun Ajaran paling awal & unit tiap siswa dari AnggotaKelas (1 query!)
        $earliestByNis = [];
        if (Schema::hasTable('akademik_master_anggota_kelas')) {
            $anggotaRows = DB::table('akademik_master_anggota_kelas')
                ->select(['id', 'siswa_nis', 'akademik_master_kelas_id'])
                ->orderBy('id')
                ->get();

            foreach ($anggotaRows as $row) {
                $kelas = $kelasInfo->get((int) $row->akademik_master_kelas_id);
                if (! $kelas) {
                    continue;
                }

                $year = $taYearMap[(int) $kelas->akademik_master_tahun_ajaran_id] ?? null;
                if ($year === null) {
                    continue;
                }

                $sekolahId = $kelas->akademik_master_sekolah_id !== null
                    ? (int) $kelas->akademik_master_sekolah_id
                    : ($schoolByJenjang[strtoupper(trim((string) $kelas->jenjang_kelas))] ?? null);

                if ($sekolahId === null) {
                    continue;
                }

                $nis = (string) $row->siswa_nis;
                if (! isset($earliestByNis[$nis]) || $year < $earliestByNis[$nis]['tahun']) {
                    $earliestByNis[$nis] = [
                        'tahun' => $year,
                        'sekolah_id' => $sekolahId,
                    ];
                }
            }
        }

        // 2. Kumpulkan seluruh siswa yang belum punya angkatan
        $students = DB::table('akademik_master_siswa')
            ->select(['nis', 'akademik_master_sekolah_id', 'akademik_master_kelas_id'])
            ->whereNull('akademik_master_angkatan_id')
            ->get();

        if ($students->isEmpty()) {
            return;
        }

        $assignmentsByKey = [];
        $neededAngkatans = [];

        foreach ($students as $student) {
            $nis = (string) $student->nis;
            $sekolahId = $student->akademik_master_sekolah_id !== null
                ? (int) $student->akademik_master_sekolah_id
                : null;
            $year = null;

            if ($student->akademik_master_kelas_id !== null) {
                $kelas = $kelasInfo->get((int) $student->akademik_master_kelas_id);
                if ($kelas) {
                    $sekolahId ??= $kelas->akademik_master_sekolah_id !== null
                        ? (int) $kelas->akademik_master_sekolah_id
                        : ($schoolByJenjang[strtoupper(trim((string) $kelas->jenjang_kelas))] ?? null);
                    $year = $taYearMap[(int) $kelas->akademik_master_tahun_ajaran_id] ?? null;
                }
            }

            if (isset($earliestByNis[$nis])) {
                $hist = $earliestByNis[$nis];
                if ($sekolahId === null || $hist['sekolah_id'] === $sekolahId) {
                    $year = $hist['tahun'];
                    $sekolahId ??= $hist['sekolah_id'];
                }
            }

            if ($sekolahId === null) {
                continue;
            }

            $year ??= $activeYear;
            $key = "{$sekolahId}|{$year}";
            $neededAngkatans[$key] = ['sekolah_id' => $sekolahId, 'tahun' => $year];
            $assignmentsByKey[$key][] = $nis;
        }

        if ($neededAngkatans === []) {
            return;
        }

        // 3. Upsert / resolve Angkatan yang dibutuhkan
        $existingMap = DB::table('akademik_master_angkatan')
            ->select(['id', 'akademik_master_sekolah_id', 'tahun_masuk'])
            ->get()
            ->mapWithKeys(static fn (object $a): array => ["{$a->akademik_master_sekolah_id}|{$a->tahun_masuk}" => (int) $a->id])
            ->all();

        $now = now();
        foreach ($neededAngkatans as $key => $pair) {
            if (isset($existingMap[$key])) {
                continue;
            }

            $school = $schools->get($pair['sekolah_id']);
            $jenjang = strtoupper(trim((string) ($school?->jenjang_kelas ?? '')));
            $unitCode = strtoupper(trim((string) ($school?->kode_unit ?: $jenjang)));
            $tahun = $pair['tahun'];

            $id = DB::table('akademik_master_angkatan')->insertGetId([
                'akademik_master_sekolah_id' => $pair['sekolah_id'],
                'tahun_masuk' => $tahun,
                'kode_angkatan' => $unitCode !== '' ? "{$unitCode}-{$tahun}" : (string) $tahun,
                'nama_angkatan' => "Angkatan {$tahun}",
                'status' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $existingMap[$key] = (int) $id;
        }

        // 4. Bulk update siswa per angkatan dalam chunk 500
        foreach ($assignmentsByKey as $key => $nisList) {
            $angkatanId = $existingMap[$key] ?? null;
            if ($angkatanId === null) {
                continue;
            }

            foreach (array_chunk($nisList, 500) as $chunk) {
                DB::table('akademik_master_siswa')
                    ->whereIn('nis', $chunk)
                    ->whereNull('akademik_master_angkatan_id')
                    ->update(['akademik_master_angkatan_id' => $angkatanId]);
            }
        }
    }

    private function extractStartYear(string $namaTahunAjaran): ?int
    {
        if (preg_match('/\b(19\d{2}|20\d{2})\b/', $namaTahunAjaran, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function hasForeignKey(string $table, string $foreignKeyName): bool
    {
        try {
            foreach (Schema::getForeignKeys($table) as $fk) {
                if (($fk['name'] ?? '') === $foreignKeyName) {
                    return true;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }
};
