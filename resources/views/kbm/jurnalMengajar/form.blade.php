@extends('layouts.app')

@section('title', ($isEdit ? 'Edit' : 'Isi').' Jurnal Mengajar KBM (SD)')

@section('content')
    @push('css')
        <style>
            .jmf-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 14px;
                box-shadow: 0 2px 10px -4px rgba(15, 23, 42, 0.05);
                margin-bottom: 1rem;
                overflow: hidden;
            }

            .jmf-card-head {
                padding: 0.8rem 1.05rem;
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
                font-size: 0.88rem;
                font-weight: 800;
                color: #0f172a;
                display: flex;
                align-items: center;
                gap: 0.45rem;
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
                gap: 0.45rem;
                padding: 0.4rem 0.45rem;
                border-radius: 8px;
                cursor: pointer;
                transition: background 0.12s ease;
            }

            .jmf-tp-item:hover {
                background: #fff7ed;
            }

            .jmf-student-row.is-locked {
                background: #f8fafc;
                opacity: 0.72;
            }

            .jmf-student-row.is-changed {
                background: #fffaf5;
            }

            .jmf-pill {
                display: inline-flex;
                align-items: center;
                gap: 0.3rem;
                padding: 0.2rem 0.6rem;
                border-radius: 999px;
                font-size: 0.72rem;
                font-weight: 700;
                background: #f1f5f9;
                color: #334155;
            }
        </style>
    @endpush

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

    <div class="app-main__inner">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h4 class="font-weight-bold text-dark mb-1">
                    {{ $isEdit ? 'Edit Jurnal Mengajar KBM' : 'Isi Jurnal Mengajar KBM (SD)' }}
                </h4>
                <div class="small text-muted">
                    {{ $selectedTa?->full_label ?? '-' }}
                    @if ($selectedKelas)
                        &bull; Kelas <strong>{{ $selectedKelas->nama_kelas }}</strong> (Tingkat {{ $selectedKelas->tingkatan_kelas }})
                    @endif
                </div>
            </div>

            <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams(array_filter([
                'kelas_id' => $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS ? $selectedKelas?->id : null,
                'tanggal' => $curDate,
            ]))) }}" class="btn btn-sm btn-light border font-weight-semibold px-3" style="border-radius: 9px;">
                <i class="fa fa-arrow-left mr-1"></i> Kembali
            </a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger border-0 shadow-sm" style="border-radius: 12px;">
                <div class="font-weight-bold mb-1"><i class="fa fa-exclamation-triangle mr-1"></i> Periksa kembali isian berikut:</div>
                <ul class="mb-0 pl-3 small">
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
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="small font-weight-bold text-dark" for="jmf_kelas">Kelas SD</label>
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
                                <small class="text-muted">Mengubah kelas akan memuat daftar siswa &amp; presensi harian kelas tersebut.</small>
                            @endif
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="small font-weight-bold text-dark" for="jmf_tanggal">Tanggal KBM</label>
                            <input type="date" name="tanggal" id="jmf_tanggal" class="form-control form-control-sm"
                                value="{{ $curDate }}" required>
                        </div>

                        <div class="col-md-5 mb-3">
                            <label class="small font-weight-bold text-dark" for="jmf_status">Status Pelaksanaan KBM</label>
                            <select name="status_kbm" id="jmf_status" class="form-control form-control-sm" required>
                                @foreach ($statusOptions as $stKey => $stLabel)
                                    <option value="{{ $stKey }}" @selected($curStatusKbm === $stKey)>{{ $stLabel }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="small font-weight-bold text-dark" for="jmf_jam_mulai">Jam Ke (Mulai)</label>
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

                        <div class="col-md-3 mb-3">
                            <label class="small font-weight-bold text-dark" for="jmf_jam_selesai">Jam Ke (Selesai)</label>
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

                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold text-dark" for="jmf_mapel">Mata Pelajaran (SD)</label>
                            <select name="akademik_pelajaran_mata_pelajaran_id" id="jmf_mapel" class="form-control form-control-sm">
                                <option value="">Non-Mapel / Kegiatan Khusus</option>
                                @foreach ($mapelOptions as $mpOpt)
                                    <option value="{{ $mpOpt->id }}" @selected($curMapelId === (string) $mpOpt->id)>
                                        {{ $mpOpt->nama_mata_pelajaran }} ({{ $mpOpt->singkatan }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6 mb-3" id="jmfKegiatanGroup" style="{{ $curMapelId === '' ? '' : 'display: none;' }}">
                            <label class="small font-weight-bold text-dark" for="jmf_kegiatan">Nama Kegiatan Non-Mapel</label>
                            <input type="text" name="kegiatan_label" id="jmf_kegiatan" class="form-control form-control-sm"
                                placeholder="Misal: Pembiasaan Pagi, Penguatan Literasi" value="{{ $curKegiatanLabel }}">
                        </div>

                        <div class="col-md-6 mb-3" id="jmfGuruJadwalGroup" style="{{ ($curStatusKbm === \App\Models\Admin\Kbm\JurnalMengajar::STATUS_INVAL || $isAdminPortal) ? '' : 'display: none;' }}">
                            <label class="small font-weight-bold text-dark" for="jmf_guru_jadwal">Guru Jadwal Asli (Yang Digantikan)</label>
                            <select name="guru_jadwal_nipy" id="jmf_guru_jadwal" class="form-control form-control-sm">
                                <option value="">-- Opsional / Sesuai Jadwal --</option>
                                @foreach ($guruOptions as $gOpt)
                                    <option value="{{ $gOpt->nipy }}" @selected($curGuruJadwal === (string) $gOpt->nipy)>
                                        {{ $gOpt->nama_gelar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold text-dark" for="jmf_pengajar">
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
                    <span class="small text-muted">Khusus untuk guru (opsional bila ada keterlambatan)</span>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 1rem;">
                        <div class="custom-control custom-radio">
                            <input type="radio" id="jmf_telat_0" name="is_guru_terlambat" value="0"
                                class="custom-control-input js-jmf-telat-radio" @checked(! $curIsTerlambat)>
                            <label class="custom-control-label font-weight-bold text-success" for="jmf_telat_0">
                                Tepat Waktu
                            </label>
                        </div>
                        <div class="custom-control custom-radio">
                            <input type="radio" id="jmf_telat_1" name="is_guru_terlambat" value="1"
                                class="custom-control-input js-jmf-telat-radio" @checked($curIsTerlambat)>
                            <label class="custom-control-label font-weight-bold text-danger" for="jmf_telat_1">
                                Guru Terlambat Masuk Kelas
                            </label>
                        </div>
                    </div>

                    <div class="row" id="jmfTelatDetail" style="{{ $curIsTerlambat ? '' : 'display: none;' }}">
                        <div class="col-md-3 mb-2">
                            <label class="small font-weight-bold text-dark" for="jmf_jam_masuk_guru">Jam Masuk Aktual Guru</label>
                            <input type="time" name="jam_masuk_guru" id="jmf_jam_masuk_guru"
                                class="form-control form-control-sm" value="{{ $curJamMasukGuru }}">
                            <small class="text-muted">Menit terlambat dihitung otomatis dari jam mulai.</small>
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="small font-weight-bold text-dark" for="jmf_telat_menit">Durasi Terlambat (Menit)</label>
                            <input type="number" name="keterlambatan_guru_menit" id="jmf_telat_menit"
                                class="form-control form-control-sm" min="0" max="480" value="{{ $curTelatMenit }}">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="small font-weight-bold text-dark" for="jmf_ket_telat">Keterangan Keterlambatan (jika ada)</label>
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
                        <i class="fa fa-bullseye text-primary"></i> Materi &amp; Tujuan Pembelajaran (TP)
                    </h2>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                            <label class="small font-weight-bold text-dark mb-0">Pilih Tujuan Pembelajaran yang Dibahas (Opsional)</label>
                            <input type="text" id="jmfTpSearch" class="form-control form-control-sm" style="max-width: 220px;"
                                placeholder="Cari kode / kalimat TP...">
                        </div>

                        <div class="jmf-tp-list" id="jmfTpContainer">
                            @foreach ($tpOptions as $tp)
                                <label class="jmf-tp-item mb-1"
                                    data-tp-mapel="{{ $tp->akademik_pelajaran_mata_pelajaran_id }}"
                                    data-tp-tingkat="{{ $tp->tingkatan_kelas }}"
                                    data-tp-text="{{ mb_strtolower($tp->kode_tp.' '.$tp->lingkup_materi.' '.$tp->tujuan_pembelajaran) }}">
                                    <input type="checkbox" name="tujuan_pembelajaran_ids[]" value="{{ $tp->id }}"
                                        class="mt-1" @checked(in_array((int) $tp->id, $curTpIds, true))>
                                    <div class="small">
                                        <strong class="text-primary">{{ $tp->kode_tp }}</strong>
                                        @if (filled($tp->lingkup_materi))
                                            <span class="text-muted">&bull; {{ $tp->lingkup_materi }}</span>
                                        @endif
                                        <div class="text-dark">{{ $tp->tujuan_pembelajaran }}</div>
                                    </div>
                                </label>
                            @endforeach
                            <div id="jmfTpEmpty" class="text-center text-muted small py-3" style="display: none;">
                                Tidak ada Tujuan Pembelajaran aktif yang cocok dengan mapel &amp; tingkat kelas ini.
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="small font-weight-bold text-dark" for="jmf_materi">
                            Ringkasan Materi / Aktivitas Pembelajaran <span class="text-danger">*</span>
                        </label>
                        <textarea name="ringkasan_materi" id="jmf_materi" rows="3" class="form-control form-control-sm"
                            placeholder="Tuliskan pokok bahasan / kegiatan kelas pada jam pelajaran ini..." required>{{ $curMateri }}</textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <label class="small font-weight-bold text-dark" for="jmf_tugas">Tugas / PR (Opsional)</label>
                            <textarea name="tugas_pr" id="jmf_tugas" rows="2" class="form-control form-control-sm"
                                placeholder="Misal: Latihan halaman 45 dikumpulkan pertemuan berikutnya">{{ $curTugasPr }}</textarea>
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="small font-weight-bold text-dark" for="jmf_catatan">Catatan Kelas / Tindak Lanjut (Opsional)</label>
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
                            <i class="fa fa-user-check text-success"></i> Kehadiran Siswa Saat Jam KBM
                        </h2>
                        <div class="small text-muted">
                            Menarik presensi harian secara otomatis. Cukup ubah siswa yang <strong>Izin Pulang</strong>, <strong>Sakit saat jam pelajaran</strong>, <strong>Dispensasi</strong>, atau <strong>Alpa sesi</strong>.
                        </div>
                    </div>
                    <div class="d-flex flex-wrap" style="gap: 0.35rem;">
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

                <div class="card-body">
                    @if (! $hasDailyPresensi)
                        <div class="alert alert-info py-2 px-3 small mb-3" style="border-radius: 10px;">
                            <i class="fa fa-info-circle mr-1"></i>
                            Presensi harian tanggal <strong>{{ \Carbon\Carbon::parse($curDate)->format('d/m/Y') }}</strong> belum diisi oleh Wali Kelas/Admin. Siswa sementara dianggap masuk kecuali Anda tandai di bawah.
                        </div>
                    @endif

                    @if ($lockedRows->isNotEmpty())
                        <div class="mb-3 p-2 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                            <div class="small font-weight-bold text-muted mb-1">
                                Tidak Hadir dari Presensi Harian ({{ $lockedRows->count() }} siswa — tidak perlu diabsen ulang):
                            </div>
                            <div class="d-flex flex-wrap" style="gap: 0.35rem;">
                                @foreach ($lockedRows as $lRow)
                                    <span class="badge badge-secondary px-2 py-1" style="font-size: 0.71rem;">
                                        {{ $lRow['nama_lengkap'] }} ({{ $lRow['daily_status_label'] }})
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <input type="text" id="jmfStudentSearch" class="form-control form-control-sm" style="max-width: 260px;"
                            placeholder="Cari nama / NIS siswa...">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="jmfOnlyChanged">
                            <label class="custom-control-label small font-weight-semibold text-dark" for="jmfOnlyChanged">
                                Tampilkan hanya yang berubah / ada catatan sesi sebelumnya
                            </label>
                        </div>
                    </div>

                    @if ($attRows->isEmpty())
                        <div class="text-center text-muted small py-3">
                            Belum ada siswa terdaftar di kelas ini.
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0" style="font-size: 0.8rem;">
                                <thead class="thead-light">
                                    <tr>
                                        <th style="width: 36px;" class="text-center">#</th>
                                        <th>Siswa</th>
                                        <th style="width: 170px;">Presensi Harian</th>
                                        <th style="width: 220px;">Kondisi Saat Jam KBM Ini</th>
                                        <th>Keterangan Sesi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($attRows as $idx => $sRow)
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
                                            <td class="text-center align-middle">{{ $loop->iteration }}</td>
                                            <td class="align-middle">
                                                <div class="font-weight-bold text-dark">{{ $sRow['nama_lengkap'] }}</div>
                                                <div class="text-muted" style="font-size: 0.69rem;">NIS: {{ $sRow['nis'] }}</div>
                                                @if ($hasPrior)
                                                    @foreach ($sRow['prior_events'] as $pe)
                                                        <div class="badge badge-info mt-1" style="font-size: 0.65rem;">
                                                            <i class="fa fa-history mr-1"></i>
                                                            {{ $pe['jam_label'] }}: {{ $pe['status_label'] }}
                                                            @if ($pe['keterangan'] !== '')
                                                                ({{ $pe['keterangan'] }})
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                @endif
                                            </td>
                                            <td class="align-middle">
                                                @if ($sRow['daily_locked'])
                                                    <span class="badge badge-danger">{{ $sRow['daily_status_label'] }} (Harian)</span>
                                                @elseif ($sRow['daily_status'] === 'terlambat')
                                                    <span class="badge badge-warning text-dark">
                                                        Terlambat {{ $sRow['daily_terlambat_menit'] > 0 ? $sRow['daily_terlambat_menit'].'m' : '' }}
                                                    </span>
                                                @elseif ($sRow['daily_status'] === 'hadir')
                                                    <span class="badge badge-success">Hadir Harian</span>
                                                @else
                                                    <span class="badge badge-light border text-muted">Belum Diabsen</span>
                                                @endif
                                            </td>
                                            <td class="align-middle">
                                                @if ($sRow['daily_locked'])
                                                    <span class="text-muted small">Otomatis tidak hadir</span>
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
                                            <td class="align-middle">
                                                @if ($sRow['daily_locked'])
                                                    <span class="text-muted small">&mdash;</span>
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

            <div class="d-flex flex-wrap align-items-center justify-content-end mb-4" style="gap: 0.6rem;">
                <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams(array_filter([
                    'kelas_id' => $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS ? $selectedKelas?->id : null,
                    'tanggal' => $curDate,
                ]))) }}" class="btn btn-light border font-weight-semibold px-4" style="border-radius: 10px;">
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

            // Saat mode Create, pindah kelas/tanggal akan memuat ulang daftar siswa & presensi harian yang akurat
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

