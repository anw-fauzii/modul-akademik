<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Menambahkan pondasi Multi-Unit/Sekolah (`kode_unit` pada master sekolah,
     * pemetaan `akademik_user_unit_scopes`, serta role `admin unit`) secara aman dan idempoten.
     */
    public function up(): void
    {
        if (Schema::hasTable('akademik_master_sekolah')) {
            Schema::table('akademik_master_sekolah', function (Blueprint $table): void {
                if (! Schema::hasColumn('akademik_master_sekolah', 'kode_unit')) {
                    $table->string('kode_unit', 30)->nullable()->after('id');
                }
                if (! Schema::hasColumn('akademik_master_sekolah', 'urutan')) {
                    $table->unsignedSmallInteger('urutan')->default(100)->after('kode_unit');
                }
            });

            $this->backfillSekolahKodeDanUrutan();

            if (Schema::hasIndex('akademik_master_sekolah', 'uq_sekolah_jenjang')) {
                Schema::table('akademik_master_sekolah', function (Blueprint $table): void {
                    $table->dropUnique('uq_sekolah_jenjang');
                });
            }

            Schema::table('akademik_master_sekolah', function (Blueprint $table): void {
                if (! Schema::hasIndex('akademik_master_sekolah', 'uq_sekolah_kode_unit')) {
                    $table->unique('kode_unit', 'uq_sekolah_kode_unit');
                }
                if (! Schema::hasIndex('akademik_master_sekolah', 'idx_sekolah_jenjang_status')) {
                    $table->index(['jenjang_kelas', 'status'], 'idx_sekolah_jenjang_status');
                }
            });
        }

        if (! Schema::hasTable('akademik_user_unit_scopes')) {
            Schema::create('akademik_user_unit_scopes', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('akademik_master_sekolah_id');
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->unique(['user_id', 'akademik_master_sekolah_id'], 'uq_user_unit_scope');
                $table->index(['akademik_master_sekolah_id', 'user_id'], 'idx_user_unit_scope_sekolah');

                $table->foreign('user_id', 'fk_user_unit_scope_user')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();

                $table->foreign('akademik_master_sekolah_id', 'fk_user_unit_scope_sekolah')
                    ->references('id')
                    ->on('akademik_master_sekolah')
                    ->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('roles')) {
            $exists = DB::table('roles')
                ->where('name', 'admin unit')
                ->where('guard_name', 'web')
                ->exists();

            if (! $exists) {
                $now = now();
                DB::table('roles')->insert([
                    'name' => 'admin unit',
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (class_exists(PermissionRegistrar::class)) {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }
        }
    }

    /**
     * Mengembalikan skema pondasi multi-unit dengan hati-hati tanpa merusak data existing.
     */
    public function down(): void
    {
        if (Schema::hasTable('akademik_user_unit_scopes')) {
            Schema::dropIfExists('akademik_user_unit_scopes');
        }

        if (Schema::hasTable('akademik_master_sekolah')) {
            if (Schema::hasIndex('akademik_master_sekolah', 'idx_sekolah_jenjang_status')) {
                Schema::table('akademik_master_sekolah', function (Blueprint $table): void {
                    $table->dropIndex('idx_sekolah_jenjang_status');
                });
            }
            if (Schema::hasIndex('akademik_master_sekolah', 'uq_sekolah_kode_unit')) {
                Schema::table('akademik_master_sekolah', function (Blueprint $table): void {
                    $table->dropUnique('uq_sekolah_kode_unit');
                });
            }
            Schema::table('akademik_master_sekolah', function (Blueprint $table): void {
                if (Schema::hasColumn('akademik_master_sekolah', 'urutan')) {
                    $table->dropColumn('urutan');
                }
                if (Schema::hasColumn('akademik_master_sekolah', 'kode_unit')) {
                    $table->dropColumn('kode_unit');
                }
            });
        }
    }

    private function backfillSekolahKodeDanUrutan(): void
    {
        $rows = DB::table('akademik_master_sekolah')
            ->select(['id', 'jenjang_kelas', 'kode_unit', 'urutan'])
            ->orderBy('id')
            ->get();

        $usedCodes = [];
        foreach ($rows as $r) {
            $existing = strtoupper(trim((string) ($r->kode_unit ?? '')));
            if ($existing !== '') {
                $usedCodes[$existing] = true;
            }
        }

        $orderMap = [
            'PG' => 1,
            'PAUD' => 2,
            'TK' => 3,
            'SD' => 4,
            'SMP' => 5,
            'SMA' => 6,
            'SMK' => 7,
        ];

        foreach ($rows as $row) {
            $jenjang = strtoupper(trim((string) ($row->jenjang_kelas ?? 'UNIT')));
            $baseCode = preg_replace('/[^A-Z0-9\-]/', '', $jenjang) ?: 'UNIT';

            $kode = strtoupper(trim((string) ($row->kode_unit ?? '')));
            if ($kode === '') {
                $candidate = $baseCode;
                $suffix = 2;
                while (isset($usedCodes[$candidate])) {
                    $candidate = "{$baseCode}-{$suffix}";
                    $suffix++;
                }
                $kode = $candidate;
                $usedCodes[$kode] = true;
            }

            $urutan = $row->urutan !== null && (int) $row->urutan !== 100
                ? (int) $row->urutan
                : ($orderMap[$jenjang] ?? 50);

            DB::table('akademik_master_sekolah')
                ->where('id', $row->id)
                ->update([
                    'kode_unit' => $kode,
                    'urutan' => $urutan,
                ]);
        }
    }
};

