@php
    $arsipTaLabel = $selectedTahunAjaran?->full_label ?? 'Tahun Ajaran Lampau';
    $arsipContext = $arsipContext ?? 'nilai dan struktur penilaian TP';
@endphp

<div class="d-flex flex-wrap align-items-center justify-content-between px-3 py-2 mb-3 shadow-sm"
    style="border-radius: 14px; gap: 0.75rem 1rem; border: 1px solid #bfdbfe; background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%);">
    <div class="d-flex align-items-start" style="gap: 0.75rem; min-width: 0; flex: 1 1 320px;">
        <div class="d-inline-flex align-items-center justify-content-center flex-shrink-0"
            style="width: 36px; height: 36px; border-radius: 10px; background: #dbeafe; color: #1d4ed8;">
            <i class="fa fa-archive"></i>
        </div>
        <div style="min-width: 0;">
            <div class="d-flex flex-wrap align-items-center" style="gap: 0.45rem;">
                <span class="font-weight-bold text-dark" style="font-size: 0.85rem;">
                    Mode Arsip Tahun Ajaran Lampau ({{ $arsipTaLabel }})
                </span>
                <span class="badge px-2 py-1 font-weight-bold"
                    style="border-radius: 999px; font-size: 0.67rem; background: #1d4ed8; color: #ffffff;">
                    <i class="fa fa-eye mr-1"></i> HANYA BACA
                </span>
            </div>
            <div class="small text-muted mt-1" style="font-size: 0.75rem; line-height: 1.4;">
                Anda sedang melihat arsip {{ $arsipContext }} yang pernah Anda ampu. Pengubahan data dikunci otomatis untuk menjaga keutuhan arsip; Anda tetap dapat melihat detail maupun mengunduh <strong>Export Excel</strong>.
            </div>
        </div>
    </div>
</div>

