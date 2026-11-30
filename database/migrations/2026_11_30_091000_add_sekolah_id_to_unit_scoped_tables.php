<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom `akademik_master_sekolah_id` ke tabel operasional unit
     * beserta backfill otomatis dari kolom `jenjang_kelas` / `unit` tanpa menghapus data lama.
     */
    public function up(): void
    {
        $sekolahByJenjang = $this->loadDefaultSekolahMapByJenjang();

        // 1. akademik_master_kelas
        if (Schema::hasTable('akademik_master_kelas')) {
            Schema::table('akademik_master_kelas', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_master_kelas', 'akademik_master_sekolah_id')) {
                    $table->unsignedBigInteger('akademik_master_sekolah_id')
                        ->nullable()
                        ->after('akademik_master_tahun_ajaran_id');
                }
            });

            $this->backfillByJenjangColumn('akademik_master_kelas', 'jenjang_kelas', $sekolahByJenjang);

            Schema::table('akademik_master_kelas', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_master_kelas', 'idx_kelas_sekolah_ta')) {
                    $table->index(['akademik_master_sekolah_id', 'akademik_master_tahun_ajaran_id'], 'idx_kelas_sekolah_ta');
                }
                if (! $this->hasForeignKey('akademik_master_kelas', 'fk_kelas_sekolah')) {
                    $table->foreign('akademik_master_sekolah_id', 'fk_kelas_sekolah')
                        ->references('id')
                        ->on('akademik_master_sekolah')
                        ->nullOnDelete();
                }
            });
        }

        // 2. akademik_master_titimangsa
        if (Schema::hasTable('akademik_master_titimangsa')) {
            Schema::table('akademik_master_titimangsa', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_master_titimangsa', 'akademik_master_sekolah_id')) {
                    $table->unsignedBigInteger('akademik_master_sekolah_id')
                        ->nullable()
                        ->after('akademik_master_tahun_ajaran_id');
                }
            });

            $this->backfillByJenjangColumn('akademik_master_titimangsa', 'jenjang_kelas', $sekolahByJenjang);

            Schema::table('akademik_master_titimangsa', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_master_titimangsa', 'idx_titimangsa_ta_sekolah_periode')) {
                    $table->index(
                        ['akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'periode', 'status'],
                        'idx_titimangsa_ta_sekolah_periode'
                    );
                }
            });

            if (Schema::hasIndex('akademik_master_titimangsa', 'uq_titimangsa_ta_jenjang_tingkat_per')) {
                Schema::table('akademik_master_titimangsa', function (Blueprint $table): void {
                    $table->dropUnique('uq_titimangsa_ta_jenjang_tingkat_per');
                });
            }

            Schema::table('akademik_master_titimangsa', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_master_titimangsa', 'uq_titimangsa_ta_sekolah_jenjang_tingkat_per')) {
                    $table->unique(
                        ['akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'jenjang_kelas', 'tingkatan_kelas', 'periode'],
                        'uq_titimangsa_ta_sekolah_jenjang_tingkat_per'
                    );
                }
                if (! $this->hasForeignKey('akademik_master_titimangsa', 'fk_titimangsa_sekolah')) {
                    $table->foreign('akademik_master_sekolah_id', 'fk_titimangsa_sekolah')
                        ->references('id')
                        ->on('akademik_master_sekolah')
                        ->nullOnDelete();
                }
            });
        }

        // 3. akademik_pelajaran_jam_pelajaran
        if (Schema::hasTable('akademik_pelajaran_jam_pelajaran')) {
            Schema::table('akademik_pelajaran_jam_pelajaran', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_pelajaran_jam_pelajaran', 'akademik_master_sekolah_id')) {
                    $table->unsignedBigInteger('akademik_master_sekolah_id')
                        ->nullable()
                        ->after('unit');
                }
            });

            $this->backfillByJenjangColumn('akademik_pelajaran_jam_pelajaran', 'unit', $sekolahByJenjang);

            if (Schema::hasIndex('akademik_pelajaran_jam_pelajaran', 'uq_jam_pelajaran_unit_jam_ke')) {
                Schema::table('akademik_pelajaran_jam_pelajaran', function (Blueprint $table): void {
                    $table->dropUnique('uq_jam_pelajaran_unit_jam_ke');
                });
            }

            Schema::table('akademik_pelajaran_jam_pelajaran', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_pelajaran_jam_pelajaran', 'uq_jp_sekolah_unit_jam_ke')) {
                    $table->unique(['akademik_master_sekolah_id', 'unit', 'jam_ke'], 'uq_jp_sekolah_unit_jam_ke');
                }
                if (! Schema::hasIndex('akademik_pelajaran_jam_pelajaran', 'idx_jp_sekolah_jam_ke')) {
                    $table->index(['akademik_master_sekolah_id', 'jam_ke'], 'idx_jp_sekolah_jam_ke');
                }
                if (! $this->hasForeignKey('akademik_pelajaran_jam_pelajaran', 'fk_jp_sekolah')) {
                    $table->foreign('akademik_master_sekolah_id', 'fk_jp_sekolah')
                        ->references('id')
                        ->on('akademik_master_sekolah')
                        ->nullOnDelete();
                }
            });
        }

        // 4. akademik_master_siswa
        if (Schema::hasTable('akademik_master_siswa')) {
            Schema::table('akademik_master_siswa', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_master_siswa', 'akademik_master_sekolah_id')) {
                    $table->unsignedBigInteger('akademik_master_sekolah_id')
                        ->nullable()
                        ->after('akademik_master_kelas_id');
                }
            });

            $this->backfillSiswaSekolah();

            Schema::table('akademik_master_siswa', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_master_siswa', 'idx_siswa_sekolah_status')) {
                    $table->index(['akademik_master_sekolah_id', 'status'], 'idx_siswa_sekolah_status');
                }
                if (! $this->hasForeignKey('akademik_master_siswa', 'fk_siswa_sekolah')) {
                    $table->foreign('akademik_master_sekolah_id', 'fk_siswa_sekolah')
                        ->references('id')
                        ->on('akademik_master_sekolah')
                        ->nullOnDelete();
                }
            });
        }

        // 5. akademik_siswa_mutasi
        if (Schema::hasTable('akademik_siswa_mutasi')) {
            Schema::table('akademik_siswa_mutasi', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_siswa_mutasi', 'akademik_master_sekolah_id')) {
                    $table->unsignedBigInteger('akademik_master_sekolah_id')
                        ->nullable()
                        ->after('kelas_tujuan_id');
                }
            });

            $this->backfillMutasiSekolah($sekolahByJenjang);

            Schema::table('akademik_siswa_mutasi', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_siswa_mutasi', 'idx_mutasi_sekolah_kategori_aktif')) {
                    $table->index(['akademik_master_sekolah_id', 'kategori', 'dibatalkan_at'], 'idx_mutasi_sekolah_kategori_aktif');
                }
                if (! $this->hasForeignKey('akademik_siswa_mutasi', 'fk_mutasi_sekolah')) {
                    $table->foreign('akademik_master_sekolah_id', 'fk_mutasi_sekolah')
                        ->references('id')
                        ->on('akademik_master_sekolah')
                        ->nullOnDelete();
                }
            });
        }

        // 6. akademik_informasi_agenda_sekolah
        if (Schema::hasTable('akademik_informasi_agenda_sekolah')) {
            Schema::table('akademik_informasi_agenda_sekolah', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_informasi_agenda_sekolah', 'akademik_master_sekolah_id')) {
                    $table->unsignedBigInteger('akademik_master_sekolah_id')
                        ->nullable()
                        ->after('unit');
                }
            });

            $this->backfillByJenjangColumn('akademik_informasi_agenda_sekolah', 'unit', $sekolahByJenjang, ['SEMUA UNIT', 'UMUM']);

            Schema::table('akademik_informasi_agenda_sekolah', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_informasi_agenda_sekolah', 'idx_agenda_sekolah_unit_waktu')) {
                    $table->index(['akademik_master_sekolah_id', 'jenis', 'tanggal'], 'idx_agenda_sekolah_unit_waktu');
                }
                if (! $this->hasForeignKey('akademik_informasi_agenda_sekolah', 'fk_agenda_sekolah_unit')) {
                    $table->foreign('akademik_master_sekolah_id', 'fk_agenda_sekolah_unit')
                        ->references('id')
                        ->on('akademik_master_sekolah')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        $drops = [
            ['akademik_informasi_agenda_sekolah', 'fk_agenda_sekolah_unit', 'idx_agenda_sekolah_unit_waktu'],
            ['akademik_siswa_mutasi', 'fk_mutasi_sekolah', 'idx_mutasi_sekolah_kategori_aktif'],
            ['akademik_master_siswa', 'fk_siswa_sekolah', 'idx_siswa_sekolah_status'],
            ['akademik_pelajaran_jam_pelajaran', 'fk_jp_sekolah', 'idx_jp_sekolah_jam_ke'],
            ['akademik_master_titimangsa', 'fk_titimangsa_sekolah', 'idx_titimangsa_ta_sekolah_periode'],
            ['akademik_master_kelas', 'fk_kelas_sekolah', 'idx_kelas_sekolah_ta'],
        ];

        foreach ($drops as [$tableName, $fkName, $idxName]) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if ($this->hasForeignKey($tableName, $fkName)) {
                Schema::table($tableName, function (Blueprint $table) use ($fkName): void {
                    $table->dropForeign($fkName);
                });
            }

            if (Schema::hasIndex($tableName, $idxName)) {
                Schema::table($tableName, function (Blueprint $table) use ($idxName): void {
                    $table->dropIndex($idxName);
                });
            }

            if ($tableName === 'akademik_master_titimangsa' && Schema::hasIndex($tableName, 'uq_titimangsa_ta_sekolah_jenjang_tingkat_per')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropUnique('uq_titimangsa_ta_sekolah_jenjang_tingkat_per');
                });
            }

            if ($tableName === 'akademik_pelajaran_jam_pelajaran' && Schema::hasIndex($tableName, 'uq_jp_sekolah_unit_jam_ke')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropUnique('uq_jp_sekolah_unit_jam_ke');
                });
            }

            if (Schema::hasColumn($tableName, 'akademik_master_sekolah_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('akademik_master_sekolah_id');
                });
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private function loadDefaultSekolahMapByJenjang(): array
    {
        if (! Schema::hasTable('akademik_master_sekolah')) {
            return [];
        }

        $map = [];
        $rows = DB::table('akademik_master_sekolah')
            ->select(['id', 'jenjang_kelas', 'status'])
            ->orderByDesc('status')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $jenjang = strtoupper(trim((string) ($row->jenjang_kelas ?? '')));
            if ($jenjang !== '' && ! isset($map[$jenjang])) {
                $map[$jenjang] = (int) $row->id;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $sekolahByJenjang
     * @param  list<string>  $skipValues
     */
    private function backfillByJenjangColumn(
        string $tableName,
        string $columnName,
        array $sekolahByJenjang,
        array $skipValues = []
    ): void {
        if ($sekolahByJenjang === []) {
            return;
        }

        $rows = DB::table($tableName)
            ->select(['id', $columnName])
            ->whereNull('akademik_master_sekolah_id')
            ->get();

        foreach ($rows as $row) {
            $norm = strtoupper(trim((string) ($row->{$columnName} ?? '')));
            if ($norm === '' || in_array($norm, $skipValues, true)) {
                continue;
            }

            $sekolahId = $sekolahByJenjang[$norm] ?? null;
            if ($sekolahId !== null) {
                DB::table($tableName)
                    ->where('id', $row->id)
                    ->update(['akademik_master_sekolah_id' => $sekolahId]);
            }
        }
    }

    private function backfillSiswaSekolah(): void
    {
        if (! Schema::hasTable('akademik_master_kelas')) {
            return;
        }

        $kelasToSekolah = DB::table('akademik_master_kelas')
            ->whereNotNull('akademik_master_sekolah_id')
            ->pluck('akademik_master_sekolah_id', 'id');

        if ($kelasToSekolah->isEmpty()) {
            return;
        }

        $siswaList = DB::table('akademik_master_siswa')
            ->select(['nis', 'akademik_master_kelas_id'])
            ->whereNull('akademik_master_sekolah_id')
            ->get();

        $latestAnggotaByNis = Schema::hasTable('akademik_master_anggota_kelas')
            ? DB::table('akademik_master_anggota_kelas')
                ->select(['siswa_nis', 'akademik_master_kelas_id', 'id'])
                ->orderByDesc('id')
                ->get()
                ->groupBy('siswa_nis')
            : collect();

        foreach ($siswaList as $siswa) {
            $kelasId = $siswa->akademik_master_kelas_id;
            if ($kelasId === null && $latestAnggotaByNis->has($siswa->nis)) {
                $kelasId = $latestAnggotaByNis->get($siswa->nis)->first()?->akademik_master_kelas_id;
            }

            $sekolahId = $kelasId !== null ? ($kelasToSekolah[(int) $kelasId] ?? null) : null;
            if ($sekolahId !== null) {
                DB::table('akademik_master_siswa')
                    ->where('nis', $siswa->nis)
                    ->update(['akademik_master_sekolah_id' => (int) $sekolahId]);
            }
        }
    }

    /**
     * @param  array<string, int>  $sekolahByJenjang
     */
    private function backfillMutasiSekolah(array $sekolahByJenjang): void
    {
        $kelasToSekolah = Schema::hasTable('akademik_master_kelas')
            ? DB::table('akademik_master_kelas')
                ->whereNotNull('akademik_master_sekolah_id')
                ->pluck('akademik_master_sekolah_id', 'id')
            : collect();

        $rows = DB::table('akademik_siswa_mutasi')
            ->select(['id', 'kelas_asal_id', 'kelas_tujuan_id', 'unit'])
            ->whereNull('akademik_master_sekolah_id')
            ->get();

        foreach ($rows as $row) {
            $sekolahId = null;
            if ($row->kelas_asal_id !== null) {
                $sekolahId = $kelasToSekolah[(int) $row->kelas_asal_id] ?? null;
            }
            if ($sekolahId === null && $row->kelas_tujuan_id !== null) {
                $sekolahId = $kelasToSekolah[(int) $row->kelas_tujuan_id] ?? null;
            }
            if ($sekolahId === null) {
                $normUnit = strtoupper(trim((string) ($row->unit ?? '')));
                $sekolahId = $sekolahByJenjang[$normUnit] ?? null;
            }

            if ($sekolahId !== null) {
                DB::table('akademik_siswa_mutasi')
                    ->where('id', $row->id)
                    ->update(['akademik_master_sekolah_id' => (int) $sekolahId]);
            }
        }
    }

    private function hasForeignKey(string $table, string $foreignKeyName): bool
    {
        try {
            $foreignKeys = Schema::getForeignKeys($table);
            foreach ($foreignKeys as $fk) {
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
