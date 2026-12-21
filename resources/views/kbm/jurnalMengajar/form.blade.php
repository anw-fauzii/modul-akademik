@extends('layouts.appui')

@section('title')
    <title>{{ $isEdit ? 'Edit' : 'Isi' }} Jurnal Mengajar KBM (SD) - PION</title>
@endsection

@pushOnce('css')
    <style>
        .jmf-wrap {
            margin: 0 auto;
        }

        .jmf-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 1.1rem;
        }

        .jmf-title {
            margin: 0;
            font-size: 1.18rem;
            font-weight: 800;
            color: #0f172a;
        }

        .jmf-sub {
            font-size: 0.78rem;
            color: #64748b;
            margin-top: 0.15rem;
        }

        .jmf-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 2px 10px -4px rgba(15, 23, 42, 0.05);
            margin-bottom: 1rem;
            overflow: hidden;
        }

        .jmf-card-head {
            padding: 0.85rem 1.15rem;
            border-bottom: 1px solid #f1f5f9;
            background: #fafbfc;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }

        .jmf-card-title {
            margin: 0;
            font-size: 0.9rem;
            font-weight: 800;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }

        .jmf-card-body {
            padding: 1.05rem 1.15rem;
        }

        .jmf-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.85rem;
        }

        @media (min-width: 768px) {
            .jmf-grid-2 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .jmf-grid-3 {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .jmf-grid-4 {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .jmf-label {
            display: block;
            font-size: 0.76rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 0.3rem;
        }

        .jmf-help {
            display: block;
            font-size: 0.7rem;
            color: #64748b;
            margin-top: 0.22rem;
        }

        .jmf-radio-group {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            margin-bottom: 0.85rem;
        }

        .jmf-radio-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.45rem 0.85rem;
            border-radius: 10px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
            margin: 0;
        }

        .jmf-radio-pill input {
            accent-color: #ea580c;
            width: 15px;
            height: 15px;
            margin: 0;
        }

        .jmf-tp-list {
            max-height: 220px;
            overflow-y: auto;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.55rem;
            background: #fcfcfd;
        }

        .jmf-tp-item {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            padding: 0.42rem 0.5rem;
            border-radius: 8px;
            cursor: pointer;
            margin-bottom: 0.25rem;
            transition: background 0.12s ease;
        }

        .jmf-tp-item:hover {
            background: #fff7ed;
        }

        .jmf-tp-item input {
            accent-color: #ea580c;
            margin-top: 0.2rem;
            flex-shrink: 0;
        }

        .jmf-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.22rem 0.65rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: #f1f5f9;
            color: #334155;
        }

        .jmf-pill-group {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
        }

        .jmf-student-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8rem;
        }

        .jmf-student-table th,
        .jmf-student-table td {
            padding: 0.55rem 0.65rem;
            border: 1px solid #e2e8f0;
            vertical-align: middle;
        }

        .jmf-student-table thead th {
            background: #f8fafc;
            font-size: 0.71rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #475569;
        }

        .jmf-student-row.is-locked {
            background: #f8fafc;
            opacity: 0.72;
        }

        .jmf-student-row.is-changed {
            background: #fffaf5;
        }

        .jmf-actions-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 0.6rem;
            margin-bottom: 1.5rem;
        }
    </style>
@endPushOnce

