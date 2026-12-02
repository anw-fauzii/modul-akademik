@extends('layouts.appui')

@section('title')
    <title>Ubah Agenda Kalender Akademik - PION Yayasan Prima Insani</title>
@endsection

@section('content')
    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-date" style="color: white;"></i>
                    </div>
                    <div>
                        Ubah Agenda Kalender Akademik
                        <div class="page-title-subheading">
                            Perbarui jadwal kegiatan, waktu pelaksanaan, atau status hari libur sekolah.
                        </div>
                    </div>
                </div>

                <div class="page-title-actions">
                    <a href="{{ route('kalender-akademik.index') }}" class="btn text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px;">
                        <i class="fa fa-reply mr-1"></i> Kembali
                    </a>
                </div>
            </div>
        </div>

        <div class="main-card card shadow-sm border-0" style="border-radius: 14px;">
            <div class="card-body">
                <form method="POST" action="{{ route('kalender-akademik.update', $kalenderAkademik) }}">
                    @csrf
                    @method('PUT')
                    @include('admin.informasi.kalenderAkademik._form')
                </form>
            </div>
        </div>
    </div>
@endsection

