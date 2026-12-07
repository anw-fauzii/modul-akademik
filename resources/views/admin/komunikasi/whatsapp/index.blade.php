@extends('layouts.appui')

@section('title')
    <title>WhatsApp Gateway (Wablas) - PION Akademik</title>
@endsection

@push('css')
    <style>
        .wa-hero {
            background: linear-gradient(135deg, #064e3b 0%, #047857 55%, #0d9488 100%);
            border-radius: 18px;
            padding: 22px 26px;
            color: #ffffff;
            box-shadow: 0 12px 28px -8px rgba(6, 78, 59, 0.28);
        }

        .wa-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 14px 16px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        }

        .wa-kpi-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .wa-kpi-val {
            font-size: 1.5rem;
            font-weight: 800;
            line-height: 1.2;
            margin-top: 4px;
        }

        .wa-var-pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            font-size: 0.72rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            color: #334155;
            cursor: pointer;
        }

        .wa-var-pill:hover {
            background: #ecfdf5;
            border-color: #10b981;
            color: #047857;
        }
    </style>
@endpush

@section('content')
    @php
        $scopeIsGlobal = $scopeIsGlobal ?? true;
        $targetScopeValue = $targetScopeValue ?? 'global';
        $targetSekolah = $targetSekolah ?? null;
        $effectiveConfig = $effectiveConfig ?? [];
        $storedSetting = $storedSetting ?? null;
        $templateItems = $templateItems ?? [];
        $logStats = $logStats ?? ['total' => 0, 'sent' => 0, 'queued' => 0, 'failed' => 0, 'skipped' => 0];
        $activeTab = in_array($activeTab ?? 'logs', ['logs', 'settings', 'templates', 'test'], true) ? $activeTab : 'logs';
        $scopeLabel = $scopeIsGlobal ? 'Global Yayasan (.env / Default)' : ($targetSekolah?->display_label ?? 'Unit Sekolah');
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #059669 0%, #0d9488 100%) !important; border-radius: 12px;">
                        <i class="fab fa-whatsapp" style="color: white;"></i>
                    </div>
                    <div>
                        WhatsApp Gateway (Wablas)
                        <div class="page-title-subheading">
                            Kelola koneksi perangkat Wablas, notifikasi presensi, template pesan, &amp; riwayat pengiriman.
                        </div>
                    </div>
                </div>
                <div class="page-title-actions d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                    @if ($isSuperAdmin || $allowedSchools->count() > 1)
                        <form method="GET" action="{{ route('wa-gateway.index') }}" class="d-flex align-items-center" style="gap: 0.4rem;">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            <select name="scope" class="form-control form-control-sm font-weight-bold" onchange="this.form.submit()"
                                style="min-width: 220px; border-radius: 8px;">
                                @if ($isSuperAdmin)
                                    <option value="global" @selected($targetScopeValue === 'global')>🌐 Global Yayasan (Default)</option>
                                @endif
                                @foreach ($allowedSchools as $schoolOpt)
                                    <option value="{{ $schoolOpt->sqid }}" @selected($targetScopeValue === $schoolOpt->sqid)>
                                        🏫 {{ $schoolOpt->display_label }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('wa-gateway.check-device') }}">
                        @csrf
                        <input type="hidden" name="scope" value="{{ $targetScopeValue }}">
                        <button type="submit" class="btn btn-outline-success bg-white font-weight-bold shadow-sm" style="border-radius: 8px;">
                            <i class="fa fa-plug mr-1"></i> Cek Device &amp; Kuota
                        </button>
                    </form>
                </div>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success border-0 shadow-sm mb-3" style="border-radius: 12px;">
                <i class="fa fa-check-circle mr-1"></i> {{ session('success') }}
            </div>
        @endif
        @if (session('warning'))
            <div class="alert alert-warning border-0 shadow-sm mb-3" style="border-radius: 12px;">
                <i class="fa fa-exclamation-circle mr-1"></i> {{ session('warning') }}
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger border-0 shadow-sm mb-3" style="border-radius: 12px;">
                <i class="fa fa-exclamation-triangle mr-1"></i> {{ session('error') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger border-0 shadow-sm mb-3" style="border-radius: 12px;">
                <i class="fa fa-times-circle mr-1"></i> {{ $errors->first() }}
            </div>
        @endif

        @if (session('wablas_device_info') && is_array(session('wablas_device_info')))
            @php
                $devInfo = session('wablas_device_info');
            @endphp
            <div class="alert alert-info border-0 shadow-sm mb-3" style="border-radius: 12px;">
                <strong>Info Device Wablas:</strong>
                Nomor: <code>{{ $devInfo['device'] ?? ($devInfo['sender'] ?? '-') }}</code> &bull;
                Status: <span class="badge badge-success">{{ $devInfo['status'] ?? '-' }}</span> &bull;
                Kuota: <strong>{{ $devInfo['quota'] ?? '-' }}</strong> &bull;
                Masa Aktif: {{ $devInfo['expired'] ?? ($devInfo['expired_date'] ?? '-') }}
            </div>
        @endif

        <!-- HERO STATUS BANNER -->
        <div class="wa-hero mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center" style="gap: 1rem;">
                <div>
                    <div class="d-flex flex-wrap align-items-center mb-1" style="gap: 0.45rem;">
                        <span class="badge {{ ! empty($effectiveConfig['is_active']) ? 'badge-light text-success' : 'badge-warning text-dark' }} px-2 py-1 font-weight-bold">
                            {{ ! empty($effectiveConfig['is_active']) ? 'Gateway Aktif' : 'Gateway Nonaktif (Mode Aman)' }}
                        </span>
                        <span class="badge badge-dark px-2 py-1">{{ $scopeLabel }}</span>
                        @if (! empty($effectiveConfig['auto_notify_presensi']))
                            <span class="badge badge-info px-2 py-1">Auto Notif Presensi ON</span>
                        @endif
                    </div>
                    <h4 class="font-weight-bold mb-1 text-white">Status Koneksi: {{ ! empty($effectiveConfig['is_configured']) ? 'Kredensial Siap' : 'Token / URL Belum Diisi' }}</h4>
                    <div class="small" style="color: #d1fae5;">
                        Server: <code class="text-white">{{ $effectiveConfig['base_url'] ?: '-' }}</code> &bull;
                        Sumber Token: <strong>{{ ! empty($effectiveConfig['has_custom_credentials']) ? 'Token Khusus Unit' : 'Fallback Global / .env' }}</strong> &bull;
                        Jeda Kirim: {{ $effectiveConfig['delay_min_seconds'] ?? 3 }}–{{ $effectiveConfig['delay_max_seconds'] ?? 7 }} dtk
                    </div>
                </div>
            </div>
        </div>

        <!-- KPI STRIP -->
        <div class="row mb-4">
            <div class="col-6 col-md-3 mb-2 mb-md-0">
                <div class="wa-kpi-card">
                    <div class="wa-kpi-label">Terkirim</div>
                    <div class="wa-kpi-val text-success">{{ number_format($logStats['sent']) }}</div>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-2 mb-md-0">
                <div class="wa-kpi-card">
                    <div class="wa-kpi-label">Dalam Antrean</div>
                    <div class="wa-kpi-val text-info">{{ number_format($logStats['queued']) }}</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="wa-kpi-card">
                    <div class="wa-kpi-label">Gagal</div>
                    <div class="wa-kpi-val text-danger">{{ number_format($logStats['failed']) }}</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="wa-kpi-card">
                    <div class="wa-kpi-label">Dilewati (No Invalid)</div>
                    <div class="wa-kpi-val text-secondary">{{ number_format($logStats['skipped']) }}</div>
                </div>
            </div>
        </div>

        <!-- TABS -->
        <div class="card shadow-sm border-0" style="border-radius: 16px;">
            <div class="card-header bg-white pt-3 pb-0 px-4 border-bottom">
                <ul class="nav nav-tabs card-header-tabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold {{ $activeTab === 'logs' ? 'active' : '' }}" data-toggle="tab" href="#waTabLogs" role="tab">
                            <i class="fa fa-history mr-1"></i> Log Pengiriman
                            @if ($logStats['queued'] > 0)
                                <span class="badge badge-info ml-1">{{ $logStats['queued'] }}</span>
                            @endif
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold {{ $activeTab === 'settings' ? 'active' : '' }}" data-toggle="tab" href="#waTabSettings" role="tab">
                            <i class="fa fa-sliders-h mr-1"></i> Pengaturan &amp; Otomasi
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold {{ $activeTab === 'templates' ? 'active' : '' }}" data-toggle="tab" href="#waTabTemplates" role="tab">
                            <i class="fa fa-file-alt mr-1"></i> Template Pesan
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold {{ $activeTab === 'test' ? 'active' : '' }}" data-toggle="tab" href="#waTabTest" role="tab">
                            <i class="fa fa-paper-plane mr-1"></i> Tes Kirim
                        </a>
                    </li>
                </ul>
            </div>

            <div class="card-body p-4">
                <div class="tab-content">
                    <!-- TAB 1: LOG PENGIRIMAN -->
                    <div class="tab-pane fade {{ $activeTab === 'logs' ? 'show active' : '' }}" id="waTabLogs" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: 0.75rem;">
                            <form method="GET" action="{{ route('wa-gateway.index') }}" class="d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                                <input type="hidden" name="scope" value="{{ $targetScopeValue }}">
                                <input type="hidden" name="tab" value="logs">
                                <select name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                                    <option value="">-- Semua Status --</option>
                                    @foreach ($logStatusOptions as $stKey => $stLabel)
                                        <option value="{{ $stKey }}" @selected(($filters['status'] ?? '') === $stKey)>{{ $stLabel }}</option>
                                    @endforeach
                                </select>
                                <select name="kategori" class="form-control form-control-sm" onchange="this.form.submit()">
                                    <option value="">-- Semua Kategori --</option>
                                    @foreach ($logKategoriOptions as $katKey => $katLabel)
                                        <option value="{{ $katKey }}" @selected(($filters['kategori'] ?? '') === $katKey)>{{ $katLabel }}</option>
                                    @endforeach
                                </select>
                                <div class="input-group input-group-sm" style="width: 220px;">
                                    <input type="text" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama / NIS / no HP...">
                                    <div class="input-group-append">
                                        <button type="submit" class="btn btn-outline-secondary"><i class="fa fa-search"></i></button>
                                    </div>
                                </div>
                            </form>

                            <div class="d-flex flex-wrap" style="gap: 0.45rem;">
                                @if ($logStats['queued'] > 0)
                                    <form method="POST" action="{{ route('wa-gateway.process-pending') }}">
                                        @csrf
                                        <input type="hidden" name="scope" value="{{ $targetScopeValue }}">
                                        <button type="submit" class="btn btn-sm btn-info font-weight-bold">
                                            <i class="fa fa-play mr-1"></i> Proses Antrean ({{ min(15, $logStats['queued']) }})
                                        </button>
                                    </form>
                                @endif
                                @if ($logStats['failed'] > 0)
                                    <form method="POST" action="{{ route('wa-gateway.retry-failed') }}">
                                        @csrf
                                        <input type="hidden" name="scope" value="{{ $targetScopeValue }}">
                                        <button type="submit" class="btn btn-sm btn-warning font-weight-bold">
                                            <i class="fa fa-redo mr-1"></i> Antrekan Ulang Gagal
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Waktu</th>
                                        <th>Unit / Kelas</th>
                                        <th>Penerima</th>
                                        <th>Kategori</th>
                                        <th>Isi Pesan</th>
                                        <th class="text-center">Status</th>
                                        <th class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($logs as $log)
                                        @php
                                            $badgeClass = match ($log->status) {
                                                'sent' => 'badge-success',
                                                'queued' => 'badge-info',
                                                'failed' => 'badge-danger',
                                                default => 'badge-secondary',
                                            };
                                        @endphp
                                        <tr>
                                            <td class="text-nowrap small text-muted">
                                                {{ $log->created_at?->format('d/m/Y H:i') }}
                                                @if ($log->attempts > 0)
                                                    <div style="font-size: 0.7rem;">Percobaan: {{ $log->attempts }}x</div>
                                                @endif
                                            </td>
                                            <td class="small">
                                                <div class="font-weight-bold">{{ $log->sekolah?->jenjang_kelas ?? 'Global' }}</div>
                                                <div class="text-muted">{{ $log->kelas?->nama_kelas ?? '-' }}</div>
                                            </td>
                                            <td class="small">
                                                <div class="font-weight-bold text-dark">{{ $log->recipient_name ?: '-' }}</div>
                                                <div class="text-muted">{{ $log->phone ?: 'No HP kosong' }}</div>
                                            </td>
                                            <td class="small">
                                                <span class="badge badge-light border">{{ $logKategoriOptions[$log->kategori] ?? $log->kategori }}</span>
                                            </td>
                                            <td class="small" style="max-width: 320px;">
                                                <div title="{{ $log->message_body }}">{{ \Illuminate\Support\Str::limit($log->message_body, 110) }}</div>
                                                @if ($log->error_message)
                                                    <div class="text-danger mt-1" style="font-size: 0.72rem;">{{ $log->error_message }}</div>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                <span class="badge {{ $badgeClass }} px-2 py-1">{{ $logStatusOptions[$log->status] ?? $log->status }}</span>
                                            </td>
                                            <td class="text-center">
                                                @if ($log->status !== 'sent')
                                                    <form method="POST" action="{{ route('wa-gateway.logs.retry', $log) }}">
                                                        @csrf
                                                        <input type="hidden" name="scope" value="{{ $targetScopeValue }}">
                                                        <button type="submit" class="btn btn-xs btn-outline-primary font-weight-bold" title="Kirim ulang sekarang">
                                                            <i class="fa fa-redo"></i>
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="text-success small"><i class="fa fa-check"></i></span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">Belum ada log pengiriman WhatsApp.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if ($logs->hasPages())
                            <div class="mt-3">
                                {{ $logs->links() }}
                            </div>
                        @endif
                    </div>

                    <!-- TAB 2: PENGATURAN & OTOMASI -->
                    <div class="tab-pane fade {{ $activeTab === 'settings' ? 'show active' : '' }}" id="waTabSettings" role="tabpanel">
                        <form method="POST" action="{{ route('wa-gateway.settings.update') }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="scope" value="{{ $targetScopeValue }}">

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <h6 class="font-weight-bold text-dark border-bottom pb-2 mb-3">
                                        1. Koneksi Wablas ({{ $scopeLabel }})
                                    </h6>

                                    <div class="custom-control custom-switch mb-3">
                                        <input type="checkbox" class="custom-control-input" id="waIsActive" name="is_active" value="1"
                                            @checked((bool) ($effectiveConfig['is_active'] ?? false))>
                                        <label class="custom-control-label font-weight-bold" for="waIsActive">
                                            Aktifkan Pengiriman WhatsApp untuk {{ $scopeIsGlobal ? 'Global Yayasan' : 'Unit Ini' }}
                                        </label>
                                    </div>

                                    <div class="form-group">
                                        <label for="waBaseUrl" class="font-weight-bold small">URL Server Wablas</label>
                                        <input type="url" name="base_url" id="waBaseUrl" class="form-control"
                                            value="{{ old('base_url', $storedSetting?->base_url ?? ($effectiveConfig['base_url'] ?? 'https://pati.wablas.com')) }}"
                                            placeholder="https://pati.wablas.com">
                                        <small class="form-text text-muted">Sesuaikan cluster server akun Wablas Anda (mis. pati, solo, kudus, wablas.com).</small>
                                    </div>

                                    <div class="form-group">
                                        <label for="waToken" class="font-weight-bold small">API Token Wablas</label>
                                        <input type="password" name="token" id="waToken" class="form-control" autocomplete="new-password"
                                            placeholder="{{ ! empty($storedSetting?->token) ? 'Token tersimpan (kosongkan jika tidak mengubah)' : ($scopeIsGlobal ? 'Kosongkan untuk pakai WABLAS_TOKEN .env' : 'Kosongkan untuk pakai token Global Yayasan') }}">
                                    </div>

                                    <div class="form-group">
                                        <label for="waSecret" class="font-weight-bold small">Secret Key Wablas</label>
                                        <input type="password" name="secret_key" id="waSecret" class="form-control" autocomplete="new-password"
                                            placeholder="{{ ! empty($storedSetting?->secret_key) ? 'Secret key tersimpan (kosongkan jika tidak mengubah)' : 'Opsional jika server Wablas memakai token.secret' }}">
                                    </div>

                                    @if (! empty($storedSetting?->token))
                                        <div class="form-group form-check">
                                            <input type="checkbox" class="form-check-input" id="waClearCreds" name="clear_credentials" value="1">
                                            <label class="form-check-label small text-danger" for="waClearCreds">
                                                Hapus token tersimpan di database (kembali gunakan fallback global / .env)
                                            </label>
                                        </div>
                                    @endif

                                    <div class="form-row">
                                        <div class="form-group col-6">
                                            <label for="delayMin" class="font-weight-bold small">Jeda Min (detik)</label>
                                            <input type="number" min="0" max="60" name="delay_min_seconds" id="delayMin" class="form-control"
                                                value="{{ old('delay_min_seconds', $effectiveConfig['delay_min_seconds'] ?? 3) }}" required>
                                        </div>
                                        <div class="form-group col-6">
                                            <label for="delayMax" class="font-weight-bold small">Jeda Max (detik)</label>
                                            <input type="number" min="0" max="120" name="delay_max_seconds" id="delayMax" class="form-control"
                                                value="{{ old('delay_max_seconds', $effectiveConfig['delay_max_seconds'] ?? 7) }}" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <h6 class="font-weight-bold text-dark border-bottom pb-2 mb-3">
                                        2. Otomasi Notifikasi Presensi Siswa
                                    </h6>

                                    <div class="custom-control custom-switch mb-3">
                                        <input type="checkbox" class="custom-control-input" id="waAutoPresensi" name="auto_notify_presensi" value="1"
                                            @checked((bool) ($effectiveConfig['auto_notify_presensi'] ?? false))>
                                        <label class="custom-control-label font-weight-bold" for="waAutoPresensi">
                                            Kirim Notifikasi Presensi Otomatis (Khusus Tanggal Hari Ini)
                                        </label>
                                    </div>

                                    <div class="mb-3">
                                        <label class="font-weight-bold small d-block">Status Presensi yang Dikirimkan:</label>
                                        @php
                                            $activeStatuses = $effectiveConfig['presensi_notify_statuses'] ?? ['terlambat', 'alpa', 'izin', 'sakit'];
                                        @endphp
                                        <div class="d-flex flex-wrap" style="gap: 0.75rem;">
                                            @foreach ($presensiStatusOptions as $stKey => $stLabel)
                                                <div class="custom-control custom-checkbox">
                                                    <input type="checkbox" class="custom-control-input" id="st_{{ $stKey }}"
                                                        name="presensi_notify_statuses[]" value="{{ $stKey }}"
                                                        @checked(in_array($stKey, $activeStatuses, true))>
                                                    <label class="custom-control-label small font-weight-bold" for="st_{{ $stKey }}">
                                                        {{ is_array($stLabel) ? ($stLabel['label'] ?? $stKey) : $stLabel }}
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="custom-control custom-checkbox mb-2">
                                        <input type="checkbox" class="custom-control-input" id="waNotifyFingerspot" name="notify_on_fingerspot_sync" value="1"
                                            @checked((bool) ($effectiveConfig['notify_on_fingerspot_sync'] ?? true))>
                                        <label class="custom-control-label small" for="waNotifyFingerspot">
                                            Picu otomatis saat <strong>Sinkronisasi Fingerspot</strong> hari ini
                                        </label>
                                    </div>

                                    <div class="custom-control custom-checkbox mb-3">
                                        <input type="checkbox" class="custom-control-input" id="waNotifyManual" name="notify_on_manual_save" value="1"
                                            @checked((bool) ($effectiveConfig['notify_on_manual_save'] ?? false))>
                                        <label class="custom-control-label small" for="waNotifyManual">
                                            Picu otomatis saat <strong>Input Presensi Massal</strong> hari ini disimpan
                                        </label>
                                    </div>

                                    <div class="alert alert-light border small text-muted mb-0">
                                        <i class="fa fa-shield-alt text-success mr-1"></i>
                                        Pengaman otomatis: sinkronisasi tanggal lampau tidak pernah mengirim WA, dan setiap kombinasi siswa–tanggal–status hanya dikirim maksimal 1 kali per hari.
                                    </div>
                                </div>
                            </div>

                            <div class="border-top pt-3">
                                <button type="submit" class="btn btn-success font-weight-bold px-4" style="border-radius: 8px;">
                                    <i class="fa fa-save mr-1"></i> Simpan Pengaturan
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- TAB 3: TEMPLATE PESAN -->
                    <div class="tab-pane fade {{ $activeTab === 'templates' ? 'show active' : '' }}" id="waTabTemplates" role="tabpanel">
                        <div class="row">
                            @foreach ($templateItems as $tpl)
                                <div class="col-md-6 mb-4">
                                    <div class="border rounded-lg p-3 h-100 bg-light">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h6 class="font-weight-bold mb-0">{{ $tpl['nama'] }}</h6>
                                            <span class="badge {{ $tpl['is_overridden'] ? 'badge-primary' : 'badge-secondary' }}">
                                                {{ $tpl['is_overridden'] ? 'Custom Scope' : 'Default' }}
                                            </span>
                                        </div>
                                        <div class="mb-2 d-flex flex-wrap" style="gap: 4px;">
                                            @foreach ($tpl['variables'] as $varName)
                                                @php
                                                    $varPlaceholder = '{'.'{'.$varName.'}'.'}';
                                                @endphp
                                                <span class="wa-var-pill" data-target="tplBody_{{ $tpl['kode'] }}" data-token="{{ $varPlaceholder }}">
                                                    {{ $varPlaceholder }}
                                                </span>
                                            @endforeach
                                        </div>

                                        <form method="POST" action="{{ route('wa-gateway.templates.update') }}">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="scope" value="{{ $targetScopeValue }}">
                                            <input type="hidden" name="kode" value="{{ $tpl['kode'] }}">
                                            <textarea id="tplBody_{{ $tpl['kode'] }}" name="body_template" rows="5" class="form-control form-control-sm mb-2">{{ $tpl['body_template'] }}</textarea>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <button type="submit" class="btn btn-sm btn-success font-weight-bold">
                                                    <i class="fa fa-save mr-1"></i> Simpan Template
                                                </button>
                                                @if ($tpl['is_overridden'])
                                                    <button type="submit" name="reset_default" value="1" class="btn btn-sm btn-outline-secondary"
                                                        onclick="return confirm('Kembalikan template ini ke standar awal?')">
                                                        Reset Default
                                                    </button>
                                                @endif
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <!-- TAB 4: TES KIRIM -->
                    <div class="tab-pane fade {{ $activeTab === 'test' ? 'show active' : '' }}" id="waTabTest" role="tabpanel">
                        <form method="POST" action="{{ route('wa-gateway.send-test') }}" style="max-width: 620px;">
                            @csrf
                            <input type="hidden" name="scope" value="{{ $targetScopeValue }}">
                            <div class="form-group">
                                <label for="testPhone" class="font-weight-bold">Nomor WhatsApp Tujuan <span class="text-danger">*</span></label>
                                <input type="text" name="phone" id="testPhone" class="form-control" value="{{ old('phone') }}"
                                    placeholder="081234567890 atau 6281234567890" required>
                            </div>
                            <div class="form-group">
                                <label for="testMessage" class="font-weight-bold">Isi Pesan Uji Coba <span class="text-danger">*</span></label>
                                <textarea name="message" id="testMessage" rows="4" class="form-control" required>{{ old('message', "Assalamu'alaikum, ini pesan uji coba Wablas dari PION Akademik.") }}</textarea>
                            </div>
                            <button type="submit" class="btn btn-success font-weight-bold px-4" style="border-radius: 8px;">
                                <i class="fa fa-paper-plane mr-1"></i> Kirim Pesan Tes Sekarang
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('js')
    <script>
        document.addEventListener('click', function (event) {
            const pill = event.target.closest('.wa-var-pill');
            if (!pill) {
                return;
            }
            const targetId = pill.getAttribute('data-target');
            const token = pill.getAttribute('data-token');
            const textarea = document.getElementById(targetId);
            if (!textarea || !token) {
                return;
            }
            const start = textarea.selectionStart ?? textarea.value.length;
            const end = textarea.selectionEnd ?? textarea.value.length;
            textarea.value = textarea.value.slice(0, start) + token + textarea.value.slice(end);
            textarea.focus();
            textarea.selectionStart = textarea.selectionEnd = start + token.length;
        });
    </script>
@endpush
