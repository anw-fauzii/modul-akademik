<?php

namespace App\Http\Controllers\Admin\Informasi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Informasi\KalenderAkademikRequest;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Services\Admin\Informasi\KalenderAkademikService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KalenderAkademikController extends Controller
{
    public function __construct(
        protected KalenderAkademikService $service
    ) {
        $this->middleware('role:super admin|admin unit|wali kelas|guru mapel sd|guru t2q');
        $this->authorizeResource(KalenderAkademik::class, 'kalender_akademik');
    }

    /**
     * Menampilkan Kalender Akademik bulanan & daftar agenda/hari libur sesuai hak akses unit dan peran.
     */
    public function index(Request $request): View
    {
        return view(
            'admin.informasi.kalenderAkademik.index',
            $this->service->getIndexData($request->query(), $request->user())
        );
    }

    /**
     * Menampilkan form tambah agenda / hari libur Kalender Akademik (khusus Admin).
     */
    public function create(Request $request): View
    {
        return view('admin.informasi.kalenderAkademik.create', [
            ...$this->service->getFormOptions($request->user()),
            'prefillTanggal' => $request->string('tanggal')->toString(),
        ]);
    }

    /**
     * Menyimpan agenda / hari libur Kalender Akademik baru.
     */
    public function store(KalenderAkademikRequest $request): RedirectResponse
    {
        $created = $this->service->store($request->validated(), $request->user());
        $bulan = $created->tanggal_mulai?->format('Y-m');

        return redirect()
            ->route('kalender-akademik.index', array_filter(['bulan' => $bulan]))
            ->with('success', 'Agenda Kalender Akademik berhasil disimpan.');
    }

    /**
     * Menampilkan form ubah agenda Kalender Akademik (khusus Admin).
     */
    public function edit(Request $request, KalenderAkademik $kalenderAkademik): View
    {
        return view('admin.informasi.kalenderAkademik.edit', [
            'kalenderAkademik' => $kalenderAkademik,
            ...$this->service->getFormOptions($request->user()),
        ]);
    }

    /**
     * Memperbarui agenda Kalender Akademik.
     */
    public function update(KalenderAkademikRequest $request, KalenderAkademik $kalenderAkademik): RedirectResponse
    {
        $this->service->update($kalenderAkademik, $request->validated(), $request->user());
        $bulan = $kalenderAkademik->fresh()?->tanggal_mulai?->format('Y-m');

        return redirect()
            ->route('kalender-akademik.index', array_filter(['bulan' => $bulan]))
            ->with('success', 'Agenda Kalender Akademik berhasil diperbarui.');
    }

    /**
     * Menghapus agenda Kalender Akademik.
     */
    public function destroy(KalenderAkademik $kalenderAkademik): RedirectResponse
    {
        $bulan = $kalenderAkademik->tanggal_mulai?->format('Y-m');
        $this->service->delete($kalenderAkademik);

        return redirect()
            ->route('kalender-akademik.index', array_filter(['bulan' => $bulan]))
            ->with('success', 'Agenda Kalender Akademik berhasil dihapus.');
    }

    /**
     * Mengisi otomatis hari libur nasional tetap untuk tahun kalender yang sedang dilihat.
     */
    public function presetLiburNasional(Request $request): RedirectResponse
    {
        $this->authorize('create', KalenderAkademik::class);

        $validated = $request->validate([
            'tahun_ajaran_id' => ['required', 'integer', 'exists:akademik_master_tahun_ajaran,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'bulan' => ['nullable', 'string', 'max:7'],
        ]);

        $taId = (int) $validated['tahun_ajaran_id'];
        if (! TahunAjaran::query()->whereKey($taId)->exists()) {
            abort(404);
        }

        $count = $this->service->importLiburNasionalPreset(
            $taId,
            (int) $validated['year'],
            $request->user()
        );

        return redirect()
            ->route('kalender-akademik.index', array_filter(['bulan' => $validated['bulan'] ?? null]))
            ->with('success', "{$count} hari libur nasional tetap tahun {$validated['year']} berhasil disinkronkan.");
    }
}
