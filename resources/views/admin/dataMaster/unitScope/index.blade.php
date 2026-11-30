@extends('layouts.appui')

@section('title')
    <title>Hak Akses Admin Unit - PION Yayasan Prima Insani</title>
@endsection

@section('content')
    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-key" style="color: white;"></i>
                    </div>
                    <div>
                        Hak Akses Admin Unit / Sekolah
                        <div class="page-title-subheading">
                            Tetapkan akun TU, Wakil Kurikulum, atau Kepala Sekolah menjadi <strong>Admin Unit</strong> untuk unit sekolah tertentu tanpa saling bercampur.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if ($sekolahList->isEmpty())
            <div class="alert alert-warning border-warning mb-3" style="border-radius: 12px;">
                <i class="fa fa-exclamation-triangle mr-1"></i>
                Belum ada data <strong>Identitas Sekolah</strong> yang berstatus aktif. Silakan tambahkan atau aktifkan terlebih dahulu di menu
                <a href="{{ route('sekolah.index') }}" class="font-weight-bold">Identitas Sekolah</a>.
            </div>
        @endif

        <div class="row">
            <div class="col-lg-5 mb-3">
                <div class="main-card card shadow-sm border-0" style="border-radius: 14px;">
                    <div class="card-header bg-white border-bottom font-weight-bold text-slate-800" style="border-radius: 14px 14px 0 0;">
                        <i class="fa fa-user-shield text-warning mr-1"></i> Tetapkan Hak Akses Unit
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('unit-scope.store') }}">
                            @csrf
                            <div class="form-group">
                                <label for="unitScopeUserSelect" class="font-weight-bold small">
                                    Pilih Akun Pengguna <span class="text-danger">*</span>
                                </label>
                                <select name="user_id" id="unitScopeUserSelect" class="form-control @error('user_id') is-invalid @enderror" required>
                                    <option value="">-- Pilih User --</option>
                                    @foreach ($users as $u)
                                        @continue($u->hasRole('super admin'))
                                        @php
                                            $hrSekolah = ($u->relationLoaded('karyawan') && $u->karyawan && $u->karyawan->relationLoaded('sekolah'))
                                                ? $u->karyawan->sekolah
                                                : null;
                                            $hrUnitText = $hrSekolah ? ($hrSekolah->kode_unit ?: $hrSekolah->jenjang_kelas) : null;
                                            $unitLabel = $hrUnitText ? ' • HR: '.$hrUnitText : '';
                                            $nipyLabel = $u->no_induk ? ' ('.$u->no_induk.')' : '';
                                        @endphp
                                        <option value="{{ $u->sqid }}" @selected(old('user_id') == $u->id || old('user_id') == $u->sqid)>
                                            {{ $u->name }}{{ $nipyLabel }} — {{ $u->email }}{{ $unitLabel }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('user_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="form-text text-muted">
                                    Super Admin otomatis dapat mengakses semua unit &amp; menggunakan Unit Switcher.
                                </small>
                            </div>

                            <div class="form-group">
                                <label class="font-weight-bold small d-block mb-2">
                                    Unit Sekolah yang Dikelola
                                </label>
                                <div class="border rounded p-2" style="background: #f8fafc; max-height: 240px; overflow-y: auto;">
                                    @forelse ($sekolahList as $sk)
                                        <div class="custom-control custom-checkbox mb-2">
                                            <input type="checkbox"
                                                name="sekolah_ids[]"
                                                value="{{ $sk->sqid }}"
                                                id="scopeSk_{{ $sk->id }}"
                                                class="custom-control-input js-scope-school-cb">
                                            <label class="custom-control-label small font-weight-semibold text-dark" for="scopeSk_{{ $sk->id }}">
                                                <span class="badge {{ $sk->jenjang_badge_class }} mr-1">{{ $sk->jenjang_kelas }}</span>
                                                {{ $sk->display_label }}
                                            </label>
                                        </div>
                                    @empty
                                        <div class="small text-muted">Belum ada sekolah aktif.</div>
                                    @endforelse
                                </div>
                                @error('sekolah_ids')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group">
                                <label for="defaultSekolahId" class="font-weight-bold small">Unit Default Saat Login</label>
                                <select name="default_sekolah_id" id="defaultSekolahId" class="form-control">
                                    <option value="">-- Otomatis Unit Pertama --</option>
                                    @foreach ($sekolahList as $sk)
                                        <option value="{{ $sk->sqid }}">{{ $sk->display_label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <button type="submit" class="btn btn-block text-white font-weight-bold shadow-sm"
                                style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%); border-radius: 9px;"
                                {{ $sekolahList->isEmpty() ? 'disabled' : '' }}>
                                <i class="fa fa-save mr-1"></i> Simpan Hak Akses Unit
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7 mb-3">
                <div class="main-card card shadow-sm border-0" style="border-radius: 14px;">
                    <div class="card-header bg-white border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2"
                        style="border-radius: 14px 14px 0 0;">
                        <span class="font-weight-bold text-slate-800">
                            <i class="fa fa-users-cog text-primary mr-1"></i> Daftar Penugasan Unit Pengguna
                        </span>
                        <form method="GET" action="{{ route('unit-scope.index') }}" class="d-flex align-items-center" style="gap: 0.4rem;">
                            <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm"
                                placeholder="Cari nama / email / NIPY..." style="min-width: 190px; border-radius: 8px;">
                            <button type="submit" class="btn btn-sm btn-outline-secondary" style="border-radius: 8px;">Cari</button>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="mb-0 table table-hover align-middle">
                                <thead class="bg-light">
                                    <tr>
                                        <th>Pengguna</th>
                                        <th>Peran</th>
                                        <th>Unit Sekolah Dikelola</th>
                                        <th class="text-center" style="width: 90px;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($users as $u)
                                        @php
                                            $isSa = $u->hasRole('super admin');
                                            $roleNames = $u->roles->pluck('name')->values()->all();
                                            $scopes = $u->unitScopes;
                                            $rowHrSekolah = ($u->relationLoaded('karyawan') && $u->karyawan && $u->karyawan->relationLoaded('sekolah'))
                                                ? $u->karyawan->sekolah
                                                : null;
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="font-weight-bold text-dark small">{{ $u->name }}</div>
                                                <div class="text-muted" style="font-size: 0.72rem;">
                                                    {{ $u->email }}{{ $u->no_induk ? ' • NIPY: '.$u->no_induk : '' }}
                                                </div>
                                                @if ($rowHrSekolah)
                                                    <div class="text-muted" style="font-size: 0.7rem;">
                                                        Homebase HR: <strong>{{ $rowHrSekolah->display_label }}</strong>
                                                    </div>
                                                @endif
                                            </td>
                                            <td>
                                                @foreach ($roleNames as $rn)
                                                    <span class="badge {{ $rn === 'super admin' ? 'badge-dark' : ($rn === 'admin unit' ? 'badge-warning text-dark' : 'badge-light border') }} mr-1 mb-1">
                                                        {{ strtoupper($rn) }}
                                                    </span>
                                                @endforeach
                                            </td>
                                            <td>
                                                @if ($isSa)
                                                    <span class="badge badge-success">Semua Unit (Yayasan)</span>
                                                @elseif ($scopes->isNotEmpty())
                                                    @foreach ($scopes as $sc)
                                                        <span class="badge badge-info mr-1 mb-1">
                                                            {{ $sc->sekolah?->display_label ?? 'Unit #'.$sc->akademik_master_sekolah_id }}
                                                            @if ($sc->is_default)
                                                                &bull; Default
                                                            @endif
                                                        </span>
                                                    @endforeach
                                                @else
                                                    <span class="text-muted small">- Belum ditugaskan -</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                @if (! $isSa && $scopes->isNotEmpty())
                                                    <form method="POST" action="{{ route('unit-scope.destroy', $u) }}" class="delete-form d-inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="button" class="btn btn-xs btn-outline-danger delete-button"
                                                            style="border-radius: 7px;"
                                                            title="Cabut hak akses Admin Unit">
                                                            <i class="fa fa-trash"></i>
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="text-muted small">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted small">
                                                Tidak ada pengguna yang sesuai pencarian.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

