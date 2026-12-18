@extends('layouts.appui')

@section('title')
    <title>Data Master Angkatan Siswa</title>
@endsection

@section('content')
    @php
        $angkatanList = $angkatan ?? collect();
        $summaryStats = $summary ?? [
            'total_angkatan' => $angkatanList->count(),
            'angkatan_aktif' => $angkatanList->where('status', true)->count(),
            'total_siswa' => 0,
            'siswa_aktif' => 0,
            'siswa_lulus' => 0,
        ];
        $filters = $filters ?? ['sekolah_id' => '', 'status' => '', 'search' => ''];
        $sekolahOptions = $sekolahOptions ?? collect();
        $unassignedCount = (int) ($unassignedSiswaCount ?? 0);
        $hasActiveFilter = ($filters['sekolah_id'] ?? '') !== ''
            || ($filters['status'] ?? '') !== ''
            || ($filters['search'] ?? '') !== '';
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-date" style="color: white;"></i>
                    </div>
                    <div>
                        Data Master Angkatan Siswa
                        <div class="page-title-subheading">
                            Kelola angkatan tahun masuk per unit sekolah, pantau retensi siswa, dan bedakan siswa reguler vs pindahan.
                        </div>
                    </div>
                </div>

                <div class="page-title-actions d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                    @if ($unassignedCount > 0)
                        <form action="{{ route('angkatan.sync-siswa') }}" method="POST" class="d-inline" id="syncAngkatanForm">
                            @csrf
                            <button type="button" class="btn btn-outline-primary shadow-sm font-weight-bold"
                                id="btnSyncAngkatan" style="border-radius: 8px;">
                                <i class="fa fa-sync-alt mr-1"></i> Sinkronkan {{ number_format($unassignedCount) }} Siswa
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('angkatan.create') }}" class="btn text-white shadow-sm font-weight-bold"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px;">
                        <i class="fa fa-plus-circle mr-1"></i> TAMBAH ANGKATAN
                    </a>
                </div>
            </div>
        </div>

        @if ($unassignedCount > 0)
            <div class="alert alert-warning border-warning shadow-sm mb-3 d-flex flex-wrap align-items-center justify-content-between"
                style="border-radius: 12px; gap: 0.75rem;">
                <div class="small">
                    <i class="fa fa-exclamation-circle mr-1"></i>
                    Terdapat <strong>{{ number_format($unassignedCount) }} siswa</strong> di unit Anda yang belum memiliki data Angkatan Masuk.
                    Klik tombol <strong>Sinkronkan</strong> agar sistem menetapkan angkatan otomatis dari histori kelas paling awal masing-masing siswa.
                </div>
                <a href="{{ route('siswa.index', ['angkatan_id' => \App\Services\Admin\DataMaster\SiswaService::FILTER_KELAS_UNASSIGNED]) }}"
                    class="btn btn-sm btn-light border font-weight-bold">
                    Lihat Daftar
                </a>
            </div>
        @endif

        <!-- KPI RINGKAS -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 mb-3">
            <div class="main-card card shadow-sm border-0 p-3" style="border-radius: 12px;">
                <div class="text-uppercase text-muted font-weight-bold" style="font-size: 11px;">Total Angkatan</div>
                <div class="font-weight-bold text-slate-900 mt-1" style="font-size: 1.55rem;">
                    {{ number_format($summaryStats['total_angkatan']) }}
                </div>
                <div class="small text-muted mt-1">{{ number_format($summaryStats['angkatan_aktif']) }} berstatus aktif</div>
            </div>
            <div class="main-card card shadow-sm border-0 p-3" style="border-radius: 12px;">
                <div class="text-uppercase text-muted font-weight-bold" style="font-size: 11px;">Total Siswa Tercatat</div>
                <div class="font-weight-bold text-slate-900 mt-1" style="font-size: 1.55rem;">
                    {{ number_format($summaryStats['total_siswa']) }}
                </div>
                <div class="small text-muted mt-1">Akumulasi seluruh angkatan</div>
            </div>
            <div class="main-card card shadow-sm border-0 p-3" style="border-radius: 12px;">
                <div class="text-uppercase text-muted font-weight-bold" style="font-size: 11px;">Siswa Masih Aktif</div>
                <div class="font-weight-bold text-success mt-1" style="font-size: 1.55rem;">
                    {{ number_format($summaryStats['siswa_aktif']) }}
                </div>
                <div class="small text-muted mt-1">Aktif belajar saat ini</div>
            </div>
            <div class="main-card card shadow-sm border-0 p-3" style="border-radius: 12px;">
                <div class="text-uppercase text-muted font-weight-bold" style="font-size: 11px;">Total Alumni / Lulus</div>
                <div class="font-weight-bold text-info mt-1" style="font-size: 1.55rem;">
                    {{ number_format($summaryStats['siswa_lulus']) }}
                </div>
                <div class="small text-muted mt-1">Dari angkatan yang sudah tamat</div>
            </div>
        </div>

        <!-- FILTER BAR -->
        <div class="filter-card">
            <div class="filter-card-header">
                <div class="filter-card-title">
                    <span class="filter-card-icon"><i class="fa fa-sliders-h"></i></span>
                    <span>Filter &amp; Pencarian Angkatan</span>
                    @if ($hasActiveFilter)
                        <span class="badge badge-primary">Filter Aktif</span>
                    @endif
                </div>
                <span class="filter-count-pill">
                    <i class="fa fa-layer-group text-warning"></i>
                    Menampilkan {{ number_format($angkatanList->count()) }} angkatan
                </span>
            </div>
            <div class="filter-card-body">
                <form method="GET" action="{{ route('angkatan.index') }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                        <div class="lg:col-span-4">
                            <label for="filter_sekolah_id" class="filter-label">Unit Sekolah</label>
                            <select name="sekolah_id" id="filter_sekolah_id" class="filter-control">
                                <option value="">-- Semua Unit --</option>
                                @foreach ($sekolahOptions as $sekolahItem)
                                    <option value="{{ $sekolahItem->sqid }}" @selected((string) ($filters['sekolah_id'] ?? '') === (string) $sekolahItem->id)>
                                        {{ $sekolahItem->display_label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="lg:col-span-4">
                            <label for="filter_status" class="filter-label">Status Angkatan</label>
                            <select name="status" id="filter_status" class="filter-control">
                                <option value="">-- Semua Status --</option>
                                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Arsip / Nonaktif</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2 lg:col-span-4">
                            <label for="filter_search" class="filter-label">Cari Nama / Kode / Tahun</label>
                            <input type="text" name="search" id="filter_search" class="filter-control"
                                value="{{ $filters['search'] ?? '' }}" placeholder="Contoh: 2025 atau SDIT-2025">
                        </div>
                    </div>

                    <div class="filter-footer">
                        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                            <button type="submit" class="filter-btn filter-btn-primary flex-1 sm:flex-initial">
                                <i class="fa fa-filter"></i> Terapkan Filter
                            </button>
                            @if ($hasActiveFilter)
                                <a href="{{ route('angkatan.index') }}" class="filter-btn filter-btn-secondary flex-1 sm:flex-initial" title="Reset Filter">
                                    <i class="fa fa-undo"></i> Reset
                                </a>
                            @endif
                        </div>

                        <span class="small text-muted">
                            <i class="fa fa-info-circle text-primary mr-1"></i>
                            Ketik di kotak pencarian dropdown untuk mencari unit atau status dengan cepat.
                        </span>
                    </div>
                </form>
            </div>
        </div>

        <!-- TABEL ANGKATAN -->
        <div class="main-card card mb-3 shadow-sm border-0" style="border-radius: 12px;">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="mb-0 table table-hover table-striped align-middle" id="myTable3">
                        <thead>
                            <tr>
                                <th style="width: 5%;">No</th>
                                <th>Angkatan</th>
                                <th>Unit Sekolah</th>
                                <th class="text-center">Tahun Masuk</th>
                                <th>Sebaran Siswa &amp; Retensi</th>
                                <th class="text-center" style="width: 10%;">Status</th>
                                <th style="width: 72px; text-align: center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($angkatanList as $item)
                                @php
                                    $sekolah = $item->relationLoaded('sekolah') ? $item->sekolah : null;
                                    $totalSiswa = (int) ($item->total_siswa_count ?? 0);
                                    $aktifSiswa = (int) ($item->aktif_siswa_count ?? 0);
                                    $lulusSiswa = (int) ($item->lulus_siswa_count ?? 0);
                                    $keluarSiswa = (int) ($item->keluar_siswa_count ?? 0);
                                    $retensiPct = $totalSiswa > 0 ? round((($aktifSiswa + $lulusSiswa) / $totalSiswa) * 100, 1) : 0.0;
                                @endphp
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>
                                        <a href="{{ route('angkatan.show', $item) }}" class="font-weight-bold text-slate-800 text-decoration-none">
                                            {{ $item->nama_angkatan }}
                                        </a>
                                        <div class="small text-muted">
                                            @if ($item->kode_angkatan)
                                                <span class="badge badge-light border mr-1">{{ $item->kode_angkatan }}</span>
                                            @endif
                                            @if ($item->keterangan)
                                                <span>{{ \Illuminate\Support\Str::limit($item->keterangan, 45) }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        @if ($sekolah)
                                            <span class="badge badge-info px-2 py-1">
                                                {{ strtoupper((string) ($sekolah->kode_unit ?: $sekolah->jenjang_kelas)) }}
                                            </span>
                                            <div class="small text-muted mt-1">{{ $sekolah->nama_sekolah }}</div>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="font-weight-bold text-slate-800">{{ $item->tahun_masuk }}</span>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap align-items-center" style="gap: 0.35rem; font-size: 0.78rem;">
                                            <span class="badge badge-light border font-weight-bold">Total: {{ $totalSiswa }}</span>
                                            <span class="badge badge-success">Aktif: {{ $aktifSiswa }}</span>
                                            @if ($lulusSiswa > 0)
                                                <span class="badge badge-info">Lulus: {{ $lulusSiswa }}</span>
                                            @endif
                                            @if ($keluarSiswa > 0)
                                                <span class="badge badge-secondary">Pindah/Keluar: {{ $keluarSiswa }}</span>
                                            @endif
                                        </div>
                                        @if ($totalSiswa > 0)
                                            <div class="small text-muted mt-1">
                                                Retensi Bertahan/Lulus: <strong>{{ number_format($retensiPct, 1) }}%</strong>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <form action="{{ route('angkatan.toggle-status', $item) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit"
                                                class="btn btn-sm {{ $item->status ? 'btn-success' : 'btn-secondary' }} px-2 py-1"
                                                style="font-size: 0.72rem; border-radius: 999px;"
                                                title="Klik untuk ubah status aktif">
                                                {{ $item->status ? 'Aktif' : 'Arsip' }}
                                            </button>
                                        </form>
                                    </td>
                                    <td class="text-center">
                                        <x-action-dropdown>
                                            <a href="{{ route('angkatan.show', $item) }}" class="action-dropdown-item" role="menuitem">
                                                <i class="fa fa-eye text-info action-item-icon"></i>
                                                <span>Detail &amp; Siswa</span>
                                            </a>
                                            <a href="{{ route('siswa.index', ['angkatan_id' => $item->sqid]) }}" class="action-dropdown-item" role="menuitem">
                                                <i class="fa fa-users text-success action-item-icon"></i>
                                                <span>Filter di Data Siswa</span>
                                            </a>
                                            <a href="{{ route('angkatan.edit', $item) }}" class="action-dropdown-item" role="menuitem">
                                                <i class="fa fa-edit text-primary action-item-icon"></i>
                                                <span>Edit Data</span>
                                            </a>
                                            <div class="action-dropdown-divider"></div>
                                            <form action="{{ route('angkatan.destroy', $item) }}" method="POST" class="delete-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button" class="action-dropdown-item action-dropdown-item--danger delete-button" role="menuitem">
                                                    <i class="fa fa-trash action-item-icon"></i>
                                                    <span>Hapus Data</span>
                                                </button>
                                            </form>
                                        </x-action-dropdown>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const btnSync = document.getElementById('btnSyncAngkatan');
            const syncForm = document.getElementById('syncAngkatanForm');
            if (btnSync && syncForm) {
                btnSync.addEventListener('click', function () {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'question',
                            title: 'Sinkronkan Siswa Tanpa Angkatan?',
                            text: 'Sistem akan mengisi angkatan siswa secara otomatis berdasarkan Tahun Ajaran paling awal di riwayat Anggota Kelas masing-masing.',
                            showCancelButton: true,
                            confirmButtonText: 'Ya, Sinkronkan',
                            cancelButtonText: 'Batal',
                            confirmButtonColor: '#ea580c',
                        }).then((res) => {
                            if (res.isConfirmed) {
                                syncForm.submit();
                            }
                        });
                    } else {
                        syncForm.submit();
                    }
                });
            }
        });
    </script>
@endpush

