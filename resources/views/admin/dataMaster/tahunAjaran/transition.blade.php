@extends('layouts.appui')

@section('title')
    <title>Salin Setup Antar Semester - PION Yayasan Prima Insani</title>
@endsection

@push('css')
    <style>
        .st-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }

        .st-card-head {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #f1f5f9;
            background: #ffffff;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .st-group-title {
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            margin: 1rem 0 0.55rem;
        }

        .st-module-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.55rem;
        }

        @media (min-width: 768px) {
            .st-module-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .st-module-item {
            display: flex;
            align-items: flex-start;
            gap: 0.65rem;
            padding: 0.72rem 0.85rem;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #f8fafc;
            cursor: pointer;
            transition: all 0.15s ease;
            margin-bottom: 0;
        }

        .st-module-item:hover {
            border-color: #cbd5e1;
            background: #ffffff;
        }

        .st-module-item.is-checked {
            border-color: #fed7aa;
            background: #fffaf5;
        }

        .st-module-title {
            font-size: 0.81rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.25;
        }

        .st-module-desc {
            font-size: 0.72rem;
            color: #64748b;
            margin-top: 0.18rem;
            line-height: 1.35;
        }

        .st-clean-banner {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 12px;
            padding: 0.8rem 1rem;
            font-size: 0.78rem;
            color: #166534;
        }

        .st-preview-table th {
            font-size: 0.69rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            background: #f8fafc;
            border-bottom: 1.5px solid #e2e8f0 !important;
        }

        .st-preview-table td {
            font-size: 0.8rem;
            vertical-align: middle !important;
            font-variant-numeric: tabular-nums;
        }

        .st-count-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            padding: 0.18rem 0.55rem;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
        }
    </style>
@endpush

