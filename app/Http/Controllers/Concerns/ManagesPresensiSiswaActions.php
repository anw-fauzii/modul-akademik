<?php

namespace App\Http\Controllers\Concerns;

use App\Exports\Admin\Presensi\PresensiRekapExport;
use App\Exports\Admin\Presensi\PresensiTahunanExport;
use App\Support\Sqid;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait ManagesPresensiSiswaActions
{
    /**
     * Mengekstrak filter request untuk halaman matriks & log presensi.
     *
     * @return array<string, mixed>
     */
    protected function extractIndexFilters(Request $request): array
    {
        $filters = $request->only([
            'tanggal',
            'status',
            'kelas_id',
            'tahun_ajaran_id',
            'bulan',
        ]);
        $filters['has_explicit_tahun_ajaran'] = $request->exists('tahun_ajaran_id');
        $filters['has_explicit_filter'] = $request->hasAny([
            'tanggal',
            'status',
            'kelas_id',
            'tahun_ajaran_id',
            'bulan',
        ]);

        return $filters;
    }

    /**
     * Mengekstrak filter request untuk halaman rekap & persentase presensi.
     *
     * @return array<string, mixed>
     */
    protected function extractRekapFilters(Request $request): array
    {
        $filters = $request->only([
            'tahun_ajaran_id',
            'kelas_id',
            'bulan',
            'include_weekend',
        ]);
        $filters['has_explicit_tahun_ajaran'] = $request->exists('tahun_ajaran_id');
        $filters['has_explicit_filter'] = $request->hasAny([
            'tahun_ajaran_id',
            'kelas_id',
            'bulan',
            'include_weekend',
        ]);

        return $filters;
    }

    /**
     * Mengekstrak filter request untuk halaman statistik tahunan presensi.
     *
     * @return array<string, mixed>
     */
    protected function extractTahunanFilters(Request $request): array
    {
        $filters = $request->only([
            'nama_tahun_ajaran',
            'tahun_ajaran_id',
            'semester',
            'jenjang',
            'kelas_id',
            'include_weekend',
        ]);
        $filters['has_explicit_filter'] = $request->hasAny([
            'nama_tahun_ajaran',
            'tahun_ajaran_id',
            'semester',
            'jenjang',
            'kelas_id',
            'include_weekend',
        ]);

        return $filters;
    }

    /**
     * Mengambil parameter query redirect yang dipertahankan saat kembali ke index.
     *
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    protected function extractIndexRedirectQuery(Request $request, array $defaults = []): array
    {
        $redirectQuery = $defaults;
        if ($request->exists('redirect_tahun_ajaran_id')) {
            $redirectQuery['tahun_ajaran_id'] = (string) $request->input('redirect_tahun_ajaran_id', '');
        }
        foreach (['kelas_id', 'bulan', 'status', 'tanggal'] as $key) {
            if ($request->filled("redirect_{$key}")) {
                $redirectQuery[$key] = $request->input("redirect_{$key}");
            }
        }

        return $redirectQuery;
    }

    /**
     * Menyusun redirect respons standar sesudah hapus massal per tanggal dan kelas.
     */
    protected function buildBulkDestroyRedirect(
        Request $request,
        int $kelasId,
        string $tanggal,
        int $deletedCount,
        string $routePrefix
    ): RedirectResponse {
        $flashKey = $deletedCount > 0 ? 'success' : 'warning';
        $flashMessage = $deletedCount > 0
            ? "Berhasil menghapus {$deletedCount} data presensi siswa pada {$tanggal}."
            : "Tidak ada data presensi pada tanggal {$tanggal} untuk kelas yang dipilih.";

        if ($request->input('redirect_to') === 'bulk') {
            return redirect()
                ->route("{$routePrefix}.bulk", Sqid::encodeQueryParams([
                    'kelas_id' => $kelasId,
                    'tanggal' => $tanggal,
                ]))
                ->with($flashKey, $flashMessage);
        }

        $redirectQuery = $this->extractIndexRedirectQuery($request, [
            'kelas_id' => $kelasId,
            'bulan' => Carbon::parse($tanggal)->format('Y-m'),
        ]);

        return redirect()
            ->route("{$routePrefix}.index", Sqid::encodeQueryParams($redirectQuery))
            ->with($flashKey, $flashMessage);
    }

    /**
     * Menghasilkan response download Excel (.xlsx) atau PDF Landscape secara seragam untuk Rekap & Tahunan (DRY).
     *
     * @param  array<string, mixed>  $enrichedPayload
     */
    protected function respondPresensiExport(
        string $reportType,
        string $format,
        array $enrichedPayload,
        string $filename
    ): BinaryFileResponse|Response {
        if ($format === 'pdf') {
            $viewName = $reportType === 'tahunan' ? 'pdf.presensi.tahunan' : 'pdf.presensi.rekap';

            return Pdf::loadView($viewName, $enrichedPayload)
                ->setPaper('a4', 'landscape')
                ->stream($filename);
        }

        $export = $reportType === 'tahunan'
            ? new PresensiTahunanExport($enrichedPayload)
            : new PresensiRekapExport($enrichedPayload);

        return Excel::download($export, $filename);
    }

    /**
     * Memicu pengiriman notifikasi WhatsApp presensi kelas/tanggal secara seragam (Admin & Wali Kelas).
     *
     * @param  callable(int, string, list<string>): array<string, mixed>  $notifier
     */
    protected function handlePresensiNotifyWa(Request $request, callable $notifier, string $routePrefix): RedirectResponse
    {
        $validated = $request->validate([
            'kelas_id' => ['required', 'integer', 'min:1'],
            'tanggal' => ['required', 'date'],
            'statuses' => ['nullable', 'array'],
            'statuses.*' => ['string', 'in:hadir,terlambat,izin,sakit,alpa'],
        ]);

        $kelasId = (int) $validated['kelas_id'];
        $tanggal = Carbon::parse((string) $validated['tanggal'])->toDateString();
        $statuses = array_values($validated['statuses'] ?? []);

        $redirectQuery = Sqid::encodeQueryParams($this->extractIndexRedirectQuery($request, [
            'kelas_id' => $kelasId,
            'bulan' => Carbon::parse($tanggal)->format('Y-m'),
        ]));

        try {
            $result = $notifier($kelasId, $tanggal, $statuses);
        } catch (ValidationException $exception) {
            return redirect()
                ->route("{$routePrefix}.index", $redirectQuery)
                ->withErrors($exception->errors());
        }

        $queued = (int) ($result['queued'] ?? 0);
        $skippedNoPhone = (int) ($result['skipped_no_phone'] ?? 0);
        $skippedDup = (int) ($result['skipped_duplicate'] ?? 0);

        if ($queued === 0 && $skippedNoPhone === 0 && $skippedDup === 0) {
            return redirect()
                ->route("{$routePrefix}.index", $redirectQuery)
                ->with('warning', "Tidak ada data presensi yang sesuai pada tanggal {$tanggal} untuk dikirim via WhatsApp.");
        }

        $notes = [];
        if ($skippedNoPhone > 0) {
            $notes[] = "{$skippedNoPhone} siswa belum punya nomor WA valid";
        }
        if ($skippedDup > 0) {
            $notes[] = "{$skippedDup} sudah pernah dikirim hari ini";
        }

        $message = "Notifikasi WhatsApp presensi ({$tanggal}): {$queued} pesan masuk antrean"
            .($notes !== [] ? ' — '.implode('; ', $notes).'.' : '.');

        return redirect()
            ->route("{$routePrefix}.index", $redirectQuery)
            ->with($queued > 0 ? 'success' : 'warning', $message);
    }
}
