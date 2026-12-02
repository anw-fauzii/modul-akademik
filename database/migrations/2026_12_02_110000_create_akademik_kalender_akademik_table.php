<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('akademik_kalender_akademik')) {
            Schema::create('akademik_kalender_akademik', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('akademik_master_tahun_ajaran_id')
                    ->constrained('akademik_master_tahun_ajaran', indexName: 'fk_kalender_ta')
                    ->cascadeOnDelete();
                $table->foreignId('akademik_master_sekolah_id')
                    ->nullable()
                    ->constrained('akademik_master_sekolah', indexName: 'fk_kalender_sekolah')
                    ->nullOnDelete();
                $table->string('unit', 50)->default('Semua Unit');
                $table->string('judul', 180);
                $table->string('kategori', 40)->default('kegiatan');
                $table->date('tanggal_mulai');
                $table->date('tanggal_selesai');
                $table->boolean('is_hari_libur')->default(false);
                $table->text('keterangan')->nullable();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->timestamps();

                $table->index(
                    ['akademik_master_tahun_ajaran_id', 'tanggal_mulai', 'tanggal_selesai'],
                    'idx_kalender_ta_tanggal'
                );
                $table->index(
                    ['akademik_master_sekolah_id', 'is_hari_libur', 'tanggal_mulai'],
                    'idx_kalender_sekolah_libur'
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('akademik_kalender_akademik');
    }
};
