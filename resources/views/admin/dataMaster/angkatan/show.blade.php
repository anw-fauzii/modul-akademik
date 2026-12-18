@extends('layouts.appui')

@section('title')
    <title>Detail {{ $angkatan->nama_angkatan }}</title>
@endsection

@section('content')
    @php
        $sekolah = $angkatan->relationLoaded('sekolah') ? $angkatan->sekolah : null;
        $studentsList = $students ?? collect();
        $st = $stats ?? ['total' => 0, 'aktif' => 0, 'lulus' => 0, 'pindah' => 0, 'keluar_nonaktif' => 0, 'retensi_pct' => 0.0];
        $activeStatusFilter = $statusFilter ?? '';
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
                        {{ $angkatan->nama_angkatan }}
                        <span class="badge {{ $angkatan->status ? 'badge-success' : 'badge-secondary' }} ml-1" style="font-size: 0.72rem;">
                            {{ $angkatan->status_label }}
                        </span>
                        <div class="page-title-subheading">
                            {{ $sekolah?->display_label ?? 'Unit Sekolah' }}
                            &bull; Tahun Masuk <strong>{{ $angkatan->tahun_masuk }}</strong>
                            @if ($angkatan->kode_angkatan)
                                &bull; Kode: {{ $angkatan->kode_angkatan }}
                            @endif
                        </div>
                    </div>
                </div>

                <div class="page-title-actions d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                    <a href="{{ route('angkatan.edit', $angkatan) }}" class="btn btn-outline-primary shadow-sm font-weight-bold"
                        style="border-radius: 8px;">
                        <i class="fa fa-edit mr-1"></i> Edit
                    </a>
                    <a href="{{ route('angkatan.index') }}" class="btn text-white shadow-sm font-weight-bold"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px;">
                        <i class="fa fa-reply mr-1"></i> Kembali
                    </a>
                </div>
            </div>
        </div>

        <!-- KPI ANGKATAN -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-3">
            <a href="{{ route('angkatan.show', $angkatan) }}"
                class="main-card card shadow-sm border p-3 text-decoration-none {{ $activeStatusFilter === '' ? 'border-warning' : '' }}" style="border-radius: 12px;">
                <div class="small text-uppercase font-weight-bold text-muted">Total Masuk</div>
                <div class="font-weight-bold text-slate-900 mt-1" style="font-size: 1.4rem;">{{ number_format($st['total']) }}</div>
            </a>
            <a href="{{ route('angkatan.show', ['angkatan' => $angkatan, 'status' => \App\Models\Admin\DataMaster\Siswa::STATUS_AKTIF]) }}"
                class="main-card card shadow-sm border p-3 text-decoration-none {{ $activeStatusFilter === \App\Models\Admin\DataMaster\Siswa::STATUS_AKTIF ? 'border-success' : '' }}" style="border-radius: 12px;">
                <div class="small text-uppercase font-weight-bold text-muted">Aktif</div>
                <div class="font-weight-bold text-success mt-1" style="font-size: 1.4rem;">{{ number_format($st['aktif']) }}</div>
            </a>
            <a href="{{ route('angkatan.show', ['angkatan' => $angkatan, 'status' => \App\Models\Admin\DataMaster\Siswa::STATUS_LULUS]) }}"
                class="main-card card shadow-sm border p-3 text-decoration-none {{ $activeStatusFilter === \App\Models\Admin\DataMaster\Siswa::STATUS_LULUS ? 'border-info' : '' }}" style="border-radius: 12px;">
                <div class="small text-uppercase font-weight-bold text-muted">Lulus / Alumni</div>
                <div class="font-weight-bold text-info mt-1" style="font-size: 1.4rem;">{{ number_format($st['lulus']) }}</div>
            </a>
            <a href="{{ route('angkatan.show', ['angkatan' => $angkatan, 'status' => \App\Models\Admin\DataMaster\Siswa::STATUS_PINDAH]) }}"
                class="main-card card shadow-sm border p-3 text-decoration-none {{ $activeStatusFilter === \App\Models\Admin\DataMaster\Siswa::STATUS_PINDAH ? 'border-warning' : '' }}" style="border-radius: 12px;">
                <div class="small text-uppercase font-weight-bold text-muted">Pindah / Keluar</div>
                <div class="font-weight-bold text-secondary mt-1" style="font-size: 1.4rem;">{{ number_format($st['pindah'] + $st['keluar_nonaktif']) }}</div>
            </a>
            <div class="main-card card shadow-sm border p-3" style="border-radius: 12px;">
                <div class="small text-uppercase font-weight-bold text-muted">Retensi</div>
                <div class="font-weight-bold text-primary mt-1" style="font-size: 1.4rem;">{{ number_format($st['retensi_pct'], 1) }}%</div>
            </div>
        </div>

        <div class="main-card card shadow-sm border-0" style="border-radius: 12px;">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center" style="gap: 0.5rem;">
                <span class="font-weight-bold text-slate-800">
                    <i class="fa fa-users text-warning mr-1"></i>
                    Daftar Siswa {{ $angkatan->nama_angkatan }}
                    @if ($activeStatusFilter !== '')
                        <span class="badge badge-warning text-dark ml-1">Status: {{ $activeStatusFilter }}</span>
                    @endif
                </span>
                <a href="{{ route('siswa.index', ['angkatan_id' => $angkatan->sqid]) }}" class="btn btn-sm btn-outline-secondary font-weight-bold">
                    <i class="fa fa-external-link-alt mr-1"></i> Buka di Filter Data Siswa
                </a>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="mb-0 table table-hover table-striped align-middle" id="myTable3">
                        <thead>
                            <tr>
                                <th style="width: 5%;">No</th>
                                <th>Siswa</th>
                                <th class="text-center">JK</th>
                                <th>Pendaftaran</th>
                                <th>Kelas Terakhir / Aktif</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($studentsList as $student)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>
                                        <div class="font-weight-bold text-slate-800">{{ $student->nama_lengkap }}</div>
                                        <div class="small text-muted">
                                            NIS: {{ $student->nis }}
                                            @if ($student->nisn)
                                                &bull; NISN: {{ $student->nisn }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-center">{{ $student->jenis_kelamin_label }}</td>
                                    <td>{{ $student->jenis_pendaftaran ?: '-' }}</td>
                                    <td>
                                        @if ($student->kelas)
                                            <div class="font-weight-bold">{{ $student->kelas->nama_kelas }} ({{ $student->kelas->jenjang_kelas }})</div>
                                            @if ($student->kelas->tahunAjaran)
                                                <div class="small text-muted">{{ $student->kelas->tahunAjaran->nama_tahun_ajaran }}</div>
                                            @endif
                                        @else
                                            <span class="text-muted font-italic">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ $student->status_badge_class }} px-2 py-1">{{ $student->status }}</span>
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('siswa.show', ['siswa' => $student, 'tab' => 'statistik']) }}"
                                            class="btn btn-sm btn-outline-primary font-weight-bold" style="border-radius: 7px;">
                                            <i class="fa fa-chart-line mr-1"></i> Profil &amp; Statistik
                                        </a>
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

