<!DOCTYPE html>
@php
  $eqTema = \App\Support\Tema::pilihan(auth()->user());
@endphp
<html lang="{{ app()->getLocale() === 'en' ? 'en' : 'id' }}" @if($eqTema) data-tema="{{ $eqTema }}" @endif style="{{ \App\Support\Tema::gaya(auth()->user()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="color-scheme" content="light dark">

{{-- Sama persis dengan layouts/app.blade.php: tema dipasang sebelum apa
     pun tergambar, supaya halaman Inertia tidak berkedip terang sesaat
     sebelum berubah gelap. --}}
{{-- nonce WAJIB ada di sini.

     Content-Security-Policy pada TajukKeamanan melarang skrip sebaris
     tanpa nonce. Tanpa atribut ini, skrip tema tidak dijalankan sama
     sekali — dan kegagalannya sunyi: tidak ada galat di sisi server,
     hanya halaman yang berkedip terang lalu berubah gelap, persis cacat
     yang skrip ini ada untuk mencegahnya. --}}
<script nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}">
(function(){
  /* Penanda bahwa JavaScript hidup. Layar pembuka (bagian/pembuka) hanya
     tampil dengan kelas ini: tanpa JavaScript tidak ada yang akan
     membuangnya, dan ia akan menutupi ringkasan <noscript> selamanya. */
  document.documentElement.classList.add('eq-js');
  var t = null;
  try{
    t = document.documentElement.getAttribute('data-tema') || localStorage.getItem('eqTema');
  }catch(e){}

  if(t !== 'gelap' && t !== 'terang'){
    t = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches
      ? 'gelap' : 'terang';
  }
  document.documentElement.setAttribute('data-tema', t);
})();
</script>

{{-- Judul dan keterangan berbagi, digambar SERVER.

     Aplikasi ini memakai Inertia tanpa SSR, jadi seluruh <title> dipasang
     JavaScript sesudah halaman tiba. Bagi orang itu tidak terasa; bagi
     apa pun yang tidak menjalankan JavaScript — pratinjau tautan di
     WhatsApp, LinkedIn, Telegram — halaman ini datang tanpa judul, tanpa
     uraian, dan tanpa gambar sama sekali.

     Ditaruh SEBELUM @inertiaHead supaya judul dari <Head> di sisi Vue
     tetap menang begitu halamannya hidup. Yang di sini berlaku untuk
     pembaca yang tidak pernah sampai ke tahap itu. --}}
@php($eqSeo = \App\Support\Seo::untuk(request()))
<title>{{ $eqSeo['judul'] }}</title>
<meta name="description" content="{{ $eqSeo['uraian'] }}">
<link rel="canonical" href="{{ $eqSeo['kanonik'] }}">
@unless($eqSeo['indeks'])
<meta name="robots" content="noindex, nofollow">
@endunless

<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ \App\Support\Seo::NAMA }}">
<meta property="og:locale" content="id_ID">
<meta property="og:title" content="{{ $eqSeo['judul'] }}">
<meta property="og:description" content="{{ $eqSeo['uraian'] }}">
<meta property="og:url" content="{{ $eqSeo['kanonik'] }}">
<meta property="og:image" content="{{ url($eqSeo['gambar']) }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $eqSeo['judul'] }}">
<meta name="twitter:description" content="{{ $eqSeo['uraian'] }}">
<meta name="twitter:image" content="{{ url($eqSeo['gambar']) }}">

{{-- Data terstruktur hanya di halaman pendaratan. Memasangnya di setiap
     halaman berarti menyatakan bahwa tiap alamat adalah aplikasinya
     sendiri — dan pernyataan yang berulang di dua ratus alamat bukan
     penekanan, melainkan kekeliruan yang diulang dua ratus kali. --}}
@if($eqSeo['indeks'] && request()->route()?->getName() === 'beranda')
<script type="application/ld+json" nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}">{!! \App\Support\Seo::dataTerstruktur() !!}</script>
{{-- FAQPage, diterbitkan HANYA di halaman yang benar-benar memuat
     akordeon tanya jawabnya, dan dibangun dari daftar yang sama dengan
     yang digambar di sana — lihat App\Support\TanyaJawab.

     Google menjatuhkan sanksi manual atas data terstruktur yang tidak
     sesuai dengan isi yang terlihat, jadi memasangnya di halaman yang
     tidak punya FAQ-nya lebih merugikan daripada tidak memasangnya
     sama sekali. --}}
<script type="application/ld+json" nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}">{!! json_encode(\App\Support\TanyaJawab::dataTerstruktur(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endif

