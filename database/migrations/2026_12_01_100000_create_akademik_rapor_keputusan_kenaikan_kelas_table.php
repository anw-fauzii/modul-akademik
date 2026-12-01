<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel keputusan kenaikan kelas / kelulusan siswa per anggota kelas (Semester 2).
     */
    public function up(): void
    {
        Schema::create('akademik_rapor_keputusan_kenaikan_kelas', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('akademik_master_tahun_ajaran_id');
            $table->unsignedBigInteger('akademik_master_kelas_id');
            $table->unsignedBigInteger('anggota_kelas_id');
            $table->string('status_keputusan', 30);
            $table->string('target_tingkat_kelas', 100)->nullable();
            $table->text('catatan_keputusan')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->string('updated_by_name')->nullable();
            $table->string('updated_by_role_label', 50)->nullable();
            $table->timestamps();

            $table->unique(['anggota_kelas_id'], 'uq_kenaikan_kelas_anggota');
            $table->index(['akademik_master_tahun_ajaran_id', 'akademik_master_kelas_id'], 'idx_kenaikan_kelas_ta_kelas');
            $table->index(['status_keputusan'], 'idx_kenaikan_kelas_status');

            $table->foreign('akademik_master_tahun_ajaran_id', 'fk_kenaikan_kelas_ta')
                ->references('id')
                ->on('akademik_master_tahun_ajaran')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();

            $table->foreign('akademik_master_kelas_id', 'fk_kenaikan_kelas_kelas')
                ->references('id')
                ->on('akademik_master_kelas')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();

            $table->foreign('anggota_kelas_id', 'fk_kenaikan_kelas_anggota')
                ->references('id')
                ->on('akademik_master_anggota_kelas')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();

            $table->foreign('updated_by_user_id', 'fk_kenaikan_kelas_user')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    /**
     * Menghapus tabel keputusan kenaikan kelas / kelulusan siswa.
     */
    public function down(): void
    {
        Schema::dropIfExists('akademik_rapor_keputusan_kenaikan_kelas');
    }
};