@section('content')
    @php
        $tahunAjarans = $tahunAjarans ?? collect();
        $sekolahOptions = $sekolahOptions ?? collect();
        $moduleDefinitions = $moduleDefinitions ?? [];
        $selectedSourceId = $selectedSourceId ?? null;
        $selectedTargetId = $selectedTargetId ?? null;
        $selectedSekolahId = $selectedSekolahId ?? null;
        $selectedModules = $selectedModules ?? [];
        $previewResult = $previewResult ?? null;
        $previewError = $previewError ?? null;
        $executionResult = session('transition_result');

        $selectedSourceObj = $selectedSourceId ? $tahunAjarans->firstWhere('id', (int) $selectedSourceId) : null;
        $selectedTargetObj = $selectedTargetId ? $tahunAjarans->firstWhere('id', (int) $selectedTargetId) : null;
        $selectedSekolahObj = $selectedSekolahId ? $sekolahOptions->firstWhere('id', (int) $selectedSekolahId) : null;
        $executionTargetLabel = is_array($executionResult)
            ? (trim((string) ($executionResult['target_label'] ?? ''))
                ?: \App\Models\Admin\DataMaster\TahunAjaran::resolveLabelFromPayload(
                    $executionResult['targetTahunAjaran'] ?? null,
                    (string) ($selectedTargetObj?->full_label ?? 'Semester Tujuan')
                ))
            : '';

        $groupedModules = [];
        foreach ($moduleDefinitions as $key => $meta) {
            $groupedModules[$meta['group']][$key] = $meta;
        }
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="fa fa-clone" style="color: white;"></i>
                    </div>
                    <div>
                        Salin Setup Antar Semester
                        <div class="page-title-subheading">
                            Salin data kelas, siswa aktif, jadwal, KKM, ekskul, T2Q, dan jemputan dari Semester 1 ke Semester 2 dalam satu langkah aman.
                        </div>
                    </div>
                </div>

                <div class="page-title-actions">
                    <a href="{{ route('tahun-ajaran.index') }}" class="btn btn-light border shadow-sm font-weight-semibold"
                        style="border-radius: 8px;">
                        <i class="fa fa-arrow-left mr-1"></i> Kembali ke Tahun Ajaran
                    </a>
                </div>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger border-0 shadow-sm mb-3" style="border-radius: 12px;">
                <div class="font-weight-bold mb-1"><i class="fa fa-exclamation-circle mr-1"></i> Periksa Pilihan Salin Setup</div>
                <ul class="mb-0 pl-3 small">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (is_array($executionResult))
            <div class="st-card mb-4" style="border-color: #a7f3d0;">
                <div class="st-card-head" style="background: #ecfdf5; border-bottom-color: #a7f3d0;">
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle"
                            style="width: 32px; height: 32px; background: #10b981; color: #ffffff;">
                            <i class="fa fa-check"></i>
                        </span>
                        <div>
                            <div class="font-weight-bold text-dark">
                                Salin Setup ke {{ $executionTargetLabel }} Berhasil Dijalankan
                            </div>
                            <div class="small text-muted">
                                Total <strong>{{ $executionResult['totals']['copied'] ?? 0 }}</strong> data baru disalin
                                &bull; <strong>{{ $executionResult['totals']['skipped'] ?? 0 }}</strong> data dilewati (sudah ada / nonaktif).
                            </div>
                        </div>
                    </div>
                </div>
                <div class="p-3">
                    <div class="row">
                        @foreach (($executionResult['modules'] ?? []) as $modKey => $modStat)
                            <div class="col-md-4 col-lg-3 mb-2">
                                <div class="border rounded p-2 h-100" style="border-radius: 10px !important; background: #f8fafc;">
                                    <div class="small font-weight-bold text-dark">{{ $modStat['label'] }}</div>
                                    <div class="mt-1 d-flex align-items-center justify-content-between small">
                                        <span class="text-success font-weight-bold">+{{ $modStat['copied'] }} disalin</span>
                                        <span class="text-muted">{{ $modStat['skipped'] }} dilewati</span>
                                    </div>
                                    @if (! empty($modStat['note']))
                                        <div class="text-muted mt-1" style="font-size: 0.69rem;">{{ $modStat['note'] }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if (! empty($executionResult['siswaSyncStats']))
                        <div class="small text-success font-weight-semibold mt-2 mb-0">
                            <i class="fa fa-sync-alt mr-1"></i>
                            Profil kelas aktif siswa otomatis disinkronkan ({{ $executionResult['siswaSyncStats']['kelas_synced'] ?? 0 }} penempatan kelas,
                            {{ $executionResult['siswaSyncStats']['ekskul_synced'] ?? 0 }} ekskul,
                            {{ $executionResult['siswaSyncStats']['jemputan_synced'] ?? 0 }} jemputan).
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <div class="row">
            <!-- PANEL KIRI: PILIHAN & CHECKLIST -->
            <div class="col-lg-7 mb-3">
                <div class="st-card h-100">
                    <div class="st-card-head">
                        <div>
                            <h6 class="mb-0 font-weight-bold text-dark">
                                <i class="fa fa-sliders-h text-warning mr-1"></i>
                                1. Pilih Semester &amp; Data yang Disalin
                            </h6>
                            <div class="small text-muted">
                                Data yang sudah ada di semester tujuan otomatis dilewati agar tidak dobel.
                            </div>
                        </div>
                    </div>

                    <div class="p-3 p-md-4">
                        <form method="GET" action="{{ route('tahun-ajaran.transisi.index') }}" id="transitionPreviewForm">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="st_source_ta" class="filter-label">Dari (Semester Sumber)</label>
                                    <select name="source_tahun_ajaran_id" id="st_source_ta" class="filter-control js-st-filter">
                                        <option value="">-- Pilih Semester Sumber --</option>
                                        @foreach ($tahunAjarans as $ta)
                                            <option value="{{ $ta->sqid }}" @selected((int) $selectedSourceId === (int) $ta->id)>
                                                {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="st_target_ta" class="filter-label">Ke (Semester Tujuan)</label>
                                    <select name="target_tahun_ajaran_id" id="st_target_ta" class="filter-control js-st-filter">
                                        <option value="">-- Pilih Semester Tujuan --</option>
                                        @foreach ($tahunAjarans as $ta)
                                            <option value="{{ $ta->sqid }}" @selected((int) $selectedTargetId === (int) $ta->id)>
                                                {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="st_sekolah" class="filter-label">Cakupan Unit / Sekolah</label>
                                <select name="sekolah_id" id="st_sekolah" class="filter-control js-st-filter">
                                    <option value="all" @selected($selectedSekolahId === null)>Semua Unit / Sekolah</option>
                                    @foreach ($sekolahOptions as $sekolah)
                                        <option value="{{ $sekolah->sqid }}" @selected((int) $selectedSekolahId === (int) $sekolah->id)>
                                            [{{ $sekolah->kode_unit ?: $sekolah->jenjang_kelas }}] {{ $sekolah->nama_sekolah }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            @foreach ($groupedModules as $groupLabel => $groupItems)
                                <div class="st-group-title">{{ $groupLabel }}</div>
                                <div class="st-module-grid">
                                    @foreach ($groupItems as $modKey => $meta)
                                        @php($isChecked = in_array($modKey, $selectedModules, true))
                                        <label class="st-module-item {{ $isChecked ? 'is-checked' : '' }}">
                                            <input type="checkbox"
                                                name="modules[]"
                                                value="{{ $modKey }}"
                                                class="mt-1 js-st-module-check"
                                                @checked($isChecked)>
                                            <div>
                                                <div class="st-module-title">{{ $meta['label'] }}</div>
                                                <div class="st-module-desc">{{ $meta['description'] }}</div>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            @endforeach

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 pt-3 border-top">
                                <div class="small text-muted">
                                    Ubah pilihan di atas lalu tekan hitung untuk menyegarkan pratinjau.
                                </div>
                                <button type="submit" class="btn btn-outline-primary font-weight-semibold" style="border-radius: 9px;">
                                    <i class="fa fa-search mr-1"></i> Hitung Pratinjau
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- PANEL KANAN: PRATINJAU & EKSEKUSI -->
            <div class="col-lg-5 mb-3">
                <div class="st-card h-100">
                    <div class="st-card-head">
                        <div>
                            <h6 class="mb-0 font-weight-bold text-dark">
                                <i class="fa fa-clipboard-check text-success mr-1"></i>
                                2. Pratinjau &amp; Eksekusi
                            </h6>
                            <div class="small text-muted">
                                Pastikan estimasi data sesuai sebelum menyalin.
                            </div>
                        </div>
                    </div>

                    <div class="p-3 p-md-4">
                        <div class="st-clean-banner mb-3">
                            <div class="font-weight-bold mb-1">
                                <i class="fa fa-shield-alt mr-1"></i> Yang Tetap Kosong Bersih di Semester Tujuan:
                            </div>
                            Nilai TP/Rapor, Presensi, Yaumiyah &amp; Rekap T2Q, Catatan Wali, Finalisasi, Titimangsa, Kalender Akademik, dan Pengumuman tidak ikut disalin.
                        </div>

                        @if ($previewError)
                            <div class="alert alert-warning border-0 small mb-0" style="border-radius: 12px;">
                                <i class="fa fa-exclamation-triangle mr-1"></i>
                                {{ $previewError }}
                            </div>
                        @elseif (! is_array($previewResult))
                            <div class="text-center py-4 text-muted small">
                                <i class="fa fa-info-circle fa-lg mb-2 d-block text-primary"></i>
                                Pilih <strong>Semester Sumber</strong> dan <strong>Semester Tujuan</strong> lalu klik <strong>Hitung Pratinjau</strong>.
                            </div>
                        @else
                            <div class="mb-3 p-2.5 rounded border bg-light small" style="border-radius: 10px !important;">
                                <div>
                                    <strong>{{ $previewResult['sourceTahunAjaran']->full_label }}</strong>
                                    <i class="fa fa-arrow-right mx-1 text-warning"></i>
                                    <strong>{{ $previewResult['targetTahunAjaran']->full_label }}</strong>
                                </div>
                                <div class="text-muted mt-1">
                                    Unit: <strong>{{ $previewResult['selectedSekolah']?->nama_sekolah ?? 'Semua Unit / Sekolah' }}</strong>
                                </div>
                            </div>

                            @foreach (($previewResult['warnings'] ?? []) as $warn)
                                <div class="alert alert-warning py-2 px-3 small mb-2" style="border-radius: 9px;">
                                    <i class="fa fa-exclamation-circle mr-1"></i> {{ $warn }}
                                </div>
                            @endforeach

                            <div class="table-responsive mb-3">
                                <table class="table table-sm table-bordered mb-0 st-preview-table">
                                    <thead>
                                        <tr>
                                            <th>Modul</th>
                                            <th class="text-center">Baru</th>
                                            <th class="text-center">Lewati</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach (($previewResult['modules'] ?? []) as $modStat)
                                            <tr>
                                                <td>
                                                    <div class="font-weight-bold text-dark">{{ $modStat['label'] }}</div>
                                                    @if (! empty($modStat['note']))
                                                        <div class="text-muted" style="font-size: 0.68rem;">{{ $modStat['note'] }}</div>
                                                    @endif
                                                </td>
                                                <td class="text-center">
                                                    <span class="st-count-pill"
                                                        style="background: {{ $modStat['copied'] > 0 ? '#dcfce7' : '#f1f5f9' }}; color: {{ $modStat['copied'] > 0 ? '#166534' : '#64748b' }};">
                                                        +{{ $modStat['copied'] }}
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="st-count-pill" style="background: #f1f5f9; color: #475569;">
                                                        {{ $modStat['skipped'] }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            @if (($previewResult['totals']['copied'] ?? 0) === 0)
                                <div class="alert alert-info py-2 px-3 small mb-0" style="border-radius: 10px;">
                                    <i class="fa fa-check-circle mr-1"></i>
                                    Semua data yang dipilih sudah tersedia di semester tujuan (tidak ada baris baru untuk disalin).
                                </div>
                            @else
                                <form method="POST"
                                    action="{{ route('tahun-ajaran.transisi.execute') }}"
                                    id="transitionExecuteForm"
                                    data-copied="{{ (int) ($previewResult['totals']['copied'] ?? 0) }}"
                                    data-skipped="{{ (int) ($previewResult['totals']['skipped'] ?? 0) }}"
                                    data-source-label="{{ $previewResult['sourceTahunAjaran']->full_label }}"
                                    data-target-label="{{ $previewResult['targetTahunAjaran']->full_label }}"
                                    data-unit-label="{{ $previewResult['selectedSekolah']?->nama_sekolah ?? 'Semua Unit / Sekolah' }}">
                                    @csrf
                                    <input type="hidden" name="source_tahun_ajaran_id" id="exec_source_ta" value="{{ $selectedSourceObj?->sqid }}">
                                    <input type="hidden" name="target_tahun_ajaran_id" id="exec_target_ta" value="{{ $selectedTargetObj?->sqid }}">
                                    <input type="hidden" name="sekolah_id" id="exec_sekolah" value="{{ $selectedSekolahObj?->sqid ?? 'all' }}">
                                    <div id="execModulesContainer">
                                        @foreach ($selectedModules as $modKey)
                                            <input type="hidden" name="modules[]" value="{{ $modKey }}">
                                        @endforeach
                                    </div>

                                    <div id="stStaleWarning" class="alert alert-warning py-2 px-3 small mb-2" style="display: none; border-radius: 9px;">
                                        <i class="fa fa-info-circle mr-1"></i>
                                        Pilihan modul berubah. Klik <strong>Hitung Pratinjau</strong> untuk memperbarui estimasi sebelum eksekusi.
                                    </div>

                                    <button type="submit"
                                        class="btn btn-block text-white font-weight-bold shadow-sm py-2"
                                        id="btnExecuteTransition"
                                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%); border-radius: 10px;">
                                        <i class="fa fa-play-circle mr-1"></i>
                                        Eksekusi Salin (+{{ $previewResult['totals']['copied'] }} Data)
                                    </button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('js')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const previewForm = document.getElementById('transitionPreviewForm');
                if (!previewForm) return;

                const executeForm = document.getElementById('transitionExecuteForm');
                const executeBtn = document.getElementById('btnExecuteTransition');
                const staleWarning = document.getElementById('stStaleWarning');
                const checkboxes = previewForm.querySelectorAll('.js-st-module-check');
                let isPreviewStale = false;

                function escapeHtml(value) {
                    const div = document.createElement('div');
                    div.textContent = String(value ?? '');
                    return div.innerHTML;
                }

                function showWarningSwal(title, text) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: title,
                            text: text,
                            confirmButtonText: 'Mengerti',
                            confirmButtonColor: '#ea580c'
                        });
                        return;
                    }
                    window.alert(title + '\n\n' + text);
                }

                checkboxes.forEach(function (cb) {
                    cb.addEventListener('change', function () {
                        isPreviewStale = true;
                        const card = this.closest('.st-module-item');
                        if (card) {
                            card.classList.toggle('is-checked', this.checked);
                        }
                        if (staleWarning) {
                            staleWarning.style.display = '';
                        }
                        if (executeBtn) {
                            executeBtn.disabled = true;
                            executeBtn.style.opacity = '0.6';
                        }
                    });
                });

                previewForm.addEventListener('submit', function (e) {
                    const hasCheckedModule = Array.from(checkboxes).some(function (cb) {
                        return cb.checked;
                    });
                    if (!hasCheckedModule) {
                        e.preventDefault();
                        showWarningSwal(
                            'Pilih Minimal 1 Modul',
                            'Silakan centang minimal satu modul data sebelum menghitung pratinjau.'
                        );
                    }
                });

                if (executeForm) {
                    executeForm.addEventListener('submit', function (e) {
                        e.preventDefault();

                        if (isPreviewStale) {
                            showWarningSwal(
                                'Pratinjau Perlu Diperbarui',
                                'Pilihan modul berubah. Klik "Hitung Pratinjau" terlebih dahulu sebelum eksekusi.'
                            );
                            return;
                        }

                        const copied = parseInt(executeForm.dataset.copied || '0', 10);
                        const skipped = parseInt(executeForm.dataset.skipped || '0', 10);
                        const sourceLabel = executeForm.dataset.sourceLabel || 'Semester Sumber';
                        const targetLabel = executeForm.dataset.targetLabel || 'Semester Tujuan';
                        const unitLabel = executeForm.dataset.unitLabel || 'Semua Unit / Sekolah';

                        function lockAndSubmit() {
                            if (executeBtn) {
                                executeBtn.disabled = true;
                                executeBtn.innerHTML = '<i class="fa fa-spinner fa-spin mr-1"></i> Menyalin Data...';
                            }
                            HTMLFormElement.prototype.submit.call(executeForm);
                        }

                        if (typeof Swal === 'undefined') {
                            if (window.confirm('Salin ' + copied + ' data baru ke ' + targetLabel + '? Data yang sudah ada akan otomatis dilewati.')) {
                                lockAndSubmit();
                            }
                            return;
                        }

                        const summaryHtml =
                            '<div class="text-left small" style="line-height: 1.55;">' +
                            '<div class="p-2 mb-2 rounded border bg-light">' +
                            '<div><strong>Sumber:</strong> ' + escapeHtml(sourceLabel) + '</div>' +
                            '<div><strong>Tujuan:</strong> ' + escapeHtml(targetLabel) + '</div>' +
                            '<div><strong>Unit:</strong> ' + escapeHtml(unitLabel) + '</div>' +
                            '</div>' +
                            '<p class="mb-2">Sebanyak <strong class="text-success">+' + copied + ' data baru</strong> akan disalin ke semester tujuan' +
                            (skipped > 0 ? ' (<strong>' + skipped + '</strong> data yang sudah ada/nonaktif otomatis dilewati)' : '') +
                            '.</p>' +
                            '<div class="text-muted" style="font-size: 0.78rem;">Data yang sudah ada tidak akan ditimpa, dan nilai/presensi/rapor semester tujuan tetap kosong bersih.</div>' +
                            '</div>';

                        Swal.fire({
                            icon: 'warning',
                            title: 'Konfirmasi Salin Setup Semester',
                            html: summaryHtml,
                            showCancelButton: true,
                            reverseButtons: true,
                            confirmButtonColor: '#ea580c',
                            cancelButtonColor: '#64748b',
                            confirmButtonText: '<i class="fa fa-play-circle mr-1"></i> Ya, Eksekusi Salin',
                            cancelButtonText: 'Batal'
                        }).then(function (result) {
                            if (result.isConfirmed) {
                                lockAndSubmit();
                            }
                        });
                    });
                }

                const filterSelects = previewForm.querySelectorAll('.js-st-filter');
                filterSelects.forEach(function (sel) {
                    sel.addEventListener('change', function () {
                        previewForm.submit();
                    });
                });
            });
        </script>
    @endpush
@endsection
