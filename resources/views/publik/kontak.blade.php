@extends('publik.tata')

{{-- Hubungi kami. Nomor dan surel datang dari konfigurasi yang sama
     dengan halaman depan dan etalase (config/pembelian.php), bukan
     salinan. Jalur yang kosong tidak dicetak, jadi tidak ada tautan mati. --}}

@section('isi')
<section class="pb-sampul" aria-labelledby="pb-judul">
  <div class="pb-lebar">
    <h1 id="pb-judul">Hubungi kami</h1>
    <p>Pilih jalur yang sesuai dengan keperluan Anda.</p>
  </div>
</section>

<div class="pb-halaman">
  <div class="pb-lebar">
    <div>
      <dl class="pb-kontak">
        @if($kontak['wa'] || $kontak['lain'] || $kontak['email'] !== '')
        <div id="penjualan">
          <dt>Harga, paket, dan demo</dt>
          <dd>
            @if($kontak['wa'])
              <a href="{{ $kontak['wa']['url'] }}" rel="noopener">WhatsApp {{ $kontak['wa']['tampil'] }}</a><br>
            @endif
            @foreach($kontak['lain'] as $l)
              <a href="{{ $l['url'] }}" rel="noopener">WhatsApp {{ $l['nama'] }}, {{ $l['tampil'] }}</a><br>
            @endforeach
            @if($kontak['email'] !== '')
              <a href="mailto:{{ $kontak['email'] }}">{{ $kontak['email'] }}</a>
            @endif
            <p>Untuk pertanyaan paket, penawaran harga, dan permintaan demo. Sebutkan nama perusahaan dan modul yang Anda perlukan.</p>
          </dd>
        </div>
        @endif

        @if($kontak['email'] !== '')
        <div id="dukungan">
          <dt>Dukungan penggunaan</dt>
          <dd>
            <a href="mailto:{{ $kontak['email'] }}?subject=Dukungan%20EQOHSEE">{{ $kontak['email'] }}</a>
            <p>Untuk pengguna yang sudah punya akun. Tulis nama perusahaan, halaman yang bermasalah, dan langkah yang Anda lakukan sebelum masalah muncul.</p>
          </dd>
        </div>

        <div id="koreksi">
          <dt>Koreksi tulisan</dt>
          <dd>
            <a href="mailto:{{ $kontak['email'] }}?subject=Koreksi%20tulisan%20Panduan">{{ $kontak['email'] }}</a>
            <p>Menemukan kesalahan fakta, angka, atau rujukan di tulisan Panduan? Sertakan alamat halamannya dan bagian yang keliru. Koreksi yang benar akan memperbarui tulisan beserta tanggal pembaruannya. Cara kerjanya ada di <a href="{{ route('publik.redaksi') }}">Kebijakan redaksi</a>.</p>
          </dd>
        </div>
        @endif

        @if($kontak['surel'] !== '')
        <div id="privasi">
          <dt>Data pribadi</dt>
          <dd>
            <a href="mailto:{{ $kontak['surel'] }}">{{ $kontak['surel'] }}</a>
            <p>Untuk permintaan akses, perbaikan, atau penghapusan data pribadi, dan laporan dugaan kebocoran. Dasarnya ada di <a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a>; penghapusan akun dapat juga diajukan lewat <a href="{{ route('hukum.delete-account') }}">halaman penghapusan akun</a>.</p>
          </dd>
        </div>
        @endif

        @if($kontak['penyelenggara'] !== '' || $kontak['alamat'] !== '')
        <div id="alamat">
          <dt>Penyelenggara</dt>
          <dd>
            @if($kontak['penyelenggara'] !== '')<strong>{{ $kontak['penyelenggara'] }}</strong><br>@endif
            @if($kontak['alamat'] !== ''){{ $kontak['alamat'] }}@endif
          </dd>
        </div>
        @endif
      </dl>
    </div>

    <aside class="pb-samping" aria-label="Halaman terkait">
      <h2>Sebelum menulis</h2>
      <ul>
        <li><a href="{{ route('katalog.publik') }}">Harga dan paket</a></li>
        <li><a href="{{ route('panduan.indeks') }}">Panduan</a></li>
        <li><a href="{{ route('publik.tentang') }}">Tentang EQOHSEE</a></li>
      </ul>
    </aside>
  </div>
</div>
@endsection
