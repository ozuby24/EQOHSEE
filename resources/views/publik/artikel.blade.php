@extends('publik.tata')
@use('App\Support\Panduan')

{{-- Satu tulisan Panduan.

     Urutan di kolom baca, dan alasannya:
       isi (dengan SATU iklan di sela bagian tengah, bila tulisannya cukup
       panjang) → rujukan → batas tulisan → kotak "Di EQOHSEE".
     Rujukan dan batas ada sebelum kotak produk: pembaca yang datang untuk
     belajar menemukan dasar tulisannya lebih dulu, bukan ajakan membeli.
     Setelah kolom baca: tulisan lain, lalu satu unit multipleks. Hanya dua
     unit per tulisan, jauh di bawah layar pertama, tidak pernah di antara
     judul dan paragraf pertamanya. --}}

@section('isi')
@php
    $jumlahBagian = count($isi['bagian']);
    $sisipIklan = $jumlahBagian >= 4 ? intdiv($jumlahBagian, 2) - 1 : null;
    $diperbarui = $a['diperbarui']->ne($a['terbit']);
@endphp

<div class="pb-lebar">
  <nav class="pb-remah" aria-label="Jejak halaman">
    <ol>
      <li><a href="{{ url('/') }}">Beranda</a></li>
      <li><a href="{{ route('panduan.indeks') }}">Panduan</a></li>
      <li><a href="{{ route('panduan.indeks') }}#{{ $a['kategori'] }}">{{ $a['kategoriNama'] }}</a></li>
    </ol>
  </nav>

  <header class="pb-kepala-tulisan">
    <p class="pb-label">{{ $a['kategoriNama'] }}</p>
    <h1>{{ $a['judul'] }}</h1>
    <p class="pb-lead">{{ $a['ringkas'] }}</p>
    <div class="pb-byline">
      <span><strong>Redaksi EQOHSEE</strong></span>
      <span>Terbit <time datetime="{{ $a['terbit']->toDateString() }}">{{ Panduan::tanggal($a['terbit']) }}</time></span>
      @if($diperbarui)
      <span>Diperbarui <time datetime="{{ $a['diperbarui']->toDateString() }}">{{ Panduan::tanggal($a['diperbarui']) }}</time></span>
      @endif
      <span>{{ $a['waktuBaca'] }} menit baca</span>
    </div>
  </header>
</div>

<div class="pb-lebar pb-tulisan">
  <details class="pb-daftar" open>
    <summary>Di halaman ini</summary>
    <nav aria-label="Daftar isi tulisan">
      <ol>
        @foreach($isi['daftarIsi'] as $d)
        <li><a href="#{{ $d['id'] }}">{{ $d['teks'] }}</a></li>
        @endforeach
        @if(! empty($a['rujukan']))
        <li><a href="#rujukan">Rujukan</a></li>
        @endif
      </ol>
    </nav>
  </details>

  <article class="pb-baca">
    @foreach($isi['bagian'] as $i => $html)
      {!! $html !!}
      @if($sisipIklan !== null && $i === $sisipIklan)
        @include('publik.iklan', ['jenis' => 'artikel'])
      @endif
    @endforeach

    @if(! empty($a['rujukan']))
    <section class="pb-rujukan" aria-labelledby="rujukan">
      <h2 id="rujukan">Rujukan</h2>
      <ol>
        @foreach($a['rujukan'] as $r)
        <li>{{ $r }}</li>
        @endforeach
      </ol>
    </section>
    @endif

    <p class="pb-batas">Tulisan ini panduan umum, bukan nasihat hukum. Baca sumber aslinya dan ikuti prosedur resmi di tempat Anda bekerja. Menemukan kesalahan? <a href="{{ route('publik.kontak') }}#koreksi">Kirim koreksi</a>. Cara redaksi menyusun dan memperbarui tulisan dijelaskan di <a href="{{ route('publik.redaksi') }}">Kebijakan redaksi</a>.</p>

    @if(! empty($a['modul']))
    <section class="pb-modul" aria-labelledby="di-eqohsee">
      <h2 id="di-eqohsee">Di EQOHSEE</h2>
      <p>Bagian platform yang berkaitan dengan topik ini.</p>
      <dl>
        @foreach($a['modul'] as $m)
        <dt>{{ $m['nama'] }}</dt>
        <dd>{{ $m['ket'] }}</dd>
        @endforeach
      </dl>
      <p class="pb-modul-aksi"><a class="pb-tombol-teal" href="{{ route('katalog.publik') }}">Lihat paket dan harga</a></p>
    </section>
    @endif
  </article>
</div>

@if(! empty($terkait))
<section class="pb-terkait" aria-labelledby="pb-terkait-j">
  <div class="pb-lebar">
    <h2 id="pb-terkait-j">Tulisan lain</h2>
    <ul class="pb-baris">
      @foreach($terkait as $t)
      <li>
        <a href="{{ Panduan::alamat($t) }}">
          <strong>{{ $t['judul'] }}</strong>
          <span>{{ $t['ringkas'] }}</span>
          <small>{{ $t['kategoriNama'] }} · {{ $t['waktuBaca'] }} menit baca</small>
        </a>
      </li>
      @endforeach
    </ul>
    @include('publik.iklan', ['jenis' => 'multipleks'])
  </div>
</section>
@endif
@endsection
