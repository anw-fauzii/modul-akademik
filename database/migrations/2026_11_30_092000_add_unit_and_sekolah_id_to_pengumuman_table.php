<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('akademik_informasi_pengumuman')) {
            return;
        }

        Schema::table('akademik_informasi_pengumuman', function (Blueprint $table): void {
            if (! Schema::hasColumn('akademik_informasi_pengumuman', 'unit')) {
                $table->string('unit', 100)
                    ->default('Semua Unit')
                    ->after('isi');
            }

            if (! Schema::hasColumn('akademik_informasi_pengumuman', 'akademik_master_sekolah_id')) {
                $table->unsignedBigInteger('akademik_master_sekolah_id')
                    ->nullable()
                    ->after('unit');
            }
        });

        DB::table('akademik_informasi_pengumuman')
            ->where(function ($query): void {
                $query->whereNull('unit')->orWhere('unit', '');
            })
            ->update(['unit' => 'Semua Unit']);

        Schema::table('akademik_informasi_pengumuman', function (Blueprint $table): void {
            if (! Schema::hasIndex('akademik_informasi_pengumuman', 'idx_pengumuman_sekolah_unit_created')) {
                $table->index(
                    ['akademik_master_sekolah_id', 'unit', 'created_at'],
                    'idx_pengumuman_sekolah_unit_created'
                );
            }

            if (! $this->hasForeignKey('akademik_informasi_pengumuman', 'fk_pengumuman_sekolah_unit')) {
                $table->foreign('akademik_master_sekolah_id', 'fk_pengumuman_sekolah_unit')
                    ->references('id')
                    ->on('akademik_master_sekolah')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('akademik_informasi_pengumuman')) {
            return;
        }

        Schema::table('akademik_informasi_pengumuman', function (Blueprint $table): void {
            if ($this->hasForeignKey('akademik_informasi_pengumuman', 'fk_pengumuman_sekolah_unit')) {
                $table->dropForeign('fk_pengumuman_sekolah_unit');
            }

            if (Schema::hasIndex('akademik_informasi_pengumuman', 'idx_pengumuman_sekolah_unit_created')) {
                $table->dropIndex('idx_pengumuman_sekolah_unit_created');
            }

            $columnsToDrop = array_values(array_filter(
                ['akademik_master_sekolah_id', 'unit'],
                static fn (string $col): bool => Schema::hasColumn('akademik_informasi_pengumuman', $col)
            ));

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    private function hasForeignKey(string $tableName, string $foreignKeyName): bool
    {
        try {
            $foreignKeys = Schema::getForeignKeys($tableName);

            foreach ($foreignKeys as $foreignKey) {
                if (($foreignKey['name'] ?? null) === $foreignKeyName) {
                    return true;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }
};
