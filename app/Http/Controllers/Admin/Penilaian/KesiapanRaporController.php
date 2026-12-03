<?php

namespace App\Http\Controllers\Admin\Penilaian;

use App\Http\Controllers\Controller;
use App\Models\Admin\DataMaster\Kelas;
use App\Services\Admin\Penilaian\MonitoringRaporService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class KesiapanRaporController extends Controller
{
    public function __construct(
        private readonly MonitoringRaporService $service
    ) {
        $this->middleware('role:super admin|admin unit');
    }

    /**
     * Menampilkan dashboard Monitoring Kesiapan Rapor lintas kelas dan rekap tunggakan per pengampu.
     */
    public function index(Request $request): View
    {
        Gate::forUser($request->user())->authorize('viewAny', Kelas::class);

        $payload = $this->service->getDashboardData(
            $request->user(),
            $request->only(['tahun_ajaran_id', 'periode', 'jenjang', 'status'])
        );

        return view('admin.penilaian.kesiapanRapor.index', $payload);
    }
}
