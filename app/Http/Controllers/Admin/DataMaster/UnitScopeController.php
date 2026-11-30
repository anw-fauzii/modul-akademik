<?php

namespace App\Http\Controllers\Admin\DataMaster;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DataMaster\UnitScopeRequest;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\UserUnitScope;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UnitScopeController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:super admin');
        $this->middleware('can:viewAny,'.UserUnitScope::class)->only(['index']);
        $this->middleware('can:create,'.UserUnitScope::class)->only(['store']);
        $this->middleware('can:delete,'.UserUnitScope::class)->only(['destroy']);
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $sekolahList = Sekolah::query()
            ->select(['id', 'kode_unit', 'urutan', 'jenjang_kelas', 'nama_sekolah', 'status'])
            ->active()
            ->orderedForDropdown()
            ->get();

        $users = User::query()
            ->select(['id', 'name', 'email', 'no_induk'])
            ->with([
                'roles:id,name',
                'karyawan:nipy,nama_lengkap,gelar,akademik_master_sekolah_id,jabatan',
                'karyawan.sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
                'unitScopes:id,user_id,akademik_master_sekolah_id,is_default',
                'unitScopes.sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
            ])
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(static function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('no_induk', 'like', $like);
                });
            })
            ->orderByDesc(
                UserUnitScope::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('akademik_user_unit_scopes.user_id', 'users.id')
            )
            ->orderBy('name')
            ->get();

        return view('admin.dataMaster.unitScope.index', [
            'users' => $users,
            'sekolahList' => $sekolahList,
            'search' => $search,
        ]);
    }

    public function store(UnitScopeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        /** @var User $targetUser */
        $targetUser = User::query()->findOrFail((int) $validated['user_id']);

        if ($targetUser->hasRole(UnitScopeService::ROLE_SUPER_ADMIN)) {
            return redirect()
                ->route('unit-scope.index')
                ->with('warning', "{$targetUser->name} sudah berstatus Super Admin (otomatis mengakses seluruh unit & switcher).");
        }

        $sekolahIds = $validated['sekolah_ids'] ?? [];
        $defaultId = $validated['default_sekolah_id'] ?? null;
        if ($defaultId !== null && ! in_array($defaultId, $sekolahIds, true)) {
            $defaultId = $sekolahIds[0] ?? null;
        }
        if ($defaultId === null && $sekolahIds !== []) {
            $defaultId = $sekolahIds[0];
        }

        DB::transaction(function () use ($targetUser, $sekolahIds, $defaultId): void {
            UserUnitScope::query()->where('user_id', $targetUser->id)->delete();

            if ($sekolahIds === []) {
                if ($targetUser->hasRole(UnitScopeService::ROLE_ADMIN_UNIT)) {
                    $targetUser->removeRole(UnitScopeService::ROLE_ADMIN_UNIT);
                }

                return;
            }

            Role::query()->firstOrCreate([
                'name' => UnitScopeService::ROLE_ADMIN_UNIT,
                'guard_name' => 'web',
            ]);

            $now = now();
            $rows = array_map(static fn (int $sekolahId): array => [
                'user_id' => $targetUser->id,
                'akademik_master_sekolah_id' => $sekolahId,
                'is_default' => $sekolahId === $defaultId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $sekolahIds);

            UserUnitScope::query()->insert($rows);

            if (! $targetUser->hasRole(UnitScopeService::ROLE_ADMIN_UNIT)) {
                $targetUser->assignRole(UnitScopeService::ROLE_ADMIN_UNIT);
            }
        });

        $msg = $sekolahIds === []
            ? "Hak akses Admin Unit untuk {$targetUser->name} telah dicabut."
            : "Hak akses Admin Unit untuk {$targetUser->name} berhasil diperbarui.";

        return redirect()->route('unit-scope.index')->with('success', $msg);
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->hasRole(UnitScopeService::ROLE_SUPER_ADMIN)) {
            return redirect()
                ->route('unit-scope.index')
                ->with('warning', 'Akun Super Admin tidak dikelola melalui hak akses unit.');
        }

        DB::transaction(function () use ($user): void {
            UserUnitScope::query()->where('user_id', $user->id)->delete();
            if ($user->hasRole(UnitScopeService::ROLE_ADMIN_UNIT)) {
                $user->removeRole(UnitScopeService::ROLE_ADMIN_UNIT);
            }
        });

        return redirect()
            ->route('unit-scope.index')
            ->with('success', "Seluruh penugasan Admin Unit milik {$user->name} telah dihapus.");
    }
}
