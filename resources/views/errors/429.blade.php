@extends('errors.layout')

@section('title', '429 - Terlalu Banyak Permintaan')
@section('code', '429')
@section('badge', 'Status 429 • Batas Permintaan')

@section('quote')
Keseimbangan beban sistem menjaga setiap layanan tetap responsif, stabil, dan nyaman diakses oleh seluruh pengguna.
@endsection

@section('quote_author', 'Stabilitas Layanan Digital')

@section('icon')
<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
</svg>
@endsection

@section('heading', 'Terlalu Banyak Permintaan')

@section('description')
{{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'Sistem mendeteksi terlalu banyak permintaan dalam waktu singkat. Mohon tunggu sejenak sebelum mencoba kembali.' }}
@endsection

@section('hint_title', 'Tunggu Beberapa Saat')

@section('hint')
Beri jeda beberapa detik sebelum mengirim ulang permintaan atau membuka kembali halaman tujuan Anda.
@endsection

