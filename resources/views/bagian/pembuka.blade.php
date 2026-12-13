{{-- Layar pembuka (PASANG Update 57).

     Aplikasi ini tidak punya SSR: sampai skrip Vite tiba dan halaman
     pertama selesai dirakit, <div id="app"> kosong. Di sambungan site
     tambang itu bisa beberapa detik layar putih polos, yang terbaca
     sebagai aplikasi rusak lalu dimuat ulang — justru mengunduh semuanya
     lagi dari awal.

     Layar ini mengisi jeda itu, dan dibuang resources/js/inertia.ts
     begitu halaman pertama terpasang. Tiga hal menjaganya tetap ringan:

     1. Tidak ada skrip. Seluruh gerakannya CSS; gambarnya tiga SVG kecil
        yang sudah dipakai di tempat lain (dan ikon yang sama dengan
        favicon), jadi tidak ada unduhan baru yang berarti.
     2. Muncul TERTUNDA 300 md. Kunjungan berikutnya, ketika skripnya sudah
        tersimpan di peramban, selesai sebelum itu — layar ini tidak pernah
        terlihat, tidak berkedip.
     3. Tersembunyi bila JavaScript mati (html tanpa kelas eq-js). Tanpa
        JavaScript ia tidak akan pernah dibuang, dan akan menutupi
        ringkasan <noscript> selamanya.

     Gaya sebaris diizinkan CSP (style-src 'unsafe-inline', lihat
     TajukKeamanan); skrip sebaris tidak, dan karena itu tidak ada.

     Tanpa `inset`: Safari sebelum 14.1 (iPhone lama yang masih banyak di
     site) tidak mengenalnya, dan layar `position:fixed` tanpa ukuran
     menyusut ke isinya sendiri — logo terpojok, bukan layar penuh.
     Tulis top/right/bottom/left.

     Gaya SENGAJA sebaris, bukan di app.css: di sambungan yang lambat
     app.css itu sendiri yang sedang ditunggu. Batas 5 KB CSS sebaris
     (BobotHalamanTest) berlaku — jaga tetap ringkas.

     prefers-reduced-motion: semua gerakan berhenti, kecuali tautan muat
     ulang yang tetap muncul belakangan. Cincinnya tetap tergambar sebagai
     tanda bahwa halamannya sedang dimuat. --}}
