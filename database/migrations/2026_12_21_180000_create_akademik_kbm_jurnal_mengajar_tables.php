<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel modul Jurnal Mengajar KBM (khusus unit SD pada fase awal):
     * - akademik_kbm_jurnal_mengajar: catatan pelaksanaan sesi KBM & keterlambatan khusus guru
     * - akademik_kbm_jurnal_mengajar_tp: relasi many-to-many ke TujuanPembelajaran
     * - akademik_kbm_jurnal_presensi: presensi delta/kejadian khusus siswa saat jam KBM berlangsung
     */
    public function up(): void
    {
        if (! Schema::hasTable('akademik_kbm_jurnal_mengajar')) {
            Schema::create('akademik_kbm_jurnal_mengajar', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('akademik_master_tahun_ajaran_id');
                $table->unsignedBigInteger('akademik_master_kelas_id');
                $table->unsignedBigInteger('akademik_pelajaran_jadwal_pelajaran_id')->nullable();
                $table->unsignedBigInteger('akademik_pelajaran_mata_pelajaran_id')->nullable();
                $table->string('kegiatan_label', 150)->nullable();
                $table->string('guru_jadwal_nipy')->nullable()->comment('Guru pengampu asli di jadwal');
                $table->string('pengajar_nipy')->nullable()->comment('Guru yang mengajar aktual di kelas');
                $table->date('tanggal');
                $table->unsignedTinyInteger('hari');
                $table->unsignedBigInteger('jam_mulai_id')->nullable();
                $table->unsignedBigInteger('jam_selesai_id')->nullable();
                $table->unsignedSmallInteger('jam_mulai_ke');
                $table->unsignedSmallInteger('jam_selesai_ke');
                $table->time('jam_mulai_waktu')->nullable();
                $table->time('jam_selesai_waktu')->nullable();
                $table->unsignedSmallInteger('jumlah_jp')->default(1);
                $table->string('status_kbm', 25)->default('terlaksana');
                $table->boolean('is_guru_terlambat')->default(false);
                $table->time('jam_masuk_guru')->nullable();
                $table->unsignedSmallInteger('keterlambatan_guru_menit')->default(0);
                $table->text('keterangan_keterlambatan_guru')->nullable();
                $table->text('ringkasan_materi');
                $table->text('tugas_pr')->nullable();
                $table->text('catatan_kbm')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(
                    ['akademik_master_tahun_ajaran_id', 'akademik_master_kelas_id', 'tanggal', 'jam_mulai_ke'],
                    'uq_kbm_jurnal_ta_kelas_tgl_jam'
                );
                $table->index(
                    ['akademik_master_tahun_ajaran_id', 'tanggal', 'akademik_master_kelas_id'],
                    'idx_kbm_jurnal_ta_tgl_kelas'
                );
                $table->index(
                    ['akademik_master_tahun_ajaran_id', 'pengajar_nipy', 'tanggal'],
                    'idx_kbm_jurnal_ta_pengajar_tgl'
                );
                $table->index(
                    ['akademik_master_tahun_ajaran_id', 'is_guru_terlambat', 'tanggal'],
                    'idx_kbm_jurnal_ta_telat_tgl'
                );

                $table->foreign('akademik_master_tahun_ajaran_id', 'fk_kbm_jurnal_tahun_ajaran')
                    ->references('id')
                    ->on('akademik_master_tahun_ajaran')
                    ->cascadeOnDelete();

                $table->foreign('akademik_master_kelas_id', 'fk_kbm_jurnal_kelas')
                    ->references('id')
                    ->on('akademik_master_kelas')
                    ->cascadeOnDelete();

                $table->foreign('akademik_pelajaran_jadwal_pelajaran_id', 'fk_kbm_jurnal_jadwal')
                    ->references('id')
                    ->on('akademik_pelajaran_jadwal_pelajaran')
                    ->nullOnDelete();

                $table->foreign('akademik_pelajaran_mata_pelajaran_id', 'fk_kbm_jurnal_mapel')
                    ->references('id')
                    ->on('akademik_pelajaran_mata_pelajaran')
                    ->nullOnDelete();

                $table->foreign('guru_jadwal_nipy', 'fk_kbm_jurnal_guru_jadwal')
                    ->references('nipy')
                    ->on('kepegawaian_master_karyawan')
                    ->nullOnDelete();

                $table->foreign('pengajar_nipy', 'fk_kbm_jurnal_pengajar')
                    ->references('nipy')
                    ->on('kepegawaian_master_karyawan')
                    ->nullOnDelete();

                $table->foreign('jam_mulai_id', 'fk_kbm_jurnal_jam_mulai')
                    ->references('id')
                    ->on('akademik_pelajaran_jam_pelajaran')
                    ->nullOnDelete();

                $table->foreign('jam_selesai_id', 'fk_kbm_jurnal_jam_selesai')
                    ->references('id')
                    ->on('akademik_pelajaran_jam_pelajaran')
                    ->nullOnDelete();

                $table->foreign('created_by', 'fk_kbm_jurnal_created_by')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();

                $table->foreign('updated_by', 'fk_kbm_jurnal_updated_by')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasTable('akademik_kbm_jurnal_mengajar_tp')) {
            Schema::create('akademik_kbm_jurnal_mengajar_tp', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('jurnal_mengajar_id');
                $table->unsignedBigInteger('tujuan_pembelajaran_id');
                $table->timestamps();

                $table->unique(
                    ['jurnal_mengajar_id', 'tujuan_pembelajaran_id'],
                    'uq_kbm_jurnal_tp'
                );
                $table->index('tujuan_pembelajaran_id', 'idx_kbm_jurnal_tp_id');

                $table->foreign('jurnal_mengajar_id', 'fk_kbm_jurnal_tp_jurnal')
                    ->references('id')
                    ->on('akademik_kbm_jurnal_mengajar')
                    ->cascadeOnDelete();

                $table->foreign('tujuan_pembelajaran_id', 'fk_kbm_jurnal_tp_master')
                    ->references('id')
                    ->on('akademik_pelajaran_tujuan_pembelajaran')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('akademik_kbm_jurnal_presensi')) {
            Schema::create('akademik_kbm_jurnal_presensi', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('jurnal_mengajar_id');
                $table->unsignedBigInteger('anggota_kelas_id');
                $table->string('status_harian_awal', 20)->nullable();
                $table->string('status_sesi', 25);
                $table->string('keterangan', 255)->nullable();
                $table->timestamps();

                $table->unique(
                    ['jurnal_mengajar_id', 'anggota_kelas_id'],
                    'uq_kbm_jurnal_presensi_siswa'
                );
                $table->index(['anggota_kelas_id', 'status_sesi'], 'idx_kbm_presensi_anggota_status');

                $table->foreign('jurnal_mengajar_id', 'fk_kbm_presensi_jurnal')
                    ->references('id')
                    ->on('akademik_kbm_jurnal_mengajar')
                    ->cascadeOnDelete();

                $table->foreign('anggota_kelas_id', 'fk_kbm_presensi_anggota')
                    ->references('id')
                    ->on('akademik_master_anggota_kelas')
                    ->cascadeOnDelete();
            });
        }
    }

    /**
     * Menghapus tabel modul Jurnal Mengajar KBM secara terurut agar aman terhadap foreign key.
     */
    public function down(): void
    {
        Schema::dropIfExists('akademik_kbm_jurnal_presensi');
        Schema::dropIfExists('akademik_kbm_jurnal_mengajar_tp');
        Schema::dropIfExists('akademik_kbm_jurnal_mengajar');
    }
};

