@extends('layouts.appui')

@section('title')
    <title>Tambah Data Angkatan</title>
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
                        Tambah Data Angkatan Siswa
                        <div class="page-title-subheading">
                            Tambahkan angkatan masuk resmi per unit sekolah untuk pelacakan siswa reguler maupun pindahan.
                        </div>
                    </div>
                </div>

                <div class="page-title-actions">
                    <a href="{{ route('angkatan.index') }}" class="btn text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px;">
                        <i class="fa fa-reply mr-1"></i> Kembali
                    </a>
                </div>
            </div>
        </div>

        <div class="main-card card">
            <div class="card-body">
                <form method="post" action="{{ route('angkatan.store') }}" id="createForm">
                    @csrf
                    @include('admin.dataMaster.angkatan._form')
                </form>
            </div>
        </div>
    </div>
@endsection

