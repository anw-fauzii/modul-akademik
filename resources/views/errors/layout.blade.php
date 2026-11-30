@php
    $appName = 'Portal Aplikasi';
    $homeUrl = url('/');
    $portalUrl = url('/');
    $isAuthenticated = false;

    try {
        $appName = config('app.name', 'Portal Aplikasi') ?: 'Portal Aplikasi';
        $isAuthenticated = auth()->check();
        $portalUrl = \Illuminate\Support\Facades\Route::has('login') ? route('login') : url('/');
        $homeUrl = $isAuthenticated && \Illuminate\Support\Facades\Route::has('home')
            ? route('home')
            : $portalUrl;
    } catch (\Throwable) {
        $homeUrl = url('/');
        $portalUrl = url('/');
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Terjadi Kendala') - {{ $appName }}</title>
    <link rel="icon" href="{{ asset('storage/logo/samping.png') }}" type="image/png">

    <!-- Fonts & Assets -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="bg-gray-50 antialiased font-sans selection:bg-orange-500 selection:text-white">
    <div class="min-h-screen flex w-full">
        <!-- Sisi Kiri: Banner & Carousel Quotes (Desktop) -->
        <div class="hidden lg:flex lg:w-8/12 bg-gradient-to-br from-orange-600 via-amber-600 to-orange-900 text-white p-12 flex-col justify-between relative overflow-hidden shadow-2xl">
            <!-- Aksen Dekoratif Cahaya & Pola -->
            <div class="absolute inset-0 opacity-10 bg-[radial-gradient(#fff_1.5px,transparent_1.5px)] [background-size:24px_24px]"></div>
            <div class="absolute -top-32 -left-32 w-96 h-96 rounded-full bg-white/10 blur-3xl pointer-events-none"></div>
            <div class="absolute -bottom-32 -right-32 w-96 h-96 rounded-full bg-black/20 blur-3xl pointer-events-none"></div>

            <!-- Header Badge -->
            <div class="relative z-10 flex items-center justify-between">
                <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-white/10 backdrop-blur-md text-xs font-semibold tracking-wide border border-white/20 shadow-sm">
                    <svg class="w-4 h-4 text-orange-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                    </svg>
                    EKOSISTEM DIGITAL TERINTEGRASI
                </span>
                <span class="text-xs text-orange-200 font-medium tracking-wider uppercase">Yayasan Pendidikan</span>
            </div>

            <!-- Kontainer Carousel Quotes -->
            <div class="relative z-10 max-w-xl my-auto min-h-[180px] flex flex-col justify-center">
                <div id="quote-carousel" class="transition-all duration-700 ease-in-out opacity-100 transform translate-y-0">
                    <blockquote id="quote-text" class="text-2xl xl:text-3xl font-bold leading-snug mb-4 tracking-tight drop-shadow-sm">
                        "@yield('quote', 'Prestasi tidak selalu lahir dari persiapan panjang dan fasilitas yang sempurna. Terkadang, ia tumbuh dari keberanian menerima tantangan...')"
                    </blockquote>
                    <p id="quote-author" class="text-orange-100 text-sm font-medium tracking-wide">
                        — @yield('quote_author', 'Portal Layanan Terpadu SSO')
                    </p>
                </div>
            </div>

            <!-- Footer / Indikator Slider & Keamanan -->
            <div class="relative z-10 flex items-center justify-between text-xs text-orange-200">
                <!-- Titik Indikator Carousel -->
                <div class="flex items-center gap-2" id="carousel-indicators">
                    <button type="button" onclick="changeQuote(0)" aria-label="Kutipan 1" class="w-8 h-1.5 bg-white rounded-full transition-all duration-300 indicator-btn cursor-pointer"></button>
                    <button type="button" onclick="changeQuote(1)" aria-label="Kutipan 2" class="w-2 h-1.5 bg-white/40 rounded-full transition-all duration-300 indicator-btn cursor-pointer"></button>
                    <button type="button" onclick="changeQuote(2)" aria-label="Kutipan 3" class="w-2 h-1.5 bg-white/40 rounded-full transition-all duration-300 indicator-btn cursor-pointer"></button>
                </div>

                <div class="flex items-center gap-1.5 bg-black/10 px-3 py-1.5 rounded-lg backdrop-blur-sm">
                    <svg class="w-3.5 h-3.5 text-emerald-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    <span>Autentikasi Terpusat SSO</span>
                </div>
            </div>
        </div>

        <!-- Sisi Kanan: Area Informasi Error & Aksi -->
        <div class="w-full lg:w-4/12 flex flex-col justify-between bg-white px-8 sm:px-12 lg:px-16 py-10 shadow-xl z-20">
            <div class="w-full max-w-sm mx-auto my-auto space-y-7">

                <!-- Kotak Logo Yayasan -->
                <div class="flex items-center space-x-4 p-3.5 bg-orange-50/60 border border-orange-100 rounded-2xl">
                    <div class="flex items-center">
                        <img src="{{ asset('storage/logo/samping.png') }}" alt="Logo Yayasan" class="h-16 w-auto object-contain" onerror="this.style.display='none'">
                    </div>
                </div>

                <!-- Status Error, Judul & Subjudul -->
                <div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-orange-50 border border-orange-100 text-orange-700 text-[11px] font-bold tracking-wide uppercase mb-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                        <span>@yield('badge', 'Status Sistem')</span>
                    </span>
                    <h1 class="text-2xl font-black text-gray-900 tracking-tight">@yield('heading', 'Terjadi Kendala')</h1>
                    <p class="text-xs text-gray-500 mt-1.5 leading-relaxed">
                        @yield('description', 'Permintaan Anda tidak dapat diproses saat ini. Silakan kembali atau coba beberapa saat lagi.')
                    </p>
                </div>

                <!-- Kartu Informasi & Solusi -->
                <div class="p-4 rounded-2xl bg-gray-50 border border-gray-100 space-y-3">
                    <div class="flex items-start gap-3">
                        <div class="p-2 rounded-xl bg-orange-100 text-orange-600 mt-0.5 shrink-0">
                            @yield('icon')
                        </div>
                        <div>
                            <h3 class="text-xs font-bold text-gray-800">@yield('hint_title', 'Langkah Penanganan')</h3>
                            <p class="text-[11px] text-gray-500 mt-0.5 leading-normal">
                                @yield('hint', 'Silakan kembali ke halaman utama atau muat ulang halaman untuk melanjutkan.')
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Tombol Aksi Navigasi -->
                <div class="pt-1 space-y-2.5">
                    @hasSection('primary_action')
                        @yield('primary_action')
                    @else
                        <a href="{{ $homeUrl }}" class="w-full py-3.5 px-5 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-700 hover:to-amber-700 active:scale-[0.99] text-white font-bold rounded-xl shadow-lg shadow-orange-600/30 transition-all duration-200 flex items-center justify-center gap-3 text-sm group">
                            <svg class="w-5 h-5 text-orange-100 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                            </svg>
                            <span>{{ $isAuthenticated ? 'Kembali ke Beranda' : 'Ke Halaman Login' }}</span>
                            <svg class="w-4 h-4 ml-auto group-hover:translate-x-1 transition-transform shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                            </svg>
                        </a>
                    @endif

                    <button type="button" onclick="handleGoBack()" class="w-full py-3 px-5 bg-gray-50 hover:bg-gray-100 text-gray-700 font-semibold rounded-xl border border-gray-200 transition-all duration-200 flex items-center justify-center gap-2 text-xs cursor-pointer">
                        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                        </svg>
                        <span>Halaman Sebelumnya</span>
                    </button>
                </div>

                <!-- Bantuan / Kendala -->
                <div class="text-center pt-2">
                    <p class="text-xs text-gray-400">
                        Mengalami kendala akses? <a href="mailto:it@primainsani.sch.id" class="text-orange-600 font-bold hover:underline">Hubungi Admin IT</a>
                    </p>
                </div>
            </div>

            <!-- Footer Hak Cipta -->
            <div class="pt-6 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between text-[11px] text-gray-400 gap-2">
                <p>&copy; {{ date('Y') }} Yayasan Pendidikan.</p>
                <div class="flex items-center gap-3">
                    <button type="button" onclick="window.location.reload()" class="hover:text-gray-600 transition cursor-pointer">Muat Ulang</button>
                    <span>&bull;</span>
                    <a href="{{ $portalUrl }}" class="hover:text-gray-600 transition">Portal SSO</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Script Carousel Quotes & Navigasi -->
    <script>
        const quoteTextElement = document.getElementById('quote-text');
        const quoteAuthorElement = document.getElementById('quote-author');
        const carouselContainer = document.getElementById('quote-carousel');
        const indicators = document.querySelectorAll('.indicator-btn');

        const quotes = [
            {
                text: quoteTextElement ? quoteTextElement.textContent.trim() : '',
                author: quoteAuthorElement ? quoteAuthorElement.textContent.trim() : ''
            },
            {
                text: '"Pendidikan bukanlah persiapan untuk hidup; pendidikan adalah hidup itu sendiri yang terus berkembang setiap hari."',
                author: '— John Dewey — Filosofi Pembelajaran'
            },
            {
                text: '"Inovasi membedakan antara seorang pemimpin dan pengikut. Mari bersama membangun ekosistem digital lembaga yang unggul."',
                author: '— Portal Layanan Terpadu SSO'
            }
        ];

        let currentIndex = 0;

        function updateQuote(index) {
            if (!carouselContainer || !quoteTextElement || !quoteAuthorElement) {
                return;
            }

            carouselContainer.style.opacity = '0';
            carouselContainer.style.transform = 'translateY(10px)';

            setTimeout(() => {
                quoteTextElement.innerText = quotes[index].text;
                quoteAuthorElement.innerText = quotes[index].author;

                carouselContainer.style.opacity = '1';
                carouselContainer.style.transform = 'translateY(0)';
            }, 300);

            indicators.forEach((btn, i) => {
                if (i === index) {
                    btn.classList.remove('w-2', 'bg-white/40');
                    btn.classList.add('w-8', 'bg-white');
                } else {
                    btn.classList.remove('w-8', 'bg-white');
                    btn.classList.add('w-2', 'bg-white/40');
                }
            });
        }

        function changeQuote(index) {
            currentIndex = index;
            updateQuote(currentIndex);
        }

        setInterval(() => {
            currentIndex = (currentIndex + 1) % quotes.length;
            updateQuote(currentIndex);
        }, 6000);

        function handleGoBack() {
            if (window.history.length > 1) {
                window.history.back();
            } else {
                window.location.href = @json($homeUrl);
            }
        }

        document.addEventListener('keydown', function (event) {
            if (event.target.tagName === 'INPUT' || event.target.tagName === 'TEXTAREA') {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                handleGoBack();
            }
        });
    </script>
</body>
</html>
