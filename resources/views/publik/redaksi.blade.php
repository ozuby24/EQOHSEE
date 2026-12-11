@extends('publik.tata')

{{-- Kebijakan redaksi. Setiap kalimat di sini adalah janji yang harus
     benar di lapangan: pemilik wajib benar-benar menyunting tulisan
     sebelum terbit (lihat PASANG.md, Update 48). --}}

@section('isi')
<section class="pb-sampul" aria-labelledby="pb-judul">
  <div class="pb-lebar">
    <h1 id="pb-judul">Kebijakan redaksi</h1>
    <p>Cara tulisan di halaman Panduan disusun, diperbarui, dan dikoreksi, serta cara iklan dipisahkan dari isi.</p>
  </div>
</section>

<div class="pb-halaman">
  <div class="pb-lebar">
    <div class="pb-baca">
      <h2>Siapa yang menulis</h2>
      <p>Tulisan Panduan diterbitkan atas nama Redaksi EQOHSEE, dan redaksi bertanggung jawab atas isinya. Draf tulisan dapat disusun dengan bantuan alat penulisan berbasis AI, lalu disunting dan diperiksa redaksi sebelum terbit. Kami tidak mencantumkan nama penulis atau peninjau perorangan yang tidak benar-benar terlibat.</p>

      <h2>Sumber</h2>
      <p>Setiap tulisan menutup dengan daftar rujukan: peraturan, standar, atau dokumen resmi yang menjadi dasarnya. Rujukan itu ditulis supaya pembaca membuka sumber aslinya, sebab bunyi pasal, nilai ambang, dan edisi standar dapat berubah setelah tulisan terbit.</p>
      <p>Contoh hitungan diberi tanda "ilustrasi". Angka di dalamnya dibuat untuk menjelaskan cara menghitung. Angka itu bukan data lapangan dan bukan hasil pengukuran.</p>

      <h2>Tanggal terbit dan pembaruan</h2>
      <p>Setiap tulisan menampilkan tanggal terbit dan tanggal pembaruan terakhir. Tanggal pembaruan berubah bila isi tulisan berubah, bukan karena perubahan tata letak.</p>

      <h2>Koreksi</h2>
      <p>Bila Anda menemukan kesalahan, kirim lewat bagian <a href="{{ route('publik.kontak') }}#koreksi">Koreksi tulisan</a> di halaman Hubungi kami. Kesalahan fakta diperbaiki dan tanggal pembaruan diubah.</p>

      <h2>Batas tulisan</h2>
      <p>Tulisan Panduan adalah panduan umum. Isinya bukan nasihat hukum, bukan pengganti peraturan yang berlaku bagi perusahaan Anda, dan bukan pengganti prosedur serta penilaian orang yang kompeten di lokasi kerja. Keputusan keselamatan di lapangan tetap menjadi tanggung jawab pemegang jabatan yang berwenang.</p>

      <h2>Iklan dan isi</h2>
      <ul>
        <li>Iklan di halaman Panduan berasal dari Google AdSense. Iklan diberi label "Iklan" dan diletakkan di antara bagian tulisan, tidak di tengah paragraf.</li>
        <li>Pengiklan tidak membayar untuk memengaruhi isi, dan tidak melihat tulisan sebelum terbit.</li>
        <li>Tulisan tidak disusun demi menjual produk tertentu. Bila sebuah tulisan menyebut fitur EQOHSEE, penyebutan itu ada di kotak terpisah bertajuk "Di EQOHSEE" di akhir tulisan.</li>
        <li>Pembaca yang memakai paket berbayar tidak melihat iklan di halaman ini.</li>
        <li>Data iklan dan kuki pihak ketiga dijelaskan di <a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a>.</li>
      </ul>

      <h2>Menghubungi redaksi</h2>
      <p>Usulan topik, koreksi, dan pertanyaan tentang kebijakan ini dapat dikirim lewat <a href="{{ route('publik.kontak') }}">Hubungi kami</a>.</p>
    </div>

    <aside class="pb-samping" aria-label="Halaman terkait">
      <h2>Halaman terkait</h2>
      <ul>
        <li><a href="{{ route('panduan.indeks') }}">Panduan</a></li>
        <li><a href="{{ route('publik.tentang') }}">Tentang EQOHSEE</a></li>
        <li><a href="{{ route('publik.syarat') }}">Syarat layanan</a></li>
        <li><a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a></li>
      </ul>
    </aside>
  </div>
</div>
@endsection
