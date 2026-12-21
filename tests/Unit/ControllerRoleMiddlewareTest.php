<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\DataMaster\AnggotaJemputanController;
use App\Http\Controllers\Admin\DataMaster\DaftarJilidController;
use App\Http\Controllers\Admin\DataMaster\JemputanController;
use App\Http\Controllers\Admin\DataMaster\KaryawanController;
use App\Http\Controllers\Admin\DataMaster\SekolahController;
use App\Http\Controllers\Admin\DataMaster\TahunAjaranController;
use App\Http\Controllers\Admin\DataMaster\TargetCapaianController;
use App\Http\Controllers\Admin\DataMaster\UnitScopeController;
use App\Http\Controllers\Admin\DataPelengkap\BerkebutuhanKhususController;
use App\Http\Controllers\Admin\DataPelengkap\JenjangPendidikanController;
use App\Http\Controllers\Admin\DataPelengkap\PekerjaanController;
use App\Http\Controllers\Admin\DataPelengkap\PenghasilanController;
use App\Http\Controllers\Admin\DataPelengkap\TransportasiController;
use App\Http\Controllers\Admin\Informasi\KalenderAkademikController;
use App\Http\Controllers\Admin\Pelajaran\KelompokPelajaranController;
use App\Http\Controllers\Admin\Penilaian\FinalisasiController;
use App\Http\Controllers\Admin\Penilaian\KenaikanKelasController;
use App\Http\Controllers\Admin\Penilaian\LegerController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\GuruMapel\JurnalMengajarController as GuruMapelJurnalMengajarController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SSOController;
use App\Http\Controllers\WaliKelas\AnggotaKelasController as WaliKelasAnggotaKelasController;
use App\Http\Controllers\WaliKelas\DashboardController as WaliKelasDashboardController;
use App\Http\Controllers\WaliKelas\JadwalPelajaranController as WaliKelasJadwalPelajaranController;
use App\Http\Controllers\WaliKelas\JurnalMengajarController as WaliKelasJurnalMengajarController;
use App\Http\Controllers\WaliKelas\PenilaianTpController as WaliKelasPenilaianTpController;
use App\Http\Controllers\WaliKelas\PerkembanganSiswaController as WaliKelasPerkembanganSiswaController;
use App\Http\Controllers\WaliKelas\PresensiSiswaController as WaliKelasPresensiSiswaController;
use App\Http\Controllers\WaliKelas\RaporController as WaliKelasRaporController;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Traits\HasRoles;
use Tests\TestCase;

class ControllerRoleMiddlewareTest extends TestCase
{
    public function test_user_model_uses_spatie_has_roles_trait_and_role_middleware_alias_is_registered(): void
    {
        $traits = class_uses_recursive(User::class);

        $this->assertArrayHasKey(HasRoles::class, $traits);
        $this->assertTrue(method_exists(User::class, 'hasAnyRole'));

        $kernel = app(Kernel::class);
        $middlewareAliases = $kernel->getMiddlewareAliases();
        $this->assertSame(RoleMiddleware::class, $middlewareAliases['role'] ?? null);
        $this->assertSame(RoleMiddleware::class, app('router')->getMiddleware()['role'] ?? null);
    }

    public function test_all_admin_controllers_and_dashboards_register_expected_role_middlewares(): void
    {
        $adminDir = app_path('Http/Controllers/Admin');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($adminDir));
        $adminControllers = [];

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace(
                [app_path().DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, '.php'],
                ['', '\\', ''],
                $file->getPathname()
            );

            $adminControllers[] = 'App\\'.$relative;
        }

        sort($adminControllers);
        $this->assertCount(42, $adminControllers);

        $yayasanOnlyControllers = [
            AnggotaJemputanController::class,
            DaftarJilidController::class,
            JemputanController::class,
            KaryawanController::class,
            SekolahController::class,
            TahunAjaranController::class,
            TargetCapaianController::class,
            UnitScopeController::class,
            BerkebutuhanKhususController::class,
            JenjangPendidikanController::class,
            PekerjaanController::class,
            PenghasilanController::class,
            TransportasiController::class,
            KelompokPelajaranController::class,
        ];

        $multiRoleAdminControllers = [
            FinalisasiController::class => 'role:super admin|admin unit|wali kelas|guru mapel sd|guru t2q',
            KalenderAkademikController::class => 'role:super admin|admin unit|wali kelas|guru mapel sd|guru t2q',
            KenaikanKelasController::class => 'role:super admin|admin unit|wali kelas',
            LegerController::class => 'role:super admin|admin unit|wali kelas',
        ];

        foreach ($adminControllers as $controllerClass) {
            $controller = app()->make($controllerClass);
            $middlewares = collect($controller->getMiddleware())->pluck('middleware')->all();

            $expectedMiddleware = match (true) {
                isset($multiRoleAdminControllers[$controllerClass]) => $multiRoleAdminControllers[$controllerClass],
                in_array($controllerClass, $yayasanOnlyControllers, true) => 'role:super admin',
                default => 'role:super admin|admin unit',
            };

            $this->assertContains(
                $expectedMiddleware,
                $middlewares,
                "Controller {$controllerClass} wajib mendaftarkan middleware {$expectedMiddleware} di __construct()."
            );
        }

        $homeMiddlewares = collect(app()->make(HomeController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('auth', $homeMiddlewares);
        $this->assertContains('role:super admin|admin unit|wali kelas|guru mapel sd|guru t2q', $homeMiddlewares);

        $waliMiddlewares = collect(app()->make(WaliKelasDashboardController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliMiddlewares);

        $waliAnggotaMiddlewares = collect(app()->make(WaliKelasAnggotaKelasController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliAnggotaMiddlewares);

        $waliPresensiMiddlewares = collect(app()->make(WaliKelasPresensiSiswaController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliPresensiMiddlewares);

        $waliPenilaianMiddlewares = collect(app()->make(WaliKelasPenilaianTpController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliPenilaianMiddlewares);

        $waliPerkembanganMiddlewares = collect(app()->make(WaliKelasPerkembanganSiswaController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliPerkembanganMiddlewares);

        $waliJadwalMiddlewares = collect(app()->make(WaliKelasJadwalPelajaranController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliJadwalMiddlewares);

        $waliRaporMiddlewares = collect(app()->make(WaliKelasRaporController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliRaporMiddlewares);

        $waliJurnalMiddlewares = collect(app()->make(WaliKelasJurnalMengajarController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|wali kelas', $waliJurnalMiddlewares);

        $guruMapelJurnalMiddlewares = collect(app()->make(GuruMapelJurnalMengajarController::class)->getMiddleware())->pluck('middleware')->all();
        $this->assertContains('role:super admin|guru mapel sd', $guruMapelJurnalMiddlewares);
    }

    public function test_auth_and_sso_controllers_remain_accessible_without_super_admin_or_wali_kelas_role(): void
    {
        $publicAuthControllers = [
            ConfirmPasswordController::class,
            ForgotPasswordController::class,
            LoginController::class,
            RegisterController::class,
            ResetPasswordController::class,
            VerificationController::class,
            SSOController::class,
        ];

        foreach ($publicAuthControllers as $controllerClass) {
            $controller = app()->make($controllerClass);
            $middlewares = collect($controller->getMiddleware())->pluck('middleware')->all();

            $this->assertNotContains(
                'role:super admin',
                $middlewares,
                "Controller {$controllerClass} tidak boleh dibatasi role:super admin."
            );
            $this->assertNotContains(
                'role:super admin|wali kelas',
                $middlewares,
                "Controller {$controllerClass} tidak boleh dibatasi role wali kelas."
            );
        }
    }
}
