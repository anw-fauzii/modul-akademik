<?php

namespace App\Http\Controllers\WaliKelas;

use App\Http\Controllers\Concerns\ManagesSiswaStatistikActions;
use App\Http\Controllers\Controller;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Services\Admin\DataMaster\SiswaStatistikService;
use App\Services\Admin\Penilaian\RaporPdfService;
use App\Services\WaliKelas\WaliKelasAnggotaKelasService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class AnggotaKelasController extends Controller
{
    use ManagesSiswaStatistikActions;

    public function __construct(
        protected WaliKelasAnggotaKelasService $service,
        protected ?SiswaStatistikService $statistikService = null,
        protected ?RaporPdfService $raporPdfService = null
    ) {
        $this->middleware('role:super admin|wali kelas');
        $this->middleware('can:viewAny,'.AnggotaKelas::class)->only(['index']);
        $this->middleware('can:view,anggota_kelas')->only(['show', 'statistik', 'statistikPdf', 'statistikRaporPdf']);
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
            ...$this->buildDetailStatistikViewProps(
                $data['siswa'],
                $request,
                false,
                route('wali-kelas.anggota-kelas.statistik', $anggotaKelas),
                route('wali-kelas.anggota-kelas.statistik.pdf', $anggotaKelas),
                $anggotaKelas,
                route('wali-kelas.anggota-kelas.statistik.rapor-pdf', $anggotaKelas)
            ),
        ]);
    }

    /**
     * Merender HTML partial tab Statistik Terpadu untuk siswa binaan (beserta histori semester sebelumnya).
     */
    public function statistik(AnggotaKelas $anggotaKelas, Request $request): View
    {
        $siswa = $this->service->authorizeForStatistik($request->user(), $anggotaKelas);

        return $this->renderStatistikPartialResponse(
            $siswa,
            $request,
            false,
            route('wali-kelas.anggota-kelas.statistik', $anggotaKelas),
            route('wali-kelas.anggota-kelas.statistik.pdf', $anggotaKelas),
            $anggotaKelas,
            route('wali-kelas.anggota-kelas.statistik.rapor-pdf', $anggotaKelas)
        );
    }

    /**
     * Mencetak PDF Profil Statistik Terpadu siswa binaan beserta histori lintas semester.
     */
    public function statistikPdf(AnggotaKelas $anggotaKelas, Request $request): Response
    {
        $siswa = $this->service->authorizeForStatistik($request->user(), $anggotaKelas);

        return $this->respondStatistikPdf($siswa, $request, $anggotaKelas);
    }

    /**
     * Mencetak ulang PDF Rapor (Nilai atau Identitas) riwayat semester untuk siswa binaan aktif.
     */
    public function statistikRaporPdf(AnggotaKelas $anggotaKelas, Request $request): Response|RedirectResponse
    {
        $siswa = $this->service->authorizeForStatistik($request->user(), $anggotaKelas);

        return $this->respondStatistikRaporPdf(
            $siswa,
            $request,
            $anggotaKelas,
            'wali-kelas.anggota-kelas.show',
            ['anggota_kelas' => $anggotaKelas]
        );
    }
}
