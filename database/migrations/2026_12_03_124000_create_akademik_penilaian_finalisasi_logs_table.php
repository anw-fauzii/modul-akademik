<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('akademik_penilaian_finalisasi_logs')) {
            return;
        }

        Schema::create('akademik_penilaian_finalisasi_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('penilaian_finalisasi_id');
            $table->unsignedBigInteger('akademik_master_tahun_ajaran_id');
            $table->string('jenis_komponen', 30);
            $table->unsignedBigInteger('akademik_master_kelas_id')->nullable();
            $table->unsignedBigInteger('akademik_pelajaran_mata_pelajaran_id')->nullable();
            $table->unsignedBigInteger('akademik_master_ekstrakuler_id')->nullable();
            $table->string('periode', 20);
            $table->string('action', 20);
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name', 120);
            $table->string('actor_role_label', 60)->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('penilaian_finalisasi_id', 'fk_finlog_fin')
                ->references('id')->on('akademik_penilaian_finalisasi')
                ->cascadeOnDelete();
            $table->foreign('akademik_master_tahun_ajaran_id', 'fk_finlog_ta')
                ->references('id')->on('akademik_master_tahun_ajaran')
                ->cascadeOnDelete();
            $table->foreign('akademik_master_kelas_id', 'fk_finlog_kelas')
                ->references('id')->on('akademik_master_kelas')
                ->cascadeOnDelete();
            $table->foreign('akademik_pelajaran_mata_pelajaran_id', 'fk_finlog_mapel')
                ->references('id')->on('akademik_pelajaran_mata_pelajaran')
                ->cascadeOnDelete();
            $table->foreign('akademik_master_ekstrakuler_id', 'fk_finlog_ekskul')
                ->references('id')->on('akademik_master_ekstrakuler')
                ->cascadeOnDelete();
            $table->foreign('actor_user_id', 'fk_finlog_actor')
                ->references('id')->on('users')
                ->nullOnDelete();

            $table->index(['akademik_master_tahun_ajaran_id', 'periode', 'action'], 'idx_finlog_ta_periode_action');
            $table->index(['penilaian_finalisasi_id', 'created_at'], 'idx_finlog_fin_created');
            $table->index(['akademik_master_kelas_id', 'created_at'], 'idx_finlog_kelas_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('akademik_penilaian_finalisasi_logs');
    }
};

