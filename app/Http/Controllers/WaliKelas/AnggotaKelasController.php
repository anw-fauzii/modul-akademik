<?php

namespace App\Http\Controllers\WaliKelas;

use App\Http\Controllers\Controller;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Services\Admin\Komunikasi\WaBroadcastService;
use App\Services\WaliKelas\WaliKelasAnggotaKelasService;
use App\Support\Sqid;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AnggotaKelasController extends Controller
{
    public function __construct(
        protected WaliKelasAnggotaKelasService $service
    ) {
        $this->middleware('role:super admin|wali kelas');
        $this->middleware('can:viewAny,'.AnggotaKelas::class)->only(['index', 'sendWa']);
        $this->middleware('can:view,anggota_kelas')->only(['show']);
    }

    /**
     * Menampilkan daftar anggota kelas yang dibina Wali Kelas / Pendamping pada tahun ajaran aktif.
     */
    public function index(Request $request): View
    {
        $requestedKelasId = $request->integer('kelas_id') ?: null;

        return view(
            'waliKelas.anggotaKelas.index',
            $this->service->getIndexData($request->user(), $requestedKelasId)
        );
    }

    /**
     * Menampilkan detail biodata siswa anggota kelas binaan dengan proteksi kepemilikan kelas aktif.
     */
    public function show(AnggotaKelas $anggotaKelas, Request $request): View
    {
        $data = $this->service->getStudentDetail($request->user(), $anggotaKelas);

        return view('admin.dataMaster.siswa.show', [
            ...$data,
            'showAdminLinks' => false,
            'backUrl' => route('wali-kelas.anggota-kelas.index', ['kelas_id' => $data['selectedKelas']->sqid]),
            'backLabel' => 'Kembali ke Anggota Kelas',
        ]);
    }

    /**
     * Mengirim pesan/pengumuman WhatsApp (Wablas) ke orang tua siswa kelas binaan terpilih.
     */
    public function sendWa(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kelas_id' => ['required', 'integer', 'min:1'],
            'pesan' => ['required', 'string', 'min:5', 'max:1500'],
            'anggota_ids' => ['nullable', 'array'],
            'anggota_ids.*' => ['nullable', 'string'],
        ]);

        $kelasId = (int) $validated['kelas_id'];
        $decodedAnggotaIds = [];
        foreach ($validated['anggota_ids'] ?? [] as $rawToken) {
            $token = trim((string) $rawToken);
            if ($token === '') {
                continue;
            }
            $id = ctype_digit($token) ? (int) $token : Sqid::decodeFor(AnggotaKelas::class, $token);
            if ($id !== null && $id > 0) {
                $decodedAnggotaIds[] = $id;
            }
        }

        try {
            $result = app(WaBroadcastService::class)->sendWaliKelasBroadcast(
                $request->user(),
                $kelasId,
                (string) $validated['pesan'],
                $decodedAnggotaIds
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('wali-kelas.anggota-kelas.index', Sqid::encodeQueryParams(['kelas_id' => $kelasId]))
                ->withErrors($exception->errors());
        }

        $queued = (int) ($result['queued'] ?? 0);
        $skippedNoPhone = (int) ($result['skipped_no_phone'] ?? 0);
        $message = "Broadcast WhatsApp Wali Kelas: {$queued} pesan masuk antrean"
            .($skippedNoPhone > 0 ? " ({$skippedNoPhone} siswa belum punya nomor WA valid)." : '.');

        return redirect()
            ->route('wali-kelas.anggota-kelas.index', Sqid::encodeQueryParams(['kelas_id' => $kelasId]))
            ->with($queued > 0 ? 'success' : 'warning', $message);
    }
}
