<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UnitScopeSeeder extends Seeder
{
    public function run(): void
    {
        if (Schema::hasTable('roles')) {
            Role::query()->firstOrCreate([
                'name' => 'admin unit',
                'guard_name' => 'web',
            ]);

            if (class_exists(PermissionRegistrar::class)) {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }
        }

        if (Schema::hasTable('akademik_master_sekolah')) {
            $orderMap = [
                'PG' => 1,
                'PAUD' => 2,
                'TK' => 3,
                'SD' => 4,
                'SMP' => 5,
                'SMA' => 6,
                'SMK' => 7,
            ];

            $rows = DB::table('akademik_master_sekolah')->orderBy('id')->get();
            foreach ($rows as $row) {
                $jenjang = strtoupper(trim((string) ($row->jenjang_kelas ?? 'SD')));
                $updates = [];

                if (trim((string) ($row->kode_unit ?? '')) === '') {
                    $updates['kode_unit'] = $jenjang;
                }
                if ((int) ($row->urutan ?? 100) === 100 && isset($orderMap[$jenjang])) {
                    $updates['urutan'] = $orderMap[$jenjang];
                }

                if ($updates !== []) {
                    DB::table('akademik_master_sekolah')->where('id', $row->id)->update($updates);
                }
            }
        }
    }
}

