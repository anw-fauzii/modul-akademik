<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Admin\DataMaster\Siswa;
use App\Services\Admin\DataMaster\KartuPelajarService;
use App\Support\Sqid;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

trait ManagesKartuPelajarActions
{
    protected function resolveKartuPelajarService(): KartuPelajarService
    {
        return $this->kartuPelajarService ??= app(KartuPelajarService::class);
    }

    /**
     * Menampilkan halaman workspace cetak massal Kartu Pelajar khusus Admin / Admin Unit.
     */
    public function kartuPelajarIndex(Request $request): View
    {
        $filters = $request->only([
            'tahun_ajaran_id',
            'kelas_id',
            'angkatan_id',
            'jenjang',
            'status',
            'search',
            'show_all',
            'format',
            'side',
        ]);

        return view(
            'admin.dataMaster.siswa.kartu-pelajar',
            $this->resolveKartuPelajarService()->getWorkspaceData($request->user(), $filters)
        );
    }

    /**
     * Menghasilkan PDF Kartu Pelajar satuan untuk 1 siswa.
     */
    public function kartuPelajarSinglePdf(Siswa $siswa, Request $request): Response
    {
        $options = $request->only(['format', 'side']);

        return $this->resolveKartuPelajarService()->streamSinglePdf($siswa, $request->user(), $options);
    }

    /**
     * Menghasilkan PDF Kartu Pelajar massal (Lembar A4 siap potong maupun CR-80 PVC) untuk siswa terpilih.
     */
    public function kartuPelajarBatchPdf(Request $request): Response
    {
        $rawNisList = $request->input('nis', $request->input('siswa_nis', []));
        if (is_string($rawNisList)) {
            $rawNisList = array_filter(array_map('trim', explode(',', $rawNisList)), 'strlen');
        }

        $resolvedNis = [];
        foreach ((array) $rawNisList as $token) {
            $val = trim((string) $token);
            if ($val === '') {
                continue;
            }
            $decoded = Sqid::decodeFor(Siswa::class, $val);
            $resolvedNis[] = $decoded !== null ? (string) $decoded : $val;
        }

        $kelasId = $request->integer('kelas_id') ?: null;
        $options = $request->only(['format', 'side']);

        return $this->resolveKartuPelajarService()->streamBatchPdf(
            $resolvedNis,
            $request->user(),
            $options,
            $kelasId
        );
    }
}
