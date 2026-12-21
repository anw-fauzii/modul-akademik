<?php

namespace App\Http\Controllers\GuruMapel;

use App\Http\Controllers\Concerns\ManagesJurnalMengajarActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kbm\JurnalMengajarRequest;
use App\Models\Admin\Kbm\JurnalMengajar;
use App\Services\Kbm\JurnalMengajarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class JurnalMengajarController extends Controller
{
    use ManagesJurnalMengajarActions;

    public function __construct(
        private readonly JurnalMengajarService $service
    ) {
        $this->middleware('role:super admin|guru mapel sd');
    }

    protected function jurnalService(): JurnalMengajarService
    {
        return $this->service;
    }

    protected function portalMode(): string
    {
        return JurnalMengajarService::PORTAL_GURU_MAPEL;
    }

    protected function routePrefix(): string
    {
        return 'guru-mapel.jurnal-mengajar';
    }

    public function index(Request $request): View
    {
        return $this->handleIndex($request);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        return $this->handleExport($request, 'excel');
    }

    public function exportPdf(Request $request): Response
    {
        return $this->handleExport($request, 'pdf');
    }

    public function create(Request $request): View
    {
        return $this->handleCreate($request);
    }

    public function store(JurnalMengajarRequest $request): RedirectResponse
    {
        return $this->handleStore($request);
    }

    public function show(JurnalMengajar $jurnal_mengajar): View
    {
        return $this->handleShow($jurnal_mengajar);
    }

    public function edit(Request $request, JurnalMengajar $jurnal_mengajar): View
    {
        return $this->handleEdit($request, $jurnal_mengajar);
    }

    public function update(JurnalMengajarRequest $request, JurnalMengajar $jurnal_mengajar): RedirectResponse
    {
        return $this->handleUpdate($request, $jurnal_mengajar);
    }

    public function destroy(JurnalMengajar $jurnal_mengajar): RedirectResponse
    {
        return $this->handleDestroy($jurnal_mengajar);
    }
}
