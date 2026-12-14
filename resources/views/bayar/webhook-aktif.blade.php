{{-- Halaman yang tampil bila alamat webhook gateway dibuka di peramban
     (Update 61; Update 60 menjawab teks polos).

     Gateway selalu mengirim POST ke alamat yang sama; halaman ini hanya
     untuk orang yang memeriksa alamatnya. Blade biasa tanpa JavaScript:
     tidak ada yang perlu dimuat, dan tetap terbaca di jaringan tambang.

     TIDAK menyebut apakah kunci gateway terpasang, kapan notifikasi
     terakhir masuk, atau angka apa pun dari basis data — halaman ini
     terbuka bagi siapa saja yang tahu alamatnya. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="dark">
<title>Webhook {{ $nama }} aktif · EQOHSEE</title>
<link rel="icon" type="image/svg+xml" href="{{ \App\Support\Aset::v('brand/favicon.svg') }}">
<style>
*{box-sizing:border-box}
html,body{margin:0;min-height:100%}
body{position:relative;overflow-x:hidden;color:#E6F0EC;
  background:linear-gradient(180deg,#062320 0%,#0B2E29 55%,#0E3A33 100%) fixed;
  font:15px/1.6 Inter,ui-sans-serif,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;-webkit-text-size-adjust:100%}
.kontur{position:fixed;top:0;right:0;bottom:0;left:0;pointer-events:none;opacity:.9;
  background:url('{{ \App\Support\Aset::v('brand/kontur-publik-putih.svg') }}') center/cover no-repeat}
.bungkus{position:relative;max-width:34rem;margin:0 auto;padding:3.2rem 1.15rem 2.5rem}
.merek{display:block;text-align:center}
.merek img.lambang{display:block;width:72px;height:72px;margin:0 auto}
.merek img.kata{display:block;width:164px;height:auto;margin:16px auto 0}
.semboyan{margin:6px 0 0;text-align:center;color:#8FB0A8;font-size:12px;letter-spacing:.08em}
.kartu{margin-top:2.2rem;padding:1.6rem 1.4rem 1.4rem;border-radius:20px;
  background:rgba(255,255,255,.055);border:1px solid rgba(169,207,94,.24);
  box-shadow:0 24px 60px rgba(0,0,0,.35),inset 0 1px 0 rgba(255,255,255,.06);backdrop-filter:blur(6px)}
.status{display:inline-block;padding:5px 12px 5px 10px;border-radius:99px;
  background:rgba(169,207,94,.14);border:1px solid rgba(169,207,94,.35);
  color:#C7E39A;font-size:11.5px;font-weight:700;letter-spacing:.1em}
.titik{display:inline-block;width:8px;height:8px;margin-right:7px;border-radius:50%;vertical-align:1px;
  background:#A9CF5E;box-shadow:0 0 0 0 rgba(169,207,94,.6);animation:denyut 1.8s ease-out infinite}
h1{margin:.9rem 0 .4rem;font-size:1.5rem;line-height:1.25;letter-spacing:-.02em;color:#FFFFFF}
.ket{margin:0;color:#B7CCC6}
dl{margin:1.4rem 0 0;padding:0;border-top:1px solid rgba(169,207,94,.18)}
.baris{padding:.75rem 0;border-bottom:1px solid rgba(169,207,94,.12)}
dt{margin:0;color:#8FB0A8;font-size:11.5px;font-weight:600;letter-spacing:.08em;text-transform:uppercase}
dd{margin:.2rem 0 0;color:#FFFFFF;font-weight:600;word-break:break-all}
code{font:13px/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;color:#DDEFC0}
.catatan{margin:1.2rem 0 0;padding:.85rem 1rem;border-radius:12px;background:rgba(19,128,107,.18);
  border:1px solid rgba(63,181,154,.28);color:#CFE3DD;font-size:13.5px}
.catatan b{color:#FFFFFF}
footer{margin-top:2rem;text-align:center;color:#6F918A;font-size:12px}
footer a{color:#A9CF5E;text-decoration:none;font-weight:600}
footer a:hover,footer a:focus-visible{text-decoration:underline}
@keyframes denyut{0%{box-shadow:0 0 0 0 rgba(169,207,94,.6)}70%{box-shadow:0 0 0 9px rgba(169,207,94,0)}100%{box-shadow:0 0 0 0 rgba(169,207,94,0)}}
@media (prefers-reduced-motion:reduce){.titik{animation:none}}
@media (min-width:640px){.bungkus{padding-top:5rem}.kartu{padding:2rem 2rem 1.6rem}h1{font-size:1.7rem}}
</style>
</head>
<body>
<div class="kontur" aria-hidden="true"></div>
<main class="bungkus">
  <div class="merek">
    <img class="lambang" src="{{ \App\Support\Aset::v('brand/eqohsee-icon-dark.svg') }}" alt="" width="72" height="72">
    <img class="kata" src="{{ \App\Support\Aset::v('brand/eqohsee-wordmark-dark.svg') }}" alt="EQOHSEE" width="164" height="23">
    <p class="semboyan">Safe Today · Sustainable Tomorrow</p>
  </div>

  <section class="kartu" aria-labelledby="judul">
    <span class="status"><span class="titik" aria-hidden="true"></span>AKTIF</span>
    <h1 id="judul">Webhook {{ $nama }} siap menerima notifikasi</h1>
    <p class="ket">Alamat ini dipakai server {{ $nama }} untuk mengabarkan pembayaran ke EQOHSEE secara otomatis.</p>

    <dl>
      <div class="baris"><dt>Gateway</dt><dd>{{ $nama }}</dd></div>
      <div class="baris"><dt>Alamat notifikasi</dt><dd><code>{{ $alamat }}</code></dd></div>
      <div class="baris"><dt>Metode yang diterima</dt><dd>POST, ditandatangani {{ $nama }}</dd></div>
      <div class="baris"><dt>Diperiksa</dt><dd>{{ $waktu }} WIB</dd></div>
    </dl>

    <p class="catatan"><b>Membuka halaman ini tidak memproses pembayaran apa pun.</b>
      Notifikasi yang tanda tangannya tidak sah ditolak dan tidak pernah mengubah tagihan.</p>
  </section>

  <footer>
    <a href="{{ url('/') }}">eqohsee.id</a> · Platform K3 &amp; SMKP pertambangan
  </footer>
</main>
</body>
</html>