@php($eqEn = app()->getLocale() === 'en')
<style>
html:not(.eq-js) #eq-pembuka{display:none}
.eq-pembuka{position:fixed;top:0;right:0;bottom:0;left:0;z-index:2147483000;overflow:hidden;
  background:linear-gradient(180deg,#062320 0%,#0B2E29 55%,#0E3A33 100%);color:#E6F0EC;
  font:500 14px/1.5 Inter,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
  opacity:0;animation:eq-pembuka-muncul .3s ease-out .3s forwards}
.eq-pembuka.is-selesai{animation:eq-pembuka-hilang .28s ease-in forwards;pointer-events:none}
.eq-pembuka-kontur{position:absolute;top:-12%;right:-12%;bottom:-12%;left:-12%;background:url('{{ \App\Support\Aset::v('brand/kontur-publik-putih.svg') }}') center/cover no-repeat;
  opacity:.9;animation:eq-pembuka-geser 18s ease-in-out infinite alternate}
.eq-pembuka-isi{position:absolute;left:50%;top:46%;width:calc(100% - 3rem);max-width:340px;transform:translate(-50%,-50%);
  display:flex;flex-direction:column;align-items:center;text-align:center}
.eq-pembuka-lambang{position:relative;width:148px;height:148px;display:grid;place-items:center}
.eq-pembuka-lambang::before{content:'';position:absolute;top:-26px;right:-26px;bottom:-26px;left:-26px;border-radius:50%;
  background:radial-gradient(closest-side,rgba(169,207,94,.26),rgba(169,207,94,0));animation:eq-pembuka-napas 1.6s ease-in-out infinite}
.eq-pembuka-cincin,.eq-pembuka-cincin::before{position:absolute;top:0;right:0;bottom:0;left:0;border-radius:50%}
.eq-pembuka-cincin{border:3px solid rgba(169,207,94,.16)}
.eq-pembuka-cincin::before{content:'';top:-3px;right:-3px;bottom:-3px;left:-3px;
  background:conic-gradient(from 0deg,rgba(63,181,154,0) 0 58%,#3FB59A 72%,#A9CF5E 92%,rgba(169,207,94,0) 92.5%);
  -webkit-mask:radial-gradient(farthest-side,transparent calc(100% - 3px),#000 calc(100% - 3px));
          mask:radial-gradient(farthest-side,transparent calc(100% - 3px),#000 calc(100% - 3px));
  animation:eq-pembuka-putar 1.3s linear infinite}
.eq-pembuka-lambang img{position:relative;width:84px;height:84px;animation:eq-pembuka-napas 1.6s ease-in-out infinite}
.eq-pembuka-merek{display:block;width:176px;height:auto;margin-top:30px}
.eq-pembuka-teks{margin:14px 0 0;color:#9FB9B2;font-size:14px}
.eq-pembuka-pita{position:relative;width:220px;max-width:70vw;height:8px;margin-top:20px;border-radius:99px;overflow:hidden;
  background:repeating-linear-gradient(-45deg,#13806B 0 10px,#8BB243 10px 20px);background-size:28.28px 28.28px;
  box-shadow:0 0 0 1px rgba(169,207,94,.25),0 0 18px rgba(169,207,94,.18);animation:eq-pembuka-pita .7s linear infinite}
.eq-pembuka-tip{position:absolute;left:50%;bottom:max(1.5rem,env(safe-area-inset-bottom));width:calc(100% - 3rem);max-width:340px;
  transform:translateX(-50%);box-sizing:border-box;padding:14px 16px;border-radius:16px;text-align:left;
  background:rgba(255,255,255,.06);border:1px solid rgba(169,207,94,.22);backdrop-filter:blur(4px)}
.eq-pembuka-tip b{display:inline-block;padding:2px 9px;border-radius:99px;background:rgba(169,207,94,.18);color:#C7E39A;
  font-size:10.5px;font-weight:700;letter-spacing:.08em}
.eq-pembuka-tip p{margin:8px 0 0;color:#E6F0EC;font-size:13.5px;line-height:1.5}
.eq-pembuka-ulang{position:absolute;top:100%;left:50%;transform:translateX(-50%);white-space:nowrap;margin-top:16px;color:#C7E39A;font-size:12.5px;font-weight:600;text-underline-offset:3px;
  opacity:0;visibility:hidden;animation:eq-pembuka-muncul .3s ease-out 10s forwards}
.eq-pembuka-ulang:focus-visible{outline:2px solid #A9CF5E;outline-offset:3px;border-radius:4px}
@keyframes eq-pembuka-muncul{to{opacity:1;visibility:visible}}
@keyframes eq-pembuka-hilang{from{opacity:1}to{opacity:0;visibility:hidden}}
@keyframes eq-pembuka-putar{to{transform:rotate(360deg)}}
@keyframes eq-pembuka-napas{0%,100%{transform:scale(.96)}50%{transform:scale(1.04)}}
@keyframes eq-pembuka-pita{to{background-position:28.28px 0}}
@keyframes eq-pembuka-geser{from{transform:translate3d(-2%,-1%,0)}to{transform:translate3d(2%,1.5%,0)}}
@media (max-height:600px){.eq-pembuka-tip{display:none}.eq-pembuka-isi{top:50%}}
@media (prefers-reduced-motion:reduce){
  .eq-pembuka{animation-duration:.01s}
  .eq-pembuka-kontur,.eq-pembuka-lambang::before,.eq-pembuka-cincin::before,.eq-pembuka-lambang img,.eq-pembuka-pita{animation:none}
}
</style>
<div id="eq-pembuka" class="eq-pembuka" role="status" aria-live="polite">
  <div class="eq-pembuka-kontur" aria-hidden="true"></div>
  <div class="eq-pembuka-isi">
    <div class="eq-pembuka-lambang" aria-hidden="true">
      <span class="eq-pembuka-cincin"></span>
      <img src="{{ \App\Support\Aset::v('brand/eqohsee-icon-dark.svg') }}" alt="" width="84" height="84" decoding="async">
    </div>
    <img class="eq-pembuka-merek" src="{{ \App\Support\Aset::v('brand/eqohsee-wordmark-dark.svg') }}" alt="EQOHSEE" width="176" height="25" decoding="async">
    <p class="eq-pembuka-teks">{{ $eqEn ? 'Preparing your HSE workspace…' : 'Menyiapkan ruang kerja K3…' }}</p>
    <div class="eq-pembuka-pita" aria-hidden="true"></div>
    <a class="eq-pembuka-ulang" href="{{ request()->fullUrl() }}">{{ $eqEn ? 'Still loading? Reload the page' : 'Masih memuat? Muat ulang halaman' }}</a>
  </div>
  <div class="eq-pembuka-tip">
    <b>{{ $eqEn ? 'SAFETY TIP' : 'TIP K3' }}</b>
    <p>{{ \App\Support\TipK3::acak() }}</p>
  </div>
</div>
