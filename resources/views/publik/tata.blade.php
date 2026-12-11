<!DOCTYPE html>
@php
    /* Tata letak halaman terbuka berisi bacaan: Panduan dan halaman
       kepercayaan (PASANG Update 48).

       Blade biasa, bukan Inertia, dengan sengaja. Halaman ini harus utuh
       dari SATU permintaan HTTP: perayap, pratinjau tautan, dan pembaca
       di jaringan site tambang melihat teksnya tanpa menunggu bundel
       JavaScript. Satu-satunya skrip di sini kecil dan sebaris (tema
       gelap/terang), dan halaman tetap terbaca sepenuhnya tanpanya. */
    $nonce  = \App\Http\Middleware\TajukKeamanan::nonce();
    $dasar  = rtrim((string) config('app.url'), '/');
    $adsenseCfg = \App\Support\Iklan\Jaringan::pengaturan()['adsense'];
    $adsenseTerhubung = \App\Support\Iklan\Jaringan::clientSah($adsenseCfg['client'])
        && \App\Support\Iklan\Jaringan::hostDiizinkan();
    $iklan  = $iklan ?? null;
    $aktif  = $aktif ?? '';
    $nav = [
        ['panduan', 'Panduan', route('panduan.indeks')],
        ['harga', 'Harga dan paket', route('katalog.publik')],
        ['tentang', 'Tentang', route('publik.tentang')],
        ['kontak', 'Hubungi kami', route('publik.kontak')],
    ];
@endphp
<html lang="id" @if(!empty($tema)) data-tema="{{ $tema }}" @endif>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">

{{-- Tema dipasang sebelum apa pun tergambar (urutan sama dengan
     app-inertia.blade.php): pilihan tersimpan, lalu setelan perangkat.
     Tanpa JavaScript, CSS jatuh ke prefers-color-scheme. --}}
<script nonce="{{ $nonce }}">
(function(){
  var t = null;
  try{ t = document.documentElement.getAttribute('data-tema') || localStorage.getItem('eqTema'); }catch(e){}
  if(t !== 'gelap' && t !== 'terang'){
    t = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'gelap' : 'terang';
  }
  document.documentElement.setAttribute('data-tema', t);
})();
</script>

<title>{{ $seo['judul'] }}</title>
<meta name="description" content="{{ $seo['uraian'] }}">
<link rel="canonical" href="{{ $seo['kanonik'] }}">
@unless($seo['indeks'])
<meta name="robots" content="noindex, nofollow">
@endunless

<meta property="og:type" content="{{ $seo['tipe'] }}">
<meta property="og:site_name" content="{{ \App\Support\Seo::NAMA }}">
<meta property="og:locale" content="id_ID">
<meta property="og:title" content="{{ $seo['judul'] }}">
<meta property="og:description" content="{{ $seo['uraian'] }}">
<meta property="og:url" content="{{ $seo['kanonik'] }}">
<meta property="og:image" content="{{ url($seo['gambar']) }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
@if($seo['tipe'] === 'article' && $seo['terbit'])
<meta property="article:published_time" content="{{ $seo['terbit'] }}">
<meta property="article:modified_time" content="{{ $seo['diperbarui'] ?? $seo['terbit'] }}">
<meta property="article:publisher" content="{{ $dasar }}">
@endif
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $seo['judul'] }}">
<meta name="twitter:description" content="{{ $seo['uraian'] }}">
<meta name="twitter:image" content="{{ url($seo['gambar']) }}">

