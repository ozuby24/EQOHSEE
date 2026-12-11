@extends('publik.tata')
@use('App\Support\Panduan')

{{-- Indeks Panduan.
     Dibaca perayap dan pembaca tanpa JavaScript, jadi seluruh daftar
     tulisan ada di HTML, bukan dimuat kemudian. Tanpa iklan: halaman
     indeks hanya berisi daftar tautan, dan iklan di atas daftar tautan
     adalah pola "halaman navigasi tanpa isi" yang justru dihindari. --}}

@section('isi')
@php
    $lain = collect($kelompok)->skip(1)->map(fn ($k) => $k['tulisan'][0])->take(3);
@endphp

<section class="pb-sampul" aria-labelledby="pb-judul">
  <div class="pb-lebar">
    <h1 id="pb-judul">Panduan keselamatan, kesehatan kerja, dan lingkungan tambang</h1>
    <p><strong>{{ $jumlah }} tulisan</strong> untuk pengawas, petugas K3, dan kepala teknik tambang. Gratis dibaca, tanpa akun.</p>
    <p class="pb-catatan">Panduan umum, bukan nasihat hukum dan bukan pengganti peraturan atau prosedur resmi perusahaan Anda. <a href="{{ route('publik.redaksi') }}">Cara redaksi bekerja</a>.</p>
  </div>
</section>

@if($unggulan)
<section class="pb-unggulan" aria-labelledby="pb-unggulan-j">
  <div class="pb-lebar">
    <div>
      <p class="pb-label">{{ $unggulan['kategoriNama'] }}</p>
      <h2 class="pb-unggulan-judul" id="pb-unggulan-j"><a href="{{ Panduan::alamat($unggulan) }}">{{ $unggulan['judul'] }}</a></h2>
      <p class="pb-unggulan-ringkas">{{ $unggulan['ringkas'] }}</p>
      <p class="pb-meta">{{ $unggulan['waktuBaca'] }} menit baca · Diperbarui {{ Panduan::tanggal($unggulan['diperbarui']) }}</p>
    </div>

    @if($lain->isNotEmpty())
    <div class="pb-daftar-singkat">
      <h2>Dari kategori lain</h2>
      <ol>
        @foreach($lain as $t)
        <li>
          <div>
            <a href="{{ Panduan::alamat($t) }}">{{ $t['judul'] }}</a>
            <span>{{ $t['kategoriNama'] }} · {{ $t['waktuBaca'] }} menit baca</span>
          </div>
        </li>
        @endforeach
      </ol>
    </div>
    @endif
  </div>
</section>
@endif

@foreach($kelompok as $k)
<section class="pb-kategori" id="{{ $k['kunci'] }}" aria-labelledby="k-{{ $k['kunci'] }}">
  <div class="pb-lebar">
    <div class="pb-kategori-kepala">
      <h2 id="k-{{ $k['kunci'] }}">{{ $k['nama'] }}</h2>
      <p>{{ $k['uraian'] }}</p>
    </div>
    <ul class="pb-baris">
      @foreach($k['tulisan'] as $t)
      <li>
        <a href="{{ Panduan::alamat($t) }}">
          <strong>{{ $t['judul'] }}</strong>
          <span>{{ $t['ringkas'] }}</span>
          <small>{{ $t['waktuBaca'] }} menit baca</small>
        </a>
      </li>
      @endforeach
    </ul>
  </div>
</section>
@endforeach

<section class="pb-penutup" aria-label="Catatan penutup">
  <div class="pb-lebar">
    <p>Ada topik yang perlu dibahas? <a href="{{ route('publik.kontak') }}">Kirim usulan lewat halaman Hubungi kami</a>.</p>
    <p>EQOHSEE sendiri adalah platform untuk menjalankan praktik yang dibahas di sini, dari inspeksi dan izin kerja sampai audit SMKP. <a href="{{ route('katalog.publik') }}">Lihat paket dan harga</a>.</p>
  </div>
</section>
@endsection
