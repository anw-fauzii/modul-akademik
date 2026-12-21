@extends('layouts.app')

@section('title', 'Detail Jurnal Mengajar KBM')

@section('content')
    @php
        $routePrefix = $routePrefix ?? 'jurnal-mengajar';
        $jKelas = $jurnal->relationLoaded('kelas') ? $jurnal->kelas : null;
        $jTahun = $jurnal->relationLoaded('tahunAjaran') ? $jurnal->tahunAjaran : null;
        $jPengajar = $jurnal->relationLoaded('pengajar') ? $jurnal->pengajar : null;
        $jGuruJadwal = $jurnal->relationLoaded('guruJadwal') ? $jurnal->guruJadwal : null;
        $jTps = $jurnal->relationLoaded('tujuanPembelajaran') ? $jurnal->tujuanPembelajaran : collect();
        $jPresensi = $jurnal->relationLoaded('presensiSesi') ? $jurnal->presensiSesi : collect();
    @endphp

    <div class="app-main__inner">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h4 class="font-weight-bold text-dark mb-1">Detail Jurnal Mengajar KBM</h4>
                <div class="small text-muted">
                    {{ $jTahun?->full_label ?? '-' }} &bull; Kelas <strong>{{ $jKelas?->nama_kelas ?? '-' }}</strong>
                </div>
            </div>

            <div class="d-flex align-items-center" style="gap: 0.45rem;">
                @can('update', $jurnal)
                    <a href="{{ route($routePrefix.'.edit', $jurnal) }}"
                        class="btn btn-sm btn-warning font-weight-bold px-3" style="border-radius: 9px;">
                        <i class="fa fa-pen mr-1"></i> Edit Jurnal
                    </a>
                @endcan
                <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams(array_filter([
                    'kelas_id' => ($portalMode ?? '') === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS ? $jurnal->akademik_master_kelas_id : null,
                    'tanggal' => $jurnal->tanggal?->toDateString(),
                ]))) }}" class="btn btn-sm btn-light border font-weight-semibold px-3" style="border-radius: 9px;">
                    <i class="fa fa-arrow-left mr-1"></i> Kembali
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-7 mb-3">
                <div class="card border-0 shadow-sm" style="border-radius: 14px;">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="badge badge-dark">{{ $jurnal->tanggal_formatted }} ({{ $jurnal->hari_label }})</span>
                            <span class="badge badge-light border text-dark">{{ $jurnal->rentang_jam_label }} &bull; {{ $jurnal->jumlah_jp }} JP</span>
                            <span class="badge {{ $jurnal->status_kbm_badge_class }}">{{ $jurnal->status_kbm_label }}</span>
                        </div>

                        <h5 class="font-weight-bold text-dark mt-2 mb-3">{{ $jurnal->judul_tampil }}</h5>

                        <div class="row small mb-3">
                            <div class="col-sm-6 mb-2">
                                <div class="text-muted">Guru Pengajar Aktual</div>
                                <div class="font-weight-bold text-dark">{{ $jPengajar?->nama_gelar ?? ($jurnal->pengajar_nipy ?: '-') }}</div>
                            </div>
                            <div class="col-sm-6 mb-2">
                                <div class="text-muted">Guru Jadwal Asli</div>
                                <div class="font-weight-bold text-dark">{{ $jGuruJadwal?->nama_gelar ?? ($jurnal->guru_jadwal_nipy ?: '-') }}</div>
                            </div>
                        </div>

                        <div class="p-3 rounded mb-3" style="background: {{ $jurnal->is_guru_terlambat ? '#fef2f2' : '#ecfdf5' }}; border-left: 4px solid {{ $jurnal->is_guru_terlambat ? '#ef4444' : '#10b981' }};">
                            <div class="small font-weight-bold {{ $jurnal->is_guru_terlambat ? 'text-danger' : 'text-success' }}">
                                Status Kehadiran Guru: {{ $jurnal->keterlambatan_label }}
                            </div>
                            @if ($jurnal->is_guru_terlambat && filled($jurnal->keterangan_keterlambatan_guru))
                                <div class="small text-dark mt-1">
                                    Keterangan: {{ $jurnal->keterangan_keterlambatan_guru }}
                                </div>
                            @endif
                        </div>

                        <div class="mb-3">
                            <div class="small font-weight-bold text-muted text-uppercase mb-1">Ringkasan Materi / Aktivitas</div>
                            <div class="text-dark" style="font-size: 0.9rem; white-space: pre-line;">{{ $jurnal->ringkasan_materi }}</div>
                        </div>

                        @if (filled($jurnal->tugas_pr))
                            <div class="mb-3">
                                <div class="small font-weight-bold text-muted text-uppercase mb-1">Tugas / PR</div>
                                <div class="text-dark small" style="white-space: pre-line;">{{ $jurnal->tugas_pr }}</div>
                            </div>
                        @endif

                        @if (filled($jurnal->catatan_kbm))
                            <div class="mb-0">
                                <div class="small font-weight-bold text-muted text-uppercase mb-1">Catatan KBM</div>
                                <div class="text-dark small" style="white-space: pre-line;">{{ $jurnal->catatan_kbm }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-lg-5 mb-3">
                <div class="card border-0 shadow-sm mb-3" style="border-radius: 14px;">
                    <div class="card-header bg-white font-weight-bold">
                        <i class="fa fa-bullseye text-primary mr-1"></i> Tujuan Pembelajaran Terkait ({{ $jTps->count() }})
                    </div>
                    <div class="card-body">
                        @if ($jTps->isEmpty())
                            <div class="small text-muted">Tidak ada TP tertaut pada sesi ini.</div>
                        @else
                            <ul class="list-unstyled mb-0">
                                @foreach ($jTps as $tp)
                                    <li class="mb-2 pb-2" style="border-bottom: 1px dashed #e2e8f0;">
                                        <span class="badge badge-primary mr-1">{{ $tp->kode_tp }}</span>
                                        <span class="small text-dark">{{ $tp->tujuan_pembelajaran }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                <div class="card border-0 shadow-sm" style="border-radius: 14px;">
                    <div class="card-header bg-white font-weight-bold">
                        <i class="fa fa-user-check text-success mr-1"></i> Kondisi Khusus Siswa Saat Jam KBM ({{ $jPresensi->count() }})
                    </div>
                    <div class="card-body">
                        @if ($jPresensi->isEmpty())
                            <div class="small text-muted">
                                Tidak ada perubahan kehadiran khusus saat jam KBM ini (seluruh siswa mengikuti sesuai presensi harian).
                            </div>
                        @else
                            <div class="d-flex flex-column" style="gap: 0.5rem;">
                                @foreach ($jPresensi as $ps)
                                    @php
                                        $student = $ps->relationLoaded('anggotaKelas') && $ps->anggotaKelas?->relationLoaded('siswa')
                                            ? $ps->anggotaKelas->siswa
                                            : null;
                                    @endphp
                                    <div class="p-2 rounded border" style="background: #fcfcfd;">
                                        <div class="d-flex align-items-center justify-content-between gap-2">
                                            <strong class="small text-dark">{{ $student?->nama_lengkap ?? '-' }}</strong>
                                            <span class="badge {{ $ps->status_sesi_badge_class }}">{{ $ps->status_sesi_label }}</span>
                                        </div>
                                        @if (filled($ps->keterangan))
                                            <div class="small text-muted mt-1">{{ $ps->keterangan }}</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