@section('content')
    @php
        $isEdit = (bool) ($isEdit ?? false);
        $routePrefix = $routePrefix ?? 'jurnal-mengajar';
        $portalMode = $portalMode ?? \App\Services\Kbm\JurnalMengajarService::PORTAL_ADMIN;
        $isAdminPortal = $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_ADMIN;
        $actionUrl = $isEdit
            ? route($routePrefix.'.update', $jurnal)
            : route($routePrefix.'.store');

        $curKelasId = (string) old('akademik_master_kelas_id', $selectedKelas?->id ?? '');
        $curDate = (string) old('tanggal', $selectedDateString ?? now()->toDateString());
        $curJamMulaiKe = (int) old('jam_mulai_ke', $jamMulaiKe ?? 1);
        $curJamSelesaiKe = (int) old('jam_selesai_ke', $jamSelesaiKe ?? $curJamMulaiKe);
        $curMapelId = (string) old('akademik_pelajaran_mata_pelajaran_id', $selectedMapelId ?? '');
        $curKegiatanLabel = (string) old('kegiatan_label', $defaultKegiatanLabel ?? '');
        $curStatusKbm = (string) old('status_kbm', $defaultStatusKbm ?? \App\Models\Admin\Kbm\JurnalMengajar::STATUS_TERLAKSANA);
        $curGuruJadwal = (string) old('guru_jadwal_nipy', $defaultGuruJadwalNipy ?? '');
        $curPengajar = (string) old('pengajar_nipy', $defaultPengajarNipy ?? '');
        $curIsTerlambat = (bool) old('is_guru_terlambat', $jurnal?->is_guru_terlambat ?? false);
        $curJamMasukGuru = (string) old('jam_masuk_guru', $jurnal?->jam_masuk_guru ? \App\Models\Admin\Pelajaran\JamPelajaran::formatTimeShort($jurnal->jam_masuk_guru) : '');
        if ($curJamMasukGuru === '-') {
            $curJamMasukGuru = '';
        }
        $curTelatMenit = (int) old('keterlambatan_guru_menit', $jurnal?->keterlambatan_guru_menit ?? 0);
        $curKetTelat = (string) old('keterangan_keterlambatan_guru', $jurnal?->keterangan_keterlambatan_guru ?? '');
        $curMateri = (string) old('ringkasan_materi', $jurnal?->ringkasan_materi ?? '');
        $curTugasPr = (string) old('tugas_pr', $jurnal?->tugas_pr ?? '');
        $curCatatan = (string) old('catatan_kbm', $jurnal?->catatan_kbm ?? '');
        $curTpIds = array_map('intval', (array) old('tujuan_pembelajaran_ids', $selectedTpIds ?? []));
        $oldPresensi = old('presensi_sesi', []);

        $attRows = $studentAttendance['rows'] ?? collect();
        $attSummary = $studentAttendance['summary'] ?? ['total' => 0, 'hadir_harian' => 0, 'tidak_hadir_harian' => 0, 'kejadian_sesi' => 0, 'efektif_kbm' => 0];
        $hasDailyPresensi = (bool) ($studentAttendance['hasDailyPresensi'] ?? false);
        $lockedRows = $attRows->where('daily_locked', true);
    @endphp

    <div class="jmf-wrap">
        <div class="jmf-header">
            <div>
                <h4 class="jmf-title">{{ $isEdit ? 'Edit Jurnal Mengajar KBM' : 'Isi Jurnal Mengajar KBM (SD)' }}</h4>
                <div class="jmf-sub">
                    {{ $selectedTa?->full_label ?? '-' }}
                    @if ($selectedKelas)
                        &bull; Kelas <strong style="color: #0f172a;">{{ $selectedKelas->nama_kelas }}</strong> (Tingkat {{ $selectedKelas->tingkatan_kelas }})
                    @endif
                </div>
            </div>

            <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams(array_filter([
                'kelas_id' => $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS ? $selectedKelas?->id : null,
                'tanggal' => $curDate,
            ]))) }}" class="btn btn-sm btn-light font-weight-bold" style="border-radius: 9px;">
                <i class="fa fa-arrow-left mr-1"></i> Kembali
            </a>
        </div>

        @if ($errors->any())
            <div class="p-3 mb-3 rounded" style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;">
                <div class="small font-weight-bold mb-1"><i class="fa fa-exclamation-triangle mr-1"></i> Periksa kembali isian berikut:</div>
                <ul class="mb-0 pl-4 small">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ $actionUrl }}" id="jurnalMengajarForm">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <input type="hidden" name="akademik_master_tahun_ajaran_id" value="{{ $selectedTa?->id }}">
            <input type="hidden" name="akademik_pelajaran_jadwal_pelajaran_id"
                value="{{ old('akademik_pelajaran_jadwal_pelajaran_id', $jurnal?->akademik_pelajaran_jadwal_pelajaran_id ?? $jadwalSlot?->id) }}">

            <!-- CARD 1: IDENTITAS SESI & WAKTU -->
            <div class="jmf-card">
                <div class="jmf-card-head">
                    <h2 class="jmf-card-title">
                        <i class="fa fa-clock" style="color: #ea580c;"></i> Identitas Sesi &amp; Jam Mengajar
                    </h2>
                    <span class="jmf-pill" id="jmfJpPreview">
                        {{ max(1, ($curJamSelesaiKe - $curJamMulaiKe) + 1) }} JP
                    </span>
                </div>
                <div class="jmf-card-body">
                    <div class="jmf-grid jmf-grid-3 mb-3">
                        <div>
                            <label class="jmf-label" for="jmf_kelas">Kelas SD</label>
                            <select name="akademik_master_kelas_id" id="jmf_kelas"
                                class="form-control form-control-sm" {{ $isEdit ? 'disabled' : '' }} required>
                                @foreach ($kelasOptions as $kOpt)
                                    <option value="{{ $kOpt->id }}"
                                        data-sqid="{{ $kOpt->sqid }}"
                                        data-tingkat="{{ $kOpt->tingkatan_kelas }}"
                                        @selected($curKelasId === (string) $kOpt->id)>
                                        {{ $kOpt->nama_kelas }} (Tingkat {{ $kOpt->tingkatan_kelas }})
                                    </option>
                                @endforeach
                            </select>
                            @if ($isEdit)
                                <input type="hidden" name="akademik_master_kelas_id" value="{{ $curKelasId }}">
                            @else
                                <span class="jmf-help">Mengubah kelas memuat daftar siswa &amp; presensi harian kelas tersebut.</span>
                            @endif
                        </div>

                        <div>
                            <label class="jmf-label" for="jmf_tanggal">Tanggal KBM</label>
                            <input type="date" name="tanggal" id="jmf_tanggal" class="form-control form-control-sm"
                                value="{{ $curDate }}" required>
                        </div>

                        <div>
                            <label class="jmf-label" for="jmf_status">Status Pelaksanaan KBM</label>
                            <select name="status_kbm" id="jmf_status" class="form-control form-control-sm" required>
                                @foreach ($statusOptions as $stKey => $stLabel)
                                    <option value="{{ $stKey }}" @selected($curStatusKbm === $stKey)>{{ $stLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="jmf-grid jmf-grid-3 mb-3">
                        <div>
                            <label class="jmf-label" for="jmf_jam_mulai">Jam Ke (Mulai)</label>
                            <select name="jam_mulai_ke" id="jmf_jam_mulai" class="form-control form-control-sm" required>
                                @forelse ($jamSlots as $js)
                                    <option value="{{ $js->jam_ke }}"
                                        data-start="{{ \App\Models\Admin\Pelajaran\JamPelajaran::formatTimeShort($js->jam_mulai) }}"
                                        @selected($curJamMulaiKe === (int) $js->jam_ke)>
                                        Jam ke-{{ $js->jam_ke }} ({{ $js->rentang_waktu }})
                                    </option>
                                @empty
                                    @for ($j = 1; $j <= 14; $j++)
                                        <option value="{{ $j }}" data-start="" @selected($curJamMulaiKe === $j)>Jam ke-{{ $j }}</option>
                                    @endfor
                                @endforelse
                            </select>
                        </div>

                        <div>
                            <label class="jmf-label" for="jmf_jam_selesai">Jam Ke (Selesai)</label>
                            <select name="jam_selesai_ke" id="jmf_jam_selesai" class="form-control form-control-sm" required>
                                @forelse ($jamSlots as $js)
                                    <option value="{{ $js->jam_ke }}" @selected($curJamSelesaiKe === (int) $js->jam_ke)>
                                        Jam ke-{{ $js->jam_ke }} ({{ $js->rentang_waktu }})
                                    </option>
                                @empty
                                    @for ($j = 1; $j <= 14; $j++)
                                        <option value="{{ $j }}" @selected($curJamSelesaiKe === $j)>Jam ke-{{ $j }}</option>
                                    @endfor
                                @endforelse
                            </select>
                        </div>

                        <div>
                            <label class="jmf-label" for="jmf_mapel">Mata Pelajaran (SD)</label>
                            <select name="akademik_pelajaran_mata_pelajaran_id" id="jmf_mapel" class="form-control form-control-sm">
                                <option value="">Non-Mapel / Kegiatan Khusus</option>
                                @foreach ($mapelOptions as $mpOpt)
                                    <option value="{{ $mpOpt->id }}" @selected($curMapelId === (string) $mpOpt->id)>
                                        {{ $mpOpt->nama_mata_pelajaran }} ({{ $mpOpt->singkatan }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="jmf-grid jmf-grid-2">
                        <div id="jmfKegiatanGroup" style="{{ $curMapelId === '' ? '' : 'display: none;' }}">
                            <label class="jmf-label" for="jmf_kegiatan">Nama Kegiatan Non-Mapel</label>
                            <input type="text" name="kegiatan_label" id="jmf_kegiatan" class="form-control form-control-sm"
                                placeholder="Misal: Pembiasaan Pagi, Penguatan Literasi" value="{{ $curKegiatanLabel }}">
                        </div>

                        <div id="jmfGuruJadwalGroup" style="{{ ($curStatusKbm === \App\Models\Admin\Kbm\JurnalMengajar::STATUS_INVAL || $isAdminPortal) ? '' : 'display: none;' }}">
                            <label class="jmf-label" for="jmf_guru_jadwal">Guru Jadwal Asli (Yang Digantikan)</label>
                            <select name="guru_jadwal_nipy" id="jmf_guru_jadwal" class="form-control form-control-sm">
                                <option value="">-- Opsional / Sesuai Jadwal --</option>
                                @foreach ($guruOptions as $gOpt)
                                    <option value="{{ $gOpt->nipy }}" @selected($curGuruJadwal === (string) $gOpt->nipy)>
                                        {{ $gOpt->nama_gelar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="jmf-label" for="jmf_pengajar">
                                <span id="jmfPengajarLabel">{{ $curStatusKbm === \App\Models\Admin\Kbm\JurnalMengajar::STATUS_INVAL ? 'Guru Pengganti (Inval) yang Mengajar' : 'Guru Pengajar / Pengisi Jurnal' }}</span>
                            </label>
                            <select name="pengajar_nipy" id="jmf_pengajar" class="form-control form-control-sm">
                                <option value="">-- Pilih Guru --</option>
                                @foreach ($guruOptions as $gOpt)
                                    <option value="{{ $gOpt->nipy }}" @selected($curPengajar === (string) $gOpt->nipy)>
                                        {{ $gOpt->nama_gelar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CARD 2: KETERLAMBATAN KHUSUS GURU -->
            <div class="jmf-card">
                <div class="jmf-card-head">
                    <h2 class="jmf-card-title">
                        <i class="fa fa-user-clock text-danger"></i> Keterlambatan Guru Masuk Kelas
                    </h2>
                    <span style="font-size: 0.74rem; color: #64748b;">Khusus untuk guru (opsional bila ada keterlambatan)</span>
                </div>
                <div class="jmf-card-body">
                    <div class="jmf-radio-group">
                        <label class="jmf-radio-pill" for="jmf_telat_0" style="color: #047857;">
                            <input type="radio" id="jmf_telat_0" name="is_guru_terlambat" value="0"
                                class="js-jmf-telat-radio" @checked(! $curIsTerlambat)>
                            <span>Tepat Waktu</span>
                        </label>
                        <label class="jmf-radio-pill" for="jmf_telat_1" style="color: #dc2626;">
                            <input type="radio" id="jmf_telat_1" name="is_guru_terlambat" value="1"
                                class="js-jmf-telat-radio" @checked($curIsTerlambat)>
                            <span>Guru Terlambat Masuk Kelas</span>
                        </label>
                    </div>

                    <div class="jmf-grid jmf-grid-3" id="jmfTelatDetail" style="{{ $curIsTerlambat ? '' : 'display: none;' }}">
                        <div>
                            <label class="jmf-label" for="jmf_jam_masuk_guru">Jam Masuk Aktual Guru</label>
                            <input type="time" name="jam_masuk_guru" id="jmf_jam_masuk_guru"
                                class="form-control form-control-sm" value="{{ $curJamMasukGuru }}">
                            <span class="jmf-help">Menit terlambat dihitung otomatis dari jam mulai.</span>
                        </div>
                        <div>
                            <label class="jmf-label" for="jmf_telat_menit">Durasi Terlambat (Menit)</label>
                            <input type="number" name="keterlambatan_guru_menit" id="jmf_telat_menit"
                                class="form-control form-control-sm" min="0" max="480" value="{{ $curTelatMenit }}">
                        </div>
                        <div>
                            <label class="jmf-label" for="jmf_ket_telat">Keterangan Keterlambatan (jika ada)</label>
                            <input type="text" name="keterangan_keterlambatan_guru" id="jmf_ket_telat"
                                class="form-control form-control-sm" maxlength="500"
                                placeholder="Misal: Mengurus siswa di ruang piket terlebih dahulu"
                                value="{{ $curKetTelat }}">
                        </div>
                    </div>
                </div>
            </div>

            <!-- CARD 3: TUJUAN PEMBELAJARAN & MATERI -->
            <div class="jmf-card">
                <div class="jmf-card-head">
                    <h2 class="jmf-card-title">
                        <i class="fa fa-bullseye" style="color: #2563eb;"></i> Materi &amp; Tujuan Pembelajaran (TP)
                    </h2>
                </div>
                <div class="jmf-card-body">
                    <div class="mb-3">
                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.45rem;">
                            <label class="jmf-label" style="margin: 0;">Pilih Tujuan Pembelajaran yang Dibahas (Opsional)</label>
                            <input type="text" id="jmfTpSearch" class="form-control form-control-sm" style="max-width: 240px;"
                                placeholder="Cari kode / kalimat TP...">
                        </div>

                        <div class="jmf-tp-list" id="jmfTpContainer">
                            @foreach ($tpOptions as $tp)
                                <label class="jmf-tp-item"
                                    data-tp-mapel="{{ $tp->akademik_pelajaran_mata_pelajaran_id }}"
                                    data-tp-tingkat="{{ $tp->tingkatan_kelas }}"
                                    data-tp-text="{{ mb_strtolower($tp->kode_tp.' '.$tp->lingkup_materi.' '.$tp->tujuan_pembelajaran) }}">
                                    <input type="checkbox" name="tujuan_pembelajaran_ids[]" value="{{ $tp->id }}"
                                        @checked(in_array((int) $tp->id, $curTpIds, true))>
                                    <div style="font-size: 0.78rem; line-height: 1.4;">
                                        <strong style="color: #2563eb;">{{ $tp->kode_tp }}</strong>
                                        @if (filled($tp->lingkup_materi))
                                            <span style="color: #64748b;">&bull; {{ $tp->lingkup_materi }}</span>
                                        @endif
                                        <div style="color: #0f172a;">{{ $tp->tujuan_pembelajaran }}</div>
                                    </div>
                                </label>
                            @endforeach
                            <div id="jmfTpEmpty" class="text-center small py-3" style="color: #64748b; display: none;">
                                Tidak ada Tujuan Pembelajaran aktif yang cocok dengan mapel &amp; tingkat kelas ini.
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="jmf-label" for="jmf_materi">
                            Ringkasan Materi / Aktivitas Pembelajaran <span class="text-danger">*</span>
                        </label>
                        <textarea name="ringkasan_materi" id="jmf_materi" rows="3" class="form-control form-control-sm"
                            placeholder="Tuliskan pokok bahasan / kegiatan kelas pada jam pelajaran ini..." required>{{ $curMateri }}</textarea>
                    </div>

                    <div class="jmf-grid jmf-grid-2">
                        <div>
                            <label class="jmf-label" for="jmf_tugas">Tugas / PR (Opsional)</label>
                            <textarea name="tugas_pr" id="jmf_tugas" rows="2" class="form-control form-control-sm"
                                placeholder="Misal: Latihan halaman 45 dikumpulkan pertemuan berikutnya">{{ $curTugasPr }}</textarea>
                        </div>
                        <div>
                            <label class="jmf-label" for="jmf_catatan">Catatan Kelas / Tindak Lanjut (Opsional)</label>
                            <textarea name="catatan_kbm" id="jmf_catatan" rows="2" class="form-control form-control-sm"
                                placeholder="Catatan dinamika kelas atau hal yang perlu dilanjutkan...">{{ $curCatatan }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CARD 4: PRESENSI PELAJARAN KBM (DELTA DARI PRESENSI HARIAN) -->
            <div class="jmf-card">
                <div class="jmf-card-head">
                    <div>
                        <h2 class="jmf-card-title">
                            <i class="fa fa-user-check" style="color: #059669;"></i> Kehadiran Siswa Saat Jam KBM
                        </h2>
                        <div style="font-size: 0.74rem; color: #64748b; margin-top: 0.12rem;">
                            Menarik presensi harian secara otomatis. Cukup ubah siswa yang <strong>Izin Pulang</strong>, <strong>Sakit saat jam pelajaran</strong>, <strong>Dispensasi</strong>, atau <strong>Alpa sesi</strong>.
                        </div>
                    </div>
                    <div class="jmf-pill-group">
                        <span class="jmf-pill">Total: {{ $attSummary['total'] }}</span>
                        <span class="jmf-pill" style="background: #ecfdf5; color: #047857;">Hadir Harian: {{ $attSummary['hadir_harian'] }}</span>
                        <span class="jmf-pill" style="background: #fff7ed; color: #c2410c;">
                            Kejadian Sesi: <span id="jmfKejadianCount">{{ $attSummary['kejadian_sesi'] }}</span>
                        </span>
                        <span class="jmf-pill" style="background: #eff6ff; color: #1d4ed8;">
                            Efektif Ikut KBM: <span id="jmfEfektifCount">{{ $attSummary['efektif_kbm'] }}</span>
                        </span>
                    </div>
                </div>

                <div class="jmf-card-body">
                    @if (! $hasDailyPresensi)
                        <div class="p-2 mb-3 rounded small" style="background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af;">
                            <i class="fa fa-info-circle mr-1"></i>
                            Presensi harian tanggal <strong>{{ \Carbon\Carbon::parse($curDate)->format('d/m/Y') }}</strong> belum diisi oleh Wali Kelas/Admin. Siswa sementara dianggap masuk kecuali Anda tandai di bawah.
                        </div>
                    @endif

                    @if ($lockedRows->isNotEmpty())
                        <div class="mb-3 p-3 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                            <div class="small font-weight-bold mb-2" style="color: #475569;">
                                Tidak Hadir dari Presensi Harian ({{ $lockedRows->count() }} siswa — tidak perlu diabsen ulang):
                            </div>
                            <div class="jmf-pill-group">
                                @foreach ($lockedRows as $lRow)
                                    <span class="badge badge-secondary" style="font-size: 0.71rem;">
                                        {{ $lRow['nama_lengkap'] }} ({{ $lRow['daily_status_label'] }})
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.65rem; margin-bottom: 0.75rem;">
                        <input type="text" id="jmfStudentSearch" class="form-control form-control-sm" style="max-width: 260px;"
                            placeholder="Cari nama / NIS siswa...">
                        <label style="display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.76rem; font-weight: 600; color: #334155; cursor: pointer; margin: 0;">
                            <input type="checkbox" id="jmfOnlyChanged" style="accent-color: #ea580c; width: 14px; height: 14px;">
                            <span>Tampilkan hanya yang berubah / ada catatan sesi sebelumnya</span>
                        </label>
                    </div>

                    @if ($attRows->isEmpty())
                        <div class="text-center small py-3" style="color: #64748b;">
                            Belum ada siswa terdaftar di kelas ini.
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="jmf-student-table">
                                <thead>
                                    <tr>
                                        <th style="width: 40px; text-align: center;">#</th>
                                        <th>Siswa</th>
                                        <th style="width: 170px;">Presensi Harian</th>
                                        <th style="width: 230px;">Kondisi Saat Jam KBM Ini</th>
                                        <th>Keterangan Sesi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($attRows as $sRow)
                                        @php
                                            $aId = $sRow['anggota_id'];
                                            $rowStatus = (string) ($oldPresensi[$aId]['status_sesi'] ?? $sRow['selected_status_sesi'] ?? '');
                                            $rowKet = (string) ($oldPresensi[$aId]['keterangan'] ?? $sRow['selected_keterangan'] ?? '');
                                            $hasPrior = ! empty($sRow['prior_events']);
                                        @endphp
                                        <tr class="jmf-student-row {{ $sRow['daily_locked'] ? 'is-locked' : '' }} {{ $rowStatus !== '' ? 'is-changed' : '' }}"
                                            data-student-search="{{ mb_strtolower($sRow['nama_lengkap'].' '.$sRow['nis']) }}"
                                            data-has-prior="{{ $hasPrior ? '1' : '0' }}"
                                            data-daily-locked="{{ $sRow['daily_locked'] ? '1' : '0' }}">
                                            <td style="text-align: center;">{{ $loop->iteration }}</td>
                                            <td>
                                                <div style="font-weight: 700; color: #0f172a;">{{ $sRow['nama_lengkap'] }}</div>
                                                <div style="font-size: 0.7rem; color: #64748b;">NIS: {{ $sRow['nis'] }}</div>
                                                @if ($hasPrior)
                                                    @foreach ($sRow['prior_events'] as $pe)
                                                        <div class="badge badge-info mt-1" style="font-size: 0.66rem;">
                                                            <i class="fa fa-history"></i>
                                                            {{ $pe['jam_label'] }}: {{ $pe['status_label'] }}
                                                            @if ($pe['keterangan'] !== '')
                                                                ({{ $pe['keterangan'] }})
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                @endif
                                            </td>
                                            <td>
                                                @if ($sRow['daily_locked'])
                                                    <span class="badge badge-danger">{{ $sRow['daily_status_label'] }} (Harian)</span>
                                                @elseif ($sRow['daily_status'] === 'terlambat')
                                                    <span class="badge badge-warning">
                                                        Terlambat {{ $sRow['daily_terlambat_menit'] > 0 ? $sRow['daily_terlambat_menit'].'m' : '' }}
                                                    </span>
                                                @elseif ($sRow['daily_status'] === 'hadir')
                                                    <span class="badge badge-success">Hadir Harian</span>
                                                @else
                                                    <span class="jmf-pill">Belum Diabsen</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($sRow['daily_locked'])
                                                    <span style="color: #64748b; font-size: 0.75rem;">Otomatis tidak hadir</span>
                                                @else
                                                    <select name="presensi_sesi[{{ $aId }}][status_sesi]"
                                                        class="form-control form-control-sm js-jmf-sesi-select">
                                                        <option value="">Mengikuti KBM (Sesuai Harian)</option>
                                                        @foreach ($presensiSesiOptions as $psKey => $psLabel)
                                                            <option value="{{ $psKey }}" @selected($rowStatus === $psKey)>
                                                                {{ $psLabel }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($sRow['daily_locked'])
                                                    <span style="color: #94a3b8;">&mdash;</span>
                                                @else
                                                    <input type="text" name="presensi_sesi[{{ $aId }}][keterangan]"
                                                        class="form-control form-control-sm js-jmf-sesi-ket"
                                                        maxlength="255"
                                                        placeholder="Misal: Izin pulang dijemput pkl 10.15"
                                                        value="{{ $rowKet }}">
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="jmf-actions-bar">
                <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams(array_filter([
                    'kelas_id' => $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS ? $selectedKelas?->id : null,
                    'tanggal' => $curDate,
                ]))) }}" class="btn btn-light font-weight-bold px-4" style="border-radius: 10px;">
                    Batal
                </a>
                <button type="submit" class="btn text-white font-weight-bold px-4 shadow-sm"
                    style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%); border-radius: 10px;">
                    <i class="fa fa-save mr-1"></i> {{ $isEdit ? 'Simpan Perubahan Jurnal' : 'Simpan Jurnal Mengajar' }}
                </button>
            </div>
        </form>
    </div>
@endsection

@push('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const isEdit = @json($isEdit);
            const createBaseUrl = @json(route($routePrefix.'.create'));
            const hadirHarianBase = @json((int) ($attSummary['hadir_harian'] ?? 0));

            const kelasSelect = document.getElementById('jmf_kelas');
            const tanggalInput = document.getElementById('jmf_tanggal');
            const statusSelect = document.getElementById('jmf_status');
            const jamMulaiSelect = document.getElementById('jmf_jam_mulai');
            const jamSelesaiSelect = document.getElementById('jmf_jam_selesai');
            const jpPreview = document.getElementById('jmfJpPreview');
            const mapelSelect = document.getElementById('jmf_mapel');
            const kegiatanGroup = document.getElementById('jmfKegiatanGroup');
            const guruJadwalGroup = document.getElementById('jmfGuruJadwalGroup');
            const pengajarLabel = document.getElementById('jmfPengajarLabel');
            const telatRadios = document.querySelectorAll('.js-jmf-telat-radio');
            const telatDetail = document.getElementById('jmfTelatDetail');
            const jamMasukGuruInput = document.getElementById('jmf_jam_masuk_guru');
            const telatMenitInput = document.getElementById('jmf_telat_menit');
            const tpSearch = document.getElementById('jmfTpSearch');
            const tpItems = document.querySelectorAll('.jmf-tp-item');
            const tpEmpty = document.getElementById('jmfTpEmpty');
            const studentSearch = document.getElementById('jmfStudentSearch');
            const onlyChangedCheckbox = document.getElementById('jmfOnlyChanged');
            const studentRows = document.querySelectorAll('.jmf-student-row');
            const kejadianCountEl = document.getElementById('jmfKejadianCount');
            const efektifCountEl = document.getElementById('jmfEfektifCount');

            if (!isEdit && kelasSelect && tanggalInput) {
                function reloadCreateContext() {
                    const selectedOption = kelasSelect.options[kelasSelect.selectedIndex];
                    const kelasSqid = selectedOption ? selectedOption.getAttribute('data-sqid') : '';
                    const params = new URLSearchParams();
                    if (kelasSqid) {
                        params.set('kelas_id', kelasSqid);
                    }
                    if (tanggalInput.value) {
                        params.set('tanggal', tanggalInput.value);
                    }
                    if (statusSelect && statusSelect.value === 'inval') {
                        params.set('mode', 'inval');
                    }
                    window.location.href = createBaseUrl + '?' + params.toString();
                }

                kelasSelect.addEventListener('change', reloadCreateContext);
                tanggalInput.addEventListener('change', reloadCreateContext);
            }

            function syncJpPreview() {
                if (!jamMulaiSelect || !jamSelesaiSelect || !jpPreview) {
                    return;
                }
                const start = parseInt(jamMulaiSelect.value || '1', 10);
                let end = parseInt(jamSelesaiSelect.value || String(start), 10);
                if (end < start) {
                    jamSelesaiSelect.value = String(start);
                    end = start;
                }
                const count = Math.max(1, (end - start) + 1);
                jpPreview.textContent = count + ' JP';
            }

            function syncDelayMinutesFromTime() {
                if (!jamMulaiSelect || !jamMasukGuruInput || !telatMenitInput || !jamMasukGuruInput.value) {
                    return;
                }
                const opt = jamMulaiSelect.options[jamMulaiSelect.selectedIndex];
                const startStr = opt ? opt.getAttribute('data-start') : '';
                if (!startStr || !/^\d{2}:\d{2}$/.test(startStr)) {
                    return;
                }
                const [sh, sm] = startStr.split(':').map(Number);
                const [ah, am] = jamMasukGuruInput.value.split(':').map(Number);
                if (Number.isFinite(sh) && Number.isFinite(sm) && Number.isFinite(ah) && Number.isFinite(am)) {
                    const diff = ((ah * 60) + am) - ((sh * 60) + sm);
                    telatMenitInput.value = String(Math.max(0, diff));
                }
            }

            function syncMapelAndStatusFields() {
                if (kegiatanGroup && mapelSelect) {
                    kegiatanGroup.style.display = mapelSelect.value === '' ? '' : 'none';
                }
                if (guruJadwalGroup && statusSelect && pengajarLabel) {
                    const isInval = statusSelect.value === 'inval';
                    const isAdminMode = @json($isAdminPortal);
                    guruJadwalGroup.style.display = (isInval || isAdminMode) ? '' : 'none';
                    pengajarLabel.textContent = isInval
                        ? 'Guru Pengganti (Inval) yang Mengajar'
                        : 'Guru Pengajar / Pengisi Jurnal';
                }
                filterTpItems();
            }

            function syncTelatVisibility() {
                if (!telatDetail) {
                    return;
                }
                const checked = document.querySelector('.js-jmf-telat-radio:checked');
                telatDetail.style.display = (checked && checked.value === '1') ? '' : 'none';
            }

            function filterTpItems() {
                const selectedOpt = kelasSelect ? kelasSelect.options[kelasSelect.selectedIndex] : null;
                const activeTingkat = selectedOpt ? (selectedOpt.getAttribute('data-tingkat') || '') : '';
                const activeMapel = mapelSelect ? mapelSelect.value : '';
                const needle = tpSearch ? tpSearch.value.trim().toLowerCase() : '';
                let visible = 0;

                tpItems.forEach(function (item) {
                    const tpMapel = item.getAttribute('data-tp-mapel') || '';
                    const tpTingkat = item.getAttribute('data-tp-tingkat') || '';
                    const tpText = item.getAttribute('data-tp-text') || '';

                    const matchMapel = activeMapel === '' || tpMapel === activeMapel;
                    const matchTingkat = activeTingkat === '' || tpTingkat === activeTingkat;
                    const matchNeedle = needle === '' || tpText.includes(needle);
                    const show = matchMapel && matchTingkat && matchNeedle;

                    item.style.display = show ? '' : 'none';
                    if (show) {
                        visible++;
                    }
                });

                if (tpEmpty) {
                    tpEmpty.style.display = visible === 0 ? '' : 'none';
                }
            }

            function filterAndCountStudents() {
                const needle = studentSearch ? studentSearch.value.trim().toLowerCase() : '';
                const onlyChanged = onlyChangedCheckbox ? onlyChangedCheckbox.checked : false;
                let changedCount = 0;

                studentRows.forEach(function (row) {
                    const isLocked = row.getAttribute('data-daily-locked') === '1';
                    const hasPrior = row.getAttribute('data-has-prior') === '1';
                    const select = row.querySelector('.js-jmf-sesi-select');
                    const isChanged = !isLocked && select && select.value !== '';

                    row.classList.toggle('is-changed', Boolean(isChanged));
                    if (isChanged) {
                        changedCount++;
                    }

                    const text = row.getAttribute('data-student-search') || '';
                    const matchSearch = needle === '' || text.includes(needle);
                    const matchFilter = !onlyChanged || isChanged || hasPrior;

                    row.style.display = (matchSearch && matchFilter) ? '' : 'none';
                });

                if (kejadianCountEl) {
                    kejadianCountEl.textContent = String(changedCount);
                }
                if (efektifCountEl) {
                    efektifCountEl.textContent = String(Math.max(0, hadirHarianBase - changedCount));
                }
            }

            jamMulaiSelect?.addEventListener('change', function () {
                syncJpPreview();
                syncDelayMinutesFromTime();
            });
            jamSelesaiSelect?.addEventListener('change', syncJpPreview);
            jamMasukGuruInput?.addEventListener('change', syncDelayMinutesFromTime);
            mapelSelect?.addEventListener('change', syncMapelAndStatusFields);
            statusSelect?.addEventListener('change', syncMapelAndStatusFields);
            telatRadios.forEach(function (radio) {
                radio.addEventListener('change', syncTelatVisibility);
            });
            tpSearch?.addEventListener('input', filterTpItems);
            studentSearch?.addEventListener('input', filterAndCountStudents);
            onlyChangedCheckbox?.addEventListener('change', filterAndCountStudents);
            document.querySelectorAll('.js-jmf-sesi-select').forEach(function (sel) {
                sel.addEventListener('change', filterAndCountStudents);
            });

            syncJpPreview();
            syncMapelAndStatusFields();
            syncTelatVisibility();
            filterAndCountStudents();
        });
    </script>
@endpush
