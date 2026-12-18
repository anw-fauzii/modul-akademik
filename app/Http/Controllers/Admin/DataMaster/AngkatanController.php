<?php

namespace App\Http\Controllers\Admin\DataMaster;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DataMaster\AngkatanRequest;
use App\Models\Admin\DataMaster\Angkatan;
use App\Services\Admin\DataMaster\AngkatanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AngkatanController extends Controller
{
    public function __construct(
        protected AngkatanService $service
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->authorizeResource(Angkatan::class, 'angkatan');
        $this->middleware('can:toggleStatus,angkatan')->only(['toggleStatus']);
        $this->middleware('can:viewAny,'.Angkatan::class)->only(['syncSiswa']);
    }

    /**
     * Menampilkan daftar data master Angkatan per unit beserta statistik siswa.
     */
    public function index(Request $request): View
    {
        return view(
            'admin.dataMaster.angkatan.index',
            $this->service->getIndexData(
                $request->only(['sekolah_id', 'status', 'search']),
                $request->user()
            )
        );
    }

    /**
     * Menampilkan form tambah Angkatan baru.
     */
    public function create(Request $request): View
    {
        return view('admin.dataMaster.angkatan.create', $this->service->getFormOptions($request->user()));
    }

    /**
     * Menyimpan data Angkatan baru ke database.
     */
    public function store(AngkatanRequest $request): RedirectResponse
    {
        $this->service->store($request->validated(), $request->user());

        return redirect()->route('angkatan.index')
            ->with('success', 'Data Angkatan berhasil disimpan.');
    }

    /**
     * Menampilkan detail Angkatan, metrik retensi, dan daftar siswa terdaftar.
     */
    public function show(Request $request, Angkatan $angkatan): View
    {
        return view(
            'admin.dataMaster.angkatan.show',
            $this->service->getShowData($angkatan, $request->string('status')->toString())
        );
    }

    /**
     * Menampilkan form edit data Angkatan.
     */
    public function edit(Request $request, Angkatan $angkatan): View
    {
        return view('admin.dataMaster.angkatan.edit', [
            'angkatan' => $angkatan,
            ...$this->service->getFormOptions($request->user()),
        ]);
    }

    /**
     * Memperbarui data Angkatan di database.
     */
    public function update(AngkatanRequest $request, Angkatan $angkatan): RedirectResponse
    {
        $this->service->update($angkatan, $request->validated(), $request->user());

        return redirect()->route('angkatan.index')
            ->with('success', 'Data Angkatan berhasil diperbarui.');
    }

    /**
     * Menghapus data Angkatan (siswa terkait tetap tersimpan dengan angkatan kosong).
     */
    public function destroy(Angkatan $angkatan): RedirectResponse
    {
        $this->service->delete($angkatan);

        return redirect()->route('angkatan.index')
            ->with('success', 'Data Angkatan berhasil dihapus.');
    }

    /**
     * Mengaktifkan atau mengarsipkan status Angkatan.
     */
    public function toggleStatus(Angkatan $angkatan): RedirectResponse
    {
        $this->service->toggleStatus($angkatan);

        return redirect()->route('angkatan.index')
            ->with('success', 'Status Angkatan berhasil diperbarui.');
    }

    /**
     * Menyinkronkan otomatis siswa yang belum berangkatan berdasarkan histori kelas terawal.
     */
    public function syncSiswa(Request $request): RedirectResponse
    {
        $result = $this->service->syncMissingSiswa($request->user());

        if ($result['synced'] === 0) {
            return redirect()->route('angkatan.index')
                ->with('success', 'Seluruh siswa dalam cakupan unit Anda sudah memiliki data Angkatan.');
        }

        return redirect()->route('angkatan.index')
            ->with('success', "Sinkronisasi selesai: {$result['synced']} siswa berhasil dihubungkan ({$result['created_angkatan']} angkatan baru dibuat).");
    }
}

