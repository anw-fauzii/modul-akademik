<?php

namespace Database\Seeders;

use App\Models\Admin\Komunikasi\WaSetting;
use App\Models\Admin\Komunikasi\WaTemplate;
use Illuminate\Database\Seeder;

class WaTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $scopeKey = WaSetting::resolveScopeKey(null);

        foreach (WaTemplate::DEFAULT_TEMPLATES as $kode => $item) {
            WaTemplate::query()->firstOrCreate(
                [
                    'scope_key' => $scopeKey,
                    'kode' => $kode,
                ],
                [
                    'akademik_master_sekolah_id' => null,
                    'nama' => $item['nama'],
                    'body_template' => $item['body_template'],
                    'is_active' => true,
                ]
            );
        }
    }
}

