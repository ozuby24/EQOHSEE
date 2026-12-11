{{--
    Satu unit AdSense di halaman bacaan.

    Dipanggil dengan:
      $jenis  artikel | multipleks | tampilan  (kunci unit di Monetisasi)
      $iklan  hasil Jaringan::untukBlade(), atau null

    Tanpa $iklan (pembaca berbayar, pengaturan mati, klien belum diisi,
    host tak diizinkan) atau tanpa nomor unit untuk jenis ini: tidak ada
    satu byte pun yang dicetak, jadi tidak ada kotak kosong berlabel.
--}}
@php
    $unitIni = $iklan['unit'][$jenis] ?? null;
@endphp
@if($iklan && $unitIni)
<aside class="pb-iklan{{ isset($kelas) ? ' '.$kelas : '' }}" aria-label="Iklan">
  <span aria-hidden="true">Iklan</span>
  <ins class="adsbygoogle"
       data-ad-client="{{ $iklan['client'] }}"
       data-ad-slot="{{ $unitIni['slot'] }}"
       @if($iklan['uji']) data-adtest="on" @endif
       @if($jenis === 'artikel') data-ad-layout="in-article" data-ad-format="fluid"
       @elseif($jenis === 'multipleks') data-ad-format="autorelaxed"
       @else data-ad-format="auto" data-full-width-responsive="true" @endif></ins>
  <script nonce="{{ \App\Http\Middleware\TajukKeamanan::nonce() }}">(adsbygoogle = window.adsbygoogle || []).push({});</script>
</aside>
@endif
