<?php

namespace App\Http\Controllers\Admin\DataMaster;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DataMaster\KelasRequest;
use App\Models\Admin\DataMaster\Kelas;
use App\Services\Admin\DataMaster\KelasService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KelasController extends Controller
{
    public function __construct(
        protected KelasService $service
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->authorizeResource(Kelas::class, 'kelas');
    }

    /**
     * Menampilkan daftar data kelas (default tahun ajaran aktif) beserta filter dan ringkasan tiap jenjang.
     */
    public function index(Request $request): View
    {
        return view('admin.dataMaster.kelas.index', $this->service->getIndexData($request->query(), $request->user()));
    }

    /**
     * Menampilkan form tambah kelas baru.
     */
    public function create(Request $request): View
    {
        return view('admin.dataMaster.kelas.create', $this->service->getFormOptions($request->user()));
    }

    /**
     * Menampilkan detail kelas, daftar anggota, dan form tambah anggota kelas langsung.
     */
    public function show(Kelas $kelas): View
    {
        return view('admin.dataMaster.kelas.show', $this->service->getShowData($kelas));
    }

    /**
     * Menyimpan data kelas baru ke database.
     */
    public function store(KelasRequest $request): RedirectResponse
    {
        $this->service->store($request->validated(), $request->user());

        return redirect()->route('kelas.index')
            ->with('success', 'Data Kelas berhasil disimpan.');
    }

    /**
     * Menampilkan form edit kelas.
     */
    public function edit(Request $request, Kelas $kelas): View
    {
        return view('admin.dataMaster.kelas.edit', [
            'kelas' => $kelas,
            ...$this->service->getFormOptions($request->user(), (string) $kelas->jenjang_kelas),
        ]);
    }

    /**
     * Memperbarui data kelas di database.
     */
    public function update(KelasRequest $request, Kelas $kelas): RedirectResponse
    {
        $this->service->update($kelas, $request->validated(), $request->user());

        return redirect()->route('kelas.index')
            ->with('success', 'Data Kelas berhasil diperbarui.');
    }

    /**
     * Menghapus data kelas dari database.
     */
    public function destroy(Kelas $kelas): RedirectResponse
    {
        $this->service->delete($kelas);

        return redirect()->route('kelas.index')
            ->with('success', 'Data Kelas berhasil dihapus.');
    }
}