{{-- Nonce untuk pramuat dinamis Vite (__vitePreload membaca meta ini).
     Wajib pada dokumen beriklan: di sana CSP memakai 'strict-dynamic',
     yang tidak lagi mempercayai 'self', sehingga pramuat halaman Vue yang
     tidak bernonce akan ditolak. Di dokumen lain tidak mengubah apa pun. --}}
<meta property="csp-nonce" nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}">

{{-- Google AdSense — App\Support\Iklan\Jaringan (PASANG Update 29).

     Meta google-adsense-account: bukti kepemilikan situs bagi AdSense,
     tanpa permintaan apa pun ke luar.

     Skripnya hanya untuk yang boleh melihat iklan, yaitu akun paket gratis.
     Pengunjung tanpa akun hanya melihatnya di tulisan Panduan, yang memakai
     tata letak Blade sendiri (publik/tata). Tidak pernah di halaman masuk,
     pembayaran, admin, cetak, atau formulir. Bersamanya TajukKeamanan
     melonggarkan CSP untuk dokumen ini saja. Dengan skrip ini, Iklan
     Otomatis yang dinyalakan di dasbor AdSense langsung tayang; banner di
     bawah isi halaman modul dipasang Components/IklanAdsense.vue. --}}
@if(\App\Support\Iklan\Jaringan::clientSah(\App\Support\Iklan\Jaringan::pengaturan()['adsense']['client']) && \App\Support\Iklan\Jaringan::hostDiizinkan())
<meta name="google-adsense-account" content="{{ \App\Support\Iklan\Jaringan::pengaturan()['adsense']['client'] }}">
@endif
{{-- Dokumen beriklan (Update 34): CSP-nya dilonggarkan untuk iklan walau
     skripnya belum tercetak (mis. layar Terkunci di alamat modul) — penanda
     ini memberi tahu resources/js/iklan.ts bahwa unit di halaman berikutnya
     boleh memuat skripnya sendiri. --}}
@php($iklanSkrip = \App\Support\Iklan\Jaringan::muatAdsense(request(), $page['component'] ?? null))
@if(request()->attributes->get(\App\Support\Iklan\Jaringan::DIMUAT) === true)
<meta name="eq-iklan" content="adsense">
@endif
@if($iklanSkrip)
@if(\App\Support\Iklan\Jaringan::pengaturan()['adsense']['npa'])
<script nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}">(window.adsbygoogle = window.adsbygoogle || []).requestNonPersonalizedAds = 1;</script>
@endif
<script async nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}" src="{{ \App\Support\Iklan\Jaringan::skripAdsense() }}" crossorigin="anonymous"></script>
@endif

{{-- Monetag Multitag (PASANG Update 51). MATI secara bawaan: tercetak hanya
     bila admin memilih letaknya di Monetisasi → Pengaturan, dan hanya di
     halaman depan (tamu) atau halaman beriklan akun paket gratis. Tidak pernah
     di halaman masuk, pembayaran, formulir, cetak, atau admin, dan tidak bagi
     admin atau paket berbayar (Jaringan::letakMultitag). Tagnya persis seperti
     yang diberikan Monetag, ditambah nonce: tanpanya CSP menolaknya. --}}
@php($multitag = \App\Support\Iklan\Jaringan::muatMultitag(request(), $page['component'] ?? null))
@if($multitag)
<script async nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}" src="{{ $multitag['skrip'] }}" data-zone="{{ $multitag['zona'] }}" data-cfasync="false"></script>
@endif

@inertiaHead

{{-- Huruf disajikan sendiri dari /fonts/, tidak lagi dari
     fonts.googleapis.com. Lihat resources/css/fonts.css. Berkasnya
     dimuat lewat app.css, jadi tidak ada lagi permintaan ke luar di
     sini — dan tidak ada lagi halaman yang tergambar dengan huruf
     cadangan ketika jaringannya tertutup. --}}
{{-- Alamatnya HARUS sama persis dengan url() di fonts.css, tanpa penanda
     versi. Dengan ?v=… peramban menganggapnya berkas lain: hasil preload
     tidak terpakai, hurufnya terunduh dua kali, dan konsol memperingatkan
     "preloaded but not used". --}}
{{-- Preload mengikuti huruf yang benar-benar dipakai layarnya: monitor
     PC berkerapatan rendah memakai 'Inter Tajam' statis ber-hinting
     (lihat fonts.css), layar rapat memakai Inter variabel. Preload yang
     tidak bersyarat mengunduh berkas yang tidak pernah dipakai. --}}
