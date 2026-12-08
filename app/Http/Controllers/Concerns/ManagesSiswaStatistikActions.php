<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Services\Admin\DataMaster\SiswaStatistikService;
use App\Support\Sqid;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

trait ManagesSiswaStatistikActions
{
    protected function resolveStatistikService(): SiswaStatistikService
    {
        return $this->statistikService ??= app(SiswaStatistikService::class);
    }

    /**
     * Mengekstrak filter riwayat semester (Sqid / integer) dan periode penilaian ('mid'|'semester') dari request.
     *
     * @return array{0: ?int, 1: string}
     */
    protected function resolveStatistikRequestParams(Request $request): array
    {
        $rawRiwayat = trim((string) $request->query('riwayat_anggota_id', ''));
        $requestedAnggotaId = null;

        if ($rawRiwayat !== '') {
            $requestedAnggotaId = ctype_digit($rawRiwayat) && (int) $rawRiwayat > 0
                ? (int) $rawRiwayat
                : Sqid::decodeFor(AnggotaKelas::class, $rawRiwayat);
        }

        $rawPeriode = strtolower(trim((string) $request->query('periode', PeriodeTp::PERIODE_SEMESTER)));
        $periode = $rawPeriode === PeriodeTp::PERIODE_MID
            ? PeriodeTp::PERIODE_MID
            : PeriodeTp::PERIODE_SEMESTER;

        return [$requestedAnggotaId, $periode];
    }

    /**
     * Menentukan apakah tab Statistik Terpadu harus langsung dirender server-side saat membuka halaman detail.
     */
    protected function shouldPreloadStatistikTab(?Request $request): bool
    {
        if ($request === null) {
            return false;
        }

        return strtolower(trim((string) $request->query('tab', ''))) === 'statistik'
            || trim((string) $request->query('riwayat_anggota_id', '')) !== '';
    }

    /**
     * Menyusun payload pre-load opsional untuk tab Statistik Terpadu pada halaman detail siswa.
     *
     * @return array<string, mixed>
     */
    protected function buildDetailStatistikViewProps(
        Siswa $siswa,
        ?Request $request,
        bool $showAdminLinks,
        string $statistikEndpointUrl,
        string $statistikPdfUrl,
        ?AnggotaKelas $contextAnggotaKelas = null
    ): array {
        $preload = $this->shouldPreloadStatistikTab($request);
        $statistikPayload = null;

        if ($preload && $request !== null) {
            [$requestedAnggotaId, $periode] = $this->resolveStatistikRequestParams($request);
            $statistikPayload = $this->resolveStatistikService()->buildStatistikPayload(
                $siswa,
                $requestedAnggotaId,
                $periode,
                $request->user(),
                $contextAnggotaKelas
            );
        }

        return [
            'statistikTabActive' => $preload,
            'statistikPayload' => $statistikPayload,
            'statistikEndpointUrl' => $statistikEndpointUrl,
            'statistikPdfUrl' => $statistikPdfUrl,
        ];
    }

    /**
     * Merender HTML partial tab Statistik Terpadu untuk lazy-load AJAX maupun reload filter periode.
     */
    protected function renderStatistikPartialResponse(
        Siswa $siswa,
        Request $request,
        bool $showAdminLinks,
        string $statistikEndpointUrl,
        string $statistikPdfUrl,
        ?AnggotaKelas $contextAnggotaKelas = null
    ): View {
        [$requestedAnggotaId, $periode] = $this->resolveStatistikRequestParams($request);
        $payload = $this->resolveStatistikService()->buildStatistikPayload(
            $siswa,
            $requestedAnggotaId,
            $periode,
            $request->user(),
            $contextAnggotaKelas
        );

        return view('admin.dataMaster.siswa.partials._statistik_panel', [
            'statistikPayload' => $payload,
            'showAdminLinks' => $showAdminLinks,
            'statistikEndpointUrl' => $statistikEndpointUrl,
            'statistikPdfUrl' => $statistikPdfUrl,
        ]);
    }

    /**
     * Menghasilkan dan melakukan stream PDF A4 Portrait Profil Statistik Terpadu siswa.
     */
    protected function respondStatistikPdf(
        Siswa $siswa,
        Request $request,
        ?AnggotaKelas $contextAnggotaKelas = null
    ): Response {
        [$requestedAnggotaId, $periode] = $this->resolveStatistikRequestParams($request);
        $service = $this->resolveStatistikService();
        $payload = $service->buildStatistikPayload(
            $siswa,
            $requestedAnggotaId,
            $periode,
            $request->user(),
            $contextAnggotaKelas
        );

        $filename = $service->buildPdfFilename($siswa, $payload['kelas'] ?? null);

        return Pdf::loadView('pdf.siswa.statistik', $payload)
            ->setPaper('a4', 'portrait')
            ->stream($filename);
    }
}
