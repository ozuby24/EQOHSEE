@extends('publik.tata')

{{-- Tentang. Hanya yang benar dan dapat diperiksa di repo: apa itu
     platformnya, apa isi Panduan, dan cara menghubungi. Tanpa nama tim,
     tanpa angka pengguna, tanpa pelanggan: tidak ada sumbernya. Nama
     penyelenggara dicetak hanya bila diisi di .env (config/hukum.php). --}}

@section('isi')
<section class="pb-sampul" aria-labelledby="pb-judul">
  <div class="pb-lebar">
    <h1 id="pb-judul">Tentang EQOHSEE</h1>
    <p>Platform terpadu keselamatan pertambangan: pembelajaran K3, inspeksi, izin kerja, audit SMKP, serta energi dan lingkungan dalam satu sistem.</p>
  </div>
</section>

<div class="pb-halaman">
  <div class="pb-lebar">
    <div class="pb-baca">
      <h2>Yang dikerjakan EQOHSEE</h2>
      <p>Pengelolaan keselamatan tambang sering tersebar di banyak berkas dan banyak aplikasi: daftar hadir pelatihan di satu tempat, laporan bahaya di tempat lain, izin kerja di kertas. EQOHSEE mengumpulkannya dalam satu sistem berbasis web, sehingga hasil inspeksi, izin kerja, temuan, dan tindak lanjutnya saling terhubung dan dapat ditelusuri.</p>
      <p>Cakupannya, menurut kelompok pekerjaan:</p>
      <ul>
        <li><strong>Kompetensi dan pelatihan.</strong> Pusat pembelajaran, sertifikat ber-barcode, dan data personel.</li>
        <li><strong>Inspeksi dan pelaporan.</strong> Laporan bahaya, inspeksi, dan pemeriksaan harian unit dari lapangan.</li>
        <li><strong>Izin kerja dan operasi.</strong> Izin kerja aman, kelayakan kerja, pengangkatan dan perancah, serta pemantauan perusahaan jasa.</li>
        <li><strong>Investigasi dan kinerja.</strong> Investigasi insiden dan tingkat kematangan keselamatan.</li>
        <li><strong>Sistem manajemen.</strong> Audit SMKP serta dokumen dan ISO.</li>
        <li><strong>Energi dan lingkungan.</strong> Kinerja energi, inventarisasi emisi, dan rehabilitasi DAS.</li>
      </ul>
      <p>Daftar modul lengkap dan paketnya ada di halaman <a href="{{ route('katalog.publik') }}">Harga dan paket</a>.</p>

      <h2>Panduan di situs ini</h2>
      <p>Halaman <a href="{{ route('panduan.indeks') }}">Panduan</a> memuat {{ $jumlah }} tulisan praktik tentang keselamatan, kesehatan kerja, dan lingkungan tambang. Siapa pun boleh membacanya tanpa akun. Setiap tulisan mencantumkan rujukannya, tanggal terbit, dan tanggal pembaruan. Cara tulisan disusun, diperiksa, dan dikoreksi dijelaskan di <a href="{{ route('publik.redaksi') }}">Kebijakan redaksi</a>.</p>

      <h2>Yang tidak dilakukan situs ini</h2>
      <ul>
        <li>Tidak memberi nasihat hukum. Rujukan peraturan dicantumkan supaya pembaca membuka sumber aslinya.</li>
        <li>Tidak menjamin hasil audit, inspeksi pemerintah, atau sertifikasi.</li>
        <li>Tidak menampilkan data perusahaan atau pengguna di halaman terbuka. Data itu hanya terlihat setelah masuk, sesuai hak akses.</li>
      </ul>

      <h2>Iklan</h2>
      <p>Halaman Panduan dapat menampilkan iklan dari Google AdSense bagi pembaca yang tidak memakai paket berbayar. Iklan diberi label "Iklan", dipisahkan dari isi, dan tidak ikut menentukan apa yang ditulis. Rinciannya ada di Kebijakan redaksi dan <a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a>.</p>

      <h2>Menghubungi kami</h2>
      <p>Pertanyaan harga, dukungan, koreksi tulisan, dan permintaan terkait data pribadi dijawab lewat jalur di halaman <a href="{{ route('publik.kontak') }}">Hubungi kami</a>.</p>
    </div>

    <aside class="pb-samping" aria-label="Keterangan singkat">
      <h2>Keterangan singkat</h2>
      <dl class="pb-fakta">
        <dt>Jenis situs</dt>
        <dd>Platform keselamatan pertambangan berbasis web</dd>
        @if($kontak['penyelenggara'] !== '')
        <dt>Penyelenggara</dt>
        <dd>{{ $kontak['penyelenggara'] }}</dd>
        @endif
        <dt>Bahasa</dt>
        <dd>Indonesia; kebijakan privasi juga dalam bahasa Inggris</dd>
        <dt>Tulisan Panduan</dt>
        <dd>{{ $jumlah }} tulisan</dd>
        @if($kontak['email'] !== '')
        <dt>Surel</dt>
        <dd><a href="mailto:{{ $kontak['email'] }}">{{ $kontak['email'] }}</a></dd>
        @endif
      </dl>

      <h2>Halaman terkait</h2>
      <ul>
        <li><a href="{{ route('publik.redaksi') }}">Kebijakan redaksi</a></li>
        <li><a href="{{ route('publik.syarat') }}">Syarat layanan</a></li>
        <li><a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a></li>
        <li><a href="{{ route('publik.kontak') }}">Hubungi kami</a></li>
      </ul>
    </aside>
  </div>
</div>
@endsection
