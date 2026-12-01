<?php

namespace App\Http\Controllers\Admin\Penilaian;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Penilaian\SaveKeputusanKenaikanKelasRequest;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Services\Admin\Penilaian\KenaikanKelasService;
use App\Support\Sqid;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class KenaikanKelasController extends Controller
{
    public function __construct(
        private readonly KenaikanKelasService $service
    ) {
        $this->middleware('role:super admin|admin unit|wali kelas');
    }

    /**
     * Menampilkan halaman pengelolaan Keputusan Kenaikan Kelas / Kelulusan (Semester 2) untuk Admin & Wali Kelas.
     */
    public function index(Request $request): View
    {
        Gate::forUser($request->user())->authorize('viewAny', KeputusanKenaikanKelas::class);

        $isWaliRoute = $request->routeIs('wali-kelas.*');
        $requestedTaId = $request->integer('tahun_ajaran_id') ?: null;
        $requestedKelasId = $request->integer('kelas_id') ?: null;

        $payload = $this->service->getWorkspaceData(
            $request->user(),
            $requestedTaId,
            $requestedKelasId,
            $isWaliRoute
        );

        if (! ($payload['isEligible'] ?? true) && $isWaliRoute) {
            return view('waliKelas.penilaian.ineligible', [
                'ineligibleReason' => $payload['ineligibleReason'] ?? null,
                'nipy' => $request->user()?->no_induk,
                'activeTahunAjaran' => $payload['selectedTahunAjaran'] ?? null,
                'pageTitle' => 'Keputusan Kenaikan Kelas',
                'heroTitle' => 'Keputusan Kenaikan Kelas / Kelulusan',
            ]);
        }

        return view('admin.penilaian.kenaikanKelas.index', [
            ...$payload,
            'routePrefix' => $isWaliRoute ? 'wali-kelas.kenaikan-kelas' : 'penilaian-kenaikan-kelas',
        ]);
    }

    /**
     * Menyimpan keputusan kenaikan kelas / kelulusan seluruh siswa dalam 1 kelas pada Semester 2.
     */
    public function store(SaveKeputusanKenaikanKelasRequest $request): RedirectResponse
    {
        $isWaliRoute = $request->routeIs('wali-kelas.*');
        $routePrefix = $isWaliRoute ? 'wali-kelas.kenaikan-kelas' : 'penilaian-kenaikan-kelas';

        $validated = $request->validated();
        $kelasId = (int) $validated['kelas_id'];

        $result = $this->service->saveBatch(
            $request->user(),
            $kelasId,
            $validated['status_keputusan'] ?? [],
            $validated['target_tingkat_kelas'] ?? [],
            $validated['catatan_keputusan'] ?? []
        );

        $redirectParams = Sqid::encodeQueryParams(array_filter([
            'tahun_ajaran_id' => $isWaliRoute ? null : ($request->integer('tahun_ajaran_id') ?: null),
            'kelas_id' => $kelasId,
        ], static fn ($v): bool => $v !== null && $v !== ''));

        return redirect()
            ->route($routePrefix.'.index', $redirectParams)
            ->with(
                'success',
                "Keputusan kenaikan kelas berhasil disimpan ({$result['saved_count']} siswa ditetapkan"
                .($result['removed_count'] > 0 ? ", {$result['removed_count']} dikosongkan" : '')
                .').'
            );
    }
}

