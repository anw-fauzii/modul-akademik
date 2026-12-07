<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel konfigurasi, template pesan, dan log pengiriman WhatsApp Gateway (Wablas).
     */
    public function up(): void
    {
        Schema::create('akademik_wa_settings', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('scope_key', 40)->unique('uq_wa_settings_scope_key');
            $table->unsignedBigInteger('akademik_master_sekolah_id')->nullable();
            $table->boolean('is_active')->default(false);
            $table->string('base_url', 255)->nullable();
            $table->text('token')->nullable();
            $table->text('secret_key')->nullable();
            $table->unsignedSmallInteger('delay_min_seconds')->default(3);
            $table->unsignedSmallInteger('delay_max_seconds')->default(7);
            $table->boolean('auto_notify_presensi')->default(false);
            $table->json('presensi_notify_statuses')->nullable();
            $table->boolean('notify_on_fingerspot_sync')->default(true);
            $table->boolean('notify_on_manual_save')->default(false);
            $table->timestamps();

            $table->index('akademik_master_sekolah_id', 'idx_wa_settings_sekolah');
            $table->foreign('akademik_master_sekolah_id', 'fk_wa_settings_sekolah')
                ->references('id')
                ->on('akademik_master_sekolah')
                ->nullOnDelete();
        });

        Schema::create('akademik_wa_templates', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('scope_key', 40);
            $table->unsignedBigInteger('akademik_master_sekolah_id')->nullable();
            $table->string('kode', 64);
            $table->string('nama', 120);
            $table->text('body_template');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['scope_key', 'kode'], 'uq_wa_templates_scope_kode');
            $table->index(['akademik_master_sekolah_id', 'kode'], 'idx_wa_templates_sekolah_kode');
            $table->foreign('akademik_master_sekolah_id', 'fk_wa_templates_sekolah')
                ->references('id')
                ->on('akademik_master_sekolah')
                ->nullOnDelete();
        });

        Schema::create('akademik_wa_logs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('akademik_master_sekolah_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('batch_id', 36)->nullable();
            $table->string('kategori', 40)->default('umum');
            $table->string('siswa_nis', 50)->nullable();
            $table->unsignedBigInteger('kelas_id')->nullable();
            $table->string('recipient_name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('idempotency_key', 140)->nullable()->unique('uq_wa_logs_idempotency');
            $table->text('message_body');
            $table->string('attachment_url', 500)->nullable();
            $table->string('status', 20)->default('queued');
            $table->string('provider_message_id', 100)->nullable();
            $table->json('provider_response')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['akademik_master_sekolah_id', 'status', 'created_at'], 'idx_wa_logs_sekolah_status');
            $table->index(['kategori', 'status', 'created_at'], 'idx_wa_logs_kategori_status');
            $table->index('batch_id', 'idx_wa_logs_batch');
            $table->index('siswa_nis', 'idx_wa_logs_siswa');
            $table->index('kelas_id', 'idx_wa_logs_kelas');
            $table->foreign('akademik_master_sekolah_id', 'fk_wa_logs_sekolah')
                ->references('id')
                ->on('akademik_master_sekolah')
                ->nullOnDelete();
            $table->foreign('user_id', 'fk_wa_logs_user')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    /**
     * Menghapus tabel WhatsApp Gateway.
     */
    public function down(): void
    {
        Schema::dropIfExists('akademik_wa_logs');
        Schema::dropIfExists('akademik_wa_templates');
        Schema::dropIfExists('akademik_wa_settings');
    }
};