<link rel="preload" href="/fonts/inter-latin.woff2" as="font" type="font/woff2" crossorigin media="(min-resolution: 1.5dppx)">
<link rel="preload" href="/fonts/inter-tajam-400-latin.woff2" as="font" type="font/woff2" crossorigin media="(max-resolution: 1.49dppx)">
@vite(['resources/css/app.css', 'resources/js/inertia.ts'])
<link rel="icon" type="image/svg+xml" href="{{ \App\Support\Aset::v('brand/favicon.svg') }}">
<link rel="icon" href="{{ \App\Support\Aset::v('favicon.ico') }}" sizes="any">
<link rel="icon" type="image/png" href="{{ \App\Support\Aset::v('favicon-32.png') }}">
<link rel="apple-touch-icon" href="{{ \App\Support\Aset::v('apple-touch-icon.png') }}">
</head>
<body class="antialiased">

{{-- Lapisan gaya bersama — resources/css/eq-visual.css.

     Dulu disisipkan sebaris di sini: ±190 KB CSS di dalam HTML yang tidak
     pernah disimpan peramban, terunduh ulang pada setiap pemuatan penuh.
     Kini satu berkas ber-hash yang disimpan setahun; yang tersisa di HTML
     hanya tautannya.

     Tautannya tetap DI SINI, di <body>, bukan di <head> bersama app.css:
     CSS halaman yang dimuat belakangan disisipkan Vite ke <head>, jadi
     dengan tautan di sini urutan dokumennya — dan pemenang di antara
     aturan yang sama kuat — persis seperti ketika gayanya masih sebaris. --}}
@vite('resources/css/eq-visual.css')

{{-- Chart.js TIDAK lagi disisipkan di sini.

     Dulu partial tpkkp._chart memuatnya dari cdn.jsdelivr.net pada setiap
     halaman Inertia. Di jaringan tambang yang tertutup — tempat aplikasi
     ini justru dipakai — skripnya gagal dimuat dan grafiknya kosong tanpa
     satu pun penjelasan; Pages/Admin/Sistem.vue sudah ditulis ulang
     menjadi SVG karena persis itu.

     Kini pustakanya ikut dibundel lewat resources/js/bagan.ts, jadi ia
     tiba bersama halamannya. --}}

@include('bagian.pembuka')

@inertia

{{-- Ringkasan tanpa JavaScript (PASANG Update 48).

     Aplikasi ini tidak punya SSR: tanpa JavaScript, <div id="app"> kosong,
     dan perayap atau pembaca yang tidak menjalankan skrip hanya melihat
     halaman tanpa isi. Dua halaman pemasaran yang terbuka tanpa login
     mendapat judul, uraian, dan tautan nyata ke bacaan publik di sini.
     Teksnya sama dengan yang tergambar oleh Vue, bukan klaim tambahan.
     <noscript> tidak dirender ketika JavaScript hidup, jadi tidak ada
     landmark ganda atau kedipan. --}}
@if(\App\Support\Seo::punyaRingkasanNoscript(request()->route()?->getName()))
{{-- Dua baris php di bawah memakai bentuk sebaris. Jangan ganti dengan blok
     berpenutup: Blade mencari blok itu sebelum membuang komentar, mencocokkan
     pembuka sebaris pertama dengan penutup terdekat, dan merusak seluruh
     templat di antaranya. Komentar ini pun tidak boleh menyebut kedua kata
     kuncinya secara harfiah. --}}
@php($eqBeranda = request()->route()?->getName() === 'beranda')
@php($eqJudulNoscript = $eqBeranda ? 'Keselamatan tambang, terukur dan terbukti.' : 'Satu platform, dibeli utuh atau sepotong.')
<noscript>
  <main style="max-width:44rem;margin:0 auto;padding:2rem 1.15rem 3rem;background:#fff;color:#12181D;font:16px/1.65 system-ui,-apple-system,'Segoe UI',Roboto,sans-serif">
    <h1 style="font-size:1.8rem;line-height:1.2;margin:0 0 .75rem">{{ $eqJudulNoscript }}</h1>
    <p>{{ $eqSeo['uraian'] }}</p>
    <p>Tampilan lengkap halaman ini memerlukan JavaScript. Tanpa JavaScript, Anda tetap dapat membaca bahan berikut atau masuk ke akun.</p>
    <ul>
      <li><a style="color:#0F5C52" href="/panduan">Panduan keselamatan, kesehatan kerja, dan lingkungan tambang</a></li>
      @if($eqBeranda)
      <li><a style="color:#0F5C52" href="/katalog">Harga dan paket</a></li>
      @else
      <li><a style="color:#0F5C52" href="/">Beranda EQOHSEE</a></li>
      @endif
      <li><a style="color:#0F5C52" href="/tentang">Tentang EQOHSEE</a></li>
      <li><a style="color:#0F5C52" href="/hubungi-kami">Hubungi kami</a></li>
      <li><a style="color:#0F5C52" href="/kebijakan-privasi">Kebijakan privasi</a></li>
      <li><a style="color:#0F5C52" href="/login">Masuk</a></li>
    </ul>
  </main>
</noscript>
@endif
</body>
</html>
