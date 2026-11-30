@extends('errors.layout')

@section('title', '503 - Layanan Tidak Tersedia')
@section('code', '503')
@section('badge', 'Status 503 • Layanan Tidak Tersedia')

@section('quote')
Pemeliharaan dan sinkronisasi berkala dilakukan untuk menjaga keandalan sistem terpadu agar terus melayani dengan optimal.
@endsection

@section('quote_author', 'Portal Layanan Terpadu SSO')

@section('icon')
<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243 2.829a4.978 4.978 0 01-1.414-2.83m-1.414 5.658a9 9 0 01-2.167-9.238m7.824 2.167a1 1 0 111.414 1.414m-1.414-1.414L3 3" />
</svg>
@endsection

@section('heading', 'Layanan Sedang Tidak Tersedia')

@section('description')
{{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'Layanan atau koneksi ke server autentikasi SSO sedang dalam pemeliharaan atau mengalami gangguan sementara.' }}
@endsection

@section('hint_title', 'Coba Beberapa Saat Lagi')

@section('hint')
Silakan segarkan halaman setelah beberapa saat. Jika koneksi ke server SSO tetap gagal, hubungi Admin IT untuk pemeriksaan layanan.
@endsection

@section('primary_action')
<button type="button" onclick="window.location.reload()" class="w-full py-3.5 px-5 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-700 hover:to-amber-700 active:scale-[0.99] text-white font-bold rounded-xl shadow-lg shadow-orange-600/30 transition-all duration-200 flex items-center justify-center gap-3 text-sm group cursor-pointer">
    <svg class="w-5 h-5 text-orange-100 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
    </svg>
    <span>Coba Muat Ulang</span>
    <svg class="w-4 h-4 ml-auto group-hover:translate-x-1 transition-transform shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
    </svg>
</button>
@endsection

