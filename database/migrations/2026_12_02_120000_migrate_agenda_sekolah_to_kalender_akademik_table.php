<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('akademik_kalender_akademik') && ! Schema::hasColumn('akademik_kalender_akademik', 'jam')) {
            Schema::table('akademik_kalender_akademik', function (Blueprint $table): void {
                $table->time('jam')->nullable()->after('tanggal_selesai');
            });
        }

        if (Schema::hasTable('akademik_informasi_agenda_sekolah') && Schema::hasTable('akademik_kalender_akademik')) {
            $hasSekolahCol = Schema::hasColumn('akademik_informasi_agenda_sekolah', 'akademik_master_sekolah_id');
            $hasJenisCol = Schema::hasColumn('akademik_informasi_agenda_sekolah', 'jenis');

            $legacyRows = DB::table('akademik_informasi_agenda_sekolah')
                ->when($hasJenisCol, static fn ($q) => $q->where('jenis', 'siswa'))
                ->orderBy('id')
                ->get();

            $now = now();
            foreach ($legacyRows as $row) {
                $unit = trim((string) ($row->unit ?? 'Semua Unit'));
                if ($unit === '') {
                    $unit = 'Semua Unit';
                }

                $exists = DB::table('akademik_kalender_akademik')
                    ->where('akademik_master_tahun_ajaran_id', $row->akademik_master_tahun_ajaran_id)
                    ->where('judul', $row->nama_agenda)
                    ->where('tanggal_mulai', $row->tanggal)
                    ->where('unit', $unit)
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('akademik_kalender_akademik')->insert([
                    'akademik_master_tahun_ajaran_id' => $row->akademik_master_tahun_ajaran_id,
                    'akademik_master_sekolah_id' => $hasSekolahCol ? $row->akademik_master_sekolah_id : null,
                    'unit' => $unit,
                    'judul' => $row->nama_agenda,
                    'kategori' => 'kegiatan',
                    'tanggal_mulai' => $row->tanggal,
                    'tanggal_selesai' => $row->tanggal,
                    'jam' => $row->jam ?? null,
                    'is_hari_libur' => false,
                    'keterangan' => null,
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at ?? $now,
                ]);
            }

            Schema::dropIfExists('akademik_informasi_agenda_sekolah');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('akademik_informasi_agenda_sekolah')) {
            Schema::create('akademik_informasi_agenda_sekolah', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('akademik_master_tahun_ajaran_id');
                $table->unsignedBigInteger('akademik_master_sekolah_id')->nullable();
                $table->string('nama_agenda');
                $table->date('tanggal');
                $table->time('jam');
                $table->string('unit', 100);
                $table->enum('jenis', ['siswa', 'pegawai'])->default('siswa');
                $table->timestamps();
            });
        }
    }
};
