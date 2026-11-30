<?php

namespace App\Http\Controllers\Admin\Pelajaran;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Pelajaran\JamPelajaranRequest;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Services\Admin\Pelajaran\JamPelajaranService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JamPelajaranController extends Controller
{
    public function __construct(
        protected JamPelajaranService $service
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->authorizeResource(JamPelajaran::class, 'jam_pelajaran');
    }

    /**
     * Menampilkan daftar jam pelajaran beserta filter unit dan pencarian.
     */
    public function index(Request $request): View
    {
        return view(
            'admin.pelajaran.jamPelajaran.index',
            $this->service->getIndexData($request->only([
                'sekolah_id',
                'unit',
                'search',
            ]), $request->user())
        );
    }

    /**
     * Menampilkan form tambah jam pelajaran baru.
     */
    public function create(Request $request): View
    {
        return view('admin.pelajaran.jamPelajaran.create', $this->service->getFormOptions($request->user()));
    }

    /**
     * Menyimpan jam pelajaran baru ke database.
     */
    public function store(JamPelajaranRequest $request): RedirectResponse
    {
        $this->service->store($request->validated(), $request->user());

        return redirect()->route('jam-pelajaran.index')
            ->with('success', 'Data Jam Pelajaran berhasil disimpan.');
    }

    /**
     * Menampilkan form edit jam pelajaran.
     */
    public function edit(Request $request, JamPelajaran $jamPelajaran): View
    {
        return view('admin.pelajaran.jamPelajaran.edit', [
            'jamPelajaran' => $jamPelajaran,
            ...$this->service->getFormOptions($request->user()),
        ]);
    }

    /**
     * Memperbarui data jam pelajaran di database.
     */
    public function update(JamPelajaranRequest $request, JamPelajaran $jamPelajaran): RedirectResponse
    {
        $this->service->update($jamPelajaran, $request->validated(), $request->user());

        return redirect()->route('jam-pelajaran.index')
            ->with('success', 'Data Jam Pelajaran berhasil diperbarui.');
    }

    /**
     * Menghapus data jam pelajaran dari database.
     */
    public function destroy(JamPelajaran $jamPelajaran): RedirectResponse
    {
        $this->service->delete($jamPelajaran);

        return redirect()->route('jam-pelajaran.index')
            ->with('success', 'Data Jam Pelajaran berhasil dihapus.');
    }
}
