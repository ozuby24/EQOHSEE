@extends('publik.tata')

{{-- Syarat layanan. Naskah umum yang menutup pola penggunaan platform ini
     (akun perusahaan, paket gratis beriklan, langganan, data perusahaan,
     batas tanggung jawab). Isinya harus dibaca pemilik dan, sebaiknya,
     penasihat hukum sebelum situs diajukan ulang ke AdSense; lihat
     PASANG.md, Update 48. --}}

@section('isi')
<section class="pb-sampul" aria-labelledby="pb-judul">
  <div class="pb-lebar">
    <h1 id="pb-judul">Syarat layanan</h1>
    <p>Aturan penggunaan situs dan platform EQOHSEE. Berlaku sejak 11 Desember 2026.</p>
  </div>
</section>

<div class="pb-halaman">
  <div class="pb-lebar">
    <div class="pb-baca">
      <h2>1. Penerimaan syarat</h2>
      <p>Dengan membuka situs EQOHSEE atau memakai platformnya (disebut "Layanan"), Anda menyetujui syarat ini. Bila tidak setuju, jangan gunakan Layanan. Bila Anda memakai Layanan atas nama perusahaan, Anda menyatakan berwenang mengikat perusahaan itu pada syarat ini.</p>

      <h2>2. Layanan</h2>
      <p>EQOHSEE menyediakan platform berbasis web untuk pengelolaan keselamatan pertambangan, dan situs Panduan berisi tulisan umum. Fitur yang dapat Anda pakai bergantung pada paket yang berlaku untuk akun atau perusahaan Anda. Isi dan harga paket tertera di halaman <a href="{{ route('katalog.publik') }}">Harga dan paket</a>.</p>

      <h2>3. Akun</h2>
      <ul>
        <li>Data yang Anda berikan saat mendaftar harus benar dan dijaga tetap mutakhir.</li>
        <li>Anda menjaga kerahasiaan kata sandi dan bertanggung jawab atas kegiatan yang berlangsung di akun Anda.</li>
        <li>Pada akun perusahaan, administrator perusahaan menentukan siapa yang mendapat akses dan hak apa, dan bertanggung jawab atas pengguna yang ia tambahkan.</li>
        <li>Segera beri tahu kami bila Anda menduga akun disalahgunakan.</li>
      </ul>

      <h2>4. Penggunaan yang dilarang</h2>
      <ul>
        <li>Memakai Layanan untuk tujuan yang melanggar hukum atau hak pihak lain.</li>
        <li>Mencoba menembus, menguji secara tidak sah, atau mengganggu keamanan dan ketersediaan Layanan.</li>
        <li>Mengambil data dari Layanan secara massal dengan alat otomatis tanpa izin tertulis.</li>
        <li>Mengunggah berkas berbahaya, atau berkas yang Anda tidak berhak membagikannya.</li>
        <li>Memasukkan data palsu ke catatan keselamatan, atau memakai identitas orang lain.</li>
      </ul>

      <h2>5. Data perusahaan</h2>
      <p>Data yang dimasukkan perusahaan ke platform tetap milik perusahaan itu. EQOHSEE memprosesnya untuk menjalankan Layanan, sesuai <a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a>. Anda bertanggung jawab atas kebenaran dan keabsahan data yang Anda masukkan.</p>

      <h2>6. Paket, langganan, dan pembayaran</h2>
      <ul>
        <li>Paket gratis dapat menampilkan iklan di halaman tertentu. Paket berbayar tidak menampilkan iklan.</li>
        <li>Harga dan isi paket yang berlaku adalah yang tertera pada halaman Harga dan paket, atau pada penawaran dan faktur yang diterbitkan untuk Anda.</li>
        <li>Ketentuan perpanjangan, pembatalan, dan pengembalian dana mengikuti penawaran atau faktur tersebut.</li>
      </ul>

      <h2>7. Kekayaan intelektual</h2>
      <p>Perangkat lunak, desain, merek, dan tulisan di situs ini dilindungi hak cipta dan hak lain yang berlaku. Anda boleh membaca, membagikan tautan, dan mengutip singkat dengan menyebut sumber. Menyalin seluruh tulisan, atau memakai ulang isi situs untuk tujuan komersial, memerlukan izin tertulis.</p>

      <h2>8. Bukan nasihat hukum, tanpa jaminan hasil</h2>
      <p>Layanan dan tulisan Panduan adalah alat bantu dan informasi umum. Keduanya bukan nasihat hukum, dan tidak menjamin lulusnya audit SMKP, inspeksi, atau sertifikasi, maupun kepatuhan terhadap peraturan tertentu. Keputusan keselamatan di lapangan tetap menjadi tanggung jawab pengguna dan perusahaannya.</p>

      <h2>9. Batas tanggung jawab</h2>
      <p>Sejauh diizinkan hukum, EQOHSEE tidak bertanggung jawab atas kerugian tidak langsung, kehilangan keuntungan, atau kehilangan data yang timbul dari penggunaan Layanan. Tanggung jawab total EQOHSEE atas satu klaim dibatasi pada jumlah yang telah Anda bayarkan untuk Layanan terkait dalam dua belas bulan sebelum klaim itu timbul. Layanan disediakan sebagaimana adanya; kami berusaha menjaga ketersediaannya tetapi tidak menjamin Layanan bebas gangguan, dan pemeliharaan dapat membuatnya tidak tersedia untuk sementara.</p>

      <h2>10. Penghentian</h2>
      <p>Anda dapat berhenti memakai Layanan kapan saja, dan dapat mengajukan penghapusan akun lewat <a href="{{ route('hukum.delete-account') }}">halaman penghapusan akun</a>. Kami dapat menangguhkan atau menutup akun yang melanggar syarat ini. Penanganan data setelah akun ditutup mengikuti Kebijakan privasi.</p>

      <h2>11. Perubahan syarat</h2>
      <p>Syarat ini dapat berubah. Tanggal berlaku di bagian atas halaman menunjukkan versi terbaru. Bila Anda tetap memakai Layanan setelah perubahan berlaku, Anda dianggap menyetujui versi yang baru.</p>

      <h2>12. Hukum yang berlaku</h2>
      <p>Syarat ini tunduk pada hukum Republik Indonesia. Perselisihan diselesaikan lebih dulu secara musyawarah; bila tidak berhasil, melalui pengadilan yang berwenang di Indonesia.</p>

      <h2>13. Kontak</h2>
      <p>Pertanyaan tentang syarat ini dapat dikirim lewat <a href="{{ route('publik.kontak') }}">Hubungi kami</a>.</p>
    </div>

    <aside class="pb-samping" aria-label="Halaman terkait">
      <h2>Halaman terkait</h2>
      <ul>
        <li><a href="{{ route('hukum.privasi') }}">Kebijakan privasi</a></li>
        <li><a href="{{ route('hukum.privacy') }}" lang="en">Privacy policy</a></li>
        <li><a href="{{ route('publik.redaksi') }}">Kebijakan redaksi</a></li>
        <li><a href="{{ route('publik.tentang') }}">Tentang EQOHSEE</a></li>
      </ul>
    </aside>
  </div>
</div>
@endsection