@foreach($seo['jsonld'] as $blok)
<script type="application/ld+json" nonce="{{ $nonce }}">{!! json_encode($blok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endforeach

{{-- Google AdSense. Meta kepemilikan situs ada di setiap halaman terbuka;
     skripnya HANYA bila halaman ini memasang unit (tulisan Panduan, bagi
     pengunjung yang boleh melihat iklan). Penjaganya
     Jaringan::untukBlade, yang juga menandai CSP dokumen ini. --}}
@if($adsenseTerhubung)
<meta name="google-adsense-account" content="{{ $adsenseCfg['client'] }}">
@endif
@if($iklan)
@if($iklan['npa'])
<script nonce="{{ $nonce }}">(window.adsbygoogle = window.adsbygoogle || []).requestNonPersonalizedAds = 1;</script>
@endif
<script async nonce="{{ $nonce }}" src="{{ \App\Support\Iklan\Jaringan::skripAdsense() }}" crossorigin="anonymous"></script>
@endif

{{-- Monetag Multitag (PASANG Update 51): mati secara bawaan, dan hanya di
     daftar Panduan serta tulisan Panduan yang TIDAK memuat unit AdSense
     (admin memilih letaknya di Monetisasi → Pengaturan). Halaman kepercayaan
     (Tentang, Hubungi kami, Kebijakan redaksi, Syarat layanan) memakai tata
     letak yang sama, tetapi Jaringan::letakMultitag hanya mengenal rute
     panduan.indeks dan panduan.artikel di sini, jadi mereka tidak pernah
     dipasangi. --}}
@php($multitag = \App\Support\Iklan\Jaringan::muatMultitag(request(), null, $iklan !== null))
@if($multitag)
<script async nonce="{{ $nonce }}" src="{{ $multitag['skrip'] }}" data-zone="{{ $multitag['zona'] }}" data-cfasync="false"></script>
@endif

{{-- Huruf mengikuti kerapatan layar, sama seperti app-inertia.blade.php:
     layar rapat memakai Inter dan Archivo variabel, monitor PC memakai
     berkas statis ber-hinting. Alamatnya sama persis dengan url() di
     fonts.css supaya hasil preload terpakai. --}}
<link rel="preload" href="/fonts/inter-latin.woff2" as="font" type="font/woff2" crossorigin media="(min-resolution: 1.5dppx)">
<link rel="preload" href="/fonts/archivo-latin.woff2" as="font" type="font/woff2" crossorigin media="(min-resolution: 1.5dppx)">
<link rel="preload" href="/fonts/inter-tajam-400-latin.woff2" as="font" type="font/woff2" crossorigin media="(max-resolution: 1.49dppx)">
<link rel="preload" href="/fonts/archivo-tajam-800-latin.woff2" as="font" type="font/woff2" crossorigin media="(max-resolution: 1.49dppx)">
@vite('resources/css/publik.css')
<link rel="icon" type="image/svg+xml" href="{{ \App\Support\Aset::v('brand/favicon.svg') }}">
<link rel="icon" href="{{ \App\Support\Aset::v('favicon.ico') }}" sizes="any">
<link rel="icon" type="image/png" href="{{ \App\Support\Aset::v('favicon-32.png') }}">
<link rel="apple-touch-icon" href="{{ \App\Support\Aset::v('apple-touch-icon.png') }}">
</head>
<body class="pb">
<a class="pb-lewati" href="#isi">Lewati ke isi</a>

<header class="pb-kepala">
  <div class="pb-lebar pb-kepala-isi">
    <a class="pb-merek" href="{{ url('/') }}" aria-label="EQOHSEE, ke halaman depan">
      <img src="/brand/eqohsee-navbar-dark.svg" alt="" width="167" height="30">
    </a>

    <nav class="pb-nav" aria-label="Utama">
      @foreach($nav as [$kunci, $nama, $tujuan])
        <a href="{{ $tujuan }}" @if($aktif === $kunci) aria-current="page" @endif>{{ $nama }}</a>
      @endforeach
    </nav>

    <div class="pb-aksi">
      <button type="button" class="pb-ikon-tombol" id="pb-tema" aria-pressed="false" aria-label="Tema gelap" title="Tema gelap">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.2A8.5 8.5 0 0 1 9.8 3.5a8.5 8.5 0 1 0 10.7 10.7Z"/></svg>
      </button>
      @if(auth()->check())
        <a class="pb-tombol" href="{{ route('dashboard') }}">Buka aplikasi</a>
      @else
        <a class="pb-tombol" href="{{ route('login') }}">Masuk</a>
      @endif
    </div>
  </div>
</header>

<main id="isi" tabindex="-1">
@yield('isi')
</main>

<footer class="pb-kaki">
  <div class="pb-lebar pb-kaki-isi">
    <div class="pb-kaki-merek">
      <img src="/brand/eqohsee-navbar-dark.svg" alt="EQOHSEE" width="145" height="26">
      <p>Platform terpadu keselamatan pertambangan. Panduan di situs ini ditulis untuk dibaca siapa pun, tanpa akun.</p>
    </div>

    <nav class="pb-kaki-daftar" aria-label="Baca">
      <h2>Baca</h2>
      <ul>
        <li><a href="{{ route('panduan.indeks') }}">Semua panduan</a></li>
        @foreach(\App\Support\Panduan::KATEGORI as $kunci => [$nama])
          <li><a href="{{ route('panduan.indeks') }}#{{ $kunci }}">{{ $nama }}</a></li>
        @endforeach
      </ul>
    </nav>

    <nav class="pb-kaki-daftar" aria-label="EQOHSEE">
      <h2>EQOHSEE</h2>
      <ul>
        <li><a href="{{ route('publik.tentang') }}">Tentang</a></li>
        <li><a href="{{ route('publik.kontak') }}">Hubungi kami</a></li>
        <li><a href="{{ route('publik.redaksi') }}">Kebijakan redaksi</a></li>
        <li><a href="{{ route('publik.syarat') }}">Syarat layanan</a></li>
        <li><a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a></li>
        <li><a href="{{ route('hukum.privacy') }}" lang="en">Privacy policy</a></li>
        <li><a href="{{ route('katalog.publik') }}">Harga dan paket</a></li>
      </ul>
    </nav>
  </div>
  <div class="pb-lebar pb-kaki-hak">
    <p>© {{ now()->year }} EQOHSEE</p>
  </div>
</footer>

<script nonce="{{ $nonce }}">
(function(){
  var h = document.documentElement, b = document.getElementById('pb-tema');
  function gelap(){ return h.getAttribute('data-tema') === 'gelap'; }
  function tandai(){ if(b) b.setAttribute('aria-pressed', gelap() ? 'true' : 'false'); }
  if(b){
    b.addEventListener('click', function(){
      var t = gelap() ? 'terang' : 'gelap';
      h.setAttribute('data-tema', t);
      try{ localStorage.setItem('eqTema', t); }catch(e){}
      tandai();
    });
    tandai();
  }
  /* Daftar isi terbuka di layar lebar dan tertutup di ponsel; tanpa
     JavaScript ia tetap terbuka, dan itu tidak merugikan siapa pun. */
  var d = document.querySelector('details.pb-daftar');
  if(d && window.matchMedia && window.matchMedia('(max-width: 959px)').matches) d.removeAttribute('open');
})();
</script>
</body>
</html>
