@extends('layouts.appui')

@section('title')
    <title>Detail Jurnal Mengajar KBM - PION</title>
@endsection

@pushOnce('css')
    <style>
        .jms-wrap {
            margin: 0 auto;
        }

        .jms-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 1.1rem;
        }

        .jms-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 1rem;
        }

        @media (min-width: 992px) {
            .jms-grid {
                grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
            }
        }

        .jms-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 2px 10px -4px rgba(15, 23, 42, 0.05);
            margin-bottom: 1rem;
            overflow: hidden;
        }

        .jms-card-head {
            padding: 0.85rem 1.15rem;
            border-bottom: 1px solid #f1f5f9;
            background: #fafbfc;
            font-size: 0.86rem;
            font-weight: 800;
            color: #0f172a;
        }

        .jms-card-body {
            padding: 1.05rem 1.15rem;
        }

        .jms-meta-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            margin-bottom: 0.75rem;
        }

        .jms-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.58rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .jms-teacher-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.75rem;
            margin-bottom: 0.9rem;
        }

        @media (min-width: 576px) {
            .jms-teacher-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
@endPushOnce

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

    <div class="jms-wrap">
        <div class="jms-header">
            <div>
                <h4 style="margin: 0; font-weight: 800; color: #0f172a; font-size: 1.2rem;">Detail Jurnal Mengajar KBM</h4>
                <div style="font-size: 0.78rem; color: #64748b; margin-top: 0.15rem;">
                    {{ $jTahun?->full_label ?? '-' }} &bull; Kelas <strong style="color: #0f172a;">{{ $jKelas?->nama_kelas ?? '-' }}</strong>
                </div>
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 0.45rem;">
                @can('update', $jurnal)
                    <a href="{{ route($routePrefix.'.edit', $jurnal) }}"
                        class="btn btn-sm btn-warning font-weight-bold px-3" style="border-radius: 9px;">
                        <i class="fa fa-pen mr-1"></i> Edit Jurnal
                    </a>
                @endcan
                <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams(array_filter([
                    'kelas_id' => ($portalMode ?? '') === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS ? $jurnal->akademik_master_kelas_id : null,
                    'tanggal' => $jurnal->tanggal?->toDateString(),
                ]))) }}" class="btn btn-sm btn-light font-weight-bold px-3" style="border-radius: 9px;">
                    <i class="fa fa-arrow-left mr-1"></i> Kembali
                </a>
            </div>
        </div>

        <div class="jms-grid">
            <div>
                <div class="jms-card">
                    <div class="jms-card-body">
                        <div class="jms-meta-row">
                            <span class="badge badge-dark">{{ $jurnal->tanggal_formatted }} ({{ $jurnal->hari_label }})</span>
                            <span class="jms-pill">{{ $jurnal->rentang_jam_label }} &bull; {{ $jurnal->jumlah_jp }} JP</span>
                            <span class="badge {{ $jurnal->status_kbm_badge_class }}">{{ $jurnal->status_kbm_label }}</span>
                        </div>

                        <h5 style="font-weight: 800; color: #0f172a; font-size: 1.05rem; margin: 0.25rem 0 0.85rem;">
                            {{ $jurnal->judul_tampil }}
                        </h5>

                        <div class="jms-teacher-grid" style="font-size: 0.82rem;">
                            <div>
                                <div style="color: #64748b; font-size: 0.72rem;">Guru Pengajar Aktual</div>
                                <div style="font-weight: 700; color: #0f172a;">{{ $jPengajar?->nama_gelar ?? ($jurnal->pengajar_nipy ?: '-') }}</div>
                            </div>
                            <div>
                                <div style="color: #64748b; font-size: 0.72rem;">Guru Jadwal Asli</div>
                                <div style="font-weight: 700; color: #0f172a;">{{ $jGuruJadwal?->nama_gelar ?? ($jurnal->guru_jadwal_nipy ?: '-') }}</div>
                            </div>
                        </div>

                        <div class="p-3 rounded mb-3"
                            style="background: {{ $jurnal->is_guru_terlambat ? '#fef2f2' : '#ecfdf5' }}; border-left: 4px solid {{ $jurnal->is_guru_terlambat ? '#ef4444' : '#10b981' }};">
                            <div style="font-size: 0.8rem; font-weight: 700; color: {{ $jurnal->is_guru_terlambat ? '#dc2626' : '#047857' }};">
                                Status Kehadiran Guru: {{ $jurnal->keterlambatan_label }}
                            </div>
                            @if ($jurnal->is_guru_terlambat && filled($jurnal->keterangan_keterlambatan_guru))
                                <div style="font-size: 0.8rem; color: #334155; margin-top: 0.3rem;">
                                    Keterangan: {{ $jurnal->keterangan_keterlambatan_guru }}
                                </div>
                            @endif
                        </div>

                        <div class="mb-3">
                            <div style="font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; margin-bottom: 0.25rem;">
                                Ringkasan Materi / Aktivitas
                            </div>
                            <div style="font-size: 0.88rem; color: #0f172a; line-height: 1.55; white-space: pre-line;">{{ $jurnal->ringkasan_materi }}</div>
                        </div>

                        @if (filled($jurnal->tugas_pr))
                            <div class="mb-3">
                                <div style="font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; margin-bottom: 0.25rem;">
                                    Tugas / PR
                                </div>
                                <div style="font-size: 0.84rem; color: #334155; white-space: pre-line;">{{ $jurnal->tugas_pr }}</div>
                            </div>
                        @endif

                        @if (filled($jurnal->catatan_kbm))
                            <div>
                                <div style="font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; margin-bottom: 0.25rem;">
                                    Catatan KBM
                                </div>
                                <div style="font-size: 0.84rem; color: #334155; white-space: pre-line;">{{ $jurnal->catatan_kbm }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div>
                <div class="jms-card">
                    <div class="jms-card-head">
                        <i class="fa fa-bullseye mr-1" style="color: #2563eb;"></i> Tujuan Pembelajaran Terkait ({{ $jTps->count() }})
                    </div>
                    <div class="jms-card-body">
                        @if ($jTps->isEmpty())
                            <div style="font-size: 0.8rem; color: #64748b;">Tidak ada TP tertaut pada sesi ini.</div>
                        @else
                            <div style="display: flex; flex-direction: column; gap: 0.55rem;">
                                @foreach ($jTps as $tp)
                                    <div style="padding-bottom: 0.5rem; border-bottom: 1px dashed #e2e8f0; font-size: 0.8rem;">
                                        <span class="badge badge-primary mr-1">{{ $tp->kode_tp }}</span>
                                        <span style="color: #0f172a;">{{ $tp->tujuan_pembelajaran }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <div class="jms-card">
                    <div class="jms-card-head">
                        <i class="fa fa-user-check mr-1" style="color: #059669;"></i> Kondisi Khusus Siswa Saat Jam KBM ({{ $jPresensi->count() }})
                    </div>
                    <div class="jms-card-body">
                        @if ($jPresensi->isEmpty())
                            <div style="font-size: 0.8rem; color: #64748b;">
                                Tidak ada perubahan kehadiran khusus saat jam KBM ini (seluruh siswa mengikuti sesuai presensi harian).
                            </div>
                        @else
                            <div style="display: flex; flex-direction: column; gap: 0.55rem;">
                                @foreach ($jPresensi as $ps)
                                    @php
                                        $student = $ps->relationLoaded('anggotaKelas') && $ps->anggotaKelas?->relationLoaded('siswa')
                                            ? $ps->anggotaKelas->siswa
                                            : null;
                                    @endphp
                                    <div class="p-2 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                            <strong style="font-size: 0.82rem; color: #0f172a;">{{ $student?->nama_lengkap ?? '-' }}</strong>
                                            <span class="badge {{ $ps->status_sesi_badge_class }}">{{ $ps->status_sesi_label }}</span>
                                        </div>
                                        @if (filled($ps->keterangan))
                                            <div style="font-size: 0.76rem; color: #64748b; margin-top: 0.25rem;">{{ $ps->keterangan }}</div>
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
