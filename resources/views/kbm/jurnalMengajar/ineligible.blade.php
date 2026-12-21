@extends('layouts.appui')

@section('title')
    <title>Jurnal Mengajar KBM (SD) - PION</title>
@endsection

@section('content')
    <div class="app-main__inner">
        <div class="card border-0 shadow-sm mx-auto mt-3" style="max-width: 640px; border-radius: 16px;">
            <div class="card-body p-4 p-md-5 text-center">
                <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center"
                    style="width: 58px; height: 58px; border-radius: 16px; background: #fff7ed; color: #ea580c; font-size: 1.5rem;">
                    <i class="fa fa-book-open"></i>
                </div>

                @if (($ineligibleReason ?? '') === 'non_sd_class_only')
                    <h4 class="font-weight-bold text-dark mb-2">Khusus Jenjang SD</h4>
                    <p class="text-muted mb-4" style="font-size: 0.9rem; line-height: 1.5;">
                        Modul <strong>Jurnal Mengajar KBM</strong> pada tahap ini diaktifkan khusus untuk jenjang <strong>SD</strong>.
                        Kelas binaan Anda saat ini berada pada jenjang non-SD.
                    </p>
                @elseif (($ineligibleReason ?? '') === 'missing_nipy')
                    <h4 class="font-weight-bold text-dark mb-2">Profil Guru Belum Terhubung</h4>
                    <p class="text-muted mb-4" style="font-size: 0.9rem; line-height: 1.5;">
                        Akun Anda belum terhubung dengan data NIPY kepegawaian. Silakan hubungi Admin untuk menautkan akun ke data guru.
                    </p>
                @else
                    <h4 class="font-weight-bold text-dark mb-2">Belum Ada Penugasan Kelas SD Aktif</h4>
                    <p class="text-muted mb-4" style="font-size: 0.9rem; line-height: 1.5;">
                        Tidak ditemukan penugasan kelas SD aktif pada Tahun Ajaran berjalan
                        @if ($activeTahunAjaran)
                            (<strong>{{ $activeTahunAjaran->full_label }}</strong>)
                        @endif.
                    </p>
                @endif

                <a href="{{ route(($portalMode ?? '') === 'guru_mapel' ? 'guru-mapel.dashboard' : 'wali-kelas.dashboard') }}"
                    class="btn btn-sm font-weight-bold text-white px-4 py-2"
                    style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%); border-radius: 10px;">
                    <i class="fa fa-arrow-left mr-1"></i> Kembali ke Dashboard
                </a>
            </div>
        </div>
    </div>
@endsection
