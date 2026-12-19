# Update 103: Audit SMKP, tampilan lembar audit biru dan simpan temuan panjang

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 102.

- **Tampilan lembar audit** (DBEST #28, #29): kepala setiap halaman audit kini pita gradasi biru (navy, biru, biru langit) dengan identitas audit sebagai sel berlabel (Perusahaan, Periode, Lead Auditor, Tahap) dan jalur Tahap I · Tahap II · Pelaporan di tepi bawah; tahap berjalan disorot putih, tahap yang sudah lewat bertanda centang. Menu halaman bergaya map berkas dengan tab aktif bergradasi biru. Kartu bergaris gradasi tipis di tepi atas, kepala kartu berpita biru muda, dan tombol utama bergradasi biru. Hijau, amber, dan merah tetap hanya untuk makna. Mode gelap ikut disesuaikan. Huruf tetap memakai huruf EQOHSEE.
- **Penilaian formal** (DBEST #53): tiap sub-sub elemen di penilaian elemen berada dalam kotak sendiri berpita kepala (kode · Sub-sub elemen n dari N · nama · maks).
- **Simpan temuan panjang** (DBEST #60): uraian, bukti, dan deskripsi temuan kini boleh sampai 16.000 karakter (sebelumnya 3.000), karena uraian bawaan sub-elemen bersub-sub seperti IV.2 dan IV.3 bisa melewati 10.000 karakter. Bila Simpan auditor ditolak, alasannya kini tampil di bawah tombol Simpan; sebelumnya halaman diam saja.

# Update 102: Audit SMKP, penilaian ringkas dan unggahan ulang berkas yang sama

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 101.

- **Penilaian ringkas** (DBEST #51): di penilaian elemen, panel "Dokumen & sampel diminta · Rencana Audit" bawaannya terlipat dengan ringkasan jumlah rincian dan metode. Pilihan membuka atau melipat diingat di peramban itu.
- **Bukti berkas per butir dapat diringkas**: bagi auditor, daftar berkas tiap butir mulai terlipat dengan tombol Tampilkan/Ringkas; jumlah dan status berkas tetap terlihat di kepalanya. Auditi tetap melihat daftar terbuka.
- **Unggahan ulang tidak disimpan lagi** (DBEST #51): berkas yang nama dan isinya sama persis dengan bukti butir yang sama (yang belum ditolak) tidak disimpan kedua kali, dan pesan unggah menyebut jumlah yang dilewati. Berkas lama ikut terbandingkan tanpa migrasi. Bila bukti lama ditolak, berkas yang sama boleh diunggah lagi.

# Update 101: Audit SMKP, ukuran huruf Laporan 2025 dan temuan tahun lalu

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 100.

- **Ukuran huruf Laporan Audit** (DBEST #55): mengikuti Laporan 2025. Di Word, judul dan nama perusahaan di sampul 14 pt, dan isi tabel seukuran isi laporan (bawaannya 11 pt, sebelumnya 1 pt lebih kecil) berspasi 1,5 baris. Di tampilan cetak, sampul memakai ukuran yang sama dan tabel isi bergaris hitam dengan spasi 1,5. Formulir lain tidak berubah.
- **Temuan tahun lalu sebagai pengingat** (DBEST #51): halaman Temuan memuat daftar "Temuan audit {tahun}" dari audit perusahaan yang sama tahun sebelumnya yang terdekat (audit grup tidak dibandingkan dengan audit perusahaan sendiri). Kartu temuan yang kodenya juga menjadi temuan tahun itu diberi tanda "Juga temuan {tahun}", dan formulir temuan menampilkan catatannya. Penilaian elemen menampilkan temuan tahun lalu untuk elemen itu saja. Tidak ada yang disalin atau diubah.
- **Perbaikan**: kolom kata sandi awal di impor akun massal (Update 100) kini memakai kolom sandi dengan tombol intip seperti halaman lain, dan satu teks di Tahap I yang terlalu gelap pada mode gelap.

# Update 100: Aturan Akses Audit, impor akun massal

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 99.

- **Impor akun massal** (DBEST #24): di Admin, Aturan Akses Audit, bagian baru "Impor akun massal". Administrator menempelkan daftar per perusahaan (nama perusahaan, lalu baris Auditor dan Auditee berisi e-mail). Hanya alamat e-mail yang diambil; teks lain seperti kata sandi diabaikan dan tidak disimpan.
- **Pratinjau dulu**: nama perusahaan dicocokkan ke kode, nama, atau singkatannya. Bila tidak dikenali atau lebih dari satu yang cocok, admin memilih perusahaannya. Pratinjau tidak menulis apa pun.
- **Jalankan**: akun yang belum ada dibuat sebagai pengguna biasa (auditor tanpa perusahaan, auditee sebagai auditi perusahaannya) dengan kata sandi awal yang diisi admin (paling sedikit 8 karakter). Akun yang sudah ada tidak diubah, hanya ditetapkan penugasannya.
- **Dilewati dengan alasan**: akun administrator, akun yang belum berperan auditor untuk peran auditor, pelanggaran aturan independensi, dan auditi baru yang melampaui batas auditi aktif per perusahaan.
- Setiap akun baru tercatat "Buat pengguna" seperti dari Kelola Pengguna, sehingga Perisai Akun mengenali asalnya.

# Update 99: Audit SMKP, pengingat setelah batas waktu tindak lanjut lewat

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 98.

- **Pengingat setelah lewat batas waktu** (DBEST #24): di Admin, Pengingat Tindak Lanjut, admin dapat menyalakan "Lanjutkan pengingat setelah batas waktu lewat": temuan yang belum ditutup setelah target penyelesaian diingatkan tiap 3, 7, 14, atau 30 hari, paling banyak 1 sampai 12 kali. Bawaannya mati, jadi perilaku lama tidak berubah sampai admin menyalakannya.
- **Penerima** sama dengan pengingat sebelum target: akun auditi perusahaan atau email pilihan pada temuan (Update 98). Temuan yang pengingatnya dimatikan tetap dilewati.
- **Email** pengingat setelah batas waktu bersubjek "melewati batas waktu", kolom Sisa waktu menulis "lewat N hari", dan pratinjau 90 hari ke depan memuat jadwal "Lewat N hari".
- Jadwal sebelum target yang belum terkirim saat target sudah lewat tidak dikirim menyusul. Kontak PJO dan kepala departemen per perusahaan dari DBEST tidak dipindah; EQOHSEE memakai email pilihan per temuan.

# Update 98: Audit SMKP, rekap penanggung jawab dan email pengingat per temuan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # migrate + build
```
Ada migrasi `2026_12_26_100001_smkp_pengingat_per_temuan` (dua kolom baru di `smkp_findings`). Tanpa setelan `.env`. Pasang sesudah Update 97.

- **Email pengingat per temuan** (DBEST #53 dan #54): auditor dapat mengisi sampai 10 email pengingat pada tiap temuan, dengan saran dari akun audit perusahaan dan email yang sudah dipakai temuan lain. Temuan tanpa email pilihan tetap dikirim ke akun auditi perusahaan seperti sebelumnya.
- **Ganti atau tambah**: di Admin, Pengingat Tindak Lanjut, admin memilih apakah email pilihan menggantikan akun auditi perusahaan (bawaan) atau ditambahkan ke akun auditi perusahaan.
- **Sakelar per temuan**: kotak "Kirim email pengingat untuk temuan ini" dapat dimatikan; temuan itu tidak ikut pengingat otomatis maupun pengingat yang dikirim dari rekap.
- **Rekap penanggung jawab** (dari DBEST #56): halaman Temuan menampilkan jumlah temuan terbuka, lewat target, target terdekat, dan penerima pengingat per penanggung jawab. Nama penanggung jawab menyaring daftar temuan. Auditor dapat menekan Kirim pengingat untuk mengirim seketika seluruh temuan terbuka seorang penanggung jawab; kiriman ini tercatat di log aktivitas dan tidak mengubah jadwal pengingat otomatis.

# Update 97: Audit SMKP, cetak Formulir Ketidaksesuaian tanpa lembar setengah kosong

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi (hanya aset tampilan)
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 96.

- **Teks panjang mengalir** (DBEST #48): Area / Lokasi, Bukti, Deskripsi, Investigasi Akar Permasalahan, Tindakan Perbaikan, Bukti perbaikan, dan Verifikasi yang tidak muat di sisa lembar kini mengisi sisa lembar itu lalu berlanjut ke lembar berikutnya dengan judul "(lanjutan)". Sebelumnya seksi itu pindah utuh, sehingga judul dan tabel uraian bisa tertinggal di lembar yang hampir kosong, dan teks yang lebih tinggi dari selembar meluber melewati batas bawah.
- **Aturan potong**: potongan pertama sedikitnya 24 kata dan lanjutan sedikitnya 12 kata; daftar berbaris (dokumen dan rekaman dari Rencana Audit, butir a), b)) dipotong di akhir baris terdekat. Teks yang tetap tidak muat di lembar kosong dipotong per kata.
- **Tabel uraian** dicetak sebagai beberapa bagian berlebar kolom sama (Uraian dan Kategori, Area / Lokasi, Bukti dengan Referensi, Deskripsi) sehingga tampilannya tetap satu tabel. Referensi, nama penanggung jawab, dan status ditutup ikut potongan terakhir.

# Update 96: Audit SMKP, deskripsi pola Laporan Audit dan nomor temuan selalu urut

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 95.

- **Deskripsi temuan** (DBEST #47 dan #51): Deskripsi Formulir Ketidaksesuaian mengikuti contoh Laporan Audit SMKP, misalnya "PT X belum menyosialisasikan kebijakan, berdasarkan hasil tinjauan dokumen di kantor. Hal ini tidak sesuai dengan Sub Elemen I.4 Komunikasi Kebijakan." Bukti berupa metode audit dibaca "berdasarkan hasil …"; uraian "Ditemukan PT X …" dibaca "PT X …".
- **Uraian berbutir**: uraian dengan butir a), b), (1), 1. atau tanda pisah tetap satu butir per baris, ditutup "Hal ini tidak sesuai dengan …" di baris sendiri. Temuan Mayor sub-elemen berincian memberi dasar bukti di tiap butir.
- **Deskripsi lama**: deskripsi tersimpan yang sama persis dengan rumus otomatis lama ("…, sehingga tidak sesuai dengan …") dibaca sebagai otomatis dan tercetak dengan rumus baru, tanpa mengubah data. Deskripsi yang diketik auditor tidak berubah.
- **Nomor temuan selalu urut** (DBEST #50): selama audit belum selesai, nomor disusun per kategori (Kritikal, Mayor, Minor, Observasi) urut elemen, sub-elemen, dan sub-sub-elemen, termasuk temuan yang sudah disunting, setiap kali temuan bertambah, dihapus, atau berpindah kategori. Kotak nomor berlabel "nomor otomatis" dan tidak dapat diketik. Ketidaksesuaian yang belum diangkat memegang nomornya (tampil di kotak usulan), sehingga saat diangkat nomor lain tidak bergeser. Ini menggantikan aturan Update 94 yang hanya menyusun ulang kategori yang seluruhnya masih otomatis.
- **Audit selesai** tidak diubah dan nomornya tetap dapat diketik. Tombol Susun ulang nomor hanya muncul bila nomornya belum urut. Audit berjalan yang nomornya belum urut menjadi urut saat temuan berikutnya berubah.

# Update 95: Audit SMKP, bukti objektif dari Rencana Audit

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 94.

- **Bukti objektif terisi dari Rencana Audit** (DBEST #38): setiap butir penilaian menampilkan dokumen dan rekaman yang diminta kotak Sampel Rencana Audit, misalnya "Dokumen dan rekaman: SOP A; Daftar hadir (Dept. HSE)". Jumlah sampel, wawancara, observasi, kode bukti lama, dan PIC tidak ikut. Sub-sub elemen tanpa isian sendiri memakai isian sub-elemennya. Selama tidak disunting, bukti mengikuti Rencana Audit; kosongkan kotaknya untuk kembali ke isian Rencana Audit. Kotak bukti kini berbaris banyak, paling banyak 3.000 karakter.
- **Formulir Ketidaksesuaian** (DBEST #40): temuan yang kotak Buktinya kosong mencetak dokumen dan rekaman dari Rencana Audit. Temuan Mayor berkode sub-elemen memakai gabungan rincian di bawahnya.
- **Akar masalah** (DBEST #42): temuan yang dibuat dari nilai tidak lagi mengisi Akar masalah dengan catatan auditor; akar masalah diisi auditi saat tindak lanjut.

# Update 94: Audit SMKP, temuan Minor dan Mayor langsung dari nilai

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi 2026_12_25_100001_smkp_temuan_otomatis
```
Migrasi menambah kolom `smkp_findings.sidik_otomatis` yang boleh kosong. Temuan lama tidak diubah dan migrasi tidak membuat temuan; ketidaksesuaian lama yang belum diangkat tetap di daftar usulan sampai nilainya disimpan ulang atau diangkat. Tanpa setelan `.env`. Pasang sesudah Update 93.

- **Temuan dari nilai** (DBEST #37): saat penilaian elemen disimpan, butir yang nilainya Minor (50 sampai kurang dari 100%) atau Mayor (kurang dari 50%) langsung menjadi temuan bernomor, sehingga masuk Formulir Ketidaksesuaian, Rekapitulasi, RTL, dan Laporan Audit tanpa menekan Angkat. Pesan simpan menyebut jumlah temuan yang dibuat, diperbarui, atau dihapus.
- **Mengikuti nilai selama belum disunting**: temuan yang dibuat dari nilai diberi lencana "Dari nilai". Selama belum disimpan lewat formulir temuan, belum Closed, dan belum ada kiriman tindak lanjut, uraian dan kategorinya ikut berubah bila nilainya diubah, dan temuan dihapus bila butirnya kini sesuai. Nomor dalam satu kategori yang seluruhnya masih otomatis disusun ulang urut kriteria; kategori yang memuat temuan suntingan tidak dinomori ulang (pakai tombol Susun ulang nomor).
- **Tinjau: nilai berubah**: temuan dari nilai yang sudah disunting atau ditindaklanjuti tidak diubah. Bila nilainya kini sesuai, temuan itu diberi lencana kuning untuk ditinjau auditor. Temuan Kritikal, observasi, dan temuan yang dicatat manual tidak pernah diubah.
- **Hapus temuan**: temuan yang dihapus tidak dibuat lagi selama nilai butirnya tidak diubah; butirnya tetap tercantum di usulan temuan dan bisa diangkat dengan Angkat semua. Pesan hapus menyebut bila butirnya masih bernilai di bawah 100%.

# Update 93: Audit SMKP, gambar di Laporan Audit

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi baru
php artisan route:cache        # hanya bila server memakai cache rute (rute baru smkp.laporan.gambar*)
```
Tanpa migrasi dan tanpa setelan `.env`. Butuh ekstensi PHP `gd` (sudah dipakai fitur lain) dan sebaiknya `exif` untuk memutar foto ponsel; tanpa keduanya gambar tetap tersimpan apa adanya. Pasang sesudah Update 92.

- **Gambar Laporan** (DBEST #55): di halaman Isian Laporan ada bagian baru untuk mengunggah bisnis proses, struktur organisasi, struktur KKP, atau peta area (JPG atau PNG, paling besar 10 MB, paling banyak 12 gambar). Tiap gambar punya judul, kalimat pengantar, dan letak (2.1, 2.2, 3, atau 4), bisa diubah, digeser urutannya, dan dihapus. Tombol contoh mengisi judul dan pengantar dengan nama perusahaan.
- **Cetak dan Word**: gambar dicetak sesudah isi bagian yang dipilih sebagai kalimat pengantar, "Gambar n. Judul", lalu gambar selebar isi dengan perbandingan sisi asli (tinggi paling besar 17,5 cm). Nomor gambar urut kemunculannya di laporan.
- **Berkas**: foto diputar sesuai orientasi kamera, diperkecil bila sisi terpanjangnya lebih dari 2.400 px, dan disimpan ulang tanpa metadata (lokasi GPS ikut terbuang). Berkas ada di `storage/app/smkp-gambar/{id audit}` dan ikut terhapus bila audit dihapus.

# Update 92: Audit SMKP, berkas sah bertanda tangan dan departemen di Daftar Hadir

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi 2026_12_24_100001_smkp_hadir_departemen
php artisan route:cache        # hanya bila server memakai cache rute (rute baru smkp.formulir.sah, .sah.unggah, .sah.hapus)
```
Migrasi menambah kolom `smkp_attendees.departemen` yang boleh kosong. Data lama tidak diubah. Tanpa setelan `.env`. Pasang sesudah Update 91.

- **Berkas sah** (DBEST #34): di halaman Formulir, setiap berkas punya tombol **Unggah sah** untuk pindaian yang sudah ditandatangani basah dan dicap (PDF, JPG, atau PNG, paling besar 20 MB). Nama berkas, ukuran, waktu, dan pengunggah tampil di bawah berkasnya dan bisa dibuka atau dihapus. Hanya auditor dan administrator yang mengunggah dan menghapus; semua yang bisa membuka audit dapat melihatnya. Berkas tersimpan di `storage/app/berkas-sah/{id audit}` dan ikut terhapus bila audit dihapus.
- **Laporan Audit bertanda tangan wajib sebelum audit selesai**: audit tidak bisa dipindah ke tahap Pelaporan sebelum pindaian Laporan Audit diunggah. Audit yang sudah di tahap Pelaporan tidak terpengaruh.
- **Lingkup Audit di Laporan Audit**: bila bagian 3 di Isian Laporan dibiarkan kosong, cetakan memakai lokasi dari Ruang Lingkup Rencana Audit. Halaman isian juga punya tombol **Isi dari Ruang Lingkup** untuk menyalin lokasi itu agar bisa disunting.
- **Daftar Hadir**: kolom Departemen di isian peserta rapat dan di cetakan. Kepala cetakan kini memuat Tanggal, Kegiatan, dan Lokasi rapat dari baris rapat pembukaan atau penutupan di Susunan Kegiatan Rencana Audit; tanpa baris itu, tanggal mengikuti tanggal mulai atau selesai audit.

# Update 91: Audit SMKP, pakai audit lain sebagai acuan Tahap I, kop tanpa Divisi, area dari ruang lingkup

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi; build ulang aset
php artisan route:cache        # hanya bila server memakai cache rute (rute baru smkp.tahap1.sumber dan smkp.tahap1.salin)
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 90.

- **Tombol Pakai audit lain** di kepala Tahap I membuka dialog yang sama gayanya dengan Pakai ulang Rencana Audit: pilih audit sumber, bagian yang disalin (A kontak awal dan data perusahaan, C kelayakan audit, D hari kerja audit, F persiapan audit lapangan), lalu isi yang masih kosong saja atau timpa semua. Bawaannya audit tahun terdekat sebelumnya dari perusahaan yang sama. Hasilnya tersimpan lewat simpan otomatis.
- **Yang tidak ikut**: tanggal kontak, nomor dan tanggal surat, SK auditor, data kinerja (B), kecukupan dokumentasi (E), tanggal dan hasil penentuan kelayakan, masukan pemangku kepentingan, dan tanggal Berita Acara. Angka unjuk kerja peralatan dan status key leading indicator dikosongkan; hanya namanya yang ikut. Tahun pada periode audit digeser sesuai selisih tahun. Data audit internal tahun lalu (nilai dan penyelesaian temuan) diisi dari audit sumber bila sumbernya tepat setahun sebelumnya.
- **Audit baru dari audit terakhir**: di formulir Audit SMKP Baru muncul pilihan "Mulai dari audit (tahun) perusahaan ini" bila perusahaan itu punya audit sebelumnya dengan Tahap I berisi. Pilihan ini menyalin bagian A, C, D, dan F, lalu membuka Tahap I audit baru. Tercatat di log aktivitas sebagai "Salin isian audit SMKP".
- **Pakai ulang Rencana Audit** kini memilih audit tahun sebelumnya dari perusahaan yang sama sebagai bawaan, bukan audit tahun berikutnya yang kebetulan ada di urutan teratas.
- Dialog SMKP (Pakai ulang Rencana Audit, Impor, dan Pakai audit lain) kini memakai gaya formulir SMKP walau dipindah ke luar halaman.
- **Kop setiap formulir SMKP tanpa baris Divisi** (DBEST #36), di cetak dan Word: cukup baris Departemen. Isi "-" pada Departemen untuk menghilangkan barisnya. Isian Divisi di formulir temuan dihapus; nilai Divisi yang sudah tersimpan dibiarkan dan tidak dicetak. Kop modul lain tidak berubah.
- **Area susunan kegiatan dari Ruang Lingkup Audit** (DBEST #31): saran kolom Area di Rencana Audit kini diambil dari baris Ruang Lingkup Audit (baris berakhiran titik dua sebagai kategori, butir di bawahnya sebagai lokasi). Bila Ruang Lingkup kosong, saran umum yang lama tetap dipakai. Area yang diketik dan tidak ada di ruang lingkup ditandai "Di luar ruang lingkup" sebagai pengingat, tetap boleh disimpan. Area yang diunggah dari Excel dengan beberapa baris digabung dengan titik koma.

# Update 90: Audit SMKP, Respon Manajemen format surat

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi 2026_12_23_100001_smkp_respon_manajemen
php artisan route:cache        # hanya bila server memakai cache rute (rute baru smkp.respon)
```
Migrasi menambah kolom JSON `smkp_audits.respon` yang boleh kosong. Data audit lama tidak diubah. Tanpa setelan `.env`. Pasang sesudah Update 89.

- **Respon Manajemen** ada di Formulir, kelompok Pelaporan, di antara RTL dan Laporan Audit, dengan tombol Isi, Cetak, dan Word.
- **Isian**: paragraf pembuka, kalimat pengantar, butir respon bernomor (paling banyak 15), paragraf penutup, penanda tangan, tempat dan tanggal surat, serta tembusan. Teks bawaan disusun dari data audit: tanggal pelaksanaan, nilai capaian Penilaian, dan elemen dengan temuan terbanyak. Hanya bagian yang diubah yang disimpan, sehingga bagian lain tetap mengikuti data audit. Simpan otomatis sama seperti halaman SMKP lain.
- **Saran butir dari data audit**: evaluasi keefektifan SMKP sesuai SE KaIT 2025 (FR dan SR dibanding rata-rata nasional, kejadian berbahaya, PAK, dan KAPTK dari Tahap I) dan tindak lanjut temuan. Satu klik menambahkannya sebagai butir.
- **Penanda tangan hanya auditi, tanpa auditor**: PJO untuk audit perusahaan jasa (IUJP), KTT atau PTL untuk IUP sesuai aturan Update 89. Nama diambil dari pengesahan Rencana Audit atau profil perusahaan dan bisa diganti di isian. Gambar tanda tangan diunggah di halaman cetak dan sama dengan gambar di formulir lain.
- **Cetak dan Word** berbentuk surat berkop perusahaan: logo perusahaan di kepala, nama dan alamat perusahaan di kaki, spasi 1,5, butir bernomor, blok "Hormat kami", dan tembusan 9 pt. Tempat dan tanggal yang kosong dicetak bertitik untuk diisi tangan. Logo diambil dari logo perusahaan; tanpa logo, nama perusahaan yang dicetak.
- **Logo dirapikan**: logo perusahaan yang membawa tepi kosong tidak rata dipangkas ke isinya (ruang napas 2%) sebelum tampil di kop formulir, sampul Laporan Audit, kepala surat Respon Manajemen, dan unduhan Word, sehingga tampak di tengah dan proporsional. Logo tanpa tepi kosong atau berlatar tidak seragam dibiarkan apa adanya. Berkas logo yang tersimpan tidak diubah.
- Belum ikut dari DBEST #24: pengingat berulang dan kontak pengingat per perusahaan (dibawa bersama PIC per temuan, DBEST #53 dan #54), serta impor akun massal di Aturan Akses Audit.

# Update 89: Audit SMKP, penanda tangan dan format pengesahan mengikuti DBEST, Formulir menjadi pusat berkas

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi; build ulang aset
php artisan route:cache        # hanya bila server memakai cache rute (ada rute baru smkp.kesesuaian-ofi)
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 88.

- **Sebutan penanda tangan.** Ketua Tim Audit kini Lead Auditor. PJO cukup "Penanggung Jawab Operasional". Pejabat auditi hanya satu sebutan: Kepala Teknik Tambang, atau Penanggung Jawab Teknik dan Lingkungan bila Jenis perizinan di Tahap I (atau jenis izin perusahaan bila Tahap I kosong) berisi "IUP Operasi Produksi khusus Pengolahan dan/atau Pemurnian". Kata "khusus" harus ada: IUP OP biasa tetap KTT. Audit perusahaan jasa (IUJP) selalu KTT. Jabatan lama yang tersimpan (Ketua Tim Audit, KTT/PTL, sebutan panjang) ikut menyesuaikan, sedangkan jabatan lain yang diketik sendiri dicetak apa adanya.
- **Audit IUJP.** Formulir Kesesuaian dan Formulir Ketidaksesuaian & Tindak Lanjut ditandatangani auditor dan PJO. KTT tetap menandatangani Rencana Audit, Berita Acara Tahap I, dan Laporan Audit. Tanggal dan bubuhan lama atas nama KTT di kedua formulir itu terbaca sebagai PJO tanpa perlu diubah. Akun auditi perusahaan jasa tidak dapat lagi mengganti gambar tanda tangan KTT; admin dan auditor tetap bisa. Nama KTT yang kosong diambil dari perusahaan induk.
- **Laporan Audit.** "Diketahui Oleh" berisi PJO lalu KTT untuk IUJP, dan KTT (atau PTL) saja untuk IUP.
- **Berita Acara Tahap I dan Pengesahan Rencana Audit** memakai tata blok: peran di barisnya sendiri, lalu kolom (Nama), (Tanda Tangan), (Tanggal), urut Lead Auditor, PJO, KTT. Berlaku di cetak dan Word. Di Rencana Audit, sebutan peran bergaris bawah dan blok diberi judul "Pengesahan Rencana Audit".
- **Formulir menjadi pusat berkas.** Semua berkas audit tampil di satu daftar urut alur (Tahap I, Tahap II, Pelaporan) dengan tombol Isi, Cetak, dan Word (bila ada), status isian, dan siapa yang menandatangani.
- **Kesesuaian & OFI** pindah ke halaman sendiri: tab baru di kepala audit, rute `smkp.kesesuaian-ofi`. Isian dan simpan otomatisnya tidak berubah.
- **Kop dokumen Word SMKP.** Kolom info diperlebar sehingga No. Dokumen dan tanggal muat satu baris dan sejajar. Nomor yang lebih panjang dipatah sesudah garis miring, bukan di tengah angka. "Halaman x dari y" pada dokumen tanpa sampul memakai jumlah halaman dokumen, yang juga terbaca di LibreOffice dan WPS. Dokumen bersampul (Laporan Audit) tetap menghitung halaman isi saja; jumlah itu tampil di Microsoft Word.
- Rekap per PIC dengan email pengingat (DBEST) belum ikut. Fitur itu butuh PIC dan email pengingat per temuan, yang belum ada di EQOHSEE.

# Update 88: Perisai Akun — karantina akun tidak dikenal dan analisa asalnya (khusus superadmin)

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi 2026_12_17_100000_perisai_karantina
```
Migrasi menambah kolom `users.karantina_*` dan tabel `perisai_lokasi_ip`. Data akun tidak diubah. Setelan `.env` opsional: `PERISAI_LOKASI=false` mematikan pencarian lokasi IP, `PERISAI_IPINFO_TOKEN` untuk kuota ipinfo.io lebih besar. Pasang sesudah Update 87.

- **Administrasi → Pengguna & Akses → Perisai Akun** (khusus superadmin): akun yang patut ditinjau (administrator tanpa jejak pembuatan, nama berbentuk iklan, surel sekali pakai, surel belum terverifikasi, sering gagal masuk) dengan skor risiko, pencarian akun, dan daftar karantina.
- **Analisa akun**: asal akun, setiap alamat IP dengan perkiraan negara dan kota (ipinfo.io, ditembolok 30 hari), tanda jaringan pusat data atau VPN, perangkat, riwayat masuk, dan aksi per modul.
- **Karantina**: akun keluar dari semua sesi, tidak dapat masuk, diturunkan dari administrator, sandinya diganti acak. Kelola Pengguna menolak mengubahnya; hanya superadmin yang melepas, dengan sandi baru yang tampil sekali. Akun superadmin tidak dapat dikarantina.
- Lokasi IP membutuhkan server dapat menghubungi `https://ipinfo.io`.

# Update 87: Backup Data, tujuan Google Drive lewat Apps Script (tanpa Google Cloud Console)

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh
```
Tanpa migrasi dan tanpa setelan `.env`. Pasang sesudah Update 86.

- **Tujuan baru Google Drive (Apps Script)** di Administrasi > Sistem & Keamanan > Backup Data > Pengaturan, untuk akun Drive yang tidak bisa memakai Google Cloud Console. Tempel skrip `deploy/backup-drive-apps-script.gs` (juga tampil di layar) di script.google.com dengan akun Drive tujuan, isi `RAHASIA` dengan kata rahasia dari formulir dan `FOLDER_ID` dengan ID folder Drive, lalu Terapkan sebagai Aplikasi web (jalankan sebagai: Saya, akses: Siapa saja). Tempel URL `/exec`-nya di formulir dan tekan Uji koneksi.
- EQOHSEE meminta skrip membuka sesi unggah Drive lalu mengirim arsip langsung ke sesi itu dalam potongan 8 MB yang dilanjutkan bila putus. Ukuran dan SHA-256 dicocokkan dari Drive. Skrip hanya bekerja di dalam folder itu, menolak permintaan tanpa kata rahasia, dan hanya memindahkan berkas lama ke Sampah (bisa dipulihkan 30 hari). URL dan kata rahasia tersimpan terenkripsi APP_KEY. Tidak butuh rclone.

# Update 86: Keamanan Tahap 0 — superadmin, sandi wajib, dua faktor superadmin, Keamanan dan Backup khusus superadmin

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi; build ulang aset
```
Tanpa migrasi. Setelan `.env` baru yang opsional: `KEAMANAN_WAJIB_DUA_FAKTOR` (`superadmin` bawaan, `admin`, atau `mati`). Pasang sesudah Update 85.

- **Superadmin**, satu tingkat di atas administrator. Akarnya ditulis di kode (`App\Support\Superadmin::AKAR`): `febrian@eqohsee.id` dan `febrian24z@gmail.com`. Superadmin lain diangkat dan dicabut di **Administrasi → Pengguna & Akses → Superadmin** (khusus superadmin, mengangkat meminta sandi diketik ulang), dan hanya dari akun aktif bersurel terverifikasi. Alamat di daftar saja tidak cukup: akunnya juga harus administrator, aktif, dan surelnya terverifikasi. Akar tidak dapat dicabut, diturunkan, dinonaktifkan, dihapus, atau diganti surelnya dari aplikasi.
- **Hanya superadmin** yang dapat mengangkat atau menurunkan administrator, dan membuka, mengubah, atau menghapus akun administrator lain. Administrator biasa tetap mengelola pengguna non-admin. Kotak "Administrator" di formulir pengguna terkunci bagi yang bukan superadmin.
- **Keamanan & Jaringan, Backup Data, Pengaturan Backup**, dan sambungan Google Drive backup kini khusus superadmin. Pemberitahuan backup (bila penerima tidak diisi) hanya dikirim ke superadmin.
- **Sandi wajib** saat membuat pengguna. Dulu sandi kosong diam-diam menjadi `password`.
- **Dua faktor wajib bagi superadmin** (bawaan): superadmin yang belum menyalakannya diantar ke Akun → Dua faktor sampai selesai. Setel `KEAMANAN_WAJIB_DUA_FAKTOR=admin` untuk mewajibkan seluruh administrator.
- **Sesudah deploy**: masuk dengan salah satu akun akar dan nyalakan dua faktor. Bila `febrian24z@gmail.com` belum punya akun, buat dulu (lalu verifikasi surelnya) sebelum memakainya sebagai superadmin. Tinjau daftar administrator di Kelola Pengguna dan turunkan yang tidak dikenal.
- **Pemberitahuan backup** (Update 85 mengirimnya ke semua administrator) kini hanya ke administrator yang juga superadmin.

# Update 85: Backup Data, tujuan Server lain (SFTP) dan pemberitahuan hanya ke administrator

```bash
# Di VPS, dari /var/www/EQOHSEE
apt install -y rclone openssh-client   # pengirim ke tujuan SFTP dan pembuat kunci SSH
bash deploy/deploy.sh
```
Tanpa migrasi. Setelan `.env` opsional: `BACKUP_RCLONE` bila rclone tidak ada di PATH. Pasang sesudah Update 84.

- **Tujuan baru Server lain (SFTP)** di Administrasi > Sistem & Keamanan > Backup Data > Pengaturan. Isi host, port, pengguna, dan folder; EQOHSEE membuat kunci SSH ed25519 saat tujuan disimpan dan menampilkan kunci publiknya. Tempel kunci itu ke `~/.ssh/authorized_keys` pengguna khusus backup di server tujuan (bukan root), lalu tekan Uji koneksi. Sidik kunci host (hasil `ssh-keyscan -t ed25519 HOST`) disarankan diisi supaya pengiriman menolak server tiruan. Kunci privat tersimpan terenkripsi APP_KEY bersama kredensial tujuan lain dan tidak pernah dikirim ke peramban. Kunci bisa dibuat ulang dari formulir ubah tujuan.
- Pengiriman memakai rclone (keputusan K1 PRD Backup Otomatis 16 Desember 2026). Kredensial tidak ditulis ke `rclone.conf`: rclone menerima setelan lewat variabel lingkungan yang hanya hidup selama prosesnya, dan kunci privat ditulis ke berkas sementara ber-izin 600 yang langsung dihapus. Ukuran berkas di server tujuan dicocokkan dengan arsip sesudah dikirim. Retensi bawaan 14 harian, 8 mingguan, 12 bulanan.
- **Pemberitahuan hanya ke akun administrator.** Isian daftar alamat bebas dihapus dari layar dan nilai lama `backup.penerima` tidak dipakai lagi, supaya kabar backup tidak bisa diarahkan ke orang di luar akun administrator.
- Setiap tujuan yang ditambah atau diubah, dan setiap arsip yang diunduh, dikabarkan ke semua administrator lewat surel (unduhan paling sering sekali per jam per arsip per akun).

# Update 84: Penaatan air limbah, persetujuan teknis dan SLO, pH dan debit harian, uji bulanan, pelampauan, laporan triwulan, dan papan penirisan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_22_100001_air_limbah` menambah lima tabel (`air_penaatans`, `air_penaatan_bakus`, `air_pelampauans`, `air_laporans`, `air_papans`). Data lama tidak diubah. Tanpa setelan `.env`. Pasang sesudah Update 83.

- **Menu Air** kini punya grup **Air Limbah** (Titik Penaatan, Pelampauan & Laporan) dan butir **Papan Penirisan (QR)** di grup Pengawasan. Seluruh halaman Air berbagi satu bilah tab. Seluruh pengguna modul dapat membaca; titik, baku mutu, catatan pelampauan, laporan, dan papan dikelola admin, KTT, atau petugas OHSE.
- **Titik penaatan** di saluran keluar kolam pengendap (Kepmen LH 113/2003 Pasal 8): dipilih dari titik pemantauan bermedia air yang sudah terdaftar atau dibuat baru (hasil uji lama dengan teks titik yang sama ikut ditautkan), ditautkan ke kolam penirisan sumbernya, dengan kegiatan (penambangan, Lampiran I; pengolahan atau pencucian, Lampiran II), badan air penerima, debit maksimum dalam m³/hari (juga ditampilkan dalam liter/detik), dan instansi penerima laporan. Media titik penaatan terkunci pada air.
- **Persetujuan pembuangan**: persetujuan teknis dengan masa uji coba dan SLO (Permen LHK 5/2021), atau izin pembuangan lama dengan masa berlakunya. Status tiap titik dihitung setiap hari: SLO terbit, masa uji coba, uji coba berakhir tanpa SLO (pembuangan harus berhenti sampai SLO terbit, Pasal 18 ayat (2)), belum ber-SLO, izin berlaku, izin kedaluwarsa, atau belum ada persetujuan. Tanggal SLO, akhir uji coba, dan akhir izin tidak boleh mendahului tanggal persetujuannya.
- **Baku mutu per titik**: diisi sekali tekan dari Lampiran Kepmen LH 113/2003 sesuai kegiatannya (pH 6 sampai 9; TSS 400 mg/L untuk penambangan atau 200 mg/L untuk pengolahan; Fe 7 mg/L; Mn 4 mg/L), lalu dapat diperketat sesuai persetujuan teknis. Parameter perusahaan dipakai lebih dulu dan yang belum ada dibuat. Beban pencemaran maksimum (kg/hari) hanya untuk parameter bersatuan mg/L. Mengisi ulang dari Lampiran tidak menimpa angka yang sudah ada.
- **pH dan debit harian** (Pasal 10 ayat (2) huruf a) diambil dari catatan harian kolam sumber yang sudah disetujui, jadi tidak dicatat dua kali: hari membuang, hari membuang tanpa pH, pH di luar baku mutu, debit di atas maksimum, volume, debit rata-rata dan tertinggi, hari tanpa catatan, serta ketaatan harian (hari membuang dengan pH tercatat dan memenuhi serta debit tidak melebihi maksimum).
- **Uji laboratorium bulanan** (Pasal 10 ayat (2) huruf b) memakai hasil Pemantauan Mutu pada titik itu, jadi satu hasil uji melayani RKL-RPL dan penaatan sekaligus. Cakupannya dihitung per bulan kalender sejak persetujuan terbit, hasil yang ditolak tidak dihitung, dan kadar yang melampaui baku mutu titiknya ditandai. **Beban pencemaran** = kadar (mg/L) x debit pada hari pengambilan contoh (m³/hari) / 1000, dibandingkan dengan beban maksimumnya, ditambah beban per bulan dari rata-rata kadar dan volume buangan bulan itu.
- **Pelampauan & Laporan**: setiap pelampauan (uji laboratorium, beban, pH atau kadar harian, debit) muncul sendiri dari data yang sudah disetujui, lalu dicatat penyebabnya (cuaca tertentu, keadaan tertentu lain, pengolahan tidak berjalan semestinya, atau lainnya), curah hujan hari itu, kronologi, penanggulangan, serta tanggal dan nomor surat laporannya ke instansi (Pasal 3). Nilai, batas, dan tanggalnya selalu diambil dari data, bukan dari isian.
- **Laporan triwulan** (Pasal 10 ayat (2) huruf c): tanggal kirim dan nomor tanda terima dicatat sesudah triwulannya berakhir dan seluruh pelampauannya dicatat, bersama salinan ringkasnya. Laporannya dapat dicetak dengan kop: ringkasan, titik dan persetujuannya, pH dan debit harian, uji bulanan per parameter dengan slotnya, beban bulanan, dan daftar pelampauan.
- **Papan Penirisan (QR)**: layar ruang kendali atau pos pit yang dibuka tanpa masuk lewat alamat acak dan menyegarkan diri tiap menit. Setiap kolam aktif tampil SIAGA (terisi 80% atau lebih, atau tanpa pompa siap jalan), WASPADA (daya tampung di bawah 25 mm hujan, ada pompa rusak, atau catatan terakhir lebih tua dari 2 hari), atau NORMAL, beserta daya tampung, pompa, dan catatan terakhirnya. Tiap titik penaatan tampil BOLEH BUANG atau TAHAN BUANG dengan pH, debit, dan hasil uji terakhirnya. Catatan yang ditolak peninjau tidak dipakai.
- **Peringatan** (halaman Titik Penaatan dan dasbor Air): kolam pengendap aktif tanpa titik penaatan, persetujuan yang belum ada, kedaluwarsa, atau uji coba berakhir tanpa SLO, uji coba atau izin yang berakhir dalam 30 hari, titik tanpa kolam atau tanpa baku mutu, hari membuang tanpa pH, uji bulanan terlewat, bulan berjalan yang berakhir dalam 7 hari tanpa contoh, hasil uji yang menunggu tinjauan, pelampauan yang belum dicatat atau belum dilaporkan, dan laporan triwulan lalu yang belum tercatat (gawat sesudah 30 hari). Kolam yang airnya dibuang lewat titik penaatan dinilai dengan baku mutu titiknya, bukan lagi ambang umum dasbor, supaya satu pelampauan tidak muncul dua kali.
- Acuan: Kepmen LH 113/2003 tentang baku mutu air limbah bagi usaha dan/atau kegiatan pertambangan batu bara (Pasal 3, Pasal 8, Pasal 10, Lampiran I dan II) dan Permen LHK 5/2021 (persetujuan teknis, uji coba, dan SLO; Pasal 18 ayat (2)). Rumus ketaatan, cara menghitung beban bulanan, batas 7 dan 30 hari, serta ambang papan (80%, 25 mm, 2 hari) adalah kebijakan bawaan aplikasi, bukan angka peraturan.
- Data contoh: settling pond SP-01 dengan catatan harian sejak awal triwulan lalu dan titik penaatannya ke Sungai Bening (persetujuan teknis dan SLO rekaan), baku Lampiran I, serta uji laboratorium setiap bulan yang seluruhnya memenuhi. Triwulan lalu punya dua pelampauan (pH 5,6 karena pompa kapur tersumbat, dan debit 6.850 m³ saat hujan 112 mm) yang sudah dicatat, dilaporkan, dan masuk laporan triwulan yang tercatat. Pada triwulan berjalan ada satu hari debit melampaui yang belum dicatat dan dua hari terakhir tanpa pH. Titik kedua, outlet kolam pencucian, masih dalam masa uji coba yang berakhir 20 hari lagi. Satu papan penirisan. Semua nama dan nomor rekaan.

# Update 83: RKL-RPL, titik dan jadwal pemantauan, realisasi per semester, dan laporan pelaksanaan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_21_100001_rkl_rpl` menambah enam tabel (`lingkungan_dokumens`, `lingkungan_titiks`, `lingkungan_komitmens`, `lingkungan_jadwals`, `lingkungan_realisasis`, `lingkungan_laporans`) dan kolom `lingkungan_pantaus.titik_id`. Hasil uji lama tetap utuh beserta teks titiknya. Tanpa setelan `.env`. Pasang sesudah Update 82.

- **Menu Lingkungan** kini punya grup **Persetujuan Lingkungan** (RKL-RPL & Laporan, Titik & Jadwal Pantau). Keduanya berbagi satu bilah tab dengan Pemantauan Mutu dan Baku Mutu. Seluruh pengguna modul dapat membaca; dokumen, matriks, titik, jadwal, realisasi, dan laporan dikelola admin, KTT, atau petugas OHSE.
- **Dokumen persetujuan lingkungan**: AMDAL, adendum, UKL-UPL, DELH, atau DPLH dengan nomor dan tanggal keputusan persetujuannya, penerbit, dan instansi penerima laporan. Nomor keputusan tidak boleh ganda.
- **Matriks RKL-RPL (atau UKL-UPL)**: tiap baris pengelolaan (RKL) atau pemantauan (RPL) memuat kode, dampak dan sumbernya, tolok ukur, bentuk pengelolaan atau pemantauan, lokasi, periode, pelaksana, dan pengawas. Baris yang tidak berlaku lagi dinonaktifkan, tidak dihapus.
- **Titik & Jadwal Pantau**: titik pengambilan contoh dengan kode, media (air, udara, kebisingan, tanah), jenis (mutu lingkungan atau titik penaatan), lokasi, dan koordinat. Tiap titik diberi jadwal per parameter (bulanan, triwulan, semester, atau tahunan) dengan tanggal mulai, dan jadwal itu ditautkan ke baris RPL yang dilaksanakannya. Parameter harus bermedia sama dengan titiknya, dan media titik terkunci setelah berjadwal. Halaman ini menampilkan slot tiap jadwal pada semester terpilih, hasil uji terakhir, serta slot berikutnya yang perlu diisi beserta sisa harinya. Saat titik didaftarkan, hasil uji lama yang teks titiknya sama dengan kode atau nama titik itu (dan parameternya bermedia sama) ikut ditautkan.
- **Hasil uji pada titik terdaftar**: formulir Pemantauan Mutu kini menawarkan titik terdaftar yang medianya cocok dengan parameter terpilih, dan teks bebas tetap boleh untuk titik lain. Hasil uji juga dapat dicatat langsung dari jadwalnya di halaman Titik & Jadwal Pantau, lalu ditinjau seperti biasa.
- **Cakupan pemantauan dihitung per slot kalender jadwalnya**, bukan dari banyaknya contoh: dua contoh di bulan Maret tidak menggantikan bulan Februari yang terlewat. Slot terpenuhi bila berisi hasil uji yang sudah disetujui. Hasil uji yang belum ditinjau membuat slotnya menunggu, yang ditolak tidak dihitung, dan slot yang berakhir tanpa contoh tercatat terlewat. Jadwal tahunan yang belum diambil pada semester I baru jatuh tempo di semester II.
- **Realisasi per semester** untuk tiap baris: terlaksana, terlaksana sebagian, tidak terlaksana, atau tidak berlaku pada semester itu, dengan uraian, bukti, serta kendala dan rencana perbaikannya (wajib bila tidak penuh). Baris RPL yang berjadwal hanya dapat ditandai terlaksana bila setiap slot yang jatuh tempo pada semester itu berisi hasil uji yang disetujui, dan cakupannya disimpan bersama realisasinya. Baris lain perlu bukti untuk klaim terlaksana.
- **Laporan pelaksanaan semester**: tanggal kirim dan nomor tanda terima dicatat setelah seluruh baris aktif diisi realisasinya, bersama salinan ringkasannya (ketaatan, cakupan pemantauan, dan hasil uji). Sesudah itu realisasi semester tersebut terkunci. Laporannya dapat dicetak dengan kop: ringkasan, matriks pengelolaan, matriks pemantauan dengan cakupannya, jadwal per slot, dan hasil uji yang disetujui beserta pelampauan baku mutunya.
- **Halaman RKL-RPL & Laporan**: pilihan dokumen dan semester, kartu ketaatan (baris terlaksana dibanding baris yang berlaku), realisasi yang sudah terisi, cakupan pemantauan, dan status laporan, matriks yang dapat disaring RKL atau RPL dengan isian realisasi per baris, ringkasan hasil uji per titik dan parameter, serta riwayat laporan.
- **Peringatan** (halaman RKL-RPL dan dasbor Lingkungan): belum ada dokumen persetujuan, slot pengambilan contoh yang terlewat (slot semester lalu hanya selama laporannya belum tercatat), slot berjalan yang berakhir dalam 7 hari tanpa contoh, hasil uji yang menunggu tinjauan pada slot yang sudah berakhir, baris RPL tanpa jadwal, laporan semester lalu yang belum tercatat (gawat sesudah 30 hari), dan komitmen yang tidak terlaksana penuh pada semester lalu atau semester berjalan.
- Acuan: PP 22/2021 Pasal 49 dan Pasal 63 (keputusan kelayakan lingkungan hidup dan persetujuan pernyataan kesanggupan pengelolaan lingkungan hidup memuat kewajiban menyampaikan laporan pelaksanaan persyaratan dan kewajiban lingkungan setiap 6 bulan). Rumus ketaatan dan cakupan, batas 7 hari, dan batas laporan 30 hari adalah kebijakan bawaan aplikasi, bukan angka peraturan.
- Data contoh: satu AMDAL rekaan dengan lima baris RKL dan tiga baris RPL, titik air sungai hulu dan hilir, udara dan kebisingan di permukiman terdekat, serta outlet kolam pengendap (hasil uji lamanya ikut ditautkan), dengan jadwal bulanan pH dan TSS serta triwulanan debu dan kebisingan sejak awal semester lalu. TSS hilir pada bulan kelima semester lalu sengaja tidak diambil sehingga RPL-01 terlaksana sebagian, satu TSS hilir melampaui baku mutu, satu hasil uji hari ini masih draf, dan pada semester berjalan baru dua baris yang diisi realisasinya (salah satunya karena oli bekas yang melewati batas simpan). Laporan semester lalu sudah tercatat. Semua nama dan nomor rekaan.

# Update 82: Limbah B3, logbook TPS dengan batas simpan, penyerahan berizin, inspeksi TPS, dan neraca semester

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_20_100001_limbah_b3` menambah delapan tabel (`limbah_jenis`, `limbah_tps`, `limbah_pihaks`, `limbah_masuks`, `limbah_keluars`, `limbah_alokasis`, `limbah_inspeksis`, `limbah_laporans`). Tanpa setelan `.env`. Pasang sesudah Update 81.

- **Menu Lingkungan** kini punya grup **Limbah B3** (Dasbor Limbah B3, Logbook TPS, TPS & Inspeksi, Neraca & Laporan, Data Limbah B3) yang berbagi satu bilah tab. Sebelumnya aplikasi belum punya pencatatan limbah B3 (halaman Gudang B3 adalah daftar bahan berbahaya, bukan limbahnya).
- **Data Limbah B3**: jenis limbah dengan kode Lampiran IX PP 22/2021 (isian cepat untuk enam kode yang lazim di tambang: B105d minyak pelumas bekas, A102d aki bekas, B110d majun bekas, B104d kemasan bekas B3, A108d limbah terkontaminasi B3, B107d limbah elektronik), kategori 1 atau 2, sumber, karakteristik, satuan catat (kg, liter, atau unit) beserta beratnya per satuan, laju harian yang dinyatakan, dan masa simpan perusahaan bila lebih ketat. TPS dengan jenis fasilitas, lokasi, nomor dan tanggal persetujuan atau rincian teknis, dan kapasitasnya. Pihak berizin (pengangkut, pengumpul, pemanfaat, pengolah, penimbun) dengan nomor dan masa berlaku izinnya. Satuan dan berat per satuan terkunci setelah jenisnya dipakai di logbook, dan TPS yang masih berisi tidak dapat dinonaktifkan. Dikelola admin, KTT, atau petugas OHSE.
- **Logbook masuk TPS**: siapa pun boleh mencatat limbah yang masuk TPS (nomor LB3-M/tahun/bulan/urut) dengan tanggal dihasilkan, tanggal masuk, sumber kegiatan, jumlah, kemasan, dan labelnya. **Masa simpan tiap kelompok dihitung saat dicatat** menurut Permen LHK 6/2021 Pasal 79 ayat (1): 90 hari bila 50 kg per hari atau lebih, 180 hari untuk kategori 1, 365 hari untuk kategori 2 dari sumber tidak spesifik dan spesifik umum, dan 365 hari untuk kategori 2 dari sumber spesifik khusus berapa pun lajunya. Lajunya yang lebih besar antara laju yang dinyatakan dan rata-rata logbook 90 hari terakhir (termasuk isian baru), dan batas simpannya dihitung dari tanggal dihasilkan. Baris masuk dapat dibatalkan pada hari yang sama oleh pencatatnya atau pengelola selama belum ada yang diserahkan.
- **Penyerahan (logbook keluar)** dicatat pengelola dengan nomor LB3-K/tahun/bulan/urut: tujuan pengumpulan, pemanfaatan, pengolahan, atau penimbunan. Pengangkut dan penerima harus aktif, peran penerima harus cocok dengan tujuannya, dan izin keduanya berlaku pada tanggal penyerahan. Penyerahan mengambil kelompok tertua lebih dulu (FIFO), hanya dari kelompok yang sudah masuk TPS pada tanggal itu. Nomor manifes boleh menyusul dan dilengkapi dari logbook. Penyerahan dapat dibatalkan pada hari yang sama; limbahnya kembali tercatat di TPS. Logbook dapat disaring per TPS dan tanggal, lalu dicetak.
- **TPS & Inspeksi**: isi tiap TPS terhadap kapasitasnya per jenis, dan inspeksi 12 butir (simbol TPS, label kemasan, kemasan utuh, tumpukan, pemisahan, lantai dan bak ceceran, atap dan ventilasi, peralatan darurat, papan nama, kecocokan logbook, batas simpan, kebersihan), tiap butir baik, temuan, atau tidak berlaku. Siapa pun boleh menginspeksi. Temuan menjadi tindak lanjut modul Lingkungan (kategori Limbah B3): butir kritis (kemasan, lantai dan saluran, peralatan darurat, batas simpan) berprioritas tinggi dengan tenggat 3 hari, lainnya 7 hari. Grafik inspeksi dan skornya, serta butir yang paling sering bertemuan.
- **Neraca & Laporan**: neraca per jenis tiap semester dari logbook (saldo awal, masuk, diserahkan per tujuan, saldo akhir, dan yang melewati batas simpan) dalam satuan catat, ringkasannya dalam ton, beserta persen kinerja pengelolaan. Tanggal dan nomor tanda terima laporan semester dicatat bersama salinan neracanya (Pasal 80: paling sedikit 1 kali dalam 6 bulan). Neraca dapat dicetak.
- **Dasbor Limbah B3**: limbah tersimpan, kelompok yang lewat dan segera habis masa simpannya, masuk dan diserahkan bulan ini, penyerahan tanpa manifes, kemasan tanpa label, inspeksi 30 hari, grafik masuk dan diserahkan 12 bulan, isi per jenis, penyerahan per tujuan, isi tiap TPS, dan kelompok yang paling dekat batas simpannya.
- **Peringatan**: limbah yang melewati batas simpan, batas simpan dalam 14 hari, TPS terisi 75% atau lebih (90% gawat), TPS tanpa nomor persetujuan, kemasan tanpa label, penyerahan tanpa nomor manifes lebih dari 3 hari, izin pihak berizin yang habis atau habis dalam 30 hari, TPS berisi tanpa inspeksi 7 hari, laporan neraca semester lalu yang belum dicatat, dan jenis yang lajunya naik menjadi 50 kg per hari atau lebih sementara kelompok lamanya masih memakai masa simpan panjang.
- Acuan: PP 22/2021 Lampiran IX (kode dan kategori limbah B3), Permen LHK 6/2021 Pasal 79 ayat (1) (masa simpan) dan Pasal 80 (pencatatan, neraca, dan laporan paling sedikit 1 kali dalam 6 bulan). Rentang 90 hari untuk laju rata-rata, selang inspeksi 7 hari, ambang isi TPS 75% dan 90%, tenggat manifes 3 hari, pengingat izin 30 hari, butir inspeksi, dan rumus kinerja adalah kebijakan bawaan aplikasi, bukan angka peraturan.
- Data contoh: lima jenis limbah, TPS workshop dan tangki oli bekas, tiga pihak berizin, sepuluh kelompok masuk, dan empat penyerahan. Satu kelompok oli bekas sudah melewati batas simpan 90 hari, aki bekas tinggal sepuluh hari, sembilan drum majun belum berlabel (ditemukan inspeksi empat hari lalu dan menjadi tindak lanjut), satu penyerahan kemasan bekas belum bernomor manifes, izin pengolah habis dalam 20 hari, dan tangki oli belum diinspeksi 12 hari. Laporan neraca semester lalu sudah tercatat. Semua nama dan nomor izin rekaan.

# Update 81: APD pekerja, matriks per jabatan, penyerahan dari gudang, kepatuhan, dan pemusnahan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_19_300001_apd_pekerja` menambah kolom `gudang_barang.jenis_apd` dan empat tabel (`apd_kebutuhans`, `apd_distribusis`, `apd_observasis`, `apd_pemusnahans`). Tanpa setelan `.env`. Pasang sesudah Update 80.

- **Menu Gudang & Penyimpanan** kini punya grup **APD Pekerja** (Dasbor APD, Matriks APD, APD per Pekerja, Kepatuhan APD, Pemusnahan APD). Kelima halaman berbagi satu bilah tab, ditambah tautan ke daftar barang APD. Matriks, penyerahan, penarikan, dan pemusnahan APD dikelola admin, KTT, atau petugas OHSE; observasi kepatuhan boleh dicatat siapa pun.
- **Jenis APD pada barang Gudang**: barang berkategori APD kini diberi jenis menurut Pasal 3 (pelindung kepala, mata dan muka, telinga, pernapasan, tangan, kaki, pakaian pelindung, alat pelindung jatuh, pelampung). Masa pakai tetap dibaca dari barangnya. **Sesudah memasang, buka Daftar Barang dan pilih jenis untuk setiap barang APD yang sudah ada**, lalu isi matriksnya. Barang APD tanpa jenis tidak dapat diserahkan dan diingatkan di dasbor.
- **Matriks APD per jabatan** (jabatan Miners): tiap jenis wajib (dengan jumlahnya) atau dipakai bila bahayanya ada (wajib disebut kapan). Baris matriks tanpa perusahaan menjadi bawaan bersama; perusahaan yang menyimpan matriks sendiri untuk sebuah jabatan memakai miliknya saja untuk jabatan itu.
- **APD per pekerja**: setiap pekerja aktif dinilai dari matriks jabatannya: APD wajib kurang, lewat masa pakai, segera diganti (30 hari), lengkap, atau jabatannya belum bermatriks. APD yang dipegang di luar matriks tetap diperiksa masa pakainya. Daftarnya dapat disaring dan dicari, dan kartu APD tiap pekerja dapat dicetak.
- **Penyerahan dari stok Gudang**: setiap penyerahan mencatat mutasi keluar Gudang atas nama pekerjanya (nomor GDK), jadi stok dan riwayat pemakaian tidak berselisih. Batas masa pakai dihitung dari tanggal serah dan masa pakai barangnya. Alasannya pembagian pertama, ganti karena habis masa pakai, rusak, atau hilang, dan tambahan. Penggantian menunjuk APD lama yang sejenis beserta keadaannya (aus, rusak, terkontaminasi B3), dan APD lama itu tercatat kembali dan menunggu pemusnahan. Penyerahan yang keliru dapat dibatalkan pada hari yang sama oleh pencatatnya atau admin; stok dan APD lamanya pulih. APD juga dapat ditarik kembali, mis. saat pekerja keluar atau pindah jabatan.
- **Pencatatan awal**: APD yang sudah dipegang pekerja sebelum modul ini dipakai, dan keluarnya sudah tercatat di Gudang, dicatat dari kartu pekerjanya dengan centang "Pencatatan awal". Pencatatan ini tidak membuat mutasi keluar dan tidak memotong stok lagi.
- **Kepatuhan APD**: observasi lapangan per lokasi dan pekerjaan, berapa pemakaian yang diamati dan berapa yang benar untuk tiap jenis; tindakan di tempat wajib ditulis bila ada yang tidak benar. Persen kepatuhan 30 dan 90 hari, per jenis, dan lokasi terendah. Target 95%, di bawah 80% dinilai gawat.
- **Pemusnahan APD**: berita acara bernomor BA-APD/tahun/bulan/urut untuk APD kembalian pekerja dan barang APD rusak dari stok (dicatat sebagai mutasi rusak Gudang). APD terkontaminasi B3 hanya lewat pengangkut atau pengolah limbah B3 berizin, dengan nama penerimanya dan dua saksi; nomor manifes boleh menyusul. Berita acara dapat dicetak.
- **Dasbor APD**: kelengkapan pekerja, APD yang lewat dan segera habis masa pakainya, kepatuhan 30 hari, APD yang menunggu pemusnahan, grafik penyerahan dan kepatuhan 12 bulan, kepatuhan per jenis, perkiraan kebutuhan pengadaan 30 dan 90 hari per jenis dibanding stok, dan pekerja yang perlu ditindaklanjuti.
- **Peringatan**: pekerja tanpa APD wajib, APD lewat masa pakai yang masih dipakai, stok yang tidak cukup untuk 30 hari, jabatan berpekerja tanpa matriks, barang APD tanpa jenis, kepatuhan di bawah target, tidak ada observasi 30 hari, APD kembalian yang menunggu pemusnahan lebih dari 30 hari, berita acara B3 tanpa nomor manifes, dan pekerja nonaktif yang masih tercatat memegang APD.
- Pekerja Miners yang punya riwayat APD dinonaktifkan, bukan dihapus, supaya kartu APD-nya tetap utuh.
- Acuan: Permenakertrans PER.08/MEN/VII/2010 tentang Alat Pelindung Diri: Pasal 2 (APD disediakan pengusaha cuma-cuma dan sesuai SNI), Pasal 3 (jenis APD), Pasal 6 (pekerja wajib memakai APD), Pasal 7 ayat (2) (manajemen APD: identifikasi kebutuhan, penggunaan dan penggantian, pemusnahan, inspeksi, evaluasi dan pelaporan), dan Pasal 8 (APD rusak dibuang atau dimusnahkan; APD yang mengandung bahan berbahaya dimusnahkan sesuai peraturan dengan berita acara). Ambang 30 hari, target kepatuhan, batas gawat, dan aturan saksi adalah kebijakan bawaan aplikasi, bukan angka peraturan.
- Data contoh: delapan barang APD (masker debu stoknya habis), matriks untuk lima jabatan (admin logistik sengaja belum), dan penyerahan untuk lima pekerja: pengemudi DT tanpa masker dengan sepatu lewat masa pakai, operator excavator yang kacamatanya habis dalam dua pekan serta sepatu dan sarung tangannya sudah pernah diganti, pengemudi LV yang helmnya habis dalam sebulan, mekanik dengan dua pasang sarung tangan berlumur oli yang menunggu pemusnahan B3, dan petugas K3 dengan kacamata tambahan. Ada satu berita acara B3 yang nomor manifesnya belum datang dan enam observasi dengan kepatuhan 30 hari terakhir sekitar 91,5%. Semua nama rekaan.

# Update 80: CSMS kontraktor tahap B, inspeksi lapangan, kinerja K3 bulanan, dan evaluasi akhir

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_19_200001_csms_inspeksi_kinerja_evaluasi` menambah tiga tabel (`pjp_kontrak_inspeksis`, `pjp_kontrak_kinerjas`, `pjp_kontrak_evaluasis`) dan kolom `pjp_kontraks.mulai_kerja_pada` (saat pekerjaan pertama kali diizinkan mulai; untuk kontrak lama diisi dari izin mulai kerjanya). Tanpa setelan `.env`. Pasang sesudah Update 79.

- **Grup menu CSMS Kontraktor** kini punya halaman **Kinerja Kontraktor** (juga tab "Kinerja kontraktor" di bilah modul PJP). Halaman detail kontrak mendapat bilah sendiri: Ringkasan & syarat, Inspeksi lapangan, Kinerja bulanan, dan Evaluasi akhir, dengan kartu ringkas pemantauan sejak pekerjaan dimulai.
- **Inspeksi lapangan kontraktor** 13 butir (APD, izin kerja/JSA, kehadiran pengawas, kompetensi/SIMPER, kelayakan alat, isolasi energi, barikade/rambu, kerapian, B3/limbah, sarana darurat, komunikasi, toolbox meeting, lingkungan), tiap butir baik, temuan, atau tidak berlaku, dengan skor persen butir yang baik. Enam butir pertama kritis: temuannya harus dikoreksi di tempat (koreksinya dicatat) atau pekerjaannya dihentikan dari formulir yang sama, dan penghentian itu langsung mengubah status kontrak. Inspeksi boleh sejak mobilisasi sampai kontrak ditutup.
- **Selang inspeksi** menurut tingkat risiko kontrak: kritis paling lama 7 hari, tinggi 14 hari, sedang dan rendah 30 hari, dihitung dari inspeksi terakhir (atau izin mulai kerja bila belum pernah). Halaman inspeksi menampilkan batas berikutnya, tren skor, dan butir yang paling sering bertemuan.
- **Tindak lanjut temuan** dibuat otomatis di daftar Tindak Lanjut (modul PJP, kategori CSMS kontraktor) dengan penanggung jawab dari kontraktor: tenggat 1 hari untuk temuan kritis, 7 hari untuk temuan biasa. Statusnya diubah dari halaman inspeksi kontrak, dan temuan yang lewat tenggat ditandai.
- **Laporan kinerja K3 bulanan** per kontrak: jumlah pekerja, jam kerja, kecelakaan ringan/berat/mati, hari hilang, P3K, nyaris celaka, kerusakan, serta indikator proaktif (inspeksi rencana dan realisasi, observasi, toolbox meeting, jam pelatihan). Batas laporannya tanggal 3 bulan berikutnya, sama dengan laporan PJP yang sudah ada; laporan yang masuk sesudahnya tercatat terlambat. Jam kerja tidak boleh melebihi pekerja × 24 jam × hari sebulan, dan kecelakaan berat atau mati wajib diberi uraian. FR dan SR dihitung per 1.000.000 jam kerja dengan rumus OHSEC Statistik, sehingga dapat dibandingkan langsung dengan angka perusahaan. Melanjutkan pekerjaan yang dihentikan tidak menggeser bulan pertama masa kerjanya.
- **Evaluasi akhir kontrak** oleh KTT atau admin setelah kontrak selesai, lima aspek berbobot: kinerja kecelakaan 30%, hasil inspeksi lapangan 25%, penyelesaian temuan 20%, ketepatan laporan bulanan 15%, dan kepatuhan aturan 10%. Nilai usulan tiap aspek dihitung dari data kontrak beserta dasarnya, dan boleh diubah penilai. Peringkat: Sangat baik (85 ke atas), Baik (70), Cukup (55), Kurang. Rekomendasinya dapat dipakai lagi, dapat dipakai lagi dengan perbaikan, atau tidak direkomendasikan; pilihan tanpa syarat tertutup bagi kontrak berperingkat Kurang atau yang memakan korban jiwa, dan dua pilihan lainnya wajib menyebut perbaikannya. "Tidak direkomendasikan" mengubah status PJP yang aktif menjadi perlu tindak lanjut.
- **Dasbor Kinerja Kontraktor** per tahun: jam kerja, kecelakaan, FR dan SR, nyaris celaka, inspeksi dan rata-rata skornya, pekerjaan yang dihentikan, temuan terbuka dan terlambat, serta ketepatan laporan. Empat grafik bulanan (jam kerja, kecelakaan bertumpuk menurut beratnya, FR kumulatif, inspeksi dan skornya), daftar kontrak yang sedang dipantau beserta tunggakannya, rekap per PJP, dan daftar evaluasi akhir tahun itu.
- **Peringatan baru** (halaman Kontrak, Kinerja Kontraktor, dan beranda modul PJP): inspeksi lapangan yang terlambat, temuan inspeksi yang lewat tenggat, laporan bulanan yang belum masuk, kecelakaan berat atau mati bulan ini atau bulan lalu, kontrak selesai tanpa evaluasi akhir, dan kontrak baru untuk PJP yang evaluasi terakhirnya tidak merekomendasikan atau merekomendasikan dengan perbaikan. Kontrak yang selesai hanya diingatkan selama evaluasi akhirnya belum diisi.
- Halaman detail PJP menampilkan peringkat dan rekomendasi evaluasi akhir tiap kontraknya.
- Acuan: Kepmen ESDM 1827 K/30/MEM/2018 (KTT mengawasi penerapan SMKP PJP; penggolongan kecelakaan ringan kurang dari 3 minggu, berat 3 minggu atau lebih) dan Kepdirjen Minerba 185.K/37.04/DJB/2019 (FR dan SR per 1.000.000 jam kerja). Butir inspeksi, selang inspeksi, tenggat temuan, bobot aspek, dan ambang peringkat adalah kebijakan bawaan aplikasi, bukan angka peraturan.
- Data contoh: hauling overburden dengan delapan inspeksi kira-kira tiap sembilan hari (satu temuan radio yang tindak lanjutnya lewat tenggat), dewatering dengan inspeksi kemarin yang menghentikan pekerjaan karena pelampung tidak dipakai dan pengawas tidak di lokasi, laporan bulanan untuk setiap bulan yang sudah wajib (satu di antaranya terlambat), dan evaluasi akhir drainase yang merekomendasikan KBS dengan perbaikan, sehingga kontrak survei KBS yang sedang mobilisasi diingatkan. Semua nama rekaan.

# Update 79: CSMS kontraktor tahap A, kontrak kerja, penilaian risiko, dan izin mulai kerja

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_19_100001_csms_kontrak_mobilisasi` menambah dua tabel (`pjp_kontraks`, `pjp_kontrak_syarats`). Tanpa setelan `.env`. Pasang sesudah Update 78.

- **Menu Perusahaan Jasa Pertambangan** kini punya grup **CSMS Kontraktor** dengan halaman **Kontrak & Mobilisasi** (juga tab "Kontrak (CSMS)" di bilah modul PJP). Satu kontrak untuk satu paket pekerjaan: PJP pelaksana, nomor kontrak, lingkup, lokasi, jadwal, pengawas kedua pihak, dan rencana jumlah pekerja.
- **Penilaian risiko pekerjaan** dari 16 faktor bahaya berbobot (tambang bawah tanah dan peledakan bobot 4; ketinggian, ruang terbatas, listrik tegangan menengah/tinggi, pengangkatan kritis, dekat air, dan dekat lereng bobot 3; alat berat, jalan tambang, pekerjaan panas, B3, dan bejana tekan bobot 2; bising/debu, angkat angkut manual, dan kerja malam bobot 1). Tingkatnya ditentukan bahaya terberat (rendah, sedang, tinggi, kritis) dan naik satu bila bahaya beratnya bertumpuk (tiga faktor bobot 2 menjadi tinggi, tiga faktor bobot 3 menjadi kritis). Penilai boleh menaikkan tingkatnya, tidak boleh menurunkan.
- **Kelayakan PJP** dibaca dari kategori skor prakualifikasi SMKP yang sudah ada di halaman Persyaratan: PJP berkategori Tinggi hanya layak untuk pekerjaan sampai berisiko tinggi, pekerjaan berisiko kritis butuh kategori Kritis (skor di atas 75%). Dokumen legalitas PJP (akta, NIB, IUJP, NPWP) juga harus lengkap.
- **Syarat pra-kerja** 12 butir: rapat pra-kerja, IBPR/JSA, pengawas K3 kontraktor, induksi, MCU, APD, BPJS/asuransi, rencana K3 (HSE plan), kompetensi dan SIMPER, kelayakan peralatan, prosedur tanggap darurat, dan izin kerja khusus. Butir wajib ditentukan tingkat risikonya, dan sebagian juga oleh faktornya (pekerjaan panas tetap butuh izin kerja walau tingkatnya sedang). Butir yang terpenuhi wajib menyebut buktinya, butir yang tidak berlaku wajib beralasan dan hanya untuk butir anjuran, dan masa berlaku (mis. BPJS, sertifikat alat) diingatkan sebelum habis.
- **Induksi dan MCU otomatis dari Miners**: bila kontrak menunjuk subkontraktor Miners, kedua butir itu diperiksa per pekerja aktif (induksi sah dan belum kedaluwarsa, MCU berlaku dengan hasil layak) dan tidak diisi tangan. Halaman detail kontrak menampilkan kesiapan tiap pekerja.
- **Izin mulai kerja** diterbitkan KTT atau admin, dan hanya bila PJP layak, legalitasnya lengkap, dan seluruh syarat wajib terpenuhi. Bila belum, halaman detail menampilkan seluruh alasannya sekaligus. Siapa pun boleh **menghentikan pekerjaan** yang tidak aman dengan alasan; melanjutkannya hanya oleh KTT atau admin, dengan tindakan perbaikan, dan syaratnya diperiksa ulang. Kontrak yang selesai tidak dapat diubah lagi.
- **Peringatan** (halaman Kontrak dan beranda modul PJP): PJP yang belum atau tidak lagi layak untuk risiko kontraknya, jadwal mulai yang dekat dengan syarat belum lengkap, jadwal mulai yang lewat tanpa izin, syarat yang habis masa berlakunya atau tidak lagi lengkap saat pekerjaan berjalan, pekerja yang tidak lagi memenuhi syarat, pekerjaan yang dihentikan, dan kontrak yang melewati tanggal selesai.
- Halaman detail PJP kini mendaftar kontrak kerjanya.
- Acuan: Kepmen ESDM 1827 K/30/MEM/2018 Lampiran I (KTT memastikan PJP di bawahnya memenuhi kewajiban dan mengawasi penerapan SMKP-nya), Kepdirjen Minerba 185.K/37.04/DJB/2019 (prakualifikasi SMKP PJP), dan Permenakertrans PER.08/MEN/VII/2010 (APD). Bobot faktor dan aturan kenaikan tingkat adalah kebijakan bawaan aplikasi, bukan angka peraturan.
- Data contoh: dua subkontraktor Miners kini bernama sama dengan dua PJP contoh. Lima kontrak: hauling overburden yang berjalan dengan BPJS habis sepuluh hari lagi, jaringan listrik 20 kV berisiko kritis yang tertahan karena PJP-nya belum layak dan legalitasnya kurang, survei topografi yang siap diberi izin mulai, pemasangan pompa dewatering yang dihentikan karena pelampung tidak dipakai (sertifikat crane-nya pun sudah habis), dan perbaikan drainase yang selesai. Semua nama rekaan.

# Update 78: Angkutan tahap C, lalu lintas tambang (survei kecepatan, pelanggaran, papan status jalan)

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_18_300001_angkutan_lalu_lintas` menambah empat tabel (`angkut_surveis`, `angkut_survei_ukurs`, `angkut_pelanggarans`, `angkut_papans`). Tanpa setelan `.env`. Pasang sesudah Update 77.

- **Menu Dispatch & Hauling** kini punya grup **Jalan & Lalu Lintas** (Jalan Tambang, Inspeksi Jalan, Survei Kecepatan, Pelanggaran Lalu Lintas, Papan Status Jalan). Di halaman Angkutan, kelima halaman itu berbagi satu tab "Jalan & Lalu Lintas" dengan baris tab kedua.
- **Survei Kecepatan**: pembacaan speed gun, GPS/FMS, atau stopwatch per ruas, dengan unit, muatan, dan nama pengemudi bila dikenali. Isian cepat menerima banyak angka sekaligus. Setiap survei diringkas menjadi rata-rata, V85 (kecepatan yang tidak dilampaui 85% pengemudi), tertinggi, dan jumlah pembacaan di atas batas. Batas yang dipakai disalin dari batas ruas saat survei. Selisih sampai 5 km/jam di atas batas dianggap ketelitian alat, bukan pelanggaran.
- Halaman survei menampilkan V85 setiap ruas terhadap batasnya, ruas yang belum disurvei 30 hari, tren 12 minggu, dan riwayat survei beserta pembacaannya.
- **Pelanggaran Lalu Lintas**: 12 jenis (kecepatan, jarak iring, mendahului, simpang, keluar jalur, melintasi jalan tutup, ponsel, sabuk, tanpa SIMPER, parkir, rambu, lainnya), masing-masing dengan tingkat paling ringan. Pelanggaran kecepatan dinilai dari lebihannya: sampai 10 km/jam ringan, sampai 20 sedang, di atasnya berat. Pembacaan survei yang bernama dan melanggar langsung tercatat sebagai pelanggaran.
- **Saran tindakan** naik satu anak tangga (teguran, SP 1, SP 2, SP 3) untuk setiap pelanggaran orang yang sama dalam 90 hari; ringan mulai dari teguran, sedang dari SP 1, berat dari SP 2. Tindakan yang lebih ringan dari saran boleh dipilih asal alasannya ditulis, dan saran aslinya tetap tersimpan.
- **Ke Riwayat Karyawan (Miners)**: pelanggar yang namanya cocok dengan tepat satu pekerja Miners dapat diajukan sebagai catatan pelanggaran kategori lalu lintas, dengan sanksi sama dengan tindakannya. Pengajuan oleh OHSE perusahaan pemilik data pekerja atau pengelola Miners; catatan dari pengelola langsung terverifikasi, selain itu menunggu verifikasi.
- **Papan Status Jalan** (QR): layar pos, dispatch, atau ruang kendali menampilkan status setiap ruas aktif (tutup dan terbatas di atas, beserta alasannya), batas kecepatan, V85 terakhir, dan inspeksi terakhir. Dibuka tanpa masuk lewat alamat acak, dimuat ulang tiap menit. Dibuat dan dikelola oleh KTT atau admin.
- **Peringatan** (juga tampil di ringkasan Dispatch & Pengangkutan): V85 survei terakhir di atas batas, 15% pembacaan atau lebih di atas batas, ruas berbatas yang belum disurvei 30 hari, pelanggar berulang (3 kali atau lebih dalam 90 hari), dan pelanggaran berat yang belum diajukan ke Riwayat Karyawan.
- Toleransi, jendela 90 hari, dan tangga tindakan adalah kebijakan bawaan aplikasi, bukan angka peraturan; sesuaikan dengan prosedur lalu lintas tambang perusahaan.
- Data contoh: empat survei (jalan angkut yang membaik sesudah kampanye lalu memburuk lagi sehingga V85-nya di atas batas, dan ramp yang patuh), tujuh pelanggaran (satu pengemudi tiga kali dengan saran naik sampai SP 3, satu teguran di bawah saran dengan alasan, satu sudah diajukan ke Riwayat Karyawan, satu tanpa SIMPER belum diajukan, dan satu pengemudi kontraktor yang tidak terdaftar di Miners), dan satu papan status jalan. Semua nama rekaan.

# Update 77: Angkutan tahap B, jalan tambang (syarat geometri, status jalan, inspeksi jalan)

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_18_200001_angkutan_jalan_tambang` menambah tiga tabel (`angkut_jalans`, `angkut_jalan_inspeksis`, `angkut_jalan_statuses`) dan tiga kolom ukuran unit di `angkut_alats` (lebar unit, diameter roda, lebar roda). Tanpa setelan `.env`. Pasang sesudah Update 76.

- **Jalan Tambang** (menu baru di Dispatch & Hauling, juga tab di halaman Angkutan): register ruas jalan angkut, ramp, dan jalan akses, dengan kode, arah (satu atau dua arah), panjang, batas kecepatan, dan unit terbesar yang melintas sebagai acuan.
- **Syarat geometri** dinilai otomatis per ruas menurut ketentuan jalan tambang dalam Kepmen ESDM 1827 K/30/MEM/2018: lebar jalan lurus paling kurang 3,5 kali lebar unit terbesar untuk dua arah (2 kali untuk satu arah), tanggul paling kurang 3/4 diameter roda (jalan box cut boleh tanpa tanggul), grade paling besar 12% (di atasnya wajib kajian teknis), cross slope paling kurang 2%, serta separator di tikungan dan persimpangan setinggi 1/2 diameter roda dengan lebar atas selebar roda dan sudut pertigaan paling kurang 70 derajat. Butir yang angkanya belum diukur tampil "belum terukur", bukan lulus. Formulir menampilkan pratinjau syarat sebelum disimpan.
- **Ukuran unit di Armada**: isian baru lebar unit, diameter roda, dan lebar roda. Tanpa angka ini syarat lebar, tanggul, dan separator tidak dapat dinilai, dan ruasnya masuk peringatan.
- **Status jalan** buka, terbatas, atau tutup. Setiap perubahan wajib beralasan dan tercatat di riwayat (siapa, kapan, mengapa). Jalan tidak dapat dibuka kembali selama inspeksi terakhirnya masih mencatat temuan kritis.
- **Inspeksi Jalan** (menu baru): 10 butir (permukaan, licin, tanggul, separator, tepi jalan dekat jenjang, debu, drainase, penyempitan, rambu, penerangan), masing-masing baik, temuan, atau tidak berlaku, ditambah pengukuran lebar, grade, cross slope, dan tinggi tanggul bila diukur. Temuan kritis (licin, tanggul, tepi jalan, debu) tidak mengizinkan status buka. Status dan ukuran ruas diperbarui dari inspeksi terbaru; inspeksi lama yang dicatat belakangan tidak menimpa keadaan sekarang. Setiap temuan otomatis menjadi tindak lanjut.
- **Peringatan** (juga tampil di ringkasan Dispatch & Pengangkutan): ruas tutup atau terbatas, ruas yang belum memenuhi syarat geometri, ruas terbuka yang belum diinspeksi lebih dari 24 jam, dan ruas yang unit acuannya belum diukur.
- Data contoh: tiga ruas (jalan angkut yang memenuhi seluruh syarat dan pernah ditutup karena hujan, ramp yang terlalu curam tanpa kajian dan tanggulnya kurang sehingga terbatas, dan jalan akses satu arah yang cross slope-nya kurang dan terlambat diinspeksi), lima inspeksi, dan riwayat statusnya. Truk DT-01 diberi ukuran lebar 6,9 m dan roda 2,7 m. Semua nama rekaan.

# Update 76: Angkutan tahap A, kesiapan kerja operator (fit to work) dan kelelahan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_18_100001_angkutan_kesiapan_kelelahan` menambah dua tabel (`angkut_kesiapans`, `angkut_lelahs`). Tanpa setelan `.env`. Pasang sesudah Update 75.

- **Kesiapan Kerja & Kelelahan** (menu baru di Dispatch & Hauling, juga tab di halaman Angkutan): pemeriksaan operator sebelum menerima kunci unit. Yang diisi jam tidur 24 dan 48 jam terakhir, jam bangun, lama shift, skala kantuk Karolinska (KSS 1 sampai 9), obat yang menimbulkan kantuk, keluhan kesehatan, dan uji alkohol.
- **Skor kemungkinan lelah** dihitung dari model tidur dan terjaga sebelumnya: 4 poin per jam tidur di bawah 5 jam dalam 24 jam, 2 poin per jam tidur di bawah 12 jam dalam 48 jam, dan 1 poin per jam terjaga pada akhir shift yang melebihi jam tidur 48 jam. Skor 0 layak, 1 sampai 4 layak dengan pengendalian (wajib pilih minimal satu: kontak radio, istirahat terjadwal, tidur singkat, didampingi rekan, rute pendek, tugas ringan), di atas 4 tidak layak (wajib keputusan: istirahat lalu periksa ulang, tugas lain, atau tidak bekerja). KSS 7 perlu pengendalian, KSS 8 ke atas dan alkohol positif tidak layak. Formulir menampilkan hasil sementara sebelum disimpan; skor, alasan, dan keputusannya disimpan apa adanya.
- **Mode ketat SIMPER**: begitu perusahaan punya SIMPER terbit di Miners, operator dipilih dari daftar pemegang SIMPER, dan operator yang SIMPER-nya tidak berlaku tidak boleh mengoperasikan unit meskipun tidurnya cukup. Perusahaan yang belum memakai SIMPER tetap mengetik nama.
- **Kejadian kelelahan** selama shift (microsleep dari kamera kabin, keluar jalur, menguap berulang, hilang fokus, operator melapor mengantuk) dengan tangga tindakan: dihubungi lewat radio, istirahat 20 sampai 30 menit, atau dihentikan sampai akhir shift. Tindakan minimum naik satu tingkat untuk tiap kejadian lain dalam 12 jam dan untuk microsleep atau keluar jalur. Operator yang pemeriksaannya menyatakan tidak boleh mengoperasikan unit wajib dihentikan. Uji alkohol positif dan operator yang dihentikan otomatis menjadi tindak lanjut.
- **Peringatan** (juga tampil di ringkasan Dispatch & Pengangkutan): operator tidak layak yang tetap tercatat lelah di unit, uji alkohol positif, operator dengan 3 kejadian atau lebih dalam 30 hari, dan jumlah operator yang diperiksa lebih sedikit dari unit yang dijadwalkan regu hari itu.
- **Grafik**: kejadian per jam (dengan jam rawan dini hari dan selepas makan siang), tren 30 hari, sebaran hasil pemeriksaan, rata-rata tidur per shift, operator berulang, dan jenis kejadian.
- Waktu pemeriksaan dan kejadian diisi (bawaan jam sekarang di lokasi tambang) dan disimpan sebagai jam setempat, jadi pemeriksaan dari lembar kertas dapat dicatat sesudahnya. Shift malam tercatat pada tanggal mulainya.
- Ambang di atas kebijakan bawaan aplikasi, bukan angka peraturan; sesuaikan dengan prosedur manajemen kelelahan perusahaan.
- Data contoh: empat pemeriksaan shift ini (layak, dengan pengendalian, tidak layak, dan layak tidur tetapi tanpa SIMPER), dua belas pemeriksaan enam hari terakhir, dan tujuh kejadian dalam 30 hari. Semua nama rekaan.

# Update 75: Perbaikan selisih zona waktu jam isian (Izin Kerja, Peledakan, Geoteknik)

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; tidak ada migrasi baru
```
Tanpa migrasi dan tanpa setelan `.env`. Data yang sudah tersimpan TIDAK diubah. Pasang sesudah Update 74.

Masalahnya: jam dari formulir (misalnya izin mulai 08.00) tersimpan sebagai jam setempat, tetapi dibaca dan dibandingkan sebagai jam UTC. Di WITA selisihnya delapan jam. Akibatnya antara lain:
- QR lembar izin menjawab "IZIN BERLAKU" sampai delapan jam sesudah jam selesainya, dan izin yang sudah lewat tidak masuk peringatan "lewat belum ditutup" sampai malam.
- Uji gas, inspeksi lereng, dan misfire yang baru dicatat ditolak sebagai "waktu di masa depan". Umur uji gas terbaca salah, sehingga izin dapat dilanjutkan dengan uji gas lama sesudah penghentian.
- Jam yang dicatat sistem (pekerja masuk dan keluar, gembok dipasang, sirene, kunci, tembak, aman, kejadian TARP) tampil dalam jam UTC, misalnya sirene 11.45 WITA tampil 03.45.
- Peringatan lereng belum diinspeksi muncul delapan jam terlambat.
- KIM juru ledak, izin gudang handak, dan penerbit izin yang habis kemarin masih dianggap berlaku sampai pukul 08.00 pagi.

Perbaikannya:
- Jam isian formulir tetap disimpan sebagai jam setempat (data lama memang begitu, jadi tidak digeser), tetapi kini dibaca sebagai jam setempat. Jam yang dicatat sistem tetap disimpan UTC dan kini ditampilkan dalam jam setempat.
- Semua pembandingan "sekarang", "hari ini", dan "bulan ini" di ketiga modul memakai jam setempat. Masa berlaku KIM, izin gudang, dan penerbit dibandingkan per tanggal setempat.
- Isian bawaan tanggal pada formulir rencana peledakan, bacaan geoteknik, dan opname gudang kini tanggal setempat (sebelumnya tanggal UTC, yang sebelum pukul 08.00 WITA masih kemarin).

Catatan: data contoh yang dimuat sebelum update ini menampilkan beberapa jam peledakan dan TARP bergeser delapan jam. Tekan **Muat ulang data contoh** bila dipakai untuk demo. Riwayat TARP yang ditulis sebelum update ini tetap menyimpan jam UTC sebagai teks.

# Update 74: Geoteknik tahap B, inspeksi visual lereng dan papan status lereng

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_17_200001_geoteknik_inspeksi_papan` menambah dua tabel (`geo_inspeksis`, `geo_papans`). Tanpa setelan `.env`. Pasang sesudah Update 73.

- **Inspeksi Visual Lereng** (menu baru): daftar periksa 10 butir per lereng (retakan di crest dan muka, longsoran, tonjolan di kaki, rembesan, drainase, berm, batu menggantung, alat pantau, dan lain-lain), masing-masing dinilai baik, ada temuan, atau tidak berlaku. Skor kepatuhan dihitung dari butir yang dinilai.
- **Temuan kritis** (retakan di crest, longsoran, tonjolan di kaki) langsung membuka kejadian TARP waspada atau dikaitkan dengan kejadian yang sedang terbuka. Temuan lain otomatis menjadi tindak lanjut.
- Lereng aktif yang belum diinspeksi lebih dari 36 jam ditandai terlambat dan masuk peringatan dasbor geoteknik. Halaman juga merangkum butir yang paling sering bermasalah dalam 90 hari.
- **Papan Status Lereng (QR)**: KTT atau admin membuat papan untuk layar di pos pit atau kantor tambang. Halaman publik `papan-lereng/{token}` (tanpa masuk) menampilkan tingkat tiap lereng, laju, kejadian TARP, zona ditutup, dan inspeksi terakhir, diurutkan dari yang paling berbahaya, dan memuat ulang sendiri. Papan dapat dinonaktifkan kapan saja.
- Data contoh: dua inspeksi (satu bersih, satu dengan temuan retakan muka dan rembesan yang terkait kejadian siaga HW-01) dan satu papan. Semua nama rekaan.

# Update 73: modul Backup Data (ZIP terenkripsi, Google Drive, dashboard pemantauan)

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # migrasi baru dan build ulang aset
```
Migrasi `2026_12_16_900001_backup_data` menambah empat tabel (`backup_jalan`, `backup_tujuan`, `backup_salinan`, `backup_jadwal`) beserta bawaannya: tujuan Lokal VPS, jadwal penuh harian 01:30 dan basis data tiap 6 jam (zona `Waktu::zona()`). Menu baru: **Administrasi > Sistem & Keamanan > Backup Data**.

**Langkah sesudah deploy (wajib, sekali):**

1. Buka Backup Data > Pengaturan, isi **sandi arsip** (minimal 12 karakter), simpan salinannya di pengelola sandi. Sebelum sandi diisi, tidak ada backup yang berjalan.
2. Pastikan cron penjadwal sudah aktif (dipakai fitur lain juga): `* * * * * cd /var/www/EQOHSEE && php artisan schedule:run >> /dev/null 2>&1`. Backup tidak butuh `queue:work`.
3. Pastikan PHP punya ekstensi zip dengan AES: `php -r "var_dump(defined('ZipArchive::EM_AES_256'));"` harus `bool(true)`. Bila MySQL: `mysqldump --version` harus ada (PostgreSQL: `pg_dump`).
4. Pastikan surel terkirim: `MAIL_MAILER` bukan `log` (lihat `.env.example`). Tanpa itu, pemberitahuan backup gagal hanya tercatat di log.
5. Tekan **Backup sekarang** sekali, tunggu sampai sukses, lalu unduh arsipnya dan buka dengan 7-Zip memakai sandi arsip.

**Google Drive (opsional, dianjurkan):**

1. Di Google Cloud Console (proyek yang sama dengan login Google boleh), aktifkan **Google Drive API**, buat **OAuth client ID** jenis Web application baru, redirect URI `https://eqohsee.id/admin/backup/google/kembali`.
2. Layar persetujuan OAuth: ubah status ke **In production**. Pada status Testing, Google memutus akses setelah 7 hari.
3. Isi `.env` lalu `php artisan config:cache`:
   ```
   GOOGLE_DRIVE_CLIENT_ID=...
   GOOGLE_DRIVE_CLIENT_SECRET=...
   ```
4. Backup Data > Pengaturan > **Hubungkan Google Drive**. Izin yang diminta hanya `drive.file`: aplikasi hanya melihat berkas yang dibuatnya sendiri. Folder "EQOHSEE Backup - eqohsee.id" dibuat otomatis.

**S3 / Cloudflare R2 (opsional):** butuh paket yang belum ada di `composer.json`: `composer require league/flysystem-aws-s3-v3 "^3.0"`. Lalu tambah tujuan dari layar (endpoint, bucket, access key, secret), tekan Uji koneksi.

**Isi arsip:** basis data (`mysqldump --single-transaction`, `pg_dump -Fc`, atau `VACUUM INTO` untuk SQLite), `storage/app/private`, `storage/app/public`, `.env` (terenkripsi dua lapis, bisa dimatikan), manifest berisi SHA-256 tiap berkas. Arsip ditulis di `storage/backup-data` (tidak di bawah akar web, diabaikan Git).

**Perintah artisan:**

| Perintah | Fungsi |
| --- | --- |
| `backup:jalankan --profil=penuh\|db\|berkas` | Backup sekarang dari SSH |
| `backup:jadwal` | Dipanggil penjadwal tiap menit |
| `backup:retensi --kering` | Bersihkan arsip lama sesuai retensi |
| `backup:pantau` | Peringatan backup terlalu tua, disk, kuota, izin Drive (tiap jam) |
| `backup:verifikasi [arsip]` | Uji pulih tanpa menyentuh data (otomatis tiap tanggal 1) |
| `backup:pulihkan arsip [--bagian=db,berkas,env] [--ya]` | Pulihkan; tanpa `--ya` hanya uji kering |
| `backup:daftar` | Riwayat dan lokasi salinan |

**Pemulihan ke VPS baru:** siapkan server sesuai VPS.md, `git clone`, `composer install`, `npm ci && npm run build`, salin `.env` lama (ambil dari `.env.dipulihkan` atau pengelola sandi; `APP_KEY` harus sama), `php artisan migrate --force`, unduh arsip dari Google Drive ke `storage/backup-data/`, lalu `php artisan backup:pulihkan storage/backup-data/<arsip>.zip --ya`. Berkas storage yang tidak ada di arsip dipindah ke `storage/backup-karantina/`, tidak dihapus.

**deploy.sh** kini juga menjalankan `backup:jalankan --profil=db --pemicu=deploy` sebelum migrasi (dump lama di `storage/backup-otomatis` tetap ada). Langkah ini diam bila sandi arsip belum diatur dan tidak menghentikan deploy bila gagal.

**Beda dari FSD:** salinan ke tiap tujuan dikirim berurutan di dalam satu proses (tiga percobaan per tujuan), tidak lewat job antrian terpisah, supaya backup berjalan tanpa `queue:work`. Unduh dan menghubungkan Drive dijaga konfirmasi ulang sandi akun (`password.confirm`); hak akses memakai gerbang admin yang sudah ada (belum ada peran super admin terpisah). Pecah volume, SFTP, dan notifikasi WhatsApp belum dibuat (fase 2).
# Update 72: Geoteknik tahap A, TARP lereng (Trigger Action Response Plan)

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_17_100001_geoteknik_tarp` menambah dua tabel (`geo_tarps`, `geo_kejadians`). Tanpa setelan `.env`. Pasang sesudah Update 71.

- **Kejadian TARP otomatis**: tingkat waspada, siaga, dan awas yang selama ini hanya tampil di dasbor kini membuka kejadian. Pemicunya laju perpindahan dari pembacaan yang disetujui, gejala lapangan (langsung, tanpa menunggu tinjauan), dan curah hujan ≥ 50 mm/hari. Satu lereng hanya punya satu kejadian terbuka; pemicu yang lebih tinggi menaikkan tingkatnya dan menambah tindakannya. Tingkat dapat dinaikkan manual atas penilaian lapangan, tetapi tidak pernah turun sendiri.
- **Respons**: kejadian harus diakui dalam batas waktu tingkatnya (bawaan waspada 4 jam, siaga 1 jam, awas 15 menit). Yang lewat batas ditandai terlambat dan masuk peringatan dasbor. Tindakan dicentang satu per satu dengan nama dan jam; penutupan zona dan jumlah orang dievakuasi dicatat.
- **Penutupan** hanya oleh KTT atau admin, setelah diakui dan semua tindakan dicentang, dengan dasar penilaian tertulis. Kejadian ditolak ditutup selama laju terhitung lereng masih pada tingkatnya.
- **Rencana TARP perusahaan**: KTT atau admin mengganti daftar tindakan, batas respons, dan penanggung jawab tiap tingkat. Selama belum ditetapkan, dipakai TARP bawaan dari praktik umum pemantauan lereng.
- Menu baru **TARP Lereng** dengan ringkasan kejadian terbuka, terlambat, respons rata-rata, dan persentase diakui tepat waktu, serta riwayat kejadian.
- Data contoh: satu kejadian waspada karena hujan yang sudah ditutup, dan kejadian siaga yang sedang berjalan pada HW-01 dengan zona ditutup. Semua nama rekaan.

# Update 71: Peledakan tahap B, pengamanan hari peledakan, pos jaga, misfire, dan tren

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_16_200001_peledakan_pengamanan_misfire` menambah tiga tabel (`ledak_pengamanans`, `ledak_pos_jagas`, `ledak_misfires`). Tanpa setelan `.env`. Pasang sesudah Update 70.

- **Pengamanan & Misfire** (menu baru): untuk setiap peledakan disetujui dalam tujuh hari ke belakang dan ke depan, susun radius pengamanan orang dan alat, pengawas, dan rencana jam tembak. Radius orang tidak boleh kurang dari radius lemparan terburuk rencananya (paling kecil 500 m), radius alat paling kecil 300 m.
- **Pos jaga** (blocking) di batas radius, dengan penjaga dan kanal radio. Tiap pos melapor siap.
- **Urutan yang dipaksakan**: sirene awal (butuh sedikitnya satu pos), kunci area (semua pos harus siap), tembak (rencana disetujui, juru ledak ber-KIM bila mode ketat), lalu aman (all clear) setelah tunggu 5 menit dengan hasil pemeriksaan pasca-peledakan. Jam tiap langkah tercatat. Peledakan dapat dibatalkan sebelum ditembak dengan alasan.
- **Register misfire**: jumlah dan lokasi lubang, dugaan penyebab, penemu. Area tidak dapat dinyatakan aman selama ada misfire terbuka. Lubang baru boleh ditangani 30 menit setelah ditemukan, dengan cara penanganan (ledak ulang, netralisasi, bongkar hati-hati), oleh juru ledak ber-KIM bila mode ketat.
- **Tren 12 bulan** di dasbor peledakan dan halaman baru: peledakan terlaksana, lubang misfire, flyrock, dan getaran di atas ambang.
- Peringatan baru: misfire belum ditangani, dan peledakan yang sudah ditembak lebih dari sejam tanpa pernyataan aman.
- Data contoh: pengamanan lengkap dengan dua pos jaga untuk dua peledakan contoh, dan satu misfire yang sudah ditangani. Semua nama rekaan.

# Update 70: Peledakan tahap A, juru ledak (KIM) dan gudang bahan peledak

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_16_100001_peledakan_juru_gudang` menambah lima tabel (`ledak_jurus`, `ledak_gudangs`, `ledak_barangs`, `ledak_mutasis`, `ledak_opnames`) dan kolom `ledak_juru_id` pada `ledak_rencanas`. Tanpa setelan `.env`. Pasang sesudah Update 69.

- **Juru Ledak (KIM)**: KTT atau admin mendaftarkan juru ledak dengan nomor Kartu Izin Meledakkan, kelas, perusahaan, penerbit, dan masa berlakunya. Selama daftar kosong, rencana peledakan disetujui seperti sebelumnya. Begitu satu juru ledak aktif terdaftar, mode ketat berlaku: rencana hanya disetujui bila juru ledaknya ditunjuk dan KIM-nya berlaku pada tanggal peledakan, dan bahan peledak hanya dikeluarkan kepada juru ledak dengan KIM berlaku. Form rencana kini memiliki pilihan juru ledak.
- **Gudang Bahan Peledak**: daftar gudang (utama, sementara, MMU) dengan nomor izin, masa berlaku izin, dan kapasitas bahan peledak (kg) serta detonator; daftar jenis barang (bahan peledak, penguat, detonator, sumbu) dengan isi bersih per buah untuk penguat.
- **Buku gudang**: penerimaan, pengeluaran untuk peledakan, pengembalian sisa, pemusnahan, dan koreksi. Stok dihitung dari mutasinya, tidak pernah disunting. Pengeluaran ditolak bila melebihi stok atau rencananya belum disetujui; pengembalian tidak boleh melebihi yang dikeluarkan untuk peledakan itu; penerimaan ditolak bila melebihi kapasitas atau izin gudang sudah habis. Koreksi dan pemusnahan wajib beralasan. Baris hanya dapat dihapus oleh KTT atau admin pada hari yang sama.
- **Rekonsiliasi per peledakan**: bahan yang keluar dikurangi yang kembali dibandingkan dengan isi rencana, dan detonator dibandingkan dengan jumlah lubang. Selisih di atas 10% ditandai merah.
- **Hitung fisik (stock opname)** dengan petugas dan saksi. Tidak mengubah buku; selisih langsung menjadi tindak lanjut prioritas tinggi.
- Peringatan baru di dasbor peledakan dan halaman gudang: KIM habis atau segera habis, izin gudang habis atau segera habis, isi gudang melebihi kapasitas, dan selisih hitung fisik 90 hari terakhir.
- Data contoh: dua juru ledak (satu KIM-nya segera habis), satu gudang dengan ANFO, booster, dan detonator, pengeluaran dan pengembalian untuk dua peledakan contoh, dan satu hitung fisik yang cocok. Semua nama rekaan.

# Update 69: Izin Kerja tahap C, lembar izin ber-QR, cek izin publik, papan izin aktif, dan grafik dasbor

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_15_300001_izin_kerja_qr_papan` menambah kolom `token` pada `izin_kerjas` (izin lama langsung diberi token) dan tabel `izin_papans`. Tanpa setelan `.env`. Pasang sesudah Update 68.

- **Lembar izin** (Cetak lembar izin di berkas izin): satu lembar untuk ditempel di lokasi kerja, berisi pekerjaan, masa berlaku dan perpanjangan, daftar periksa, uji gas, titik isolasi LOTO, daftar hadir pekerja dengan baris kosong untuk paraf, serah terima shift, kolom tanda tangan pemohon, penerbit, dan pengawas, serta kolom penutupan. Kop dokumen OHSE-IV.122.
- **QR cek izin** di pojok lembar: siapa pun yang memindai (pengawas, inspektur tambang, shift berikutnya) langsung melihat tanpa masuk apakah izin itu BERLAKU, DIHENTIKAN, LEWAT WAKTU, BELUM DITERBITKAN, sudah DITUTUP, atau UJI GAS PERLU DIULANG, beserta jumlah orang di dalam dan gembok terpasang. Nama pekerja tidak ditampilkan.
- **Papan Izin Aktif (QR)**: KTT atau admin membuat papan untuk layar ruang kendali atau pos, boleh disaring per lokasi. Papan dibuka tanpa masuk lewat alamat acak, memuat ulang tiap menit, dan menaruh izin yang dihentikan, lewat waktu, dan uji gasnya basi paling atas. Menonaktifkan atau menghapus papan mematikan alamatnya.
- **Grafik dasbor izin**: tren izin 12 bulan (diterbitkan dan lainnya), izin per jenis, penghentian pekerjaan per alasan, rata-rata skor audit lapangan 90 hari, serta jumlah orang di area izin dan gembok terpasang saat ini.
- Data contoh: satu papan izin aktif untuk ruang kendali.

# Update 68: Izin Kerja tahap B, penghentian kerja, perpanjangan, serah terima shift, dan audit lapangan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_15_200001_izin_kerja_jeda_perpanjangan_audit` menambah empat tabel (`izin_jedas`, `izin_perpanjangans`, `izin_serah_terimas`, `izin_audits`). Tanpa setelan `.env`. Pasang sesudah Update 67.

- **Hentikan pekerjaan** (stop work) dari berkas izin, oleh siapa pun, dengan alasan (alarm gas, cuaca, keadaan darurat, perubahan kondisi, temuan inspeksi, jeda kerja). Semua orang di dalam izin otomatis dicatat keluar, dan izin tidak berlaku selama dihentikan walau jamnya masih di dalam masa berlaku. Hanya penerbit yang dapat melanjutkan, dengan catatan pemeriksaan ulang. Izin yang menuntut uji gas hanya dapat dilanjutkan dengan uji gas yang diambil sesudah penghentian dan dalam ambang.
- **Perpanjangan** masa berlaku: paling banyak 2 kali dan 12 jam dari jam selesai semula. Disetujui penerbit selain pengajunya; ditolak bila izin sedang dihentikan atau uji gasnya basi. Jam selesai lama tersimpan di riwayat perpanjangan.
- **Serah terima shift**: dari dan ke pengawas (harus orang berbeda), keadaan pekerjaan, bahaya yang tersisa. Bila ada gembok terpasang, penerima wajib menandai titik isolasi sudah diperiksa bersama. Pengawas izin berganti ke penerima.
- **Audit lapangan izin**: sepuluh butir (izin terpasang, lingkup sesuai, orang tercatat, pengawas ada, isolasi utuh, gas segar, APD, barikade, kesiapan darurat, pemahaman bahaya) dijawab ya/tidak/N/A, skor otomatis. Skor di bawah 80 atau keputusan menghentikan pekerjaan membuat tindak lanjut; menghentikan pekerjaan langsung menangguhkan izin. Menu baru **Audit Lapangan Izin** merekap 90 hari: skor rata-rata, kelulusan, butir yang paling sering tidak sesuai, dan tren per bulan.
- Peringatan baru: izin dihentikan lebih dari satu jam tanpa keputusan, dan perpanjangan yang masih menunggu saat izin hampir atau sudah habis.
- Data contoh: penghentian karena petir yang sudah dilanjutkan, satu perpanjangan, serah terima shift, dan dua audit (satu di bawah ambang) pada izin IK-CTH-03. Semua nama rekaan.

# Update 67: Izin Kerja tahap A, isolasi energi (LOTO), pekerja di bawah izin, dan penerbit berwenang

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_15_100001_izin_kerja_isolasi_pekerja` menambah tiga kolom pada `izin_kerjas` (`perlu_isolasi`, `penjaga_siaga`, `rencana_penyelamatan`) dan tiga tabel (`izin_isolasis`, `izin_pekerjas`, `izin_penerbits`). Tanpa setelan `.env`. Pasang sesudah Update 66.

- **Berkas izin** (`/izin-kerja/{id}`): satu halaman per izin berisi daftar kesiapan terbit, alur ajukan/terbitkan/tolak/tutup, daftar periksa, uji gas, isolasi energi, pekerja di dalam, dan izin lain yang berbarengan di lokasi yang sama (SIMOPS). Nomor izin di Daftar Izin kini membuka berkas ini.
- **Isolasi energi (LOTO)** per titik: peralatan, titik isolasi, bentuk energi, metode, nomor gembok dan tag. Alurnya rencana → terpasang → uji nol energi → dilepas, dengan nama dan jam tiap langkah. Uji nol energi harus dilakukan orang lain dari pemasang gemboknya. Izin jenis listrik, dan izin lain yang ditandai "menuntut isolasi", tidak dapat terbit sebelum semua titiknya terverifikasi.
- **Pekerja di bawah izin** (sign on/sign off): nama, NIK/NRP, perusahaan, peran, gembok pribadi, jam masuk dan keluar. Orang hanya dapat masuk ke izin yang sedang berlaku. Izin tidak dapat ditutup, dan gembok tidak dapat dilepas, selama masih ada orang tercatat di dalam. Izin juga tidak dapat ditutup selama masih ada gembok terpasang.
- **Ruang terbatas**: petugas jaga lubang masuk dan rencana penyelamatan wajib terisi sebelum terbit. Orang yang masuk ruang terbatas hanya dapat dicatat bila petugas jaga sudah tercatat di pos, dan petugas jaga tidak dapat keluar selama masih ada orang di dalam.
- **Register Isolasi (LOTO)**: semua gembok yang sedang terpasang di site dari seluruh izin, yang belum diuji nol energi, dan gembok tertinggal (izinnya sudah ditutup atau lewat waktu), dengan saringan, pencarian, dan sebaran per bentuk energi.
- **Penerbit Berwenang**: KTT atau admin menetapkan siapa yang boleh menerbitkan izin, untuk jenis apa, dengan dasar wewenang dan masa berlaku. Selama daftar kosong, penerbitan mengikuti hak peninjau seperti sebelumnya. Begitu satu penerbit aktif terdaftar, mode ketat berlaku: hanya penerbit terdaftar yang masih berlaku dan mencakup jenis izinnya yang dapat menerbitkan.
- Peringatan baru di dasbor izin: gembok tertinggal, titik isolasi belum diuji pada izin yang berlaku, orang masih tercatat di dalam izin yang lewat waktu, dan jumlah orang melebihi yang tertulis di izin.
- Data contoh: izin listrik IK-CTH-03 dengan dua titik isolasi terverifikasi dan regu di dalam, serta satu gembok tertinggal pada izin ketinggian yang lewat waktu. Semua nama rekaan. Data contoh tidak mengisi penerbit berwenang supaya pengguna demo tetap dapat menerbitkan izin.

# Update 66: Tanggap Darurat tahap C, uji kompetensi, papan siaga, dan dasbor lengkap

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_14_500001_darurat_ujian` menambah lima tabel (`darurat_bab`, `darurat_soal`, `darurat_ujian`, `darurat_ujian_sesi`, `darurat_papan`). Tanpa setelan `.env`. Pasang sesudah Update 65.

- Grup menu baru **Uji Kompetensi** (Bank Soal, Ujian ERT) dan menu **Papan Siaga (QR)** di grup Respon.
- **Bank soal** pilihan ganda per bab, diimpor dari XLSX atau CSV (kolom `kode_bab, bab, no, pertanyaan, pertanyaan_en, a, b, c, d, jawaban, penjelasan`). Soal dengan bab dan nomor yang sama diperbarui saat diimpor ulang; baris tak lengkap dilewati dan disebut nomor barisnya. Soal dapat diubah, dimatikan dari ujian, atau ditandai publik untuk kuis papan siaga. Aplikasi tidak membawa bank soal bawaan: tiap perusahaan mengimpor soalnya sendiri.
- **Ujian ERT**: paket dari bab terpilih, jumlah soal, durasi, dan ambang lulus yang ditetapkan perusahaan. Soal diacak per peserta, kunci jawaban baru tampil setelah dikumpulkan, waktu habis mengumpulkan otomatis, dan jawaban tersimpan di peramban bila halaman dimuat ulang. Paket dapat menerbitkan kompetensi (dengan masa berlaku) untuk anggota ERT yang lulus. Paket yang sudah dikerjakan tidak dapat dihapus, cukup ditutup.
- **Papan siaga publik** lewat QR, tanpa masuk: saluran dan kontak darurat, Pos FAR dan PIC zona, personel siaga shift berjalan, titik kumpul, prinsip 3A, ETHANE, alur respon, triase, dan kuis singkat dari soal publik. Mode layar untuk ruang kendali menayangkan bagian bergantian dan memuat ulang tiap lima menit. Tiap papan bertoken sendiri; menghapus atau menonaktifkan papan mematikan QR-nya. Data korban, aktivasi, dan nilai ujian tidak pernah tampil di papan.
- **Dasbor lengkap**: grafik dua belas bulan aktivasi nyata, simulasi, dan latihan terlaksana; donat triase korban tahun berjalan; grafik peserta ujian lulus dan belum lulus dengan garis persentase kelulusan; ringkasan soal aktif, paket terbuka, nilai rata-rata, dan papan QR aktif.
- Data contoh: tiga bab dengan soal contoh yang ditulis sendiri, satu paket ujian, tiga pengerjaan, dan satu papan siaga, semuanya rekaan.

# Update 65: Tanggap Darurat tahap B, aktivasi darurat dan ECC

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_14_400001_darurat_aktivasi` menambah empat tabel (`darurat_aktivasi`, `darurat_aktivasi_log`, `darurat_dispatch`, `darurat_korban`). Tanpa setelan `.env`. Pasang sesudah Update 64.

- Grup menu baru **Respon** di modul Tanggap Darurat: Aktivasi & ECC, Panduan Medis.
- **Aktivasi darurat** dari laporan ETHANE (lokasi, jenis kejadian, bahaya, akses, jumlah korban, kebutuhan), dengan kilometer, tingkat, pelapor, dan kanal laporan. Nomor berurut ERA/tahun/nnn; aktivasi yang dicentang simulasi bernomor SIM/tahun/nnn, tidak dihitung di statistik, dan dapat dihapus.
- **Layar ECC** per aktivasi: jam berjalan, jam lapor, dispatch, tiba, terkendali, dan ditutup, serta naskah radio ETHANE yang dapat disalin. Zona ditentukan dari kilometer; rekomendasi menyebut Pos FAR dan PIC zona, personel yang siaga pada shift ini di zona itu, sarana respon beserta kesiapannya, dan faskes rujukan dari yang terdekat dengan menit tempuhnya.
- **Pengerahan** regu, sarana, kontraktor mitra, atau bantuan luar dengan jam berangkat, tiba, dan kembali dicatat satu tekan. Jam tiba pertama menjadi waktu respon.
- **Korban** dengan triase P1 sampai P4, kesadaran AVPU, kondisi medis, keluhan, tindakan, dan faskes tujuan. Jam penanganan, berangkat, dan tiba di faskes terisi dari perubahan status, sekali saja. Korban P1 dan P2 yang belum ditangani ditandai di atas layar. Usulan faskes mengikuti triase (berat atau ringan).
- **Log ECC** berurut waktu; pengerahan, korban, eskalasi tingkat, dan perubahan status tercatat otomatis, catatan petugas dapat ditambah dengan jam mundur.
- **Penutupan**: ditolak selama masih ada korban di lokasi. Unit yang belum kembali ditandai kembali. Aktivasi nyata dapat diteruskan ke Investigasi sebagai insiden berstatus dilaporkan, berikut kronologi dari log dan daftar korbannya. Aktivasi yang ditutup terkunci.
- Cetak **Laporan Aktivasi Keadaan Darurat** (OHSE-ERT.04): ETHANE, waktu respon, pengerahan, korban, log, dan penutupan.
- **Panduan medis golden time**: kartu triase P1 sampai P4, 24 kondisi darurat dengan golden time, tindakan awal, dan catatannya (dapat disaring per prioritas dan dicari), alur respon lima tahap, ETHANE, kriteria rujukan, dan AVPU. Isinya panduan umum pertolongan pertama; tindakan sesuai kompetensi dan protokol medis perusahaan.
- Dasbor: keadaan darurat yang sedang berjalan tampil paling atas, ditambah jumlah aktivasi nyata tahun ini, rata-rata waktu respon, dan korban per triase.
- Data contoh: satu aktivasi nyata yang sudah ditutup dan satu simulasi yang sedang berjalan, dengan nama rekaan.
- Tahap berikutnya: bank soal dan ujian ERT, halaman QR publik, dan dasbor lengkap.

# Update 64: Tanggap Darurat tahap A, organisasi ERT

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_14_300001_darurat_ert` menambah delapan tabel (`darurat_mitra`, `darurat_posisi`, `darurat_zona`, `darurat_jarak`, `darurat_roster`, `darurat_pelatihan`, `darurat_kompetensi`, `darurat_pelatihan_peserta`) dan beberapa kolom di `darurat_sarana`, `darurat_tim`, `darurat_anggota`, `darurat_kontak`. Tanpa setelan `.env`. Pasang sesudah Update 62 dan 63.

- Grup menu baru **Organisasi ERT** di modul Tanggap Darurat: Struktur Komando, Roster Jaga, Zona & Pos FAR, Kompetensi ERT.
- **Struktur komando** bertingkat dari ERMC (KTT), wakil, ERC, ECC dan ERT Leader, sampai fungsi Rescue, First Aider, Fire Fighter, Evacuation Warden, Fire Warden, dan Keamanan, masing-masing dengan tugasnya. Kerangka bawaan dipasang sekali klik; nama dan nomor diisi perusahaan. Struktur tidak dapat berputar, dan menghapus satu jabatan menaikkan bawahannya ke atasannya.
- **Kontraktor mitra** yang ikut siaga: PIC, jumlah personel, sumber daya, dan perjanjian bantuan. Perjanjian yang lewat ditandai.
- **Roster jaga** per shift (siang 06.00 sampai 18.00, malam 18.00 sampai 06.00) dan rentang tanggal, dengan kartu "Siaga sekarang" di roster dan dasbor. Shift malam yang lewat tengah malam membaca roster hari sebelumnya. Roster seminggu dapat disalin ke minggu berikutnya tanpa baris ganda.
- **Zona dan Pos FAR** per kilometer jalan angkut: penggeser kilometer menunjuk pos, ambulans, dan PIC yang menjaga titik kejadian. Rentang zona tidak boleh bertumpuk. Matriks jarak tiap zona ke rumah sakit dan klinik; waktu tempuh dihitung dari kecepatan rata-rata yang dipilih (60 sampai 90 km/jam). Panduan rujukan cedera berat dan ringan tampil di sampingnya, dan kontak faskes dapat ditandai untuk rujukan berat atau ringan.
- **Peralatan rescue** sebagai kelompok sendiri di Sarana: SCBA, gas detector, AED, rope rescue kit, alat rescue hidrolik, fire truck, radio HT, spinal board, tabung oksigen, baju pemadam, masing-masing dengan daftar periksa. Tanggal kalibrasi yang lewat membuat peralatan terhitung tidak siap. Sarana dapat ditautkan ke zona.
- **Kompetensi ERT**: tiap regu menetapkan kompetensi wajib (usulan per peran dicentangkan otomatis, perusahaan yang memutuskan). Matriks anggota × kompetensi, sertifikat per anggota, pelatihan dengan peserta dan hasilnya. Peserta yang lulus pelatihan langsung mendapat kompetensi; bila kelulusannya dibatalkan, kompetensinya dicabut.
- **Kesiapan fisik**: MCU (fit, fit dengan catatan, unfit), fit test masker atau SCBA, dan golongan darah. Anggota dihitung siap penuh bila kompetensi wajibnya berlaku, MCU fit dan belum lewat, dan fit test lulus untuk regu yang memakai SCBA. Alasan yang kurang disebut satu per satu di halaman Tim dan Kompetensi.
- Dasbor kesiapan: panel siaga sekarang, anggota siap penuh, jabatan terisi, zona, dan mitra aktif. Cetak susunan ERT (dokumen SMKP No 14) kini memuat struktur komando, mitra, dan zona.
- Data contoh: nama, nomor, dan perusahaan rekaan.
- Tahap berikutnya: aktivasi darurat nyata (ECC, ETHANE, triase P1 sampai P4), panduan medis, bank soal dan ujian ERT, halaman QR publik, dan dasbor lengkap.

# Update 63: modul Komite KP & P5M

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_14_200001_komite_p5m` menambah delapan tabel (`komite_*`, `p5m`, `p5m_*`). Tanpa setelan `.env`. Pasang sesudah Update 62.

- Menu baru **Komite KP & P5M** di pilar Safety (kunci paket `modul.komite`: Bronze baca dengan iklan, Silver penuh, Gold ke atas semua).
- Susunan Komite Keselamatan Pertambangan dengan unsur, masa jabatan, dan SK. Cetak struktur dan program rapat (dokumen SMKP No 13).
- Program rapat: buat 12 rapat rutin setahun sekali klik, atau jadwalkan rapat khusus. Notulen berisi daftar hadir, agenda, pembahasan, dan keputusan. Setiap keputusan wajib punya PIC dan target, dan langsung menjadi tindak lanjut. Rapat yang tidak kuorum ditandai.
- Notulen diajukan notulis lalu disahkan ketua komite yang punya akun; notulis tidak dapat mengesahkan notulennya sendiri.
- P5M dari ponsel: pilih regu HRIS dan daftar peserta terisi sendiri, pilih topik dari pustaka, catat masukan pekerja. Masukan yang perlu tindakan menjadi tindak lanjut; masukan bahaya punya tombol "Jadikan Hazard Report" yang membuka formulir Hazard Report dengan uraian terisi.
- Kepatuhan P5M per regu per bulan dari roster HRIS (tanpa roster: Senin sampai Sabtu), dicetak sebagai rekap.
- Pustaka topik: 24 topik bawaan EQOHSEE (dua per bulan) dan topik milik perusahaan yang dapat ditautkan ke dokumen Studio.

# Update 62: modul Tanggap Darurat

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi baru dan build ulang aset
```
Migrasi `2026_12_14_100001_tanggap_darurat` menambah delapan tabel `darurat_*`. Tanpa setelan `.env`.

- Menu baru **Tanggap Darurat** di pilar Safety (kunci paket `modul.darurat`: Bronze baca dengan iklan, Silver penuh, Gold ke atas semua).
- Skenario keadaan darurat per lokasi dan tingkat, dengan titik kumpul, target waktu evakuasi, dan tautan prosedur dari Studio Dokumen.
- Tim Tanggap Darurat: regu per peran dan shift, anggota dari data pekerja atau nama manual, sertifikat dan masa berlakunya. Cetak susunan tim (dokumen SMKP No 14).
- Sarana darurat (APAR, hydrant, P3K, ambulans, tandu, alarm, titik kumpul, eyewash, spill kit) dengan checklist bawaan per jenis. Status yang tampil adalah status efektif: lewat jadwal cek, kedaluwarsa, atau belum pernah dicek dihitung tidak siap. Butir cek yang tidak sesuai otomatis menjadi tindak lanjut.
- Program latihan: rencana disetujui orang lain, laporan dengan pengukur waktu alarm, tiba di titik kumpul, dan hitung orang selesai (jam server). Evakuasi yang melebihi target menambah temuan otomatis beserta tindak lanjutnya. Laporan diajukan lalu disahkan orang lain, dicetak sebagai rekaman simulasi (dokumen SMKP No 21).
- Usulan ringkasan evaluasi dari AI (1 kredit), berupa usulan yang dapat diterima atau ditolak.
- Kontak darurat dengan waktu tempuh. Dasbor kesiapan: sarana siap, latihan terlaksana, evakuasi dalam target, sertifikat anggota yang berlaku.
- Belum termasuk: aktivasi keadaan darurat sungguhan dan halaman publik QR sarana.

# Update 55d: pita unduh aplikasi Android di halaman depan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; tanpa migrasi
```
Di bawah bagian "04 — Aplikasi lapangan" kini ada pita unduh: judul, tombol
"Unduh APK · ukuran" ke `/aplikasi`, versi/ukuran/perangkat/tanggal dari
Admin › Unduh Aplikasi, dan enam layar galeri yang bergeser pelan (berhenti
saat disentuh; diam bagi yang mematikan animasi). Pita hanya tampil bila
berkas APK ada dan admin menampilkannya. Tautan teks lama "Unduh APK Android"
di bagian itu dihapus karena digantikan pita ini.
# Update 61: halaman "Webhook aktif" bertampilan EQOHSEE

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Update 60 dan sebelumnya tetap berlaku.

- Teks polos Update 60 diganti halaman bermerek (`resources/views/bayar/webhook-aktif.blade.php`):
  latar hijau gelap dengan kontur, logo dan wordmark EQOHSEE, lencana **AKTIF** berdenyut,
  nama gateway, alamat notifikasi, metode yang diterima, dan waktu diperiksa (WIB).
- Tanpa JavaScript, tanpa akses basis data, tidak menyebut kunci gateway; `noindex`.
- Notifikasi POST dari Midtrans/Xendit tidak berubah.

# Update 55c: unggah APK di Admin tidak lagi ditolak "413 Request Entity Too Large"

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menulis ulang vhost nginx; tanpa migrasi
```
Vhost bawaan membatasi unggahan 32 MB, dan deploy menulis ulang vhost tiap
kali, jadi menaikkan batas langsung di server ikut tertimpa. Kini hanya
alamat `/admin/aplikasi` yang menerima sampai 256 MB (nginx dan PHP lewat
`PHP_VALUE`, tanpa mengubah php.ini); seluruh halaman lain tetap 32 MB.
`nginx -t` lulus untuk kedua templat; uji 50 MB: `/admin/aplikasi` lolos,
alamat lain tetap 413.

# Update 60: alamat webhook yang dibuka di peramban menjawab "aktif", bukan 405

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Update 59 dan sebelumnya tetap berlaku.

- Membuka `https://www.eqohsee.id/bayar/webhook/midtrans` (atau `/xendit`) di peramban
  dulu menampilkan "405 Method Not Allowed" — benar, karena gateway mengirim POST,
  tetapi terlihat seperti webhook rusak. Kini halamannya menjawab teks singkat
  "Webhook Midtrans EQOHSEE aktif" dan menjelaskan bahwa alamat itu hanya menerima
  notifikasi POST dari gateway. Tidak menyentuh basis data, tidak menyebut kunci.
- Notifikasi Midtrans/Xendit (POST) tidak berubah sama sekali.

# Update 59: layar pembuka tepat di tengah dan tidak berkedip

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi; hanya tampilan
```
Tanpa migrasi dan tanpa setelan `.env`. Update 58 dan sebelumnya tetap berlaku.

Perbaikan layar pembuka Update 57 setelah pemilik melihatnya tidak presisi saat masuk:

- **Logo kini tepat di tengah layar.** Kartu tip K3 memakai `margin-top:auto`,
  yang di flexbox mengalahkan `justify-content:center` — logo, wordmark, dan bilah
  terdorong ke atas layar. Kini logo dan kartu tip masing-masing diletakkan sendiri:
  kelompok logo di tengah, kartu tip di bawah. Layar pendek (≤ 600 px, mis. ponsel
  mendatar) tidak menampilkan kartu tip supaya tidak bertumpuk.
- **Tidak berkedip.** Layar muncul setelah 300 md (sebelumnya 150 md) dan, begitu
  tampil, bertahan sekurangnya 0,65 detik sebelum memudar. Sebelumnya halaman yang
  siap sesaat setelah layar muncul membuat logo berkedip sekejap.
- **iPhone lama.** `inset` diganti top/right/bottom/left: Safari sebelum 14.1 tidak
  mengenalnya, dan layarnya menyusut ke pojok alih-alih penuh. Kerangka halaman
  mendapat warna cadangan untuk peramban tanpa `color-mix` (Safari < 16.2).
- Tautan *Muat ulang* tidak lagi menggeser posisi logo.

# Update 58: Studio Dokumen — SOP, IK, IBPR, dan JSEA berbantuan AI

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi (4 tabel baru) dan anggota:paket
```
Tanpa setelan `.env` baru. AI memakai Integrasi AI yang sudah ada (Administrasi >
Integrasi AI); tanpa AI aktif, Studio tetap bisa dipakai secara manual.
Update 57 dan sebelumnya tetap berlaku.

Modul baru di menu **Studio Dokumen** (pilar Quality), sesuai PRD/FSD yang disetujui
pemilik (13 Des 2026, pilihan bawaan K1–K6):

- **Buat dokumen baru**: pilih SOP, Instruksi Kerja, IBPR, atau JSEA, isi bekal
  singkat, lalu AI menyusun kerangka semua bagian (5 kredit). Kerangka masuk sebagai
  **usulan** per bagian; penyusun menerima atau menolaknya.
- **Unggah & perbaiki**: unggah SOP lama (PDF, DOCX, TXT, maks. 20 MB). Berkas asal
  disimpan, AI memetakan isinya ke format baku dan menulis temuan (10 kredit).
- **Editor per bagian**: format SOP mengikuti bagian A–H (Definisi, Ruang Lingkup,
  Tujuan, Referensi, Tanggung Jawab, Prosedur, Dokumen Terkait, Alur). Saran AI per
  bagian (Lengkapi, Perjelas, Kalimat perintah, Definisi, Referensi; 1 kredit).
  Referensi hanya dari daftar kepatuhan perusahaan; angka atau peraturan yang tidak
  pasti ditandai "periksa sebelum dipakai".
- **Periksa kelengkapan** tanpa AI: bagian wajib kosong, langkah tanpa PIC, PIC yang
  tidak tercantum di Tanggung Jawab, singkatan tanpa definisi, IBPR dengan K/P di luar
  1–5 atau risiko sisa Ekstrem. Temuan kritis menahan pengajuan.
- **Persetujuan**: Ajukan → Paraf pemeriksa → Sahkan. Penyusun tidak dapat memeriksa
  atau mengesahkan dokumennya sendiri. Pemeriksa dapat mengembalikan dengan catatan.
  Saat disahkan, dokumen masuk register **ISO & Dokumen** (jenis Prosedur atau
  Instruksi Kerja, tanggal tinjau +2 tahun) dan revisi lama ditarik.
- **Cetak / PDF** dengan kop perusahaan; draf diberi tanda DRAF.
- **JSEA turunan** dari SOP atau IBPR, dan **Revisi baru** dari dokumen terbit.
- **Kredit AI** dicatat di tabel `ai_kredit_pakai` per perusahaan per bulan, dibatasi
  kuota paket `ai.kredit_bulanan` (Bronze 0, Silver 50, Gold 200, ...). Kredit hanya
  dipotong bila AI berhasil memberi usulan. Pemasangan dedicated: tak terbatas.
- **Akses paket**: Bronze membuka lewat iklan (baca saja), Silver termasuk, Gold semua.

Tabel baru: `studio_dokumen`, `studio_bagian`, `studio_saran`, `ai_kredit_pakai`.

Belum di rilis ini (dicatat di FSD): Method Statement, penyunting template oleh admin,
komentar per bagian, dan antrean AI di latar belakang (AI berjalan langsung, maks. 90 detik).

# Update 57: tampilan memuat baru — layar pembuka merek hijau dan kerangka halaman

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi; hanya aset dan tampilan
```
Tanpa migrasi dan tanpa setelan `.env`. Update 56 dan sebelumnya tetap berlaku.

Gabungan empat contoh yang disetujui pemilik (13 Des 2026):

- **Layar pembuka** (`resources/views/bagian/pembuka.blade.php`): selama skrip
  aplikasi belum tiba, layar tidak lagi putih kosong. Latar hijau gelap dengan
  garis kontur tambang yang bergeser pelan, logo berdenyut di dalam cincin yang
  berputar, wordmark EQOHSEE, bilah bergaris hijau, dan satu **tip K3** acak
  (`App\Support\TipK3`, Indonesia/Inggris mengikuti bahasa halaman). Dibuang
  begitu halaman pertama terpasang (`resources/js/pembuka.ts`). Muncul tertunda
  150 md, jadi kunjungan ulang yang cepat tidak berkedip. Bila setelah 10 detik
  masih memuat, muncul tautan *Muat ulang halaman*. Tanpa JavaScript tidak tampil.
- **Kerangka halaman** (`Components/MuatBerjalan.vue`): pindah ke halaman lain
  yang lebih dari 450 md menampilkan kerangka isi berkilau di kolom isi
  (bilah samping dan bilah atas tetap). Muat ulang sebagian — pemilih perusahaan,
  saringan, kotak cari — dan kiriman formulir tetap memakai keping *Memuat…*.
- Bilah tipis di puncak dan putaran di keping *Memuat…* kini memakai hijau zaitun
  merek di ujungnya.
- `prefers-reduced-motion`: semua gerakan berhenti, tanda memuat tetap terlihat.

# Update 56: akses modul per paket — gratis lewat iklan, Silver pilihan admin, Gold semua modul

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi; deploy.sh sudah menjalankan anggota:paket
```
Tanpa migrasi dan tanpa setelan `.env`. Update 55 dan sebelumnya tetap berlaku.

**Mengapa akun Gold melihat gembok.** Bukan kerusakan: matriks paket lama memang
membuat Gold hanya membuka satu modul audit pilihan dan Hazard & Inspeksi.
Miners dan HRIS ada di add-on ERP People, Investigasi, OHSEC Statistik, dan MOHIS
di add-on Paket Safety, sedangkan PJP dan Safety Maturity Level adalah modul
audit yang belum dipilih. Aturan barunya (keputusan pemilik, 13 Des 2026):

| Paket | Modul |
| --- | --- |
| Gratis (Bronze) | Semua modul terkunci. Modul dibuka dengan menonton iklan (bawaan 15 detik), terbuka 60 menit, **hanya baca**. Learning Center dan dasbor tetap terbuka. |
| Silver | Modul yang dicentang admin, ditambah modul audit pilihan dan add-on yang dibeli workspace. Bawaan sebelum diatur: Hazard & Inspeksi. |
| Gold, Diamond, VVIP | Semua modul, termasuk Paket Safety, ESG, ERP, PROPERTIA, dan Crocolie. |

- **Pengaturan**: Administrasi › Monetisasi › **Akses Modul per Paket**
  (`/admin/akses-paket`): centang modul Silver, nyalakan/matikan buka-dengan-iklan,
  lama iklan (5–60 detik), dan lama modul terbuka (5–1.440 menit).
- **Buka dengan iklan**: di layar "Tidak termasuk paket Anda" akun gratis melihat
  tombol *Tonton iklan*. Server mencatat waktu mulai dan baru membuka modul bila
  detiknya sudah berlalu (seperti gerbang unduhan Update 54). Iklannya diambil dari
  Iklan & Sponsor (sponsor eksklusif → sponsor lain → promosi EQOHSEE), dihitung di
  statistik yang sama; tautan sponsor Monetag ditawarkan bila dipasang untuk
  "pembuka". AdSense tidak dipakai di sini. Bukaan disimpan di cache aplikasi; bila
  cache dikosongkan, akun gratis cukup menonton iklan lagi.
- **Hanya baca**: modul yang dibuka iklan menolak simpan/ubah dengan pesan
  "Modul yang dibuka dengan iklan di paket gratis hanya dapat dibaca". Akun gratis
  memakai perusahaan demo bersama, jadi datanya tidak boleh diubah siapa pun.
- **Halaman Harga**: tabel perbandingan dan sorotan paket menyebut aturan baru.
  Add-on Paket Safety & ESG masih dijual dan ditagih untuk Gold & Diamond seperti
  sebelumnya, walau isinya kini sudah termasuk di Gold — belum diubah, menunggu
  keputusan pemilik.
- Akun demo (Update 52), admin, uji coba, dan mode dedicated tidak berubah.
- Aturan Gold dan Silver dihitung di kode (`App\Support\Anggota\AksesPaket`),
  sehingga berlaku walau `anggota:paket` belum dijalankan ulang.

### Uji cepat sesudah deploy

1. Masuk dengan akun Gold: semua modul di bilah samping tanpa gembok.
2. Masuk dengan akun gratis: semua modul bergembok; buka satu, tekan
   *Tonton iklan*, tunggu hitung mundur, tekan *Buka*. Modul terbuka, simpan ditolak.
3. Admin › Monetisasi › Akses Modul per Paket: centang beberapa modul Silver, simpan,
   lalu periksa dengan akun Silver.

# Update 55: galeri halaman unduh dan aplikasi Android berganti ke merek hijau

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Update 54 dan sebelumnya tetap berlaku.

- **Galeri `/aplikasi`**: delapan gambar lama berlogo dan berwarna jingga diganti
  enam gambar merek baru (beranda awal shift, lapor bahaya 5×5, tanpa sinyal,
  P2H, izin kerja, kinerja 30 hari). Berkasnya `public/media/android/layar-1…6.webp`;
  `layar-7` dan `layar-8` dihapus. Grafik Play Store di `mobile/playstore/grafik/`
  ikut diganti (lihat catatan di `mobile/PLAYSTORE.md` §3.3 sebelum mengirim listing).
- **Aplikasi Android 1.2.0 (3)**: layar native (pengenalan, kunci, layar tanpa
  sinyal, pintasan ikon, layar pembuka) memakai warna merek baru: ink `#072420`,
  hijau sinyal `#A9CF5E`, teal `#0F5C52`. Sebelumnya masih jingga `#F57C00`.
- **Workflow "Bangun APK dan AAB"**: kini juga membangun APK universal
  `EQOHSEE-<versi>.apk` (untuk halaman `/aplikasi`), mengunggah APK sebelum
  pemeriksaan AAB, dan pada tag `v*` menerbitkan GitHub Release berisi APK dan
  `SHA256SUMS.txt`. Rilis ditolak bila APK masih berkunci debug.

### Menerbitkan APK 1.2.0 untuk halaman `/aplikasi`

1. Pasang empat secret penandatanganan di GitHub (Settings › Secrets and
   variables › Actions): `ANDROID_KEYSTORE_BASE64`, `ANDROID_STORE_PASSWORD`,
   `ANDROID_KEY_PASSWORD`, `ANDROID_KEY_ALIAS`.
2. Buat tag `v1.2.0` dari `main` (atau Actions › Bangun APK dan AAB › Run workflow).
3. Ambil `EQOHSEE-1.2.0.apk` dari GitHub Release `v1.2.0`, lalu unggah di
   Admin › Monetisasi › Unduh Aplikasi dengan versi `1.2.0`.

# Update 54: tampilan ponsel dirapikan, beranda mode lapangan baru, dan halaman unduh aplikasi Android

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Update 53 dan sebelumnya tetap berlaku.

## 1. Tampilan ponsel

- Bilah atas: di bawah 860 px (ponsel lebar, tablet terbelah) tombol tema,
  lonceng, perusahaan, dan akun kini menempel di tepi kanan. Sebelumnya
  berhenti tepat sesudah sapaan dan sepertiga kanan bilah kosong.
- Delapan kisi yang memaksa 3–5 kolom di layar 360 px kini turun menjadi
  1–3 kolom di ponsel: formulir instrumen Geoteknik, formulir tindakan
  Konservasi, PIC/Deadline/Status CA FROP, angka mutasi Meranti, kualitas
  air, angka kewajiban dan formulir geotag RDAS, serta layar papan Energi.

## 2. Beranda mode lapangan (`/lapangan`)

Tetap satu kolom dan datar seperti rancangan lapangan, dengan data lebih lengkap:

- **Keadaan shift**: P2H unit (sudah/total, bilah kemajuan, unit ditahan) dan
  izin kerja hari ini (aktif, perlu uji gas ulang).
- **Kinerja keselamatan 30 hari**: laporan bahaya, persen ditutup, masih
  terbuka, lewat tenggat, batang laporan per hari (7 hari), dan sebaran risiko
  laporan terbuka (Tinggi/Sedang/Rendah).
- **Catatan saya**: laporan saya bulan ini, sertifikat, pelatihan berjalan.
- Jabatan · perusahaan di bawah sapaan; pintasan 2×2 berketerangan.

Angka mengikuti cakupan perusahaan yang sama dengan layar Hazard. Tiap bagian
dihitung terpisah; modul yang belum dipakai hanya menghilangkan bagiannya.

## 3. Unduh aplikasi Android (`/aplikasi`)

Halaman terbuka (tanpa masuk): tangkapan layar, fitur, cara memasang, izin
yang diminta, catatan rilis, dan SHA-256 berkas.

**Mengisi berkasnya**: Administrasi › Monetisasi › **Unduh Aplikasi**. Unggah
APK (disarankan `app-arm64-v8a-release.apk` dari workflow GitHub "Bangun APK
dan AAB"), atau isi tautan https ke berkas di tempat lain. Berkas unggahan
disimpan di `storage/app/private/aplikasi`, bukan `public/`, dan SHA-256-nya
dihitung server. Untuk unggah lewat layar, batas PHP dan nginx harus cukup:

```bash
# php.ini (php-fpm):  upload_max_filesize = 64M  dan  post_max_size = 64M
# nginx server{}:      client_max_body_size 64m;
systemctl reload php8.4-fpm nginx
```
Tanpa itu, pakai isian tautan.

**Iklan sebelum unduhan (gerbang Monetag)**: sakelar di halaman yang sama,
**MATI secara bawaan**. Saat menyala, pengunjung dan akun paket gratis melihat
1–3 layar sponsor penuh (5–60 detik per layar, bawaan 2 × 15 detik) sebelum
tombol unduh terbuka. Server memeriksa waktunya: alamat `/aplikasi/unduh` tidak
dapat dipakai melompati gerbang. Isinya Multitag Monetag (tag yang sama dengan
Update 51, terpasang hanya di halaman ini) dan Direct Link sebagai tautan
sponsor (dari Pembayaran & Iklan).

- Halaman unduhan **tidak pernah** memuat AdSense. AdSense melarang memaksa
  orang melihat iklan untuk mendapatkan sesuatu, jadi gerbang ini hanya
  Monetag. Nyalakan sesudah Google menjawab peninjauan ulang AdSense.
- Tautan sponsor ditawarkan, tidak diwajibkan. Klik iklan yang dipaksa adalah
  klik berinsentif; Monetag dan jaringan lain membatalkan pendapatannya.
- Admin dan paket berbayar tidak pernah melihat gerbangnya.
- Kebijakan privasi menyebut gerbang ini otomatis selama ia menyala.

## Uji cepat sesudah deploy

1. Ponsel: buka dasbor → tombol bilah atas rata kanan.
2. Aplikasi Android atau `/lapangan` → bagian Keadaan shift dan Kinerja keselamatan tampil.
3. Admin › Monetisasi › Unduh Aplikasi → unggah APK → buka `/aplikasi` dari jendela
   penyamaran → Unduh APK langsung mengunduh (gerbang masih mati).
4. Sesudah AdSense menjawab: nyalakan gerbang → ulangi langkah 3 → layar sponsor
   tampil dulu, lalu unduhan terbuka.

# Update 53: menu Dashboard, Personalia, Administrasi, dan Learning Center disusun ulang per alur kerja

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset (bilah samping & menu akun); tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Tidak ada fitur atau rute yang dihapus;
yang berubah hanya letak butir menu dan bilah samping yang tampil di beberapa
alamat. Hak akses per peran tidak berubah: tiap butir tetap tersaring oleh
gerbang yang sama dengan rutenya. Update 51 dan 50 di bawah tetap berlaku.

## Masalah yang diperbaiki

- Alamat yang tidak terdaftar di `Menu::PETA_ALAMAT` jatuh ke bilah samping
  **Learning Center**: lonceng Pengumuman (`/news`), "Butuh bantuan?" (`/bantuan`),
  profil (`/profile`), verifikasi dua langkah dan perangkat (`/akun/*`).
- Tujuh halaman admin tidak punya butir menu sama sekali (Integrasi AI, Diagnosa,
  Keamanan & Jaringan, Pengingat, Penetapan Pemilik, Kupon, Pengaturan Pembayaran
  & Iklan) dan hanya dapat dicapai lewat tombol di dalam Pusat Kendali/Monetisasi.
- Alat penjual Cloud (grup "Penjualan") menumpang di Dashboard, sehingga pekerjaan
  admin terpecah di dua modul.
- Butir yang membawa ke modul lain (mis. Miners → Hazard Report, SMKP → Aturan
  Akses Audit) mengganti bilah samping tanpa tanda.

## Peta menu lama → baru

| Butir | Dulu | Sekarang |
| --- | --- | --- |
| Berita | Learning Center | Dashboard › Informasi › **Berita & Pengumuman** |
| Bantuan (`/bantuan`) | tanpa butir, bilah LMS | Dashboard › Informasi › **Bantuan & Asisten** |
| Kotak masuk bantuan (`/bantuan/masuk`) | tanpa butir, bilah LMS | Administrasi › Layanan Pengguna |
| Profil, Dua Langkah, Perangkat | tanpa butir, bilah LMS | Personalia › **Keamanan Akun** (+ "Keamanan akun" di menu akun) |
| Penjualan (Tagihan masuk, Buat tagihan, Penawaran harga, Daftar harga) | Dashboard | Administrasi › **Penjualan** (Cloud, admin) |
| Kelola Pengguna, Kelola Perusahaan, Aturan Akses Audit, Penanda Tangan | Administrasi (satu daftar) | Administrasi › **Pengguna & Akses** |
| Penetapan Pemilik | tombol di Pusat Kendali | Administrasi › Pengguna & Akses |
| Monetisasi, Iklan & Sponsor | Administrasi (satu daftar) | Administrasi › **Monetisasi** (Monetisasi → "Ringkasan Monetisasi") |
| Pengaturan Pembayaran & Iklan, Kupon | tombol di Monetisasi | Administrasi › Monetisasi |
| Pengingat Tindak Lanjut | tombol di Pusat Kendali | Administrasi › **Layanan Pengguna** |
| Diagnosa, Keamanan & Jaringan, Integrasi AI | tombol di Pusat Kendali | Administrasi › **Sistem & Keamanan** |
| Kuesioner PTPKKP (tombol Pusat Kendali) | `/kuesioner`, bilah LMS | `/tpkkp/kuesioner`, bilah Safety Maturity Level |

Server dedicated: pilar Pembelian tetap seperti sebelumnya; grup Penjualan di
Administrasi hanya muncul di Cloud (gerbang `anggota.penjual`). Tombol pintasan
di Pusat Kendali tetap ada.

## Tambahan kecil

- Butir menu yang membawa ke modul lain diberi panah kecil ↗ dan keterangan
  "Membuka modul …" (tidak tampil saat bilah samping dilipat).
- Menu akun (pojok kanan atas): **Keamanan akun** untuk semua, **Administrasi**
  untuk administrator.
- Uji baru `tests/Feature/MenuRapiTest.php`, termasuk penjaga: setiap halaman GET
  `admin.*` tanpa parameter harus punya butir di Administrasi.

## Uji cepat sesudah deploy

1. Klik lonceng Pengumuman dari modul mana pun → bilah samping **Dashboard**.
2. Admin: buka Administrasi → enam grup terlihat; buka Kupon Promo → butir itu
   yang menyala.
3. Menu akun → Keamanan akun → bilah samping **Personalia**.
4. Pengguna bukan admin: tidak ada Administrasi di pemindah modul.

---

# Update 52: Akun demo lewat tautan pendaftaran sekali pakai

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # migrasi (2 tabel + 2 kolom), build aset, cache
php artisan demo:rapikan --pratinjau   # harus berjalan tanpa galat: "0 dinonaktifkan, ..."
```
Satu migrasi baru (`2026_12_13_000001_akun_demo`): tabel `demo_tautan` dan
`demo_akun`, kolom `users.demo_berakhir_at` dan `companies.sandbox_demo`.
Tidak menyentuh data lama. **Penjadwal baru:** `demo:rapikan` tiap jam (menit
ke-23) — cron `* * * * * php artisan schedule:run` yang sudah ada cukup.
Setelan `.env` opsional (bawaannya sudah sesuai permintaan):

```
DEMO_TAUTAN_JAM=24      # masa berlaku tautan
DEMO_LAMA_HARI=3        # masa akun demo
DEMO_SIMPAN_HARI=14     # sandbox dibuang sekian hari sesudah berakhir
DEMO_ISI_CONTOH=true    # muat data contoh ke sandbox
DEMO_AI_KREDIT=20       # kredit asisten AI per bulan (mode Cloud)
```
Bila `.env` diubah: `php artisan config:cache`.

## Cara pakai
1. Admin → **Akun Demo** → isi catatan (opsional, mis. nama prospek) → **Buat tautan**.
2. Salin alamat `https://…/demo/{token}` yang tampil dan kirim ke prospek
   (WhatsApp/surel). Alamat lengkap hanya tampil **sekali**; basis data
   menyimpan sidik SHA-256-nya saja. Tautan hilang: cabut, buat yang baru.
3. Prospek mengisi nama perusahaan, bidang usaha, nama PIC, jabatan, surel,
   nomor kontak, modul yang ingin dicoba, kebutuhan, dan **kata sandinya
   sendiri**, lalu langsung masuk ke dasbor. Tidak ada kata sandi bersama.

## Yang terjadi
- **Tautan**: token acak 48 huruf-angka, berlaku 24 jam, **sekali pakai**
  (dikunci di basis data, dua kiriman serentak tidak membuat dua akun),
  dapat dicabut. Tautan karangan, terpakai, kedaluwarsa, atau dicabut
  dijawab halaman yang sama ("Tautan tidak berlaku", HTTP 410).
- **Sandbox per prospek**: tiap pendaftar mendapat perusahaan sendiri
  (`sandbox_demo`), menjadi pemiliknya, dan diisi data contoh sesudah
  tanggapan terkirim (`DataContoh`, sama seperti perusahaan contoh). Prospek
  tidak pernah melihat data pelanggan atau prospek lain, dan sandbox tidak
  ikut terhitung sebagai "perusahaan demo" bersama akun Bronze.
- **Semua modul**: peran tertinggi non-admin di tiap modul (auditor SMKP, KTT
  LMS, pengawas KO, OHSE, manajer energi, data master MERANTI, pengelola
  PROPERTIA, pemilik Crocolie, HSE Statistik, dokter MOHIS) — aman karena
  datanya sandbox. Di mode Cloud hak paketnya setara VVIP tanpa iklan dan
  tanpa batas uji coba, kecuali tiga batas: 1 pengguna (tanpa undangan tim),
  penyimpanan 500 MB, kredit AI `DEMO_AI_KREDIT`. Akun demo tidak dapat
  membuka checkout langganan untuk sandbox-nya. **Bukan** administrator.
- **Berakhir 3 hari** sesudah mendaftar: ditolak di halaman masuk dengan pesan
  "Masa akun demo Anda sudah berakhir pada … Hubungi tim EQOHSEE …", dan sesi
  yang masih terbuka dikeluarkan pada permintaan berikutnya. Bilah atas
  menampilkan chip "Akun demo · berakhir …" selama masih berlaku.
- **`demo:rapikan`** (tiap jam): akun yang berakhir dinonaktifkan dan seluruh
  sesinya diputus; sandbox yang berakhir lebih dari 14 hari dibuang (data
  contoh, isian prospek, akun, perusahaan). **Data prospek tetap** di Admin →
  Akun Demo. Data contoh yang belum termuat (mis. proses terputus) dimuat
  ulang di sini.
- Admin dapat **Perpanjang 3 hari** atau **Akhiri** akun dari daftar prospek.

## Uji cepat sesudah deploy
1. Admin → Akun Demo → Buat tautan → buka alamatnya di jendela penyamaran.
2. Daftar dengan surel uji → masuk dasbor, chip "Akun demo" tampil, modul berisi
   data contoh dalam beberapa detik (muat ulang halaman).
3. Buka alamat tautan yang sama lagi → "Tautan tidak berlaku".
4. Admin → Akun Demo → Akhiri akun uji → coba masuk lagi → ditolak dengan pesan demo.

# Update 51: Monetag Multitag (mati secara bawaan), zona baru di `/sw.js`, kotak centang terbaca di mode gelap

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset (CSS mode gelap dan halaman admin); tanpa migrasi
```
Tanpa migrasi dan tanpa setelan `.env`. Setelah deploy **Multitag belum aktif di
mana pun** sampai Anda sendiri mencentang satu letak di Admin, Monetisasi,
Pengaturan, kartu "Monetag Multitag". Satu-satunya perubahan yang langsung
terlihat adalah kotak centang di mode gelap (bagian terakhir "Yang berubah").
Update 50 dan Update 48 di bawah tetap berlaku. Update ini dulu disiapkan sebagai
"Update 49" lalu disusun ulang di atas Update 50.

## Yang berubah

### `public/sw.js`: zona baru
- Berkas diganti dengan yang diunggah dari Monetag: `zoneId` 12469508 (domain
  `5gvci.com`), menggantikan 12389575. Hanya satu `/sw.js` yang dapat ada di
  akar situs. Bila situs Monetag yang lama belum selesai diverifikasi,
  verifikasinya kini membaca berkas ini.
- Berkas tetap hanya **diletakkan**. Aplikasi tidak mendaftarkannya (service
  worker aplikasi sendiri adalah `/sw-lapangan.js`). Ia baru dipakai peramban
  bila skrip Multitag di bawah berjalan dan pengunjung mengizinkan notifikasi.

### Monetag Multitag: kartu baru di Admin, Monetisasi, Pengaturan
- Tag dari Monetag ("Dreamy tag") membawa tiga format sekaligus: OnClick
  (pop-under), In-Page Push, dan notifikasi lewat `/sw.js`. Berbeda dari kartu
  sponsor, skripnya berjalan sendiri dan memunculkan iklan tanpa menunggu klik.
- **Mati secara bawaan.** Tidak ada saklar utama: letak yang dicentang adalah
  saklarnya, dan tanpa centang Multitag tidak dipasang di mana pun. Alamat
  skrip dan zona bawaan: `https://quge5.com/88/tag.min.js` dan `323027`; keduanya
  dapat diganti bila Monetag menerbitkan tag baru.
- Dua letak:
  - **Halaman terbuka**: halaman depan, daftar Panduan, dan tulisan Panduan yang
    tidak memuat unit AdSense. Tulisan yang memuat unit AdSense tidak pernah
    dipasangi Multitag, jadi keduanya tidak berbagi halaman.
  - **Di dalam aplikasi**: akun paket gratis, di halaman yang memang boleh
    beriklan (aturan yang sama dengan AdSense).
- Tidak pernah dipasang di halaman masuk, daftar, harga, pembayaran, formulir,
  cetak, admin, halaman hukum, Tentang, Hubungi kami, Kebijakan redaksi, Syarat
  layanan, dan hasil pencarian. Tidak pernah bagi admin (juga saat pratinjau
  iklan, sebab iklan Monetag tidak punya mode uji) dan tidak bagi paket berbayar
  atau masa uji coba. Hanya di domain yang ada di daftar domain AdSense.
- Skrip pihak ketiga berjalan dengan hak penuh di halaman, jadi isian admin
  diperiksa ketat: alamat harus `https`, nama host biasa (tanpa akun, porta,
  kueri, atau serpihan), jalur `/tag.min.js` atau `/{angka}/tag.min.js`; zona
  hanya angka 4 sampai 12 digit. Nilai yang tersimpan tapi tidak sah tidak
  dicetak.
- CSP dilonggarkan **hanya pada dokumen yang benar-benar mencetak tag**
  (`'strict-dynamic'` dan skrip bernonce, seperti halaman beriklan AdSense).
  Halaman lain tetap dengan CSP ketat.
- Perpindahan antarhalaman di dalam aplikasi (Inertia) memuat dokumen penuh saat
  masuk ke halaman ber-Multitag dan saat keluar darinya. Tanpa itu, pop-under
  dan pesan iklannya ikut terbawa ke halaman masuk atau pembayaran. Penandanya
  (`+mt`) berdiri sendiri dari penanda AdSense (`+iklan`).
- Kebijakan privasi (Indonesia dan Inggris): paragraf dan butir "Monetag"
  muncul **hanya** bila Multitag menyala, dan kalimat "tidak pernah tampil di
  daftar tulisan Panduan" menyesuaikan diri. Bila mati, teks kebijakan sama
  persis dengan sebelumnya.
- Kartu "Direct Link" lama tidak berubah. Kalimatnya kini menyebut bahwa
  pop-under hanya ada di Multitag. Formulir lama yang tidak mengirim bidang
  Multitag tidak mematikan Multitag yang sudah menyala.
- Catatan Update 48 bahwa aplikasi hanya memakai Direct Link Monetag sebagai
  butir sponsor tetap benar selama Multitag mati, dan mati adalah bawaannya.

### Mode gelap: kotak centang dan radio
- Aturan gelap untuk `input` memakai singkatan `background`, yang menghapus tanda
  centang bawaan Tailwind dan menyamakan latar kotak tercentang dengan yang
  kosong. Di mode gelap, kotak yang menyala dan yang mati tampak persis sama di
  seluruh halaman Monetisasi, termasuk kartu AdSense dan Monetag yang sudah ada.
- Kini kotak kosong punya garis tepi yang terbaca dan kotak tercentang terisi
  warna aksen kartu dengan tanda gelap di atasnya (`resources/css/eq-visual.css`).
  Berlaku untuk semua kotak centang dan radio di mode gelap, kecuali halaman
  masuk yang punya aturan sendiri di `masuk.css` dan tidak berubah.

## Saran
- **Selama AdSense menunggu tinjauan ulang, biarkan "Halaman terbuka" tidak
  dicentang.** Pop-under dan notifikasi dapat dinilai mengganggu pengunjung dan
  membahayakan persetujuan atau akun AdSense. Letak "Di dalam aplikasi" tidak
  ada di halaman yang dilihat peninjau, tetapi akun gratis yang melihatnya akan
  mendapat Multitag di halaman yang juga memuat unit AdSense.
- Admin tidak pernah melihat Multitag. Untuk memeriksanya, buka situs di jendela
  tanpa masuk (halaman terbuka) atau dengan akun paket gratis. Jangan mengklik
  iklan sendiri: Monetag menghitungnya sebagai klik palsu.
- Mematikan Multitag menghentikan pemuatan skripnya, tetapi `/sw.js` tetap ada
  di akar situs dan izin notifikasi yang sudah diberikan pengunjung tidak ikut
  dicabut dari sisi kita. Pengunjung mencabutnya lewat pengaturan situs di
  peramban.

## Pengujian
- `MultitagTest` (21 uji, baru): mati secara bawaan untuk tamu dan akun gratis;
  tag tercetak persis seperti dari Monetag, bernonce, di `<head>`, dengan CSP
  longgar hanya di halaman itu; tidak berbagi halaman dengan unit AdSense;
  tidak pernah di masuk, daftar, katalog, harga, kepercayaan, hukum, dan
  pencarian; akun gratis tidak di harga, langganan, profil, pencarian, dan
  formulir; letak "aplikasi" untuk akun gratis di dasbor dan SMKP; paket
  berbayar, uji coba, dan admin (juga dalam pratinjau) tidak pernah; domain di
  luar daftar tidak dipasangi; tag tersimpan yang tidak sah tidak dicetak;
  validator ketat (termasuk baris baru di ujung); penukaran dokumen Inertia dua
  arah dan urutan `+iklan+mt`; perilaku AdSense saja tidak berubah; validasi
  admin; pesan bila domain tidak cocok; zona `/sw.js` terbaca di halaman admin;
  teks kebijakan privasi bersyarat.
- Tes terkait yang sudah ada tetap lulus: `JaringanIklanTest` (12),
  `DokumenIklanTest` (7), `PengaturanMonetisasiTest` (10), `UnitAdsenseTest` (5),
  `PanduanTest` (24), `PenemuanTest` (20), `KebijakanPrivasiTest` (8),
  `KunjunganSitusTest` (20), `TampilanHidupTest` (2), `BundelMasukTest` (3), dan
  delapan berkas yang membaca CSS (`ModeGelapTest`, `ModeGelapLatarTest`,
  `LandingTest`, `LapisanTampilanTest`, `PresisiTampilanTest`,
  `IdentitasVisualTest`, `IkonBerdimensiTest`, `BobotHalamanTest`).
  `PlayStoreTest` memuat satu galat lingkungan (`GD extension is not installed`)
  yang sudah ada sebelum update ini.
- `vite build` dan `vue-tsc --noEmit` bersih.
- Pemeriksaan browser (Chromium, server lokal, host Monetag dibatalkan di jaringan
  sehingga tidak ada permintaan sungguhan ke Monetag): admin, kartu awal "Mati";
  alamat `http://` dan zona `abc` ditolak dengan pesan di bawah isiannya; simpan
  sah lalu muat ulang, nilainya bertahan dan label "Menyala"; Tab dan Spasi
  mengubah kotak centang; tema gelap menampakkan kotak tercentang; ponsel 390 px
  tanpa gulir mendatar; satu `h1`. Tamu: tag ada di `<head>` halaman depan dan
  `/panduan` dengan CSP `strict-dynamic`; tidak ada di `/login`, `/harga`,
  `/tentang`, `/kebijakan-privasi`, `/panduan?q=air`; tulisan Panduan yang
  memuat AdSense tidak memuatnya; kebijakan privasi menyebut Monetag hanya saat
  menyala. Akun demo di aplikasi: tag ada di dasbor, tetap saat berpindah ke SMKP
  tanpa memuat ulang, hilang lewat satu pemuatan dokumen penuh saat ke profil,
  kembali lewat satu pemuatan saat balik ke SMKP, tanpa putaran muat ulang; sama
  dengan AdSense menyala. Admin: tidak pernah ada, tidak ada permintaan ke host
  iklan. Tanpa galat konsol di semua langkah.
# Update 50: Tanda tangan keluar dari public/

```bash
# Di VPS, dari /var/www/EQOHSEE, SEBELUM git pull / deploy:
mkdir -p storage/app/private/tanda-tangan
cp public/brand/ttd-eqohsee.png storage/app/private/tanda-tangan/ttd-eqohsee.png
chown www-data:www-data storage/app/private/tanda-tangan/ttd-eqohsee.png   # sesuaikan dengan pemilik proses PHP
chmod 640 storage/app/private/tanda-tangan/ttd-eqohsee.png
bash deploy/deploy.sh
```
Tanpa migrasi dan tanpa setelan `.env` wajib (`pembelian.berkas_ttd` hanya untuk uji).

- `public/brand/ttd-eqohsee.png` dihapus dari repo. Berkasnya kini di
  `storage/app/private/tanda-tangan/` (tidak ikut git) dan disajikan lewat
  `GET /bayar/{token}/faktur/ttd` (pemegang token tagihan) dan
  `GET /pembelian/penawaran/ttd` (admin), dengan `Cache-Control: private, no-store`
  dan `X-Robots-Tag: noindex`.
- Bila berkasnya belum ada di server, atau tanda tangan otomatis dimatikan,
  dokumen tercetak dengan stempel tanpa goresan, bukan gambar rusak.
- **Tidak terhapus dari riwayat git.** Repo ini publik, jadi gambar lama tetap
  dapat diambil dari riwayat commit di GitHub sampai repo dijadikan privat
  atau riwayatnya ditulis ulang.

---

# Update 48: AdSense "Konten tanpa manfaat": Panduan 18 tulisan, halaman kepercayaan, bacaan tanpa JavaScript, iklan hanya di tulisan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset (CSS halaman bacaan baru), cache rute dan tampilan, dan migrasi Update 46 dan 47 (update ini sendiri tanpa migrasi)
```
Update ini sendiri tidak menambah migrasi dan tidak butuh setelan `.env` yang
wajib. (Update 47 dan 46 di bawah menambah migrasi; satu `bash deploy/deploy.sh`
menjalankan semuanya.) Dua setelan opsional (`HUKUM_PENYELENGGARA`,
`HUKUM_ALAMAT`) dijelaskan di "Sesudah deploy".
**Baca ke-18 tulisan Panduan dan draf Syarat layanan sebelum situs diajukan
ulang.** Keduanya disusun dengan bantuan alat penulisan, dan halaman Kebijakan
redaksi menyatakan bahwa tulisan "disunting dan diperiksa redaksi sebelum
terbit". Pernyataan itu hanya benar bila Anda memang memeriksanya.

## Penyebab penolakan

AdSense menandai eqohsee.id "Perlu diperhatikan" dengan alasan "Konten tanpa
manfaat" (low value content). Alasannya ada di situs, bukan di akun AdSense:

1. Nilai situs ada di balik login. Yang dapat dibaca perayap hanya halaman
   pemasaran, harga, dan dua formulir.
2. `/` dan `/katalog` adalah aplikasi Vue tanpa SSR. HTML mentahnya berupa
   kerangka kosong, jadi perayap yang tidak menjalankan JavaScript melihat
   halaman tanpa teks.
3. Sitemap hanya berisi 5 alamat, dua di antaranya formulir masuk dan daftar.
   Tidak ada satu pun bacaan.
4. Skrip iklan dipasang di halaman depan, yaitu halaman pemasaran produk
   sendiri. Itu bukan isi penerbit, dan kebijakan AdSense melarang iklan di
   layar tanpa isi penerbit.

## Yang berubah

### Panduan: `/panduan` dan `/panduan/{slug}`
- 18 tulisan tentang praktik keselamatan, kesehatan kerja, dan lingkungan
  tambang, masing-masing 800 kata ke atas, dikelompokkan per kategori.
  Digambar server sebagai HTML penuh, jadi terbaca dari satu permintaan HTTP
  tanpa JavaScript.
- Tulisan ada di `resources/panduan/*.md`, satu berkas per tulisan. Front
  matter-nya: `judul`, `ringkas`, `kategori`, `terbit`, `diperbarui`, `urutan`,
  `modul` (baris `Nama | keterangan`), dan `rujukan`. Menambah tulisan berarti
  menambah satu berkas, tanpa migrasi dan tanpa kode. Berkas yang cacat
  dilewati, sebabnya terbaca di `App\Support\Panduan::galat()`, dan
  `PanduanTest` gagal selama ada satu pun.
- Tiap tulisan punya daftar isi, rujukan peraturan atau standar, kotak
  "Di EQOHSEE" yang menyebut modul terkait, "Tulisan lain", dan tautan ke
  katalog. Data terstruktur: `Article` dan `BreadcrumbList` (penulis
  Organization "Redaksi EQOHSEE", tanpa rating), serta `ItemList` di indeks.
- Kotak "Di EQOHSEE" meringkas teks katalog modul (`app/Support/Modules.php`),
  bukan janji baru. Periksa ulang kotaknya bila katalog berubah.

### Halaman kepercayaan
- `/tentang`, `/hubungi-kami`, `/kebijakan-redaksi`, `/syarat-layanan`, di
  samping `/kebijakan-privasi` dan `/privacy-policy` yang sudah ada. Semuanya
  HTML penuh dan tertaut dari header dan footer (halaman depan, layout tamu,
  halaman hukum).
- Alamat kontak sengaja `/hubungi-kami`, bukan `/kontak`: `robots.txt` menutup
  awalan `/ko` (modul KO) dan mencocokkan AWALAN, jadi `/kontak` ikut tertutup.
- Hubungi kami memuat jalur penjualan, dukungan penggunaan, koreksi tulisan,
  data pribadi, dan (bila diisi) penyelenggara. Surel dan WhatsApp diambil dari
  `config/pembelian.php` (`PEMBELIAN_EMAIL`, `PEMBELIAN_WHATSAPP`,
  `PEMBELIAN_WHATSAPP_2`), sama dengan kop surat dan faktur.
- Nama penyelenggara dan alamat dicetak di Tentang dan Hubungi kami hanya bila
  `HUKUM_PENYELENGGARA` dan `HUKUM_ALAMAT` terisi. Bila kosong, tidak ada yang
  dicetak: nama yang dikarang lebih merugikan daripada tidak ada nama.
- Syarat layanan adalah **draf**. Pemilik usaha atau penasihat hukum perlu
  membacanya sebelum dipakai mengikat pelanggan.

### Bacaan tanpa JavaScript, sitemap, robots
- `/` dan `/katalog` kini memuat ringkasan `<noscript>`: satu `h1`, dua kalimat
  isi, dan tautan ke Panduan, Harga dan paket, Tentang, Hubungi kami, Kebijakan
  privasi, dan Masuk. Aplikasinya tetap butuh JavaScript. Perayap dan pembaca
  tanpa JavaScript kini mendapat teks dan tautan.
- Sitemap naik dari 5 ke 26 alamat: beranda, katalog, indeks Panduan, 18
  tulisan (`lastmod` = tanggal `diperbarui`), Tentang, Hubungi kami, Kebijakan
  redaksi, Syarat layanan, Kebijakan privasi.
- `/login`, `/register`, dan `/forgot-password` ditandai `noindex` dan keluar
  dari sitemap. Formulir bukan isi.
- Uji baru memastikan tidak ada alamat publik (termasuk `/sw.js` dan
  `/ads.txt`) yang cocok dengan awalan `Disallow:` di `robots.txt`.

### Iklan
- Pengunjung tanpa akun melihat iklan hanya di tulisan Panduan. Tidak di
  halaman depan, katalog, harga, indeks Panduan, Tentang, Hubungi kami,
  Kebijakan redaksi, Syarat layanan, kebijakan privasi, masuk, dan daftar.
- Di tulisan: paling banyak dua unit, satu in-article di sela bagian tengah dan
  satu multipleks di akhir. Keduanya bertanda "Iklan", dipisah garis dari isi,
  dan menyimpan ruang 250 px supaya halaman tidak melompat. Unit yang tidak
  terisi disembunyikan bersama labelnya. Iklan pertama baru muncul sesudah
  sedikitnya dua subjudul dan 200 kata, jauh di bawah layar pertama.
- Akun gratis (Bronze) yang melihat iklan di dalam aplikasi tidak berubah.
  Pelanggan berbayar dan admin tetap tidak pernah melihat iklan.
- Skrip AdSense tidak lagi dimuat di halaman depan. Bukti kepemilikan situs
  tetap ada di setiap halaman terbuka tanpa bergantung pada iklan: meta
  `google-adsense-account` dan `/ads.txt`. Sakelar pengunjung di Monetisasi
  (`iklan.adsense.publik`) kini bertuliskan "Tulisan Panduan untuk pengunjung".
  Nilai yang sudah tersimpan tetap dipakai, dan bila dimatikan, tulisan Panduan
  juga tanpa iklan.

### Monetag: `public/sw.js`
- Berkas verifikasi Monetag diletakkan di akar situs persis seperti yang
  diunggah, dan uji menjaga bentuknya (`self.options` dengan domain dan zona,
  `importScripts` ke domain yang sama, tanpa `eval`, `fetch`, atau akses DOM).
- Berkas ini hanya **diletakkan**. Aplikasi tidak mendaftarkan `/sw.js`
  (service worker aplikasi sendiri adalah `/sw-lapangan.js`), jadi tidak ada
  yang berubah di perilaku situs.
- Format Monetag yang membuka pop-up, pop-under, atau notifikasi push jangan
  diaktifkan di halaman yang memuat AdSense: kebijakan AdSense melarangnya.
  Aplikasi hanya memakai Direct Link Monetag sebagai butir sponsor.

### Lain-lain
- Tautan "Lewati ke isi" di halaman bacaan tertimpa gaya tautan umum: kontras
  tekstnya 4,4:1 di tema terang dan 1,06:1 di tema gelap. Kini 9,18:1.
- Kebijakan privasi (Indonesia dan Inggris): butir 6a mengikuti penempatan
  iklan yang baru, dan tanda pisah panjang dihapus dari teksnya.

## Pengujian

- `PanduanTest` (24 uji, baru): semua berkas tulisan terbaca; setiap tulisan
  800 kata ke atas dengan struktur dan rujukan yang benar; tidak ada tanda pisah
  panjang; tautan internal selesai; pemuat menolak berkas cacat dengan sebab
  yang jelas; indeks, tulisan, dan halaman kepercayaan tiba utuh dari satu
  permintaan; tidak ada tautan mati; sitemap lengkap; iklan hanya di tulisan,
  bertanda, dan di tempat yang benar; `/sw.js` berbentuk benar.
- `PenemuanTest` dan `JaringanIklanTest` disesuaikan dengan kebijakan baru
  (formulir tidak terindeks; pengunjung hanya melihat iklan di tulisan).
- `TampilanHidupTest` mengharuskan setiap berkas Blade dapat dicapai lewat
  `view('nama')` yang literal, jadi `PublikController` memanggil `view()`
  langsung.
- Pemeriksaan browser (Chromium): 36 kombinasi halaman, tema, dan lebar layar
  tanpa galat konsol, tanpa teks di bawah kontras AA, tanpa gulir mendatar, dan
  tanpa kendali di bawah 24 px; klik-tembus 41 butir (lewati ke isi, tombol
  tema, daftar isi, tautan header dan footer, 18 kartu indeks, keyboard,
  ponsel, tanpa JavaScript); render iklan 50 butir.
- `BundelMasukTest` (penjaga: setiap titik masuk Vite ada yang memuatnya) hanya
  memindai `resources/views/*.blade.php`, jadi tidak melihat `@vite` di
  `views/publik/tata.blade.php`. Kini ia memindai semua berkas Blade, termasuk
  subfolder.
- Suite lengkap di SQLite: 3687 uji; 3636 lulus pada putaran pertama, 1 gagal
  (`BundelMasukTest`, di atas, sudah diperbaiki), 3 dilewati. Ke-47 galat
  seluruhnya "GD extension is not installed" atau `imagecreatetruecolor()`
  tidak ada (lingkungan uji tanpa ekstensi GD), bukan dari perubahan ini.
  Sesudah perbaikan, delapan berkas uji yang menyentuh kode yang diubah
  dijalankan ulang: 82 uji lulus. `vue-tsc` dan build Vite bersih.

## Sesudah deploy

1. Buka `https://eqohsee.id/sw.js`, `/ads.txt`, `/sitemap.xml`, dan
   `/robots.txt` dari luar server. `sw.js` dan `ads.txt` harus terbuka sebagai
   berkas, bukan halaman galat.
2. Isi `HUKUM_PENYELENGGARA` dan `HUKUM_ALAMAT` di `.env` begitu datanya pasti,
   lalu `php artisan config:cache`. Peninjau dan pembaca lebih percaya pada
   penerbit yang dapat disebut namanya.
3. Di AdSense, buka Situs lalu eqohsee.id, dan pastikan statusnya masih
   terverifikasi. Bila AdSense meminta verifikasi ulang, pilih **Tag meta**:
   `google-adsense-account` sudah terpasang di halaman depan.
4. Di dasbor AdSense, periksa **Iklan Otomatis** untuk eqohsee.id. Skripnya kini
   dimuat di tulisan Panduan, dan Iklan Otomatis yang menyala akan tayang di
   sana di samping dua unit yang dipasang.
5. Di Search Console: kirim ulang sitemap, lalu minta pengindeksan untuk `/`,
   `/panduan`, dan beberapa tulisan.
6. Beri waktu agar Google membaca halaman yang baru (Inspeksi URL menunjukkan
   apakah halamannya sudah diambil). Menekan **Minta peninjauan** sebelum itu
   meninjau situs yang sama seperti sebelumnya.
7. Persetujuan tidak dijamin. Peninjau menilai nilai situs secara keseluruhan.
   Yang dapat dipastikan hanya bahwa penyebab yang ditemukan di kode sudah
   diperbaiki.

## Belum diubah, perlu keputusan Anda

- Pengunjung dari Wilayah Ekonomi Eropa, Inggris, dan Swiss: Google meminta
  pesan persetujuan (CMP) untuk iklan di sana. Situs ini belum memilikinya.
  Pasang lewat Privasi dan pesan di AdSense, atau pastikan iklan tidak
  ditayangkan ke wilayah itu.
- Iklan di dalam aplikasi untuk akun Bronze dan iklan pembuka (`IklanPembuka`)
  tidak disentuh di sini. Peninjau umumnya hanya melihat halaman terbuka, tetapi
  tinjau apakah keduanya masih perlu.
- Beberapa tanda pisah panjang lama masih ada di luar halaman baru: halaman
  `hapus-akun` dan `delete-account` (enam di masing-masing), teks deskripsi modul
  yang masuk sebagai data ke halaman depan, dan judul tab Vue di `/katalog`
  ("Beli EQOHSEE", dengan dua tanda pisah panjang di judulnya). Judul dari
  Vue menimpa judul yang digambar server pada halaman itu.
- Halaman hukum mengikuti tema sistem (`prefers-color-scheme`), bukan tema yang
  tersimpan di akun, dan tidak memuat meta AdSense. Keduanya sudah demikian
  sebelum update ini.

# Update 47: Diskon pada tagihan dan tagihan dari surat penawaran

## Isi
- Halaman Buat tagihan (admin) punya kolom diskon: persen atau rupiah, dengan label. Total dihitung di peladen dengan rumus yang sama dengan surat penawaran (`App\Support\PenawaranHarga::angka`). Diskon rupiah tidak pernah melebihi subtotal.
- Pesanan publik dan pengguna non-admin tidak pernah menerima diskon dari kiriman.
- Surat penawaran berstatus terkirim atau disetujui punya tombol "Buat tagihan dari surat ini". Baris, harga, diskon, dan PPN disalin persis, sehingga total tagihan sama dengan total surat. Bila tidak sama, tagihan dibatalkan dengan galat.
- Surat terkirim otomatis menjadi disetujui saat ditagih. Satu surat hanya punya satu tagihan aktif, dan status surat terkunci selama tagihan itu berlaku.
- Tagihan menautkan ke suratnya, dan faktur serta halaman bayar menampilkan rincian diskon dan PPN.
- Termin pembayaran di surat tidak dipecah: tagihan memuat total penuh.

## Deploy
1. Cadangkan basis data.
2. `bash deploy/deploy.sh` dari checkout yang berada di cabang `main`.
3. Satu migrasi menambah kolom `penawaran_id`, `diskon_jenis`, `diskon_bp`, `diskon_nominal`, `diskon_label`, `ppn_bp` pada `beli_pesanan`. Tidak ada perubahan `.env`.

---

# Update 46: Tanda tangan dan stempel otomatis di surat penawaran dan faktur

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset dan jalankan migrasi 2026_12_10_200001 (hanya data)
```
Satu migrasi baru yang hanya menyesuaikan beberapa baris di `app_settings`.
Tidak ada tabel atau kolom yang berubah dan tidak ada setelan `.env` baru.
Berkas tanda tangan `public/brand/ttd-eqohsee.png` ikut terbawa lewat git.

## Yang tercetak

- Surat penawaran dan faktur (termasuk kwitansi pada faktur yang sudah lunas)
  mencetak stempel dan tanda tangan Eqohsee di bagian penutup, di atas garis
  dengan nama **Eqohsee** dan jabatan **Developer**.
- Stempel digambar sebagai SVG, jadi tetap tajam di ukuran berapa pun. Logo di
  tengahnya memakai logo baru (`/brand/eqohsee-icon.svg`); heksagon oranye yang
  lama tidak dipakai lagi. Cincin dan tulisan stempel memakai warna merek (teal
  dan zaitun), bukan abu-abu dan oranye seperti pada foto contoh.
- Tanda tangan berupa PNG transparan berwarna biru tua, dicetak di atas bagian
  kanan stempel. Berkasnya diambil dari foto tanda tangan yang diberikan pemilik.
- Surat penawaran: bila nama penandatangan sama dengan nama penjual, baris
  "EQOHSEE" di atas tanda tangan tidak dicetak supaya namanya tidak tampil dua
  kali. Tinggi baris itu dialihkan ke ruang tanda tangan, sehingga garis tanda
  tangan pembeli di kolom kanan tetap sejajar.
- Faktur: blok tanda tangan di kanan bawah, catatan hukum di kiri. Kalimat
  catatannya berubah saat tanda tangan otomatis hidup: "Dokumen ini dibuat
  otomatis oleh sistem Eqohsee. Tanda tangan dan stempel dibubuhkan oleh sistem,
  sehingga dokumen ini sah tanpa tanda tangan basah." Faktur yang memanjang ke
  lembar kedua menjaga total, rincian pembayaran, dan tanda tangan tetap
  bersama di lembar terakhir.
- Angka tinggi dan lebar blok tanda tangan hidup di satu tempat,
  `resources/js/tandaTangan.ts`, dan dipakai kedua halaman. Pembagi halaman
  menghitung tinggi blok dari angka yang sama dengan CSS-nya, jadi lembar tidak
  meluap.

## Saklar dan nilai bawaan

- Di **Pengaturan surat** ada saklar baru **Tanda tangan dan stempel otomatis**,
  hidup secara bawaan. Bila dimatikan, surat penawaran kembali ke ruang kosong
  untuk tanda tangan basah dengan nama di bawah garis, dan faktur kembali tanpa
  blok tanda tangan dengan kalimat catatan yang lama.
- Bawaan penandatangan berubah dari (kosong, "Penjualan") menjadi
  ("Eqohsee", "Developer"). Kosongkan nama bila nama tidak ingin dicetak di
  bawah garis.
- Layar pengaturan memberi peringatan oranye bila saklar hidup tetapi nama
  penandatangan bukan Eqohsee, karena goresan tanda tangan itu milik Eqohsee.
- Kertas yang sudah dicetak tentu tidak berubah. Surat atau faktur lama yang
  dicetak ulang sesudah deploy ikut mendapat stempel dan tanda tangan, karena
  tampilan cetaknya disusun saat dibuka, bukan disimpan.

## Migrasi data

`2026_12_10_200001_penandatangan_otomatis` membaca nilai yang sudah tersimpan.
Pemilik yang pernah membuka layar Pengaturan surat menyimpan semua kuncinya,
termasuk bawaan lama, jadi bawaan baru saja tidak cukup untuk mereka.

- Nama kosong atau "Eqohsee": nama kosong menjadi "Eqohsee", dan jabatan
  "Penjualan" menjadi "Developer".
- Nama orang lain, diisi sendiri oleh pemilik: namanya dibiarkan dan saklar
  **dimatikan**, supaya tanda tangan Eqohsee tidak tercetak di atas nama orang
  lain. Nyalakan lagi dari Pengaturan surat bila memang diinginkan.
- Belum pernah disimpan: tidak ada yang ditulis, bawaan baru berlaku sendiri.

Aman dijalankan berulang kali. `down()` sengaja kosong, sebab nilai sesudah
migrasi tidak dapat dibedakan dari yang diketik pemilik. Migrasinya terdaftar
di `BalikMigrasiPortingTest`.

## Pengujian

- `TandaTanganCetakTest` (8 uji): ukuran gambar pada komponen sama dengan
  berkas PNG-nya (rasio dan transparansi), stempel memakai berkas logo resmi dan
  tanpa gradien, kedua halaman memasang komponennya, empat skenario migrasi
  (bawaan lama, nama orang lain, belum pernah disimpan, huruf besar kecil dan
  diulang), dan satu uji yang menjalankan kode TypeScript lewat Node untuk
  memastikan garis tanda tangan dua kolom selalu sejajar. Uji Node dilewati,
  bukan gagal, bila Node 22.6 atau yang lebih baru tidak ada.
- `PenawaranTest` (4 uji baru): penandatangan bawaan, saklar dimatikan dengan
  nama lain, pengaturan tanpa saklar tidak mengubah nilai tersimpan, dan nama
  yang hanya berisi spasi tercetak kosong.
- `PengaturanMonetisasiTest` (1 uji baru): faktur membawa penandatangan yang
  sama dengan surat penawaran.
- `BalikMigrasiPortingTest`: daftar migrasi yang dibalik kini memuat migrasi ini.

## Sesudah deploy

1. Buka **Penjualan › Penawaran harga** (atau Pembelian › Penawaran), buka satu
   surat, lalu tekan **Cetak surat**. Pada lembar persetujuan, periksa stempel,
   tanda tangan, dan "Eqohsee / Developer".
2. Buka satu faktur dari Penjualan › Tagihan masuk (tautan Cetak), lalu satu
   kwitansi dari tagihan yang sudah lunas. Blok tanda tangan ada di kanan bawah.
3. Bila sebelumnya Anda mengisi nama penandatangan sendiri, saklar kini mati dan
   surat memakai ruang tanda tangan basah. Nyalakan di Pengaturan surat hanya
   bila nama penandatangannya juga Anda ganti kembali ke Eqohsee.

# Update 45: Surat penawaran harga, faktur bertampilan baru, dialog konfirmasi menutup dengan Esc

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset dan jalankan migrasi 2026_12_10_100001 (tabel beli_penawaran, beli_penawaran_item)
```
Satu migrasi baru yang hanya membuat dua tabel baru dan tidak menyentuh tabel
yang ada. Tidak ada setelan `.env` yang wajib. Kop surat dan faktur memakai
kontak serta rekening yang sudah ada di `.env` (lihat "Sesudah deploy").

## Surat penawaran harga

Menu: **Penjualan › Penawaran harga** di Cloud, **Pembelian › Penawaran** di
server dedicated. Hanya administrator yang melihat menu dan layarnya; akun lain
mendapat 403.

- Satu surat memuat penerima (nama, jabatan, perusahaan, telepon, surel,
  alamat), perihal, tanggal, masa berlaku, baris dari katalog produk atau baris
  yang ditulis sendiri, diskon (persen, atau nominal rupiah, dengan
  keterangannya), PPN, biaya pemeliharaan tahunan, termin pembayaran, dan
  kalimat pembuka, penutup, serta catatan khusus surat itu.
- Harga satuan mengikuti daftar harga saat surat disimpan. Penjual dapat
  menimpa harga satu baris. Baris yang produknya sudah tidak dijual dilewati,
  dan penjual diberi tahu pada permintaan yang sama.
- Angka di layar hanya pratinjau. Saat disimpan, server menghitung ulang semuanya
  dalam bilangan bulat (persen dalam basis poin, setengah rupiah dibulatkan ke
  atas), jadi hasilnya sama di setiap mesin basis data. Pratinjau layar diuji
  sama persis dengan hasil server pada 12 skenario, termasuk angka besar, diskon
  nominal yang melebihi subtotal, dan sisa pembulatan termin.
- Nomor surat: `NNN/EQO/PNW/<bulan romawi>/<tahun>`. Urutannya per tahun, dan
  awalannya dapat diganti di Pengaturan surat. Dua penyimpanan yang bersamaan
  tidak pernah menghasilkan nomor kembar.
- Status: draf, terkirim, disetujui, ditolak. "Kedaluwarsa" tampil sendiri
  bila masa berlaku sudah lewat (dihitung menurut tanggal kalender zona
  tampilan). Hanya draf yang dapat diubah atau dihapus: sesudah ditandai
  terkirim isinya dikunci, supaya surat yang sudah diterima pembeli tidak
  berubah diam-diam. Surat terkirim dapat ditarik kembali ke draf, dan
  "Gandakan sebagai draf baru" memakai daftar harga hari ini.
- Surat yang disetujui belum menerbitkan tagihan. Tagihan tetap dibuat dari
  menu Pembelian.
- **Cetak surat** membuka lembar A4: sampul dengan daftar isi, surat pengantar,
  isi penawaran, rincian investasi, pembayaran, jaminan dan ketentuan, penutup
  dengan tanda tangan, dan lembar persetujuan pembeli (dapat dimatikan). Simpan
  sebagai PDF lewat dialog cetak peramban (Ctrl+P, tujuan "Simpan sebagai PDF").
  Pemotongan halaman dihitung dari perkiraan tinggi blok dan sengaja hati-hati,
  jadi sebagian halaman menyisakan ruang kosong di bawah. Yang dicegah adalah
  blok yang terpotong atau judul yang tertinggal sendirian.

## Pengaturan surat

Dibuka dari tombol **Pengaturan surat** di daftar penawaran. Yang dapat
diatur: awalan nomor, masa berlaku dan PPN bawaan, kota, alamat kop, nama dan
jabatan penandatangan, perihal, kalimat pembuka dan penutup, "Tentang
EQOHSEE", judul sampul, panel jaminan, ruang lingkup, yang tidak termasuk,
ketentuan (satu baris "Istilah | isi" per butir), cara pembayaran, langkah
sesudah disetujui, catatan kaki, dan tiga sakelar (rekening bank, kolom
persetujuan pembeli, biaya pemeliharaan otomatis). Kata ganti seperti
`{nama}`, `{perusahaan}`, `{nomor}`, `{berlaku}`, `{total}`, dan `{jam}` diisi
saat surat dicetak; yang salah ketik dibiarkan apa adanya supaya terlihat.

- Bawaannya hanya memuat fakta yang memang dijalankan sistem. **Jaminan, ruang
  lingkup, dan yang tidak termasuk kosong secara bawaan**, dan bagian yang
  kosong tidak dicetak. Surat bernomor dapat ditagih penerimanya, jadi janji
  garansi, waktu pengerjaan, dan dana kembali adalah keputusan pemilik usaha,
  bukan teks dari kami.
- Tombol **Isi kolom kosong dengan contoh** mengisi kolom yang masih kosong
  dengan teks contoh, termasuk angka seperti masa garansi dan lama pengerjaan.
  Angka itu contoh, bukan fakta tentang usaha Anda. Tidak ada yang tersimpan
  sampai Simpan ditekan, dan kolom yang sudah terisi tidak diubah.
- Batas: catatan kaki 160 karakter, jaminan paling banyak 4 butir, langkah
  paling banyak 5 butir. Batas ini menjaga isi tetap muat di kertas.
- Surat yang sudah bernomor memakai pengaturan terbaru setiap kali dicetak,
  kecuali kalimat yang ditulis khusus pada surat itu.

## Faktur dan kwitansi

Halaman cetak faktur (`/bayar/{token}/faktur`) dirombak memakai kop yang sama
dengan surat penawaran: logo, kontur tambang, kontak berlabel, alamat kantor,
jumlah terbilang, stempel status, kode QR pembayaran, dan kaki halaman. Kop
datang dari satu sumber (`App\Support\KopSurat`), jadi faktur dan surat tidak
pernah menyebut kontak yang berbeda.

- Alamat kantor dan catatan kaki diambil dari Pengaturan surat.
- Surel dan WhatsApp dari `PEMBELIAN_EMAIL` dan `PEMBELIAN_WHATSAPP`; isi `-`
  untuk menyembunyikan salah satunya.
- Rekening dari `BANK_NAMA`, `BANK_REKENING`, `BANK_ATAS_NAMA`. Rekening pada
  surat penawaran hanya tercetak bila `BANK_REKENING` terisi dan sakelar
  rekening di Pengaturan surat menyala.
- Masa berlaku tagihan tetap mengikuti `PEMBELIAN_KEDALUWARSA_JAM`.

## Dialog konfirmasi menutup dengan Esc

Komponen Dialog bersama (dipakai di banyak layar) tidak menutup dengan Esc
selama dialognya tidak punya kolom isian: fokus tertinggal di tombol di balik
latar, dan tombol itu bukan turunan dialog, jadi tekan Esc tidak sampai ke
dialog. Kini fokus pindah ke dalam dialog saat terbuka, Tab berputar di
dalamnya, Esc menutup, dan fokus kembali ke tombol yang membukanya. Perubahan
ini berlaku untuk semua dialog konfirmasi di aplikasi, bukan hanya layar
penawaran.

## Pengujian

- `PenawaranTest` dan `TerbilangTest` (88 uji): perhitungan, penomoran, status,
  hak akses, pengaturan surat, dan isi cetakan.
- `HalamanCetakTest` (13 uji) dan `PenawaranPratinjauTest` (3 uji) menjalankan
  kode TypeScript pembagi halaman dan pratinjau harga lewat Node 22.6 atau yang
  lebih baru. Tanpa Node itu, uji dilewati, bukan gagal.
- Uji penjaga lama yang ikut disesuaikan: butir menu Penjualan
  (`TagihanPelangganTest`); daftar migrasi yang dapat dibalik
  (`BalikMigrasiPortingTest`, kini memuat migrasi Update 44 dan 45, yang
  sebelumnya belum terdaftar); tabel yang boleh kosong pada data contoh
  (`CakupanDataContohTest`: surat penawaran milik penjual dan nomornya resmi,
  jadi data contoh tidak boleh menerbitkannya); kop cetak (`KopSetiapLaporanTest`:
  faktur dan surat penawaran memakai `KopEqohsee`, dan kini dijaga tetap
  memasangnya); pemindai label kendali (`LapanganTest`: kendali di dalam
  `<Isian>` yang memasang `:id="id"` dianggap berlabel).
- `BalikMigrasiPortingTest` dijalankan juga pada MySQL 8.0 dan menemukan dua
  `down()` lama yang gagal di sana: `2026_11_28_100002_pembelian_langganan_dan_gerbang`
  dan `2026_12_02_100001_anggota_kupon_personal` membuang indeks gabungan
  sebelum kunci asingnya, padahal MySQL memakai indeks itu untuk kuncinya.
  Urutannya kini kunci, indeks, kolom. Hanya `down()` yang berubah, `up()`
  tidak, jadi deploy biasa tidak terpengaruh.

## Sesudah deploy

1. Buka **Penjualan › Penawaran harga** (atau Pembelian › Penawaran), buat satu
   draf dengan satu modul, lalu tekan **Cetak surat**. Periksa sampul, rincian
   investasi, dan lembar persetujuan, lalu simpan sebagai PDF.
2. Di **Pengaturan surat**, isi **Alamat pada kop**, **Nama penandatangan**,
   dan jabatannya. Nama penandatangan kosong secara bawaan.
3. Pastikan `.env` berisi `PEMBELIAN_WHATSAPP`, `PEMBELIAN_EMAIL`, `BANK_NAMA`,
   `BANK_REKENING`, dan `BANK_ATAS_NAMA`. Kontak yang kosong tidak dicetak, dan
   tanpa `BANK_REKENING` rekening tidak muncul di surat.
4. Tentukan sendiri jaminan, ruang lingkup, dan yang tidak termasuk. Tombol
   contoh hanya titik awal: ganti angkanya dengan yang sanggup Anda penuhi.
5. Buka satu faktur dari Penjualan › Tagihan masuk (tautan Cetak) dan periksa
   kopnya.

# Update 44 — Energi & Karbon: laporan tidak lagi "TIDAK COCOK" di MySQL, pengingat tenggat tidak menumpuk, galat data contoh terbaca

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # menjalankan migrasi 2026_12_09_000001 (kolom snapshot + segel ulang hash)
```
Satu migrasi baru, tanpa setelan baru. Migrasinya hanya menyentuh MySQL
dan hanya tabel `energi_laporan`.

## Laporan Energi & GRK tampil "TIDAK COCOK" di server

Lembar cetak laporan menghitung ulang SHA-256 dari snapshot yang tersimpan
dan membandingkannya dengan hash yang dicatat saat laporan terbit. Di
server hasilnya "TIDAK COCOK" untuk setiap laporan terbit, termasuk laporan
data contoh yang tidak disentuh siapa pun.

**Sebabnya ada di MySQL 8, bukan di data.** Kolom bertipe JSON MySQL tidak
menyimpan teks yang ditulis. Kunci objek diurutkan ulang menurut
panjangnya, dan bilangan desimal panjang ditulis ulang sehingga digit
terakhirnya ikut berubah (diukur pada MySQL 8.0.46: sekitar 15% bilangan
berpresisi penuh). Hash yang dihitung dari tulisan aslinya karena itu tidak
pernah cocok lagi. SQLite, PostgreSQL, dan MariaDB menyimpan teksnya apa
adanya, jadi seluruh uji otomatis lama lolos dan masalahnya baru tampak di
server. Sebab ini direproduksi dan perbaikannya diuji di MySQL 8.0.46
sungguhan.

Perbaikannya:

- Kolom `energi_laporan.snapshot` di MySQL menjadi LONGTEXT, jadi tulisannya
  tersimpan apa adanya seperti di mesin lain.
- Hash dihitung dari susunan kanonik (kunci objek terurut), tidak lagi dari
  urutan penulisnya. Hash cara lama tetap diterima, jadi laporan yang sudah
  disegel di mesin selain MySQL tidak disentuh.
- Migrasi menyegel ulang laporan terbit yang hash lamanya tidak dapat
  dicocokkan lagi, **hanya di MySQL sungguhan**. Di SQLite, PostgreSQL, dan
  MariaDB teks snapshot tidak pernah berubah, jadi hash yang tidak cocok di
  sana berarti isinya memang berubah dan tidak ditutupi. Isi snapshot tidak
  diubah. Tiap laporan yang disegel ulang tercatat di Log Aktivitas dengan
  tindakan "Segel ulang hash laporan energi". Pembuktian keutuhan laporan
  itu berlaku sejak tanggal penyegelan ulang, bukan tanggal terbit.
  Perubahan isi yang terjadi sebelum itu tidak dapat dibedakan dari
  penulisan ulang oleh MySQL, jadi tidak terdeteksi. Laporan baru dan
  laporan data contoh yang dimuat ulang disegel dengan benar sejak awal.
- Pusat Kendali › Diagnosa punya pemeriksaan baru **Segel laporan energi &
  GRK** (kelompok Keutuhan data). Hijau bila semua laporan terbit cocok;
  merah bila ada yang tidak cocok, dengan judul laporan dan langkahnya.
- Ekspor JSON dan XLSX laporan memuat metode hash, sehingga auditor dapat
  menghitung ulang dari berkas ekspor.

## Data contoh Energi & Karbon gagal dimuat di server

Tombol muat ulang di Admin › Sistem menjalankan puluhan modul dalam satu
transaksi: 13 sampai 17 detik di SQLite dan MariaDB, 20 sampai 29 detik di
MySQL 8 (diukur lokal), lebih lama di server bersama. Batas bawaan PHP-FPM
30 detik terlalu dekat. Sekarang:

- Tombol muat dan buang menaikkan batas waktu ke 115 detik (sesuai
  `fastcgi_read_timeout 120s`) dan melanjutkan walau tab ditutup. Batas yang
  sudah lebih longgar atau tanpa batas dibiarkan.
- Galat tidak lagi menampilkan SQL lengkap berikut isi kolom. Yang tampil:
  tahap (mis. "saat mengisi modul energi tata kelola"), nama tabel, kode, dan
  alasan dari mesin basis data. Rincian lengkap masuk
  `storage/logs/laravel.log`. Semua perubahan dibatalkan dan data sebelumnya
  tetap utuh.

Teks galat asli dari server tidak pernah sampai ke kami. Bila muat ulang
masih gagal sesudah deploy ini, kirim pesan yang tampil di layar; pesannya
kini cukup untuk menunjuk modul dan tabelnya.

## Pengingat tenggat yang terus muncul

Laporan sudah diperbarui dan disampaikan, tetapi pengingat tetap datang.
Dua sebabnya:

- Status kewajiban dibaca dari versi terbaru laporan. Revisi (`perlu_revisi`
  atau `diganti`) membuat bukti penyampaian pada versi lama tidak terhitung,
  jadi kewajiban kembali tampak terlambat. Kini bukti penyampaian pada versi
  mana pun menuntaskan kewajibannya. Kalender memberi keterangan bila versi
  terbaru belum disampaikan ulang.
- Kewajiban terlambat diingatkan setiap hari tanpa akhir. Kini H-60, H-30,
  H-7, H-1; sesudah tenggat H+1, tiap 7 hari sampai H+28, lalu tiap 30 hari.
  Surelnya menyebut apa yang belum ada (belum disusun, menunggu persetujuan,
  sudah terbit tetapi penyampaian belum dicatat).

## Sesudah deploy

1. Buka Pusat Kendali › Diagnosa: **Segel laporan energi & GRK** harus hijau.
   Atau buka salah satu laporan GRK atau ESDM yang terbit di Energi › Pusat
   Pelaporan (halaman cetaknya): penanda di samping SHA-256 harus **utuh**. Log Aktivitas memuat
   satu entri "Segel ulang hash laporan energi" untuk tiap laporan lama
   yang disegel ulang.
2. Bila Anda memuat ulang data contoh dari Admin › Sistem, laporan contoh
   (GRK_PU, ESDM_ME, OJK_LK) juga **utuh**.
3. Bila ada kewajiban yang masih diingatkan padahal laporannya sudah
   disampaikan, catat nomor dokumen dan versi laporannya: bukti
   penyampaiannya belum tercatat pada versi mana pun.

# Update 43 — MOHIS: tampilan baru, dasbor semua perusahaan, data contoh di perusahaan demo

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset dan isi data contoh MOHIS; tidak ada migrasi
```
Tidak ada migrasi atau setelan baru. Deploy kini menjalankan
`php artisan mohis:contoh` sesudah `anggota:selaraskan`.

## Kenapa MOHIS di server tampak kosong dan polos

1. **Belum ada data MOHIS.** Perusahaan contoh di server dipasang sebelum
   MOHIS ada (Update 41), dan data contohnya belum pernah dimuat ulang.
   Dasbor tanpa pekerja hanya berisi kartu "Belum ada pekerja".
2. **Administrator melihat semua perusahaan.** Tanpa perusahaan terpilih
   di menu kanan atas, dasbor menjumlahkan seluruh perusahaan dan labelnya
   tertulis "Tanpa perusahaan". Lokasi, jam, dan cuaca di sampul mengikuti
   perusahaan akun, bukan perusahaan yang dipilih, sehingga administrator
   yang akunnya tanpa perusahaan tidak pernah melihatnya, bahkan sesudah
   memilih perusahaan contoh.
3. **Tampilan baru belum terpasang.** Contoh pembandingnya diambil dari
   salinan lokal dengan data contoh terisi dan perusahaan contoh terpilih.

## Data contoh MOHIS di perusahaan demo

`php artisan mohis:contoh` mengisi 52 pekerja rekaan, MCU satu sampai tiga
kali per orang, pengukuran pajanan 24 bulan, dan lima kasus PAK ke setiap
perusahaan bertanda contoh yang belum berisi MOHIS. Yang tersentuh hanya
tabel MOHIS dan baris Rekam MCU serta register PAK yang dikirim MOHIS.
Data contoh modul lain, suntingan peragaan, dan perusahaan sungguhan tetap
utuh. Perusahaan yang sudah berisi dilewati, jadi aman diulang tiap deploy.

```bash
php artisan mohis:contoh                          # semua perusahaan contoh yang belum berisi MOHIS
php artisan mohis:contoh --perusahaan=3           # satu perusahaan contoh saja
php artisan mohis:contoh --perusahaan=3 --ulang   # muat ulang walau sudah berisi
```

Periode OHSEC Statistik yang sudah dikunci di perusahaan itu dilepas
selama tahap pertama lalu dipasang lagi, jadi hasilnya sama dengan
pemuatan penuh: keputusan yang ditandatangani sebelum kunci terkirim,
yang sesudahnya tertahan. Dari potret kunci keras hanya indikator
kesehatannya yang dihitung ulang. Gagalnya perintah ini tidak
menghentikan deploy.

Untuk peragaan seluruh modul dengan tanggal yang serempak, muat ulang data
contoh dari Admin › Sistem. Tombol itu membuang suntingan di semua modul
perusahaan contoh.

## Sesudah deploy

1. Buka MOHIS sebagai administrator. Kartu **Dasbor per perusahaan**
   menunjukkan perusahaan contoh yang kini berisi 52 pekerja.
2. Pilih perusahaan itu lewat kartunya atau menu kanan atas. Dasbornya
   terisi, dan sampulnya membawa lokasi, jam, serta cuaca situs itu.
3. Bila deploy mencetak "Data contoh MOHIS gagal dimuat", jalankan
   `php artisan mohis:contoh` dan baca pesannya.

## Dasbor semua perusahaan

- Administrator tanpa perusahaan terpilih melihat label **Semua
  perusahaan** dan kartu per perusahaan: jumlah pekerja aktif, tanggal MCU
  terakhir, dan penanda Contoh. Kartu memindahkan perusahaan yang dilihat,
  sama dengan menu kanan atas. Isinya hanya jumlah, tanpa nama pekerja,
  dan peran lain tidak menerimanya.
- Bila belum ada data MOHIS sama sekali, dasbor menampilkan tiga langkah
  dan tautan ke Admin › Sistem. Perusahaan contoh yang dipilih tetapi
  masih kosong mendapat petunjuk yang sama.
- Pilihan kosong di pemilih perusahaan halaman MOHIS tertulis "Semua
  perusahaan".
- Angka gabungan memakai setelan umum modul, sedangkan dasbor satu
  perusahaan memakai setelannya sendiri. Jumlah "segera jatuh tempo",
  misalnya, berbeda karena perusahaan contoh memakai pengingat 45 hari dan
  setelan umum 30 hari. Kartu gabungan menyebut hal ini.

## Sampul mengikuti perusahaan yang dipilih

Lokasi, jam, dan cuaca di sampul halaman awal setiap modul kini milik
perusahaan yang dipilih administrator di menu kanan atas. Sebelumnya
sampul memakai perusahaan akun administrator: akun tanpa perusahaan tidak
mendapat sampul bersitus, dan akun milik perusahaan lain melihat geo tag
perusahaannya sendiri di atas angka perusahaan pilihan. Sampul pengguna
biasa tidak berubah.

## Tampilan: warna membawa arti

Versi pertama update ini memberi kartu garis aksen, ubin ikon bergradasi,
dan cincin hias. Hasilnya terbaca seperti buatan mesin, jadi semuanya
dicabut. Yang berlaku sekarang, seluruhnya di `mohis.css`:

- **Latar halaman** MOHIS hanya motif kontur jenjang tambang terbuka.
  Tanpa cahaya warna dan tanpa gradasi.
- **Kartu dan ubin angka** berpermukaan putih polos dengan garis tipis.
  Tanpa garis aksen di tepi kotak, tanpa sapuan warna di kepala kartu,
  tanpa cincin hias, tanpa ubin ikon berwarna.
- **Warna hanya bila berarti.** Angka berwarna menurut artinya: merah
  untuk yang lewat tenggat atau ditolak, ambar untuk yang segera jatuh
  tempo, hijau untuk yang tepat waktu atau dapat diterapkan, ungu untuk
  yang terkunci, jingga untuk RAHMA High & Critical. Ubin yang tidak
  punya arti warna memakai warna tinta. Titik status dan grafik tetap
  berwarna.
- **Ikon** judul kartu, tautan cepat, dan kartu per perusahaan tampil
  tanpa ubin; ikonnya sendiri yang berwarna per tujuan: toska untuk
  Kohort, jingga untuk Antrean, biru untuk Input Pemeriksaan, dan
  seterusnya. Nomor langkah awal berupa angka polos, bukan lingkaran.
- **Kepala profil pekerja** berlatar abu kehijauan polos dengan kontur
  tipis. Tab aktif dan langkah PAK yang selesai memakai toska tua polos.
- Semua aturan punya pasangan mode gelap dan hanya berlaku di bawah kelas
  akar `mh-hal`, jadi aplikasi lain tidak berubah walaupun halaman MOHIS
  pernah dibuka dalam sesi yang sama.
- Berkas CSS ini hanya mengubah tampilan. Tidak ada migrasi, setelan, atau
  perubahan perilaku; deploy cukup membangun ulang aset.

Juga di update ini: `Prioritas::peringkat(null)` tidak lagi memakai null
sebagai kunci larik (usang di PHP 8.5; muncul saat memuat data contoh).

# Update 42 — PROPERTIA & Crocolie: iklan dan media (peta satelit KMZ, galeri foto, Studio Iklan LinkedIn)

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-42.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build
```
Satu migrasi baru, hanya MENAMBAH lima tabel: `propertia_peta`,
`propertia_foto`, `propertia_iklan`, `crocolie_foto`, `crocolie_iklan`.
Tidak ada tabel lama yang diubah, tidak ada penjadwal baru. Foto unggahan
tersimpan di disk tertutup (`storage/app/private/propertia/foto` dan
`.../crocolie/foto`) dan dibuka lewat `/berkas/ppf/{id}` dan `/berkas/crf/{id}`
dengan batas perusahaan — **ikutkan folder itu dalam cadangan**. Gambar data
contoh ada di `public/contoh/` (11 render PROPERTIA, 37 ilustrasi produk
Crocolie) dan ikut terdeploy bersama kode.

**Sesudah deploy, yang harus terlihat:** di PROPERTIA menu *Peta Satelit*,
*Peta Kavling*, *Studio Iklan*, *Konten Iklan*, *Galeri Kegiatan*, dan *Foto
Kegiatan*; di Crocolie *Galeri Produk*, *Foto Produk*, dan grup baru
*Promosi* (*Studio Iklan*, *Konten Iklan*). Di perusahaan contoh, muat ulang
data contoh: peta Green Hills berisi 42 poligon kavling di atas citra
satelit, galeri berisi 11 render, setiap barang Crocolie punya foto depan.

## PROPERTIA — Peta Satelit (`/propertia/peta-satelit`)
Batas kavling di atas citra satelit dan medan 3D, bergaya Google Earth:
terbang dari bola dunia ke kawasan, kavling berwarna status terkini,
marka **kode dan luas** di tiap kavling saat peta cukup dekat, jalan,
taman, fasum, gerbang, dan batas kawasan bergaris putus.
- **Unggah KMZ, KML, atau GeoJSON** (maks. 20 MB) dari Google Earth atau
  surveyor. Nama placemark = kode kavling; "A-01", "A01", dan "Kav A-1"
  dibaca sama. Fitur lain dikenali dari namanya (batas kawasan, jalan,
  taman, masjid/clubhouse, gerbang); kolom `kategori` di ExtendedData
  mengalahkan tebakan nama. Pilihan *Ganti peta lama proyek ini* hanya
  menghapus fitur proyek yang sama. Pembacanya milik MERANTI: KML ber-DOCTYPE
  ditolak, KMZ dibatasi ukurannya sesudah dibuka.
- **Luas dihitung dari poligonnya** (dikurangi lubang) lalu dibandingkan
  dengan luas tanah di data kavling; selisih di atas 3% ditandai di
  ringkasan, daftar, dan popup — angka yang berbeda di brosur, PPJB, dan
  sertifikat biasanya baru ketahuan saat AJB.
- **Ekspor KMZ untuk Google Earth**: poligon berwarna status, folder per
  kategori, dan placemark label "A-01 · 90 m²" (Google Earth tidak menulis
  nama poligon di peta). KMZ hasil ekspor dapat diunggah ulang — labelnya
  dilewati. Ekspor GeoJSON juga tersedia.
- Tanpa WebGL atau saat citra tidak termuat, halaman beralih ke **denah**
  (SVG, tanpa internet).
- Fitur peta dirapikan di modul *Peta Kavling* (nama, kategori, kaitan
  kavling); geometrinya tidak ada di formulir sehingga tidak pernah
  terhapus lewat Ubah.
- **Citra Esri di zoom tinggi.** Di banyak wilayah Esri belum punya citra
  zoom 19 dan menjawab dengan ubin abu "Map data not yet available". Peta
  PROPERTIA dan Studio Iklan menanyakan zoom terdalam yang benar-benar ada
  (`?blankTile=false`) lalu memperbesar ubin itu. *Peta MERANTI belum memakai
  pemeriksaan ini* — bila ubin abu muncul saat diperbesar di sana,
  terapkan hal yang sama atau turunkan `MERANTI_PETA_ZOOM_MAKS`.

## Galeri Kegiatan & Galeri Produk
- **PROPERTIA `/propertia/galeri`**: foto progres, serah terima kunci, open
  house, akad, fasilitas — dikelompokkan per bulan, unggah sampai 12 foto
  sekaligus. Setiap foto berjenis *Foto Lapangan* atau *Render / Ilustrasi*
  (iklan dari render otomatis bercatatan "Gambar ilustrasi") dan berizin
  publikasi *Boleh* atau *Internal*; foto Internal (mis. wajah customer
  tanpa izin tertulis) tidak ditawarkan di Studio Iklan.
- **Crocolie `/crocolie/galeri`**: foto per barang dan per sisi (Depan,
  Belakang, Detail, Label, Tekstur, Cacat, Dipakai). Galeri menandai barang
  tanpa foto Depan dan barang grade B/C tanpa foto cacat/tekstur. Foto sisi
  Depan yang diunggah kini memenuhi syarat tayang AC-08 (sebelumnya harus
  tautan `foto_depan`); foto Cacat/Tekstur/Detail memenuhi syarat grade B/C.
- Peramban memperkecil foto ke sisi terpanjang 2.400 px sebelum diunggah,
  sekaligus **membuang EXIF termasuk koordinat GPS**. Server menerima JPG,
  PNG, WebP sampai 10 MB; SVG ditolak.

## Studio Iklan (`/propertia/studio-iklan`, `/crocolie/studio-iklan`)
Kartu iklan siap LinkedIn yang digambar dari data, ditambah caption yang
dapat disunting.
- **Templat PROPERTIA**: *Unit Tersedia* (foto, spesifikasi, harga mulai,
  simulasi angsuran DP 10% · 20 tahun · bunga bank termurah, sisa unit, kode
  kavling yang masih tersedia), *Progres Pembangunan* (rata-rata progres
  rumah terjual, unit dibangun, siap huni, tahap yang sedang dikerjakan),
  *Site Plan* (denah atau citra satelit, diputar searah deret kavling,
  arah utara, skala, legenda status), *Momen Kegiatan* (kolase 1–3 foto).
- **Templat Crocolie**: *Barang Pilihan* (foto besar, grade, catatan cacat,
  harga coret, stiker "hanya 1 pcs"), *Drop Baru* (jam rilis, kolase barang
  drop, pita voucher opsional), *Koleksi* (4–6 barang dengan harga dan
  ukuran).
- Tiga format: potret 1080×1350, persegi 1080×1080, lanskap 1200×627; empat
  palet warna per aplikasi; judul dan kontak dapat diganti.
- **Caption** tiga nada (Profesional, Hangat, Singkat): kait berangka di
  baris pertama, penghitung 210 karakter ("…selengkapnya") dan 3.000
  karakter, tagar dari nama proyek/kota/merek.
- **Alur LinkedIn**: *Unduh PNG* atau *Salin gambar*, lalu *Buka LinkedIn
  dengan caption ini* — LinkedIn tidak menerima gambar lewat tautan, jadi
  gambarnya dilampirkan manual. *Simpan draf* mencatatnya di **Konten
  Iklan** (tanggal tayang, saluran, status, tayangan, klik, lead/pesanan,
  biaya; CTR dihitung sendiri).
- **Lisensi citra satelit.** Kartu Site Plan berlatar satelit mencetak
  atribusi Esri, tetapi pemakaian komersial basemap Esri gratis perlu
  dicek terhadap ketentuan penyedianya; untuk iklan berbayar, pakai latar
  *Denah* (bawaan) atau daftarkan penyedia berlisensi lewat `.env`
  (`MERANTI_PETA_SATELIT`, lihat config/meranti.php).

## Data contoh
- Poligon Green Hills diletakkan di **lahan yang sedang dimatangkan di
  Balikpapan Utara** hanya sebagai geometri contoh, bukan lokasi proyek
  sungguhan; ukuran kavlingnya mengikuti luas tanah data contoh, kecuali
  B-12 yang sengaja terukur 114 m² terhadap 108 m² supaya pemeriksaan
  selisih luas ikut tampil. Ganti dengan KMZ surveyor sebelum dipakai
  beriklan.
- Foto galeri PROPERTIA adalah render arsitektur dari materi PROPERTIA,
  bertanda *Render / Ilustrasi*; foto lapangan menunggu unggahan sendiri.
  Foto produk Crocolie adalah ilustrasi vektor aplikasi Crocolie.

## Mesin katalog
Dua kunci baru untuk modul berkatalog: kolom `sembunyi` (diisi aplikasi —
jalur berkas, GeoJSON — tidak tampil, tidak divalidasi, tidak ikut
CSV) dan modul `tambahDi` (tombol Tambah menjadi tautan ke halaman
unggahnya; tambah lewat formulir biasa ditolak).

# Update 41 — Aplikasi baru: MOHIS · Kesehatan Kerja Tambang

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-41.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build; pembelian:katalog & anggota:paket ikut dijalankan
```
Satu migrasi baru, hanya MENAMBAH: 11 tabel `mohis_*`, kolom
`users.mohis_role`, dan kolom `stat_pak.asal_ref` (penanda baris PAK yang
dikirim MOHIS). Tidak ada tabel lama yang diubah isinya. deploy.sh sudah
menjalankan `pembelian:katalog` (menambah APP-MOHIS, Rp0, tidak aktif) dan
`anggota:paket` (kunci hak `modul.mohis`, masuk **Paket Safety Operations**
bersama Investigasi, OHSEC Statistik, Izin Kerja, Scaffolding, dan Lifting).
Tidak ada penjadwal baru.

**Jangan mengganti `APP_KEY` sesudah MOHIS dipakai.** Catatan klinis keputusan
kelayakan serta diagnosis dan isian langkah PAK disimpan terenkripsi dengan
kunci itu; kunci baru membuat isinya tidak terbaca lagi. Cadangan basis data
hanya berguna bersama `APP_KEY`-nya.

**Surel memakai setelan `MAIL_*` yang sudah ada.** Tugas tindak lanjut yang
lahir atau naik ke *Review klinis segera* mengirim surel ke pengguna berperan
MOHIS **dokter** yang aktif dan beremail di perusahaan itu. Isinya hanya kode
pekerja, prioritas, tenggat (jam WITA), dan tautan antrean — tanpa nama,
diagnosis, atau angka laboratorium. Tidak diantrekan; bila surel gagal,
tugasnya tetap tersimpan dan kegagalannya dicatat di log (`Pemberitahuan MOHIS
gagal terkirim`).

**Peran.** Atur di Admin → Pengguna (isian *Peran MOHIS*) atau dari modul,
`/mohis/pengguna`: dokter, paramedis, HSE, HR, manajemen, pengelola modul.
Hak melekat pada peran. Peran dokter dan paramedis hanya dapat diberikan dan
dicabut administrator; tak seorang pun mengubah perannya sendiri. Pengguna
tanpa peran MOHIS tidak melihat apa pun di modul ini.

**Sesudah deploy, yang harus terlihat:** modul *MOHIS · Kesehatan Kerja
Tambang* (`/mohis`, pilar Safety, di sebelah OHSEC Statistik). Di perusahaan
contoh, **muat ulang data contoh** mengisinya: 52 pekerja rekaan di enam
departemen, satu sampai tiga MCU per orang, pengukuran pajanan 24 bulan, lima
kasus PAK di berbagai langkah, dan impor CSV kontraktor. Seluruh nama rekaan.
- **Dasbor** — empat angka utama, matriks RAHMA 3×3 (klik sel untuk membuka
  pekerjanya), pergeseran kategori antar-pemeriksaan, tren per kuartal,
  sebaran kelayakan, peta panas prevalensi per departemen, peta KDIGO, dan
  angka OHSEC Statistik bulan berjalan yang diisi MOHIS.
- **Dasbor utama EQOHSEE** mendapat ubin *Kelayakan Kerja Kedaluwarsa*
  (keputusan aktif yang masa berlakunya lewat, khusus pekerja aktif). Hanya
  status kelayakan, tanpa diagnosis atau skor, sehingga boleh dilihat semua
  peran MOHIS termasuk HR.
- **Kohort, Profil pekerja, Input pemeriksaan, Impor MCU** — nilai mentah
  disimpan apa adanya di samping nilai baku (mmol/L, µmol/L, mmol/mol
  dibakukan; satuan tak dikenal ditolak). Koreksi menyimpan nilai lama
  beserta alasannya, lalu skor dihitung ulang. Impor selalu lewat pratinjau;
  berkas yang sama tidak dapat diterapkan dua kali.
- **Mesin skor** — 12 skor aktif: RAHMA (JCS × sindrom metabolik), JCS,
  sindrom metabolik IDF/ATP III Asia, IMT Asia-Pasifik, rasio lingkar
  perut-tinggi, FIB-4, eGFR CKD-EPI 2021, peta KDIGO, STS audiometri
  (OSHA/NIOSH, notch 4 kHz), spirometri (z-score GLI dari alat, ditafsir
  menurut ATS/ERS 2022), STOP-BANG, dan ESS. Data
  kurang atau di luar rentang studi tidak ditebak — ditandai *tidak dihitung*.
- **Antrean tindak lanjut** ber-SLA (segera 48 jam, tinggi 7 hari, perlu
  ditinjau 30 hari — dapat diperketat). Review tinggi dan segera hanya dapat
  ditutup dokter. Tenggat tidak pernah dimundurkan.
- **Kelayakan kerja** — Fit / Fit dengan pembatasan / Unfit sementara / Unfit
  hanya lahir dari tanda tangan dokter; amandemen menambah versi. HR melihat
  status dan pembatasan, tidak melihat catatan klinis.
- **Diagnosis PAK** tujuh langkah, nomor `PAK-TTTT-NNN`, ICD-10 dibakukan.
  Kecukupan pajanan "tidak" menghentikan penetapan.
- **Surveilans pajanan** — matriks SEG × agen dalam % NAB, tren bulanan, dan
  tiga program (konservasi pendengaran, pernapasan, kelelahan) dengan
  cakupan per SEG. Tren tiap bulan memakai hasil ukur terakhir tiap SEG yang
  masih berlaku (12 bulan), jadi jadwal ukur bergilir tidak membuat garis
  naik-turun; pilihannya *SEG terburuk* atau *Rata-rata SEG*. Bila satu nilai
  melewati 300 % NAB (bising Crusher dapat mencapai ±900 %), sumbu beralih ke
  skala log (tiap garis bantu ×2) dan lencana *Skala log* muncul.
- **Kalkulator skor** — mesin yang sama dengan rekam klinis, tanpa menyimpan
  apa pun.
- **Pengaturan modul** — 9 butir dapat diatur (yang klinis oleh dokter, yang
  operasional oleh pengelola, masing-masing dalam batas aman) dan 19 butir
  terkunci beserta alasannya; matriks peran × hak; registri skor.
- **Jejak audit** berantai hash: suntingan langsung di basis data
  terdeteksi dan barisnya ditunjuk. Setiap akses yang ditolak ikut tercatat.

**Terhubung ke OHSEC Statistik.** Keputusan kelayakan yang ditandatangani
mengisi Rekam MCU (Rasio Kelayakan Kerja); PAK yang ditetapkan mengisi
register PAK (FR PAK). Periode yang dikunci keras menahan pengiriman; dikunci
lunak juga menahan, sampai HSE pemegang hak verifikasi OHSEC Statistik
mengirimnya ulang dari Kelayakan Kerja.

**Privasi agregat.** Kelompok berisi kurang dari 5 orang (ambang dapat
dinaikkan sampai 20, tidak dapat diturunkan) disamarkan di seluruh dasbor
bagi peran non-klinis, termasuk sel kedua yang dapat dihitung dari totalnya.
Dasbor manajemen tidak memuat nama pekerja.

Uji cepat: masuk sebagai pengguna berperan dokter, buka `/mohis/kalkulator` →
*Isi kasus contoh* → *Hitung skor*: RAHMA **Critical** (3×3), prioritas *Review
klinis segera*. Lalu buka `/mohis/jejak`: kartu *Integritas rantai* — server
memeriksa ulang rantainya setiap kali halaman dibuka — menyatakan utuh.

**Perapian terakhir sebelum merge.** Hasil ukur di *Pengukuran Pajanan*
menerima tiga desimal sesuai kolomnya (silika 0,021 mg/m³ tidak lagi
tertolak isian) dan tampil dengan desimal seperlunya: 87,6 dBA, 0,021 mg/m³,
NAB 85. Persen NAB yang sangat kecil tertulis *< 1%*, bukan *0%*. Observasi
di profil pekerja mengikuti urutan katalog observasi, bukan urutan kode.
Kolom tenggat di Antrean Tindak Lanjut sejajar antarbaris, judul kolom
matriks SEG × agen boleh terlipat, dan siluet di panel dasbor MOHIS dibuat
rendah sehingga tidak lagi berada di belakang angka ubin.

Juga di update ini: `tools/periksa-tampilan.mjs` menunggu sampai alamat
meninggalkan `/login` sebelum membuka halaman pertama — jawaban
`Inertia::location` dari login membuat kunjungan pertama dibatalkan peramban
(`net::ERR_ABORTED`) pada sebagian lebar layar. Masuk dengan Google/Microsoft:
pembaca kode galat penyedia kini sah untuk Guzzle 7 maupun 8, sehingga
pembaruan composer tidak diam-diam menghilangkan pesan galatnya.

# Update 40 — Hazard: grafik lebih hidup, tombol seragam, tabel Monitor pas di setiap layar

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; TIDAK ada migrasi baru
```
Tanpa migrasi, tanpa penjadwal, tanpa setelan baru. Update 38, 39, dan 40
cukup dipasang dengan satu kali deploy.

**Sesudah deploy, yang harus terlihat** (menu Hazard Report):
- **Grafik**: Analitik → *Tren Jenis Temuan 6 Bulan* dan Evaluasi → *Arus
  Temuan 12 Bulan* memakai kolom bertumpuk/berkelompok dengan garis "sisa
  terbuka"; bulan berjalan diberi arsir. Arahkan kursor ke satu bulan:
  muncul rincian per jenis beserta jumlahnya.
- **Cincin Indeks Kinerja** bergradasi dengan penanda ambang 50/70/90;
  batang *Umur Temuan yang Masih Terbuka* bertumpuk per tingkat risiko dengan
  angka di dalamnya. Donat Status, Risiko, Saluran, dan Hirarki tumbuh saat
  tampil; menyorot satu potongan menukar angka di tengahnya.
- **Warna risiko satu sumber**: Tinggi merah, Sedang kuning-oranye, Rendah
  hijau — sama di Analitik, pil Monitor, dan Evaluasi.
- **Tombol**: seluruh tombol modul Hazard (Monitor, Rincian, Buat, Berulang,
  Pengingat, dialog Tutup) dan bilah tombol 27 halaman cetak memakai ukuran
  yang sama — 40 px biasa, 34 px kecil, 30 px mini — dengan ikon dan jarak
  seragam.
- **Monitor, kolom Aksi**: Detail, Proses, dan Tutup sama lebar dan rata
  dalam satu lajur; di tampilan kartu (ponsel/tablet tegak) ketiganya sebaris.
- **Monitor, tabel**: lebar ≤ 1152 px (72rem) tampil sebagai kartu;
  1153–1439 px tabel rapat; ≥ 1440 px tabel penuh. Laptop 1366 px dan tablet
  mendatar kini mendapat tabel, bukan kartu. Uraian bahaya yang pendek tidak
  lagi melebarkan kolom pertama.

Uji cepat: buka `/hazard` di lebar 1194, 1366, dan 1440 px — tabel tidak
berubah menjadi kartu dan tidak bergulir ke samping; tombol aksi sama lebar.

# Update 39 — Evaluasi Temuan: evaluasi data yang komprehensif

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; TIDAK ada migrasi baru
```
Tanpa migrasi, tanpa penjadwal, tanpa setelan baru. Dipasang bersama Update 38
(cukup satu kali deploy untuk keduanya).

**Sesudah deploy, yang harus terlihat** (Hazard Report → *Evaluasi Temuan*,
`/hazard/evaluasi`). Halaman ini tidak lagi sekadar menghitung "berapa dan di
mana" — ia menilai apakah bahaya yang ditemukan **benar-benar dikendalikan**:
- **Saringan periode**: 12/6/3 bulan terakhir, tahun berjalan, seluruh data,
  atau satu bulan — selalu **dibandingkan dengan periode sebelumnya** yang sama
  panjang. Tautan lama `?bulan=YYYY-MM` tetap berlaku. Saringan perusahaan
  terlapor kini ikut menyaring tren 12 bulan (sebelumnya tidak).
- **Indeks Kinerja Pengendalian Bahaya** (0–100, grade A/B/C/D) dari enam
  komponen berbobot: penyelesaian temuan jatuh tempo 25, ketepatan tenggat 25,
  risiko tinggi tuntas ≤ 1 × 24 jam 15, pengendalian kuat (eliminasi/
  substitusi/rekayasa) 15, penutupan berbukti foto 10, kelengkapan data 10.
  Komponen tanpa data tidak dinilai nol — dikeluarkan dan bobotnya dibagi
  ulang. Rinciannya selalu ditampilkan.
- **Kesimpulan & Rekomendasi otomatis**, berurut dari yang mendesak: lewat
  tenggat (terlama disebut), AAA tidak tuntas 1 × 24 jam, ketepatan dan
  penyelesaian rendah, risiko tinggi yang hanya administratif/APD, temuan
  kambuh, temuan inspeksi tinggi yang belum dinaikkan, kepatuhan inspeksi,
  kelengkapan data, penutupan tanpa foto, perubahan terhadap periode lalu,
  lokasi paling berisiko, dan penyebab Pareto teratas.
- **Delapan indikator** dengan panah perubahan (jumlah temuan sengaja netral —
  naiknya laporan bisa berarti budaya melapor membaik).
- **Tindak lanjut & tenggat**: arus 12 bulan (masuk, ditutup, temuan inspeksi,
  dan **sisa terbuka** di akhir tiap bulan), kinerja per tingkat risiko
  AAA/AA/A (tepat tenggat, rerata & median hari), umur temuan terbuka, dan
  daftar prioritas yang harus dikejar.
- **Pola temuan**: matriks kategori × risiko, Pareto penyebab TA/KTA dengan
  batas 80%, lokasi paling berbobot risiko (hazard + inspeksi).
- **Rapor perusahaan terlapor** berperingkat, **partisipasi** (saluran,
  departemen, golongan), **peta waktu** hari × blok jam, **hirarki
  pengendalian**, **kelengkapan data** per isian, **inspeksi** (kepatuhan tanpa
  N/A, per jenis, parameter tersering), dan ringkasan **temuan berulang**.
- **Cetak laporan evaluasi** (`/hazard/evaluasi/cetak`) — lembar A4 berkop
  *LAPORAN EVALUASI TEMUAN BAHAYA DAN INSPEKSI*, kode OHSE-IV.033 (slot
  laporan urut 14), dengan kolom tanda tangan; datanya sama persis dengan layar.

Cara menghitung yang perlu diketahui pembaca: tenggat dibandingkan sebagai
**tanggal WITA** (ditutup 23.30 WITA pada hari tenggatnya = tepat). Laporan
terbuka yang tenggatnya belum tiba **tidak** dihitung terlambat maupun belum
selesai. Laporan Closed lama tanpa waktu tutup dianggap selesai pada tanggal
temuannya untuk perhitungan sisa terbuka.

Rute baru: `hazard.evaluasi.cetak`.

# Update 38 — Hazard Report v3.0: isian, alur penutupan, dan analitik

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; TIDAK ada migrasi baru
```
Tanpa migrasi dan tanpa penjadwal baru: seluruh kolom yang dipakai sudah ada
di `hazard_reports`. Laporan lama tetap terbaca apa adanya — aturan wajib
hanya berlaku untuk laporan baru, dan laporan lama yang belum bertenggat
tidak diisi ulang.

**Surel risiko tinggi memakai setelan `MAIL_*` yang sudah ada.** Laporan
berisiko **Tinggi** — dari formulir, temuan inspeksi yang dinaikkan, atau Mode
Lapangan — mengirim surel *HAZARD RISIKO TINGGI - &lt;ID&gt;* ke petugas OHSE
(`ohse_role = ohse`) dan administrator yang aktif dan beremail di perusahaan
terlapor serta perusahaan pelapor, bukan ke pelapornya sendiri. Tidak
diantrekan. Bila surel belum disetel atau servernya mati, laporannya **tetap
tersimpan**; kegagalannya dicatat di log (`Peringatan risiko tinggi gagal
terkirim`).

**Sesudah deploy, yang harus terlihat** (menu Hazard Report):
- **Buat Laporan Bahaya** — empat bagian bernomor (Pelapor · Temuan ·
  Penyebab · Tindak lanjut) dengan penunjuk langkah. Isian wajib seperti
  formulir v3.0: Nama, Employee ID/NRP, Perusahaan pelapor, Departemen,
  Jabatan, Ditujukan kepada, Tanggal, Jam, Lokasi, Kategori, Tingkat risiko,
  Deskripsi, Hirarki pengendalian, Rekomendasi perbaikan. Tingkat risiko
  **tidak lagi terisi "Sedang"** — harus dipilih (kartu AAA/AA/A). Lokasi
  berkelompok (Mining Area, Coal Processing, Infrastruktur, Fasilitas) plus
  "Pernah dilaporkan" dari data sendiri; "Lainnya" wajib disebutkan.
- **Kategori mengunci daftar penyebab**: Unsafe Action → hanya tindakan,
  Unsafe Condition → hanya kondisi, gabungan → keduanya, Near Miss / Bahaya
  Lingkungan → tidak ada. Centang yang tidak sesuai dibuang di server juga.
- **Tenggat otomatis dari tanggal temuan**: Tinggi = AAA 1 × 24 jam, Sedang =
  AA 3 × 24 jam, Rendah = A 7 × 24 jam — formulir dan temuan inspeksi yang
  dinaikkan (Mode Lapangan sudah). Batas akhir yang diisi manual tidak
  ditimpa.
- **Menutup selalu menuntut foto tindak lanjut** — saat melapor langsung
  berstatus Closed, dari halaman rincian, maupun dari aksi cepat monitor. Foto
  yang sudah dilampirkan sebelumnya cukup. Dibuka kembali → jejak penutupan
  (ditutup oleh/pada) dihapus.
- **Monitor**: kartu *Lewat tenggat* dan *Perusahaan*; tiap baris berlabel
  AAA/AA/A beserta tenggatnya; aksi cepat ▶ Proses dan ✓ Tutup (dialog foto +
  catatan, tanpa pindah halaman). Cari juga mencocokkan departemen.
- **Rincian laporan**: *Salin teks WA*, *Kirim ke WhatsApp* (format kartu
  v3.0, berikut tautan laporannya) dan *Cetak / PDF* — lembar satu laporan
  lengkap dengan foto temuan dan foto tindak lanjut, kode dokumen
  OHSE-IV.032 (`/hazard/{id}/cetak`).
- **Analitik & KPI**: saringan perusahaan terlapor dan perusahaan pelapor
  (selain bulan; CSV ikut tersaring), panel *Tren Jenis Temuan 6 Bulan*, panel
  *Temuan Berulang* (12 bulan: rate, jumlah pola, arah bulan ini, enam
  teratas, rekomendasi), *Reminder KPI* siap tempel ke grup WA (✅ ≥ 100%,
  ⚠️ ≥ 60%, ❌ < 60%), dan **Statistik lengkap (.xlsx)** 14 lembar
  (`/hazard/analitik/statistik`). Teks isian di xlsx ditulis sebagai teks,
  sehingga deskripsi berawalan `=` tidak menjadi rumus.

Rute baru: `hazard.cetak` dan `hazard.analitik.xlsx`. Yang sengaja **tidak**
dibawa dari aplikasi Apps Script: halaman login/OTP dan akun bawaannya
(EQOHSEE memakai akun dan perannya sendiri), serta nama perusahaan yang
tertanam di teks pengingat — di sini diambil dari saringan atau perusahaan
pengguna.

# Update 37 — Aplikasi baru: OHSEC Statistik · Keselamatan & Kesehatan Pertambangan

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-37.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build; pembelian:katalog & anggota:paket ikut dijalankan
php artisan statistik:pantau --pratinjau   # lihat dulu tenggat yang akan diingatkan, tanpa mengirim
```
Satu migrasi baru, hanya MENAMBAH: 19 tabel `stat_*` dan kolom
`users.statistik_role`. Tidak ada tabel lama yang diubah. deploy.sh sudah
menjalankan `pembelian:katalog` (menambah APP-STATISTIK, Rp0, tidak aktif)
dan `anggota:paket` (kunci hak `modul.statistik`).

**Penjadwal baru:** `statistik:pantau` tiap 15 menit — cron `schedule:run`
yang sudah ada cukup. Ia mengirim email eskalasi SLA sekali per tahap
(dicatat di `stat_peringatan`), dan HANYA untuk perusahaan non-contoh yang
memakai modul ini: punya pengguna berperan OHSEC Statistik, setelan, atau
jam kerja harian. Perusahaan yang tidak memakainya tidak menerima apa pun.
Penerima peran `ktt` ikut mencakup KTT pada peran LMS.

**Sesudah deploy, yang harus terlihat:** modul *OHSEC Statistik* (`/statistik`,
pilar Safety, di bawah Investigasi). Di perusahaan contoh, **muat ulang data
contoh** mengisinya: jam kerja harian dua bulan ke belakang (IUP + tiga
kontraktor rekaan, satu sering terlambat dan bolong melapor), lapisan
statistik insiden contoh Investigasi plus satu kecelakaan berat yang hari
hilangnya terbelah dua bulan, absensi sakit dan spell (termasuk satu yang
ditautkan dokter), PAK, KAPTK, MCU dan kompetensi 18 pekerja, periode dua bulan
lalu dikunci keras dan disahkan, bulan lalu dikunci lunak, dan satu berita
acara revisi menunggu KTT. Seluruh nama di data contoh rekaan.

**Dijual di paket mana (Cloud).** Masuk **Paket Safety Operations** bersama
Investigasi, Izin Kerja, Scaffolding, dan Lifting; terbuka penuh di VVIP.

## Isi modul (PRD/FSD MineSafe360)
Insiden, lima kriteria kecelakaan tambang, SCAT/ICAM, dan CAPA **tetap di
modul Investigasi** — Statistik membacanya, tidak menginput ulang.
- **Dashboard**: FR/SR bulan berjalan dan YTD terhadap target RKAB, hari &
  jam kerja aman, piramida insiden, Pareto akar masalah, CAPA, ringkasan SLA,
  rapor IUJP, angka per perusahaan dan per area.
- **Jam Kerja Harian**: satu baris per (tanggal, perusahaan, area, golongan,
  shift); jam = hadir × durasi shift + lembur − izin. Alur draf → diajukan →
  diverifikasi HSE → disetujui KTT; hanya yang **disetujui** menjadi pembagi
  FR/SR. Pagar kelelahan: rata-rata > 14 jam per orang per shift ditolak tanpa
  alasan darurat, akumulasi 7 hari > 60 jam per orang ditandai (dihitung per
  hari lintas shift lalu dijumlah; keduanya dapat disetel).
  Impor/unduh CSV, kalender kelengkapan, tolak dan buka kembali beralasan.
- **Kecelakaan & Hari Hilang**: keparahan per korban (Mati; Berat bila ≥ 21
  hari, cacat tetap, atau satu dari empat kondisi medis; Ringan; FA/MTI bukan
  kasus). Hari hilang dibukukan per bulan kalender (**carry-over**: kejadian 25
  Maret, kembali 10 April = 6 hari Maret + 9 hari April). Kematian dibebani
  6.000 hari, cacat tetap menurut tabel Lampiran III (maks. 6.000), pada bulan
  kejadian. Kategori piramida diverifikasi HSE; HIPO, biaya, koordinat.
  HSE/KTT **mencatat waktu pemberitahuan ke KaIT** (Form III-i / X-i, jam
  tambang) dari kolom "Lapor KaIT" — ini yang menutup tenggat 2 × 24 jam dan
  mengisi formulir MINERS; dapat dikosongkan bila salah catat (masuk jejak).
- **Akar Masalah & CAPA**: Pareto SCAT/ICAM dari Investigasi; CAPA terbuka,
  terlambat, kritis lewat > 7 hari.
- **Kesehatan**: absensi sakit menjadi **spell** — yang bersambung menyatu
  otomatis, yang terputus terpisah, dokter dapat menautkan ke spell ≤ 30 hari
  sebelumnya dengan alasan (tercatat di jejak); absensi pemulihan kecelakaan
  tidak masuk. PAK, KAPTK (target < 6 jam, maks. 24 jam), dan enam indikator
  Kepdirjen 185/2019 (Rasio Kelayakan, CMR, MFR, SSR, ASR, FR PAK).
  **Diagnosis disimpan terenkripsi** dan hanya terbaca peran dokter/KTT.
  MCU dan kompetensi dapat disalin dari modul Miners (aman diulang).
- **Command Center SLA**: lapor KaIT 2 × 24 jam sejak waktu kejadian, KAPTK, jam kerja H+1 pukul
  09.00, laporan bulanan H+5, triwulanan H+30, masa berlaku MCU/kompetensi/
  izin (H-60, H-30, H-14, H-0), dan CAPA — urut dari yang paling mendesak.
- **Rapor IUJP**: skor 0–100 = 25% jam kerja tepat waktu + 30% CAPA tepat
  waktu + 25% MCU & kompetensi sah + 20% program KP. Hijau ≥ 90, kuning
  75–89,9, merah < 75 — atau merah bila ada CAPA kritis lewat > 7 hari.
- **Periode & Laporan MINERS**: kunci lunak (HSE, rekonsiliasi) dan kunci
  keras (KTT) yang membekukan angka sebagai potret; membukanya lewat berita
  acara revisi yang diputus KTT. Pengesahan laporan bulanan sekaligus
  mengunci keras; nomor bukti lapor menutup SLA-nya. Unduh bundel MINERS
  (.xlsx) per bulan.
- **Data master**: Perusahaan IUP & IUJP, Area Kerja, Target RKAB, Program
  Leading, Rekam MCU, Kompetensi & Lisensi. **Jejak audit** append-only.
- **Lingkup**: akun IUP melihat dirinya dan akun IUJP anaknya; akun IUJP
  hanya dirinya.

Peran (`users.statistik_role`, diatur di **Pengguna & Peran** aplikasinya atau
form admin pengguna): **KTT/PJO** (setujui jam kerja, kunci keras, sahkan,
putus berita acara, data medis), **HSE** (verifikasi, kunci lunak, data
master, nomor bukti), **Dokter** (data medis, PAK, gabung/pisah spell),
**Admin site** (input harian), **Pemantau** (lihat saja). Tanpa peran: lihat
dan input draf.

# Update 36 — Aplikasi baru: PROPERTIA · Developer Perumahan dan Crocolie Garage · Toko Thrift

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-36.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build; pembelian:katalog & anggota:paket ikut dijalankan
```
deploy.sh sudah menjalankan `pembelian:katalog` (menambah APP-PROPERTIA dan
APP-CROCOLIE, Rp0, tidak aktif — atur harganya di Pembelian bila hendak
dijual di server dedicated) dan `anggota:paket` (menerbitkan kunci hak
`modul.propertia` dan `modul.crocolie` di Cloud).
Dua migrasi baru, hanya MENAMBAH: 23 tabel `propertia_*`, 8 tabel
`crocolie_*`, serta kolom `users.propertia_role` dan `users.crocolie_role`.
Tidak ada tabel lama yang diubah, tidak ada penjadwal baru. Log aktivitas
keduanya memakai tabel `activity_log` yang sudah ada (module `propertia` /
`crocolie`).

**Sesudah deploy, yang harus terlihat:** dua modul baru di pemilih modul
bilah samping — *PROPERTIA · Developer Perumahan* (`/propertia`) dan
*Crocolie Garage · Toko Thrift* (`/crocolie`) — masing-masing berdasbor
sendiri. Di perusahaan contoh, tombol **muat ulang data contoh** mengisi
keduanya: kawasan Green Hills Residence 42 kavling, dan toko berisi 37
barang, 3 drop, 14 pesanan.

**Dijual di paket mana (Cloud).** Keduanya modul di luar paket tarif tetap:
terbuka untuk **VVIP** (dan selalu untuk administrator), terkunci untuk
Bronze–Diamond dengan layar Terkunci yang menawarkan VVIP. Harga paket
tambahannya belum diputuskan — bila hendak dijual sebagai add-on Gold/Diamond,
tetapkan harganya dulu, lalu daftarkan di `Katalog::PAKET_TAMBAHAN`. Di server
dedicated keduanya mengikuti lisensi seperti modul lain.

## Mesin bersama untuk aplikasi berkatalog
Kedua aplikasi memakai satu mesin: `App\Support\Aplikasi\Katalog` (daftar
modul dan kolomnya), `App\Http\Controllers\Aplikasi\KatalogController`
(daftar, tambah/ubah/hapus, CSV, log, peran), dan halaman Vue
`Aplikasi/Modul`, `Aplikasi/Log`, `Aplikasi/Pengguna`. Setiap modul punya
tabelnya sendiri dengan `company_id`; kolom ditulis sekali di katalog
aplikasinya. Daftar: cari, saring, urut kolom, total, CSV (sel yang diawali
`= + - @` dinetralkan supaya tidak menjadi rumus), cetak. MERANTI tetap
memakai mesinnya sendiri dan tidak berubah.

Peran tiap aplikasi diatur di halaman **Pengguna & Peran** aplikasinya
(pengelola/pemilik) atau form admin pengguna; tanpa peran = lihat dan
tambah data. Hak per peran ditulis di `HAK_PERAN` katalognya.

## PROPERTIA (`/propertia`, pilar Engineering)
Property Management System developer perumahan — aplikasi Laravel/Blade
PROPERTIA dipindahkan ke EQOHSEE.
- **Dashboard**: kavling tersedia & nilai stok, penjualan, pembayaran
  diterima & tagihan lewat jatuh tempo, progres pembangunan; status kavling,
  penjualan per bulan, funnel lead, sumber lead, KPR per status, kinerja
  campaign (biaya per lead), dan **pengingat terpusat** (tagihan lewat atau
  dekat jatuh tempo, booking hampir habis, tindak lanjut lead, tenggat legal,
  kasbon menunggu).
- **Site Plan**: kavling per blok berwarna status (Tersedia, Booking, SP3K,
  Terjual, Siap Huni, Hold), bilah progres, panel rincian unit.
- **Properti**: Proyek, Tipe Rumah, Kavling. **Penjualan**: Pipeline
  (Kanban sembilan tahap, tombol WhatsApp dari Template WhatsApp), Leads,
  Customer, Booking, Penjualan, Simulasi KPR (anuitas; penghasilan minimal
  = 3 × angsuran). **Legal & KPR**: KPR & SP3K, Tahapan Legal (PPJB → Akad →
  AJB → BPHTB → SHM → Balik Nama), Kelengkapan Berkas, Notaris, Bank.
  **Keuangan**: Pembayaran, Biaya Pembangunan. **Konstruksi**: Progres &
  Biaya per Unit, Progres Tahapan, Material Masuk/Terpakai, Master Material,
  Supplier, Tukang, Kasbon. **Marketing**: Campaign, Template WhatsApp.
- **Alur yang dijaga server**: booking hanya untuk kavling Tersedia dan
  menguncinya; penjualan menuntaskan booking; SP3K terbit menandai kavling
  SP3K; akad menjadikannya Terjual; progres = bobot tahap terakhir yang
  selesai, dan unit terjual 100% menjadi Siap Huni; batal/kedaluwarsa
  melepas kavling (kavling Hold tidak ikut dilepas); kasbon baru selalu
  Diajukan dan disetujui staf; angsuran KPR dan total penjualan dihitung
  server.
- **Berkas pribadi nasabah tidak diunggah ke EQOHSEE.** Kelengkapan Berkas
  menyimpan status dan tautan ke folder privat perusahaan (Drive,
  SharePoint), bukan berkas KTP/KK-nya.
- Peran: Pengelola, Staf, Lapangan, Pemantau.

## Crocolie Garage (`/crocolie`, pilar Quality)
Sisi kerja panel admin toko thrift Crocolie (Next.js). Etalase toko,
keranjang, dan pembayaran daring pembeli tetap di aplikasi Crocolie.
- **Dashboard**: perlu dikemas, omzet bulan ini & 30 hari, barang tayang &
  nilai stok, komplain terbuka; omzet 14 hari, pesanan per status, drop dengan
  **sell-through 72 jam**, stok tayang per grade, stok mengendap > 30 hari,
  merek terlaris.
- **Antrean Pesanan**: Menunggu Bayar → Dibayar → Dikemas → Dikirim (wajib
  resi) → Diterima → Selesai, satu langkah per tombol; **label kirim A6 +
  slip packing** siap cetak.
- **Barang** (satu SKU satu barang), Drop, Sumber Barang, Kategori, Pesanan,
  Komplain, Voucher, Pelanggan.
- **Aturan yang dijaga server**: barang baru dapat Tersedia bila grade,
  ukuran label & cm, dan foto depan lengkap; grade C wajib catatan cacat,
  grade B/C wajib foto cacat (AC-08). Satu SKU tidak dapat masuk dua pesanan
  berjalan; pesanan menahan barangnya (Dipesan → Terjual) dan batal/refund
  melepasnya — kembali Tersedia bila belum dikirim, masuk Arsip bila retur.
  Barang drop tidak dapat dipesan sebelum jam rilis (AC-05). Komplain hanya
  untuk pesanan diterima, paling lambat 2×24 jam, satu terbuka per pesanan;
  refund disetujui menandai pesanannya Refund (AC-07). Voucher: nominal atau
  persen (dibatasi diskon maksimal), minimal belanja, kuota, batas per
  pelanggan, masa berlaku. Pelanggan diblokir tidak dapat dipesankan.
- Peran: Pemilik (voucher, kategori, peran, log), Admin, Tim kemas (hanya
  memajukan antrean), Pemantau.

# Update 35 — Uji coba Silver 7 hari sampai BA Tahap I, QRIS otomatis + simulasi pembayaran, landing page berlogo baru, pratinjau iklan

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # satu migrasi data: uji coba Gold yang berjalan menjadi Silver
```

**Sesudah deploy, yang harus terlihat berubah:**

1. **Halaman depan** — tangkapan aplikasi (laptop & ponsel) berlogo baru. Alamat gambarnya
   kini bertanda versi (`?v=…`), jadi peramban langsung mengambil yang baru, tanpa hapus cache.
2. **Uji coba** — workspace baru: chip "Uji coba Silver · 7 hari". Workspace yang sedang
   uji coba Gold ikut menjadi **uji coba Silver** (sisa paling lama 7 hari sejak deploy).
3. **Iklan** — masuk sebagai akun **Bronze** (bukan admin, bukan uji coba, bukan berbayar),
   buka Dashboard: ada kotak "Iklan" di bawah. Bila Google belum mengisinya, kotak itu
   berisi promosi "Iklan · EQOHSEE" (ajakan uji coba/berlangganan). Admin memeriksa lewat
   Monetisasi → Pengaturan → *Pratinjau iklan*.
4. **Pembayaran** — tagihan dapat dilunasi lewat simulasi QRIS (lihat di bawah); begitu lunas,
   langganan aktif dan aplikasi terbuka tanpa verifikasi admin.

Periksa `.env`: bila ada `ANGGOTA_UJI_COBA_HARI=14`, ubah menjadi `7` (atau hapus
barisnya — bawaannya 7), lalu `php artisan config:cache && php artisan anggota:paket`.
deploy.sh mengingatkan dengan baris `!!` selama nilai 14 itu masih ada, dan keluaran
`anggota:paket` menyebut uji coba yang berlaku ("Uji coba workspace baru: Silver 7 hari.").
Paket uji coba diatur `ANGGOTA_UJI_COBA_PAKET` (bawaan `SILVER`).

deploy.sh kini mengosongkan cache konfigurasi **sebelum** migrasi, supaya migrasi,
perintah `*:pasang`, dan `anggota:paket` membaca config yang baru — bukan cache deploy
sebelumnya (dari cache lama, `anggota:paket` masih membaca uji coba 14 hari).

## Uji coba: Silver 7 hari, sampai Berita Acara Tahap I

Workspace baru tidak lagi mendapat Gold 14 hari, melainkan **Silver 7 hari**
(1 IUJP, 3 pengguna). Selama uji coba (`App\Support\Anggota\BatasUjiCoba`, dijaga
`PastikanHak` di setiap rute):

| Boleh | Terkunci sampai membayar Silver/Gold |
| --- | --- |
| **Satu** audit SMKP (satu IUJP) | Audit kedua |
| Mengisi & melihat Tahap I: permulaan, kecukupan dokumen, Rencana Audit | Pindah ke Tahap II, rapat lapangan, penilaian elemen, temuan, bukti, evaluasi, laporan, tindak lanjut |
| **Cetak Berita Acara Tahap I** | Semua cetak/ekspor lain di modul berbayar (Rencana Audit, formulir, daftar hadir, ekspor dasbor, ekspor Hazard, …) |

Yang mengetuk pintu terkunci melihat layar "Uji coba Silver · N hari lagi" dengan
tombol **Bayar Silver** / **Bayar Gold**. Begitu tagihan lunas, status berganti
aktif dan **seluruh data uji coba langsung terbuka penuh** — batasnya hanya pintu,
datanya tidak pernah disentuh. Modul terbuka (Dashboard, Learning Center,
Personalia, Langganan, faktur) tidak terpengaruh. Uji coba Gold yang sedang
berjalan **ikut menjadi uji coba Silver** lewat migrasi
`2026_12_02_100003_uji_coba_gold_menjadi_silver`: sisa waktunya paling lama 7 hari
sejak deploy (tidak ada yang terputus seketika, tidak ada yang diperpanjang), modul
audit pilihannya tetap, dan riwayatnya tercatat "downgrade" oleh sistem. Langganan
berbayar dan tenggang tidak disentuh.

## Pembayaran QRIS yang otomatis lunas

QRIS **statis** (kode merchant biasa) tidak mengabari siapa pun saat dibayar,
jadi tetap perlu unggah bukti + verifikasi admin. QRIS yang **otomatis lunas**
butuh payment gateway — dan driver-nya sudah ada (Midtrans Snap & Xendit):
pembeli memindai QRIS dinamis gateway → gateway mengirim webhook bertanda
tangan → tagihan lunas → langganan aktif seketika → halaman bayar membuka aplikasi.

Mengaktifkannya (dikerjakan orang):
1. Daftar Midtrans (atau Xendit). Mulai dari **Sandbox** — gratis, tanpa uang.
2. Monetisasi → Pengaturan → Gateway pembayaran → pilih Midtrans → isi Server Key.
3. Salin alamat webhook yang tertera di sana ke Midtrans Dashboard →
   Settings → Payment → Notification URL.
4. Uji di Sandbox (QRIS Midtrans punya simulator pembayaran sendiri), lalu
   ganti ke kunci Production sesudah akun Midtrans disetujui.

## Simulasi pembayaran (tanpa uang) — untuk memverifikasi alurnya sekarang juga

**Gerbang Simulasi** meniru gateway QRIS: halaman bayar ber-QRIS dinamis
bernominal tepat yang memperbarui statusnya sendiri, dan notifikasi bertanda
tangan yang diproses **jalur yang sama dengan webhook Midtrans/Xendit**
(cek tanda tangan, nominal, sekali proses → lunas → langganan aktif).

- **Admin**: Administrasi → Penjualan → Tagihan masuk (sejak Update 53; dulu Dashboard → Penjualan) → buka tagihan → *Simulasikan QRIS dibayar*.
- **Akun penguji**: daftarkan surelnya di Monetisasi → Pengaturan → *Surel akun penguji*.
  Akun itu melihat *Bayar (simulasi QRIS)* di halaman tagihannya sendiri → halaman
  gerbang simulasi → *QRIS dibayar — lunas* → "Pembayaran diterima otomatis" → aplikasi
  terbuka dalam 5 detik.
- Pelanggan biasa tidak pernah melihatnya; rute webhook dari luar tidak menerima
  "simulasi", dan Simulasi tidak dapat dipilih sebagai gateway aktif (tidak ada di
  pilihan Monetisasi → Pengaturan); pembayaran simulasi bertanda `simulasi` dan
  **tidak dihitung pendapatan**.
- Matikan seluruhnya dengan `ANGGOTA_SIMULASI_BAYAR=false`.

## Landing page: tangkapan aplikasi berlogo baru

Kedelapan belas tangkapan layar di `public/media/terbaru/` dan `public/media/aplikasi/`
(laptop & ponsel tiap modul) dibuat ulang dari aplikasi versi sekarang — logo baru
dan palet teal, bukan lagi logo segi enam oranye. Pembuatnya disimpan:
`node tools/tangkap-media-landing.mjs` (lihat `public/media/README.md`).

Nama berkasnya sama dengan yang lama, jadi `Media::url()` kini menambahkan tanda
versi `?v=` (waktu ubah berkas). Tanpanya peramban yang pernah membuka halaman
depan terus menampilkan salinan lama — untuk berkas .jpg bahkan setahun, karena
nginx menyajikannya `expires 1y; immutable`.

## Halaman masuk: bintik jendela tidak lagi menimpa logo

Di laptop berlayar pendek (1366×768, 1280×720, 1440×900 pada zoom 100%) jarak atas
panel foto dirapatkan sampai 24–30 px supaya formulir muat, sehingga merek EQOHSEE
naik ke pita tiga bintik jendela dan tertimpa. Kini isi panel foto tidak pernah naik
di atas 46 px (`--ms-pita-jendela`, `resources/css/masuk.css`); formulir tetap muat
tanpa gulir di 1024×640 sampai 1920×950.

## Iklan: siapa yang melihat, promosi cadangan, pratinjau admin

Iklan hanya untuk akun **Bronze** yang masuk — di Dashboard, modul terbuka,
pengumuman, dan kursus. Tidak untuk admin, akun uji coba (Silver/Gold), akun
berbayar, halaman harga/tagihan/langganan/formulir, atau tamu (halaman depan hanya
memuat skrip AdSense untuk verifikasi situs dan iklan otomatis bila dinyalakan di AdSense).

Iklan Google sungguhan tayang hanya bila **AdSense → Situs: eqohsee.id "Siap"** dan
nomor unit diisi di Monetisasi → Pengaturan. Selama belum, unit Google kosong — dan
sebelumnya kotak iklannya ikut menghilang, sehingga akun Bronze tidak melihat iklan
apa pun. Kini banner bawah dan penutup halaman yang tidak diisi Google (belum
disetujui, nomor unit kosong, atau pemblokir iklan) menampilkan **promosi EQOHSEE**
sesuai keadaan akun: belum pernah uji coba → "Coba Silver gratis 7 hari"; uji coba
usai dengan kupon lanjut → "Lanjutkan Silver — potongan …"; selebihnya → "Hilangkan
iklan" dengan harga Silver. Begitu Google mengisi unitnya, iklan Google yang tampil.

Admin memang tidak pernah diperlihatkan iklan — memeriksa situs sambil masuk
sebagai admin selalu terlihat "iklan tidak muncul". Monetisasi → Pengaturan →
Google AdSense → **Pratinjau iklan sebagai akun gratis**: untuk sesi admin itu,
halaman modul memasang unit iklan UJI (`data-adtest`, tidak dihitung & tidak
dibayar) dan setiap unit menuliskan keadaannya — terisi, belum diisi Google
(periksa AdSense → Situs: harus "Siap"), atau diblokir peramban. Diagnosis kini
juga menyebut bila hak iklan paket Bronze dimatikan.

---

# Update 34 — Tagihan tidak lagi terbuka antarpelanggan, Pembelian dilebur ke Dashboard, iklan AdSense tayang di seluruh sesi

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # satu migrasi baru: tabel iklan_adsense_harian
```

Migrasi baru (tabel baru): `iklan_adsense_harian` — agregat harian keadaan unit
AdSense (jenis unit × terisi/kosong/diblokir). Tanpa pengguna, IP, atau agen peramban.

## Kebocoran tagihan ditutup (penting)

Di Cloud, `/pembelian/*` adalah **alat penjual EQOHSEE**: seluruh tagihan
beserta arus kas, rincian tagihan (surel, telepon, tautan bayar, bukti, kunci
lisensi), katalog penerbit tagihan, dan daftar harga. Sebelumnya terbuka bagi
**semua akun Cloud** — pelanggan Bronze di perusahaan demo dapat membaca
tagihan pelanggan lain, termasuk lewat nomor tagihan berurutan di alamatnya.

Sekarang (middleware `PenjualCloud`):

| Siapa | `/pembelian/tagihan` & rinciannya | `/pembelian` (katalog) | Ubah data |
| --- | --- | --- | --- |
| Admin EQOHSEE | Terbuka, seluruh tagihan | Terbuka | Boleh |
| Pelanggan Cloud | Dialihkan ke **Dashboard → Tagihan** (miliknya saja) | Dialihkan ke Paket & harga | 403 |
| Server dedicated | Tidak berubah | Tidak berubah | Tidak berubah |

**Dashboard → Akun & langganan → Tagihan** (baru) hanya memuat tagihan
workspace-nya sendiri dan tagihan yang dipesan akun itu — tidak pernah
menurut perusahaan demo, yang dipakai bersama semua pendaftar. Tiap baris
punya tombol Bayar (bila masih berlaku) dan Faktur/Kwitansi.

## Pembelian dilebur ke Dashboard (Cloud)

Pilar **Pembelian** tidak lagi digambar di Cloud. Pelanggan membeli dan
membayar seluruhnya dari Dashboard → Akun & langganan (Langganan, Tagihan,
Anggota tim, Paket & harga). Admin menemukan alat penjualnya di Dashboard →
grup **Penjualan**: Tagihan masuk, Buat tagihan, Daftar harga; ubin "Bukti
Menunggu Diperiksa" tetap di Ringkasan Situs admin. Judul grup yang seluruh
butirnya tersaring tidak lagi tampil kosong di bilah samping.

## Kenapa iklan tidak muncul — dan yang diperbaiki

1. **Sengaja tanpa iklan** (kebijakan AdSense): halaman Pembelian/Tagihan,
   Harga, Checkout, Langganan, Workspace, profil, formulir isian, pencarian,
   kuis, cetak, admin, serta seluruh akun berbayar/uji coba dan admin.
2. **Diperbaiki:** sesi Bronze yang dibuka dari halaman tanpa iklan (mis.
   tautan surel ke Harga/Tagihan/formulir) dulu tidak pernah memuat AdSense
   sepanjang sesi itu. Kini halaman beriklan pertama dimuat penuh sekali,
   lalu iklan tayang di seluruh sesi. CSP ketat halaman uang/akun tidak berubah.
3. **Diagnosis baru:** Monetisasi → Pengaturan → Google AdSense → *Keadaan
   unit 7 hari terakhir*: diminta · terisi · kosong · diblokir, beserta sebab
   yang paling mungkin. Bila **terisi 0 dan kosong > 0**, penyebabnya di sisi
   Google: buka AdSense → **Situs** → status `eqohsee.id` harus **Siap**
   (bukan "Sedang disiapkan"/"Perlu perhatian"); unit baru perlu ±1 jam.
   Unit yang tidak diisi Google disembunyikan, bukan dibiarkan kosong.

Iklan video AdSense kini dapat diputar di dokumen beriklan (CSP `media-src`).

---

# Update 33 — Mesin konversi gratis → berbayar: pop-up bersegmen, penawaran lanjut personal, iklan di halaman belajar

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # satu migrasi baru: anggota_kupon.company_id & asal
```

Migrasi baru (menambah kolom): `anggota_kupon.company_id` (kupon personal satu
workspace) dan `anggota_kupon.asal` (`admin` · `lanjut`). Kupon lama tidak berubah.

## Pop-up pembuka menurut keadaan akun

| Akun gratis | Promosi yang tampil | Tombol utama |
| --- | --- | --- |
| Belum pernah uji coba (masih di perusahaan demo) | Promo uji coba Gold 3× lebih sering | **Coba Gold gratis 14 hari — tanpa iklan** |
| Uji coba habis tanpa bayar, penawaran masih berlaku | Promo Silver/ESG (tanpa janji uji coba) | **Lanjutkan Gold — hemat 25% · N hari lagi** |
| Lainnya | Promo Silver/ESG | Hilangkan iklan — mulai Silver |

Promosi "coba gratis 14 hari" tidak lagi tampil kepada yang tidak dapat memulai
uji coba (sudah pernah, atau anggota workspace orang lain) — dulu tombolnya
hanya berujung pesan galat.

## Penawaran lanjut personal (win-back)

Saat uji coba Gold **berakhir tanpa pembayaran**, terbit kupon `LANJUT-XXXXXX`
khusus workspace itu: **potongan 25% untuk pembayaran pertama paket apa pun**,
berlaku **7 hari**, sekali pakai. Yang membayar sebelum uji coba habis tidak
pernah menerimanya. Kode milik workspace lain ditolak seperti kode yang tidak ada.

Tampil di: surel "Uji coba … sudah berakhir — lanjutkan hemat 25%" (tombolnya
membuka checkout berkupon), pop-up pembuka, chip di bilah atas
("Hemat 25% · 7 hari lagi"), halaman Harga dan Langganan. Di checkout kodenya
**terpasang sendiri** (juga lewat tautan `?kupon=KODE`).

Atur lewat `.env`: `ANGGOTA_LANJUT_PERSEN` (bawaan 25) dan `ANGGOTA_LANJUT_HARI`
(bawaan 7); `0` pada salah satunya mematikan penawaran.

## Pembelian & akun satu tempat: Dashboard

Checkout, pembayaran, Langganan, Buat workspace, Anggota tim, dan undangan kini
bersampul **Dashboard**, tidak lagi menumpang sampul Learning Center. Bilah
samping Dashboard punya grup baru **Akun & langganan**: Langganan, Anggota tim
(bagi anggota workspace), dan Paket & harga — hanya di Cloud.

## Iklan AdSense di halaman belajar

Unit multipleks menutup halaman materi, halaman kursus yang sedang dipelajari,
dan rincian kursus — tempat akun gratis paling lama berada. Halaman
mengerjakan kuis kini tanpa iklan (iklan di dekat tombol kirim mengundang klik
tidak sengaja yang dilarang AdSense).

## Disarankan di dasbor AdSense (dikerjakan orang)

AdSense → Iklan → Menurut situs → eqohsee.id → nyalakan **Iklan jangkar**
(menempel di tepi layar, berlaku di seluruh aplikasi). Iklan Otomatis lain
boleh tetap menyala; kepadatannya diatur di sana.

---

# Update 32 — Empat unit iklan Google AdSense di tempatnya masing-masing

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tanpa migrasi; unit iklan langsung berlaku
```

Unit iklan yang dibuat di akun AdSense `ca-pub-6858235159169781` kini terpasang
tanpa perlu diisi siapa pun (bawaan di `App\Support\Iklan\Jaringan::UNIT_BAWAAN`):

| Unit | data-ad-slot | Format | Tempat |
| --- | --- | --- | --- |
| Display responsif | `8453523209` | `auto`, lebar penuh | Banner di bawah isi setiap halaman modul |
| Multipleks | `4259127321` | `autorelaxed` | Penutup isi pengumuman dan dasbor (banner bawah mengalah di halaman itu) |
| In-feed | `1023744849` | `fluid`, layout key `-hu+d-3-4b+7w` | Di sela daftar Pengumuman (sesudah butir ke-3 dan ke-9) dan katalog Kursus (sesudah kursus ke-3) |
| In-article | `5827359862` | `fluid`, `in-article` | Di tengah isi pengumuman yang berisi empat paragraf atau lebih |

Aturan siapa dan di mana tidak berubah dari Update 29: hanya akun paket gratis
(Bronze; di dedicated: akun perusahaan demo), tidak pernah admin, uji coba, atau
paket berbayar, dan tidak pernah di formulir, cetak, pembayaran, admin, hasil
pencarian, atau layar Terkunci. Unit yang tidak terisi disembunyikan, tidak
dibiarkan sebagai kotak kosong.

**Monetisasi → Pengaturan → Google AdSense → Unit iklan**: tiap jenis dapat
dimatikan sendiri, dan nomornya dapat diganti. Isian kosong = unit bawaan di atas
(termasuk server yang pernah menyimpan form Update 29 dengan nomor unit kosong).
`.env` juga dapat mengganti: `ADSENSE_SLOT`, `ADSENSE_SLOT_MULTIPLEKS`,
`ADSENSE_SLOT_INFEED`, `ADSENSE_INFEED_LAYOUT`, `ADSENSE_SLOT_ARTIKEL`.

**Kode AMP dan "Iklan Otomatis untuk AMP" tidak dipasang**: EQOHSEE tidak punya
halaman versi AMP, jadi kode `amp-ad` / `amp-auto-ads` tidak berlaku di sini.
Iklan Otomatis biasa tetap bekerja lewat skrip `adsbygoogle.js` yang sudah ada di
setiap halaman beriklan — nyalakan/atur kepadatannya di AdSense → Iklan → Menurut situs.

---

# Update 31 — Pemilik Gold langsung jadi auditor, IUJP terhubung, peran tim, galat 500 Monetization Center, dan batas antarpenyewa Cloud

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # satu migrasi baru + php artisan anggota:selaraskan (otomatis)
```

Migrasi baru (menambah, tidak mengubah data lama): `anggota_undangan.peran` dan
`anggota_undangan.tujuan_company_id`. Deploy menjalankan **`php artisan
anggota:selaraskan`** sekali: setiap workspace yang SUDAH ada dan paketnya memuat
modul audit langsung memberi pemiliknya peran auditor (dan pengawas KO bila
paketnya memuat Keselamatan Operasi). Perintah yang sama aman dijalankan ulang
kapan saja, dan ikut berjalan di `anggota:siklus` harian. Server dedicated tidak
terpengaruh — di sana peran tetap diatur admin.

## Galat 500 di Pusat Kendali → Monetization Center

Muncul begitu workspace pertama dibuat (riwayat langganan pertama tercatat):
relasi `langganan` belum ada pada model riwayat. Sudah diperbaiki, dan seluruh
halaman GET kini disapu otomatis dalam mode Cloud untuk tujuh jenis akun (admin,
pemilik uji coba Gold, pemilik berbayar & anggotanya, Silver, workspace masa
terbatas, Bronze, pemilik IUP berdata audit & auditi IUJP-nya) — `AsapCloudTest`.

## Ambil Gold = langsung jadi auditor (otomatis)

Sebelumnya pemilik uji coba Gold melihat modul Audit SMKP tetapi setiap
"Buat audit" ditolak: peran auditor hanya dapat diberi admin platform. Kini:

- **Pemilik workspace otomatis menjadi auditor** begitu paketnya memuat modul
  audit — saat membuat workspace (uji coba Gold), saat pembayaran lunas, saat
  admin memberi paket, saat mengganti modul audit di `/langganan`, dan lewat
  `anggota:siklus` harian. Paket yang memuat **Keselamatan Operasi** (KO pilihan,
  Diamond, VVIP) sekaligus menjadikannya **pengawas KO**.
- Peran tidak dicabut saat paket turun: modulnya sendiri yang menjadi hanya-baca.
- **TPKKP (Safety Maturity Level)** kini dapat disunting auditor/pemilik
  workspace — untuk penilaian **perusahaannya sendiri** (penilaian bersama lama
  tanpa perusahaan tidak tersentuh). Sebelumnya hanya admin.
- **Hapus data audit oleh pemilik workspace**: audit SMKP, berkas PJP (beserta
  laporan & evaluasinya), data KO, register kepatuhan & butirnya, dokumen, dan
  audit lingkungan — hanya milik workspace-nya sendiri. Data bersama tanpa
  perusahaan dan data penyewa lain tetap hanya dapat dihapus admin. Pencabutan
  sertifikat lingkungan dan pengaturan KO (berlaku untuk semua) tetap khusus admin.

## Anggota tim: peran, IUJP terhubung, undangan bertujuan

Menu akun → **Anggota tim** (`/workspace/tim`), kini tampil bagi semua anggota workspace.

- **Peran per anggota** (pemilik): Auditor · Auditi (unggah bukti & tindak
  lanjut; maks. 2 per perusahaan) · Anggota. Anggota yang dikeluarkan kehilangan
  perannya.
- **IUJP terhubung** (workspace pemegang IUP): tambah kontraktor sesuai kuota
  paket — Silver 1 · Gold 3 · Diamond 10 · VVIP tak terbatas. IUJP otomatis masuk
  jangkauan audit pemilik dan **memakai paket workspace induknya**. IUJP yang
  sudah berisi orang atau data tidak dapat dilepas (data tidak pernah dibuat
  tanpa pemilik).
- **Undangan** dapat langsung menempatkan orang ke IUJP dengan perannya —
  perwakilan kontraktor diundang sebagai auditi. Kursi kuota pengguna dihitung
  lintas workspace dan IUJP-nya.
- Anggota IUJP hanya melihat rekan di perusahaannya sendiri.

## Batas antarpenyewa Cloud (kebocoran yang ditutup)

Uji baru `KebocoranLintasWorkspaceTest` membuka setiap halaman sebagai pelanggan
dan mencari nama, surel, dan nama perusahaan pelanggan lain. Yang ditemukan dan
ditutup:

- Daftar pilihan perusahaan di Hazard, Inspeksi, KO, Kepatuhan, Dokumen, Audit
  Lingkungan, Evaluasi temuan, Konservasi, dan Energi memuat **seluruh
  perusahaan pelanggan**; kini hanya garis perusahaannya sendiri (perusahaan,
  induk, IUJP terhubung).
- Daftar orang (man power Hazard, kandidat tim inspeksi, tenaga teknis & PIC KO,
  peserta evaluasi, tim investigasi, personel energi, PIC BOD) memuat **nama dan
  surel pengguna seluruh pelanggan**; kini hanya rekan di garis yang sama.
- Direktori kontak & pesan: seluruh akun Bronze berada di satu perusahaan demo,
  sehingga "rekan satu perusahaan" berarti setiap orang asing — kini akun Bronze
  hanya melihat dirinya sendiri dan tidak dapat memulai pesan ke akun Bronze lain.
- Tindak lanjut KO dapat ditimpa lewat nomornya oleh pengawas perusahaan lain;
  kini berbatas perusahaan lewat objek induknya. Butir kepatuhan kini juga
  berbatas lewat subjeknya.

## Sesudah deploy — periksa

1. Buka Pusat Kendali → Monetization Center — tidak ada galat 500.
2. Pemilik workspace yang sudah ada: Audit SMKP → **Buat audit** kini terbuka.
3. Bila ada pemilik yang belum berubah perannya (mis. deploy tanpa skrip):
   `php artisan anggota:selaraskan`.

---

# Update 30 — Surel otomatis langganan, kupon promo, anggota tim workspace

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tiga migrasi baru: anggota_surel, anggota_kupon(+_pakai), anggota_undangan
```

Semua migrasi menambah tabel baru; tidak ada data lama yang diubah. Berlaku di
mode Cloud (`ANGGOTA_MODE=cloud`); server dedicated tidak terpengaruh.

## Surel otomatis

Dikirim ke **pemilik workspace**, ditambah alamat penagihan pada tagihan bila
berbeda. Setiap surel terkirim **sekali** (tabel `anggota_surel`), dan yang gagal
karena server surel turun dicoba lagi oleh `anggota:siklus` (maks. 3 kali).
Pengiriman tidak pernah menggagalkan pembayaran atau peralihan langganan.

| Kapan | Surel |
|---|---|
| Tagihan perpanjangan terbit (H-14) | Tagihan + tombol **Bayar tagihan** |
| Lunas (gateway maupun verifikasi manual admin) | Pembayaran diterima + **Lihat kwitansi** |
| Uji coba H-3 / uji coba habis | Pengingat + **Pilih paket** |
| Langganan berakhir H-7 dan H-1 | Pengingat (tagihan terbuka, atau ajakan perpanjang bila otomatis mati) |
| Masuk masa tenggang / terbatas / berhenti | Pemberitahuan + langkah berikutnya |
| Webhook gateway ditolak/galat | Peringatan ke admin, paling banyak sekali per gateway tiap 6 jam |

**Wajib:** `MAIL_*` di `.env` mengarah ke server surel sungguhan dan
`MAIL_FROM_ADDRESS` beralamat domain sendiri (mis. `tagihan@eqohsee.id`), lalu
`php artisan config:cache`. Penjadwal (`schedule:run` tiap menit) harus berjalan —
pengingat dikirim oleh `anggota:siklus` pukul 00.10.

## Kupon promo

Administrasi → Monetisasi → **Kupon promo**: kode, persen (dengan batas rupiah)
atau nominal, paket, siklus, kuota total, kuota per workspace, masa berlaku.
Pelanggan memasukkan kode di checkout; potongan dari subtotal **sebelum PPN**,
sekali pada tagihan langganan baru atau upgrade — **tidak pernah** pada
perpanjangan. Tagihan yang batal/kedaluwarsa mengembalikan kuotanya. Kode kupon
tercetak di faktur. Pratinjau kupon dibatasi 15 permintaan/menit per pengguna.

## Anggota tim workspace

Langganan → **Anggota tim** (`/workspace/tim`). Pemilik mengundang lewat surel;
tautan undangan juga tampil sekali untuk dibagikan lewat WhatsApp. Undangan
berlaku 7 hari, sekali pakai, hanya untuk akun beralamat surel yang sama;
yang tersimpan hanya sidik SHA-256 tokennya. Tamu yang belum punya akun
diarahkan masuk/daftar lalu kembali ke undangan.

Kursi dibatasi **kuota pengguna paket** (Bronze 1 · Silver 3 · Gold 10 ·
Diamond 30 · VVIP tak terbatas), dihitung dari anggota aktif **ditambah**
undangan yang belum diterima. Anggota yang dikeluarkan kembali ke perusahaan
demo. Pemilik workspace lain dan admin platform tidak dapat pindah lewat undangan.

---

# Update 29 — Google AdSense di setiap halaman modul, Monetag (item bersponsor), gateway dari layar admin, Xendit, faktur & kwitansi

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # satu migrasi baru: iklan_klik_harian
```

Migrasi baru (menambah, tidak mengubah data lama): `iklan_klik_harian` — klik
item bersponsor per hari dan tempat, **tanpa** IP atau id pengguna.

## Google AdSense — kode `ca-pub-6858235159169781`

Sudah terpasang; tidak ada yang perlu diisi di `.env`.

- **Di mana:** skrip AdSense (persis kode dari AdSense, ditambah nonce CSP)
  dimuat di `<head>` **setiap halaman modul**, dan di **halaman depan** untuk
  pengunjung yang belum masuk (dibutuhkan saat AdSense memeriksa situs).
- **Siapa yang melihat iklan:** mode Cloud — workspace paket **Bronze (gratis)**;
  mode dedicated — akun di **perusahaan demo** (pendaftar mandiri). **Tidak
  pernah** admin, paket berbayar, masa uji coba, atau akun perusahaan pelanggan.
- **Tidak pernah di:** masuk/daftar/sandi, harga, katalog, pembayaran,
  langganan, workspace, admin, profil & keamanan akun, halaman hukum, tautan
  bertoken (kuesioner, ujian, verifikasi kartu), mode lapangan, cetak/ekspor,
  formulir isian (buat/ubah), hasil pencarian (`?cari=`), dan layar Terkunci.
- **Domain:** skrip hanya dimuat di `eqohsee.id` dan subdomainnya. Server
  dedicated pelanggan (domain lain) tidak memuat skrip pihak ketiga apa pun.
- **CSP** dilonggarkan (`'strict-dynamic'`, `https:`) **hanya** untuk dokumen
  yang memuat skrip AdSense. Admin dan paket berbayar tetap memakai CSP ketat.
  Sesudah masuk, halaman dimuat ulang penuh supaya skrip tamu tidak terbawa.
- **`/ads.txt`** dibangkitkan otomatis:
  `google.com, pub-6858235159169781, DIRECT, f08c47fec0942fa0`.
- **`robots.txt`** membuka perayap AdSense (`Mediapartners-Google`) supaya
  iklan di halaman modul sesuai isinya. Perayap penelusuran tetap tertutup.
- **Kebijakan privasi** (ID & EN) kini memuat bagian 6a "Iklan dan kuki pihak
  ketiga" — wajib menurut kebijakan program AdSense.

### Sesudah deploy — wajib dikerjakan orang (di dasbor AdSense)

1. **Situs** → tambahkan `eqohsee.id` bila belum → *Verifikasi* dengan cara
   "Cuplikan kode AdSense" (atau "Meta tag"; keduanya sudah terpasang) → *Minta peninjauan*.
2. Sesudah disetujui: **Iklan → Menurut situs → eqohsee.id → Iklan otomatis: Aktif.**
   Saran format: iklan dalam halaman + jangkar (atas). Iklan langsung tayang
   di halaman modul tanpa deploy ulang.
3. (Disarankan) **Iklan → Menurut unit iklan → Iklan display** → buat satu
   unit responsif → salin angka `data-ad-slot` → Administrasi → Monetisasi →
   **Pengaturan pembayaran & iklan** → *Nomor unit iklan banner*. Banner tetap
   tampil di bawah isi setiap halaman modul, lengkap dengan "Hilangkan iklan".
4. (Disarankan) **Akun → Akses dan otorisasi → Akses perayap:** berikan satu
   akun demo (bukan admin) supaya iklan di balik halaman masuk sesuai isi modul.
5. Uji dengan akun demo/Bronze — akun admin memang tidak pernah melihat iklan.
   Iklan baru tayang setelah situs disetujui; sebelum itu kotak iklan kosong.

## Monetag — item bersponsor (Direct Link)

Kartu berlabel **"Sponsor"** di Dasbor dan Daftar kursus, serta tombol
*Penawaran sponsor* di iklan pembuka modul (hanya saat yang tayang promosi
EQOHSEE sendiri — sponsor langsung tidak pernah berbagi tempat). Diklik →
dihitung per tempat → dibuka di tab baru. **Tanpa pop-under atau klik yang
dibelokkan** — AdSense melarang keduanya di halaman yang sama.

1. Monetag → *Sites & Zones* → buat **Direct Link** → salin alamatnya.
2. Administrasi → Monetisasi → **Pengaturan pembayaran & iklan** → Monetag →
   tempel Direct Link, pilih tempat, simpan. Grafik klik 30 hari tampil di sana;
   pendapatannya dibaca di dasbor Monetag.

## Pembayaran — gateway dari layar admin, Xendit, faktur & kwitansi

- Administrasi → Monetisasi → **Pengaturan pembayaran & iklan**: pilih
  *Manual*, *Midtrans Snap*, atau *Xendit Invoice*, lalu tempel kuncinya.
  Kunci disimpan **terenkripsi** (APP_KEY), tidak pernah ditampilkan lagi
  (hanya 4 karakter terakhir), dan tidak pernah masuk log. Isian di layar
  menang atas `.env`; `.env` tetap berlaku sebagai cadangan.
- Gateway otomatis yang dipilih tetapi kuncinya belum lengkap **tidak dipakai**:
  checkout jatuh ke pembayaran manual dan layar admin menyebutkannya.
- **Xendit:** Secret API Key (izin Money-in: Write) + Callback Verification
  Token. Webhook: Xendit → Settings → Webhooks → *Invoices paid* →
  `https://eqohsee.id/bayar/webhook/xendit`. Aturannya sama dengan Midtrans:
  token callback wajib cocok, nominal wajib sama, notifikasi kembar diproses
  sekali, dan `bayar:rekonsiliasi` (tiap jam) memeriksa yang webhooknya tidak datang.
- **Faktur / kwitansi:** `/bayar/{token}/faktur` — faktur sebelum lunas,
  kwitansi sesudahnya (tanggal, cara bayar, referensi transaksi). Ditautkan
  dari halaman bayar dan dari Langganan → Tagihan. Cetak / Simpan PDF dari peramban.

```dotenv
# .env (opsional — semuanya dapat diisi dari layar admin)
ANGGOTA_GERBANG=manual          # manual | midtrans | xendit
XENDIT_SECRET_KEY=              # rahasia — jangan di-commit
XENDIT_CALLBACK_TOKEN=
ADSENSE_AKTIF=true
ADSENSE_CLIENT=ca-pub-6858235159169781
ADSENSE_SLOT=                   # angka data-ad-slot banner (opsional)
ADSENSE_DOMAIN=eqohsee.id
ADSENSE_PUBLIK=true             # halaman depan untuk pengunjung
ADSENSE_NPA=false               # true = hanya iklan non-personalisasi
MONETAG_AKTIF=true
MONETAG_TAUTAN=                 # Direct Link
```

## Yang menyusul

Surel otomatis tagihan & uji coba, kupon promo di checkout, dan undangan
anggota tim workspace (kuota pengguna) — Update 30.

---

# Update 28 — Membership EQOHSEE Cloud Tahap 1: paket Bronze–VVIP, uji coba Gold, tagihan berulang, Midtrans, iklan & sponsor

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # migrasi baru + php artisan anggota:paket (otomatis)
```

**Tidak ada yang berubah sampai `ANGGOTA_MODE=cloud` dinyalakan.** Bawaannya
`dedicated`: semua modul terbuka persis seperti sebelumnya, tanpa paket, iklan,
atau halaman harga Cloud (`/harga` dialihkan ke `/katalog`). Server pelanggan
dedicated cukup deploy seperti biasa.

Migrasi baru (semuanya menambah, tidak mengubah data lama):
`anggota_paket`, `anggota_fitur`, `anggota_langganan`, `anggota_langganan_modul`,
`anggota_tambahan`, `anggota_riwayat`, `anggota_mitra`, `companies.pemilik_user_id`,
kolom tagihan berjenis di `beli_produk`/`beli_pesanan`/`beli_pembayaran`,
`beli_webhook`, `iklan_pengiklan`, `iklan_kampanye`, `iklan_statistik_harian`,
`iklan_prospek`. Tagihan lama tetap berjenis `beli` (menerbitkan lisensi seperti dulu).

## Isi update

- **Lima paket** (sesuai rangkuman monetisasi, harga belum PPN):
  Bronze gratis · Silver Rp149.000/bln · Gold Rp399.000/bln · Diamond Rp799.000/bln ·
  VVIP kontrak. Tahunan = 10 × bulanan. Matriksnya di `App\Support\Anggota\Katalog`.
  - Bronze: dasbor, Learning Center, contoh enam modul audit di perusahaan demo
    (hanya baca), ekspor PDF bertanda air, iklan saat membuka modul.
  - Silver: 1 modul audit pilihan + Hazard Report, 3 pengguna, tanpa iklan.
  - Gold: 1 IUP + 3 IUJP, 1 modul audit pilihan, ekspor Excel, 10 pengguna,
    uji coba gratis 14 hari, add-on Paket Safety / Paket ESG (Rp999.000/bln).
  - Diamond: keenam modul audit, konsolidasi penuh, 30 pengguna.
- **Hak akses** di satu tempat (`PastikanHak`): modul di luar paket tampil
  bergembok di daftar modul dan membuka layar *Tidak termasuk paket Anda*
  (paket termurah yang membukanya + tombol upgrade/uji coba). Masa terbatas dan
  contoh audit Bronze hanya baca. Admin platform melewati semuanya.
- **Workspace & uji coba** — `/workspace/baru`: pengguna Bronze membuat
  perusahaannya sendiri, menjadi pemilik, dan langsung mendapat uji coba Gold
  14 hari (sekali per akun, tanpa kartu).
- **Langganan** — `/langganan`: paket, status, periode, modul audit pilihan
  (dapat diganti setelah 30 hari), add-on, tagihan, riwayat, perpanjang otomatis.
- **Harga & checkout** — `/harga` (publik) dan `/harga/checkout/{paket}`.
  Total selalu dihitung server dari Daftar Harga (butir `ANG-*`, `ADD-*`).
  Upgrade di tengah periode ditagih **prorata** (contoh Gold→Diamond sisa 12/30 hari
  = Rp160.000); turun paket dijadwalkan ke periode berikutnya.
- **Siklus otomatis** `anggota:siklus` (00:10 WIB): tagihan perpanjangan 14 hari
  sebelum berakhir → masa tenggang 7 hari (akses penuh) → masa terbatas 30 hari
  (hanya baca & ekspor) → kembali Bronze. **Data tidak pernah dihapus.**
- **Pembayaran**: jalur manual tetap (QRIS/transfer + verifikasi admin di
  Pembelian → Tagihan — verifikasi tagihan membership kini MENGAKTIFKAN
  langganan, bukan menerbitkan lisensi). Bila Midtrans diisi, halaman bayar
  punya tombol **Bayar otomatis** (QRIS, VA, e-wallet, kartu) dan lunas
  dikonfirmasi webhook bertanda tangan; `bayar:rekonsiliasi` (tiap jam)
  menutup webhook yang tidak sampai.
- **Lencana** perunggu/perak/emas/berlian/VVIP di avatar; chip status paket di
  bilah atas (Upgrade · Uji coba · Masa tenggang); menu akun → *Langganan*.
- **Iklan pembuka modul untuk Bronze**: setiap pindah ke modul lain, satu iklan
  layar penuh (Lewati setelah 5 detik) dengan tombol *Hilangkan iklan — Silver*
  dan *Coba Gold gratis 14 hari*. Tidak pernah untuk pelanggan berbayar/uji coba,
  admin, halaman harga/bayar/langganan/workspace, cetak/ekspor, atau layar terkunci.
- **Iklan & Sponsor** (Administrasi → Iklan & Sponsor) — iklan yang MENGHASILKAN UANG:
  - **Sponsor eksklusif per modul** (acuan Rp1,5–3 jt/bln): sponsornya menguasai
    seluruh tayangan modul targetnya (mis. vendor perancah di Perancah, rental
    crane/PJK3 di Pengangkatan, vendor APD di Hazard Report, lab lingkungan di
    Lingkungan). Dua sponsor eksklusif tidak bisa bentrok di modul & tanggal sama.
  - **eCPM** (acuan Rp60.000 per 1.000 tayangan) dengan batas tayang sesuai pesanan.
  - **Per prospek / CPL** (acuan Rp150.000 per prospek): tombol *Minta penawaran*
    di iklan sponsor; kontak diketik sendiri oleh pengguna DENGAN persetujuan,
    diunduh admin sebagai CSV untuk diteruskan ke sponsor.
  - Gambar sponsor (≤ 400 KB), laporan CSV harian per modul (tayang, selesai,
    klik, prospek, CTR) untuk dikirim ke sponsor, perkiraan nilai 30 hari.
  - Bila belum ada sponsor, promosi EQOHSEE sendiri (Silver, Gold, ESG) mengisi.
  - **Google AdSense sengaja TIDAK dipasang di iklan pembuka**: kebijakan AdSense
    melarang iklannya di layar penuh buatan sendiri (akun bisa diblokir), RPM-nya
    jauh di bawah sponsor langsung, dan dapat menampilkan iklan pesaing. AdSense
    menyusul hanya di halaman publik berisi konten (Tahap 4, keputusan K-15).
- **Monetization Center** (Administrasi → Monetisasi): MRR, ARR, ARPU, workspace
  berbayar, uji coba, tagihan terbuka, uang masuk bulan ini, sponsor 30 hari,
  sebaran paket, tagihan & webhook terbaru, dan **Berikan paket tanpa tagihan**.

## Sebelum menyalakan Cloud di eqohsee.id — WAJIB, urut

1. Deploy update ini (paket & matriks hak terbit otomatis lewat `php artisan anggota:paket`).
2. **Perusahaan sungguhan yang sudah ada akan menjadi Bronze** begitu Cloud
   menyala (modulnya terkunci/hanya baca). Berikan dulu paketnya:
   ```bash
   # semua perusahaan non-demo yang belum berlangganan, misalnya Diamond 12 bulan
   php artisan anggota:berikan DIAMOND --semua-perusahaan --bulan=12 --alasan="Pelanggan sebelum Cloud"
   # atau per perusahaan (kode perusahaan), atau lewat Administrasi → Monetisasi
   php artisan anggota:berikan VVIP KODEPT --sampai=2027-12-31 --siklus=kontrak --alasan="Kontrak no. ..."
   ```
3. Tambahkan ke `.env`:
   ```dotenv
   ANGGOTA_MODE=cloud
   IKLAN_HMAC_KUNCI=            # isi acak: php -r "echo bin2hex(random_bytes(32));"
   ANGGOTA_KONTAK=              # surel penjualan untuk VVIP (kosong = HUKUM_SUREL)
   # opsional:
   # ANGGOTA_UJI_COBA_HARI=14  ANGGOTA_TENGGANG_HARI=7  ANGGOTA_TERBATAS_HARI=30
   # ANGGOTA_PPN_AKTIF=false   ANGGOTA_PPN_PERSEN=11     (nyalakan bila sudah PKP)
   # IKLAN_PEMBUKA_MODUL=true  IKLAN_PEMBUKA_JEDA_MENIT=0 (naikkan bila konversi turun)
   ```
   lalu `php artisan config:cache` **dan `php artisan anggota:paket` sekali lagi** —
   butir jual Cloud (ANG-*/ADD-*) hanya diterbitkan saat mode Cloud menyala, supaya
   Daftar Harga server dedicated pelanggan tidak berisi paket Cloud.
4. Pastikan penjadwal berjalan (cron `* * * * * php artisan schedule:run`) —
   `anggota:siklus` 00:10 dan `bayar:rekonsiliasi` tiap jam.
5. Periksa: buka `/harga` (tanpa login), masuk sebagai akun demo → modul berbayar
   bergembok + iklan pembuka tampil; Administrasi → Monetisasi menampilkan "Mode: Cloud".

## Midtrans (opsional — tanpa ini pembayaran tetap manual)

1. Daftar di dasbor Midtrans, mulai dari **Sandbox**.
2. Settings → Payment → **Notification URL**:
   `https://eqohsee.id/bayar/webhook/midtrans`
3. `.env`:
   ```dotenv
   ANGGOTA_GERBANG=midtrans
   MIDTRANS_SERVER_KEY=SB-Mid-server-xxxx     # rahasia — jangan dibagikan/di-commit
   MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxx
   MIDTRANS_PRODUKSI=false                     # true setelah akun produksi disetujui
   ```
   lalu `php artisan config:cache`.
4. Uji: checkout Silver → *Bayar otomatis* → bayar dengan simulator sandbox →
   halaman *Menunggu konfirmasi* berubah lunas sendiri dan langganan aktif.
   Webhook yang ditolak/galat terlihat di Administrasi → Monetisasi.

## Menjual sponsor

Administrasi → **Iklan & Sponsor** → *+ Kampanye sponsor*: pilih model
(eksklusif per modul / eCPM / per prospek), nama pengiklan, harga, modul target,
tanggal, gambar, dan tautan. Tagih sponsornya lewat Pembelian seperti biasa.
Setiap akhir bulan unduh **Laporan** (CSV) untuk sponsor dan **Prospek** (CSV)
untuk diteruskan; prospek yang sudah diunduh ditandai *diteruskan*.

## Yang menyusul (Tahap 2+)

Undangan & penghubungan IUJP–IUP (`anggota_mitra`), penegakan kuota pengguna/IUJP/
penyimpanan, kredit AI, ERP People/Operations (meteran karyawan & site), toko
produk digital, rewarded, AdSense di halaman publik, Xendit, surel pengingat
tagihan/uji coba, faktur PDF, kupon & komisi mitra, serta pembatasan hak di
API aplikasi seluler.

# Update 27 — Tampilan tajam di PC, sidebar terlipat, halaman masuk muat satu layar, daftar dengan Google & Microsoft

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; tidak ada migrasi baru
```
Tidak ada migrasi, tabel, paket, atau penjadwal baru.

- **Huruf tajam di layar PC** (Windows, zoom 100–125%): huruf Inter dan
  Archivo bawaan tidak membawa *hinting*, sehingga ClearType menggambarnya
  kabur pada ukuran kecil. Layar berkepadatan biasa (di bawah 1,5 piksel
  per titik) kini memuat versi ber-hinting (`/fonts/*-tajam-*.woff2`);
  layar retina dan ponsel tetap memakai huruf variabel.
- **Gambar tajam di layar lebar & retina**: foto halaman masuk punya versi
  2× (`/brand/masuk-tambang-2x.webp`), dan enam foto sampul modul punya
  versi 2.400 dan 3.200 piksel (`/media/sampul/*-2400.webp`, `*-3200.webp`)
  — peramban memilih sendiri ukuran yang diperlukan layarnya.
- **Sidebar diperkecil (ikon saja)**: nama menu tampil saat ikon diarahkan
  atau difokus; tombol *Pindah modul* membuka daftar modul melayang
  lengkap dengan namanya (sebelumnya hilang/terpotong); menu aktif ditandai
  jelas; setiap menu memakai ikon yang berbeda (sebelumnya puluhan menu
  berbagi satu ikon bawaan). Esc atau klik di luar menutup daftarnya.
  Laci menu di ponsel tidak berubah.
- **Monitor besar**: isi halaman melebar sampai 1.760 px (sebelumnya
  1.400 px — layar 1920/2560 px menyisakan bidang kosong lebar).
- **Tabel di ponsel**: sel teks panjang tidak lagi dikira angka, jadi
  tidak lagi terpotong.
- **Halaman masuk muat satu layar**: laptop 1366×768, 1536×864 dan
  1280×720, tablet mendatar pada zoom 100% — kaki formulir, kaca statistik,
  dan pilar tidak lagi jatuh di bawah layar (diukur 1024–2560 px lebar,
  600–1300 px tinggi). Tinggi kartu mengikuti tinggi layar yang benar-benar
  terlihat (bilah alamat tablet ikut dihitung). Di layar pendek pilihan
  bahasa pindah ke pojok foto. Formulir Daftar yang panjang memakai dua
  kolom di layar lebar dan menggulir sebagai satu halaman di layar pendek.
- **Daftar dengan Google & Microsoft**: halaman Daftar kini punya tombol
  Google dan Microsoft di atas formulirnya. Penyedia membuktikan surelnya;
  orangnya melengkapi jabatan dan perusahaan demo, lalu akunnya dibuat —
  langsung terverifikasi, tanpa kata sandi (kata sandi dapat dibuat kapan
  saja lewat «Lupa kata sandi»). Tombol *Masuk dengan Google/Microsoft*
  untuk surel yang belum punya akun kini mengantar ke formulir itu, bukan
  berhenti di pesan galat. Akun tetap tidak pernah dibuat diam-diam, dan
  akun baru tetap hanya di perusahaan demo.
  **Tombolnya baru muncul sesudah kredensial Google/Microsoft diisi di
  `.env` VPS** — lihat "Masuk & daftar dengan Google / Microsoft" di bawah.
  Alamat kembali yang didaftarkan di konsol penyedia TIDAK berubah.
- **Formulir Daftar tanpa pilihan perusahaan**: akun baru otomatis masuk
  perusahaan demo — PT DEMO (kode `DEMO`) bila ada, selain itu perusahaan
  demo tertua. Isian perusahaan dari permintaan mana pun diabaikan, dan
  nama perusahaan tidak lagi dikirim ke halaman Daftar. Tanpa perusahaan
  demo sama sekali, akun menunggu ditempatkan administrator seperti dulu.
  Pindah ke perusahaan sungguhan tetap lewat Kelola Pengguna.
- **Perbaikan masuk dengan Google** (sebelumnya "Error 400:
  redirect_uri_mismatch", lalu "Google OAuth gagal" / InvalidStateException):
  - State OAuth dititipkan di sesi DAN di kuki khusus `eq_sso`, dicocokkan
    sendiri — sesi yang kembali dari Google tanpa state tidak lagi
    menggagalkan masuk.
  - Alamat kembali selalu alamat lengkap dari `APP_URL` (https, host yang
    sama); yang memulai dari `www.` dipindah dulu ke host APP_URL.
  - `/auth/google` dan `/auth/google/callback` (alamat lazim panduan
    Socialite) dilayani aplikasi sendiri, sama dengan `/masuk/google/kembali`.
  - Kuki sesi kembar sesudah `SESSION_DOMAIN` diubah dihapus otomatis
    (sebelumnya: masuk berputar kembali ke halaman masuk).
  - Pesan galat menyebut penyebabnya: waktu habis/terputus, atau setelan
    server beserta kodenya (`invalid_client`, `redirect_uri_mismatch` …).
  - Perintah baru **`php artisan eqohsee:periksa-sso`**: menampilkan alamat
    kembali PERSIS yang harus didaftarkan di konsol Google/Microsoft dan
    memeriksa setelan kuki sesi.

  **Rute buatan tangan** `/auth/google` di `routes/web.php` VPS tidak
  diperlukan lagi — `deploy.sh` mengembalikan berkas itu ke versi repo
  (salinan suntingannya disimpan di `storage/`). Sesudah deploy jalankan
  `php artisan eqohsee:periksa-sso`, lalu samakan *Authorized redirect URIs*
  di Google Cloud Console dengan alamat hijau yang ditampilkannya.

# Update 26 — Aplikasi dalam memakai palet merek baru; dasbor analitik baru

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; tidak ada migrasi baru
```
Tidak ada migrasi, tabel, atau penjadwal baru.

- **Palet merek di seluruh aplikasi di balik login**: jingga identitas lama
  diganti teal (#13806B) di bidang terang dan zaitun-limau (#A9CF5E) di
  bidang gelap — tombol, tautan, garis fokus, bilah muat, tur pengenalan,
  kartu bermotif kontur di sidebar; navy diganti teal hitam. Tema warna
  per perusahaan tetap berlaku; bawaannya kini teal. Spanduk "Gabungan N
  perusahaan" berwarna teal (keterangan, bukan peringatan).
- Warna keadaan (merah, jingga, kuning, hijau) tidak berubah dan hanya
  dipakai untuk keadaan. Emoji di antarmuka diganti ikon garis.
- **Dasbor** (`/dashboard`) dirombak:
  - *Situasi hari ini*: gawat, serius (menunggu diperiksa), dan perlu
    diurus — jumlahnya sama persis dengan jumlah tunggakan di tabel modul
    (sebelumnya butir bernada serius tidak terhitung di mana pun).
  - Angka pembuka membawa penyebutnya ("14,3% dari 84 berkas"),
    termasuk berkas tanpa tanggal.
  - Berkas per perusahaan bertumpuk menurut keadaan (habis, mendesak,
    dekat, aman, tanpa tanggal) dengan warna yang sama dengan donatnya;
    tunggakan per modul bertumpuk menurut nada.
  - Dua besaran berbeda satuan (ton & bcm, mm & m³, liter & jam) kini
    digambar sebagai dua grafik bersusun dengan sumbu waktu sejajar —
    sebelumnya satu sumbu, sehingga deret yang kecil tampak datar.
  - Donat status berwarna keadaan dan berlabel rapi (Draf, Kedaluwarsa,
    Dibuka, APD, Khusus B3 …); tingkat risiko urut Tinggi → Rendah.
  - Setiap grafik membawa tabel angkanya ("Lihat angkanya"), yang juga
    menggantikan grafik saat halaman dicetak.
  - Tabel *Keadaan tiap modul* menggantikan tiga kisi kartu: dapat
    disaring (semua / bermasalah / bersih) dan dibuka per modul untuk
    seluruh butirnya; di ponsel dua baris ringkas per modul.
  - Realisasi biaya: bulan yang belum tiba tidak lagi digambar Rp 0.
- **Grafik garis & kolom di seluruh aplikasi**: tanda sumbu berlangkah
  bulat (0, 5, 10 … — bukan 6,25 dan 18,8), satu satuan per sumbu
  ("5 rb, 10 rb", bukan "5.000" di samping "10 rb"), label tepi tidak
  lagi terpotong; cincin persen memakai koma desimal (57,1).

# Update 25 — Halaman depan & katalog memakai palet merek baru

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # build ulang aset; tidak ada migrasi baru
```
Tidak ada migrasi, tabel, atau penjadwal baru — hanya tampilan.

- **Halaman depan** (`/`) dan **katalog** (`/katalog`, juga bagian Harga di
  halaman depan): hitam-cokelat + jingga identitas lama diganti teal
  hitam, abu hangat, teal, dan zaitun-limau merek baru — sama dengan
  halaman masuk. Tombol utama: limau di bidang gelap, teal di bidang
  terang; garis fokus keyboard tetap kontras di keduanya.
- **Warna pilar** (dipakai halaman depan, katalog, halaman pilar, kartu
  modul): tiga warna merek berulang — teal, zaitun, oker tanah tambang —
  menggantikan jingga, cyan, hijau. Ketiganya lolos 4,5:1 sebagai teks di
  atas putih maupun sebagai latar bertulisan putih (jingga lama 2,9:1).
- Logo `/katalog` kini berganti varian saat kepala halaman menjadi terang
  sesudah digulir, dan memakai varian terang di kaki halaman (sebelumnya
  logo putih di atas latar terang, nyaris tak terlihat).
- Aplikasi di balik login belum berubah warna — itu tahap berikutnya.

# Update 24 — Logo baru EQOHSEE, halaman masuk baru, pengunjung situs, ID/EN, Google & Microsoft

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-24.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # composer install (paket baru: laravel/socialite) + migrate + build
```
Satu migrasi baru, hanya MENAMBAH tabel `kunjungan_harian` (tanggal +
jumlah pengunjung; tidak ada IP, agen peramban, atau akun). Tidak ada
tabel lama yang diubah, tidak ada penjadwal baru. Tombol Google/Microsoft
TIDAK muncul sampai kredensialnya diisi (lihat di bawah) — tanpa itu
halaman masuk bekerja seperti biasa.

## Identitas baru
- Lambang dan wordmark resmi (Deep Teal `#0F4C45`, Olive `#7A9E3A`,
  Warm Grey `#D6D8D3`) di seluruh aplikasi: sidebar, halaman depan,
  sertifikat, halaman hukum, favicon, ikon iPhone/Android, gambar
  pratinjau tautan (WhatsApp/LinkedIn) bertuliskan *Integrated Mining
  OHSE & Compliance Platform*. Berkas logo lama dihapus.
- Ikon aplikasi Android ikut diganti di kode (`mobile/`); baru terlihat
  di ponsel sesudah aplikasinya dibangun ulang dan diunggah ke Play
  Store. Tangkapan layar Play Store masih tampilan lama.

## Halaman masuk (dan semua halaman tamu)
- Kartu kaca melayang ala macOS (tiga bintik), foto tambang resmi dengan
  kontur topografi, panel formulir terang. Kaca kiri-bawah tidak pernah
  menutupi unit dump truck (diukur di 1024–2560 px).
- Kaca kiri-bawah berisi angka sungguhan: **pengguna aktif**,
  **pengunjung situs** (+grafik 7 hari dan "+n hari ini"), **modul**
  (pita sebaran per pilar), **aspek OHSE**, jam & tanggal "Sistem aktif".
  Angka nol tidak ditampilkan; jumlah perusahaan pelanggan sengaja tidak
  ditampilkan.
- **Pengunjung situs** dihitung anonim: satu peramban sekali per hari
  (kuki `eq_kunjungan` berisi tanggal saja). Perayap, pratinjau tautan,
  pemantau ketersediaan, dan skrip tidak dihitung. Hitungan mulai dari
  nol pada hari deploy — tidak ada angka karangan. Sudah dicantumkan di
  Kebijakan Privasi (ID & EN).
- **Pilihan bahasa ID / EN** (pil bendera di pojok kanan atas): masuk,
  daftar, lupa & atur ulang sandi, verifikasi surel, dua langkah,
  konfirmasi sandi — termasuk pesan galat dari server dan kotak
  Turnstile. Aplikasi di balik login tetap berbahasa Indonesia.
- Lencana "Koneksi terenkripsi" (hanya di HTTPS) dan "Dilindungi
  Cloudflare Turnstile" (hanya bila Turnstile aktif).

## Masuk & daftar dengan Google / Microsoft (pilihan)
Penyedia membuktikan siapa orangnya (surelnya terverifikasi). Surel yang
sudah punya akun EQOHSEE langsung masuk ke akun itu. Surel yang belum
punya akun diantar ke formulir Daftar dengan surel terkunci (berlaku 15
menit) — akunnya baru dibuat sesudah orangnya melengkapi jabatan dan
perusahaan demo lalu menekan Daftar; tidak ada akun yang dibuat
diam-diam, dan akun baru tetap hanya di perusahaan demo. Akun nonaktif
ditolak; verifikasi dua langkah tetap diminta. Microsoft hanya
mempercayai surel berdomain milik organisasi itu sendiri (menutup celah
"nOAuth"). Satu alamat kembali per penyedia melayani masuk dan daftar.

1. **Google** — console.cloud.google.com → APIs & Services → Credentials →
   *Create credentials* → *OAuth client ID* → *Web application*.
   *Authorized redirect URI*: `https://<domain>/masuk/google/kembali`.
   (Layar persetujuan OAuth: jenis *External*, cakupan `openid`, `email`,
   `profile` saja.)
2. **Microsoft** — entra.microsoft.com → *App registrations* → *New
   registration* → akun organisasi mana pun (atau hanya organisasi Anda).
   *Redirect URI* (Web): `https://<domain>/masuk/microsoft/kembali`.
   *Certificates & secrets* → *New client secret*. Izin API: `User.Read`
   (bawaan).
3. Isi di `.env` VPS, lalu `php artisan config:clear` (atau `bash deploy/deploy.sh`):
   ```
   GOOGLE_CLIENT_ID=...
   GOOGLE_CLIENT_SECRET=...
   MICROSOFT_CLIENT_ID=...
   MICROSOFT_CLIENT_SECRET=...
   # kosong = semua organisasi; isi ID/domain penyewa untuk satu organisasi saja
   MICROSOFT_TENANT_ID=
   ```
   Tombolnya muncul sendiri — di halaman Masuk DAN Daftar — untuk
   penyedia yang kredensialnya lengkap. Mengosongkannya lagi = tombolnya
   hilang, alurnya tertutup (404).
4. Periksa: buka `/login` dan `/register` — tombol Google/Microsoft tampil.
   Selama `.env` belum diisi, keduanya memang tidak tampil (bukan galat).
5. **Bila gagal**, jalankan `php artisan eqohsee:periksa-sso`:
   - *Error 400: redirect_uri_mismatch* (di halaman Google): alamat di
     konsol berbeda dari alamat hijau yang ditampilkan perintah itu
     (http/https, www, garis miring penutup). Samakan — boleh mendaftarkan
     kedua alamat yang disebutkannya. `GOOGLE_REDIRECT_URI` boleh
     dikosongkan (bawaan `/masuk/google/kembali`) atau diisi salah satunya.
   - "Waktu masuk dengan Google habis atau terputus": muat ulang halaman
     masuk lalu coba lagi; bila berulang, betulkan tanda `!` dari perintah
     tadi (APP_URL, SESSION_DOMAIN, SameSite).
   - "… belum disetel dengan benar (invalid_client)": Client ID/Secret di
     `.env` salah atau tertukar.
   Rincian setiap kegagalan tercatat di `storage/logs/laravel.log` (cari
   "Masuk pihak ketiga"). Jangan menulis rute OAuth sendiri di
   `routes/web.php`: aplikasi sudah melayani kedua alamat kembali.

## Sesudah deploy — wajib dikerjakan orang
- Buka halaman masuk sekali dari peramban biasa: kaca kiri-bawah
  menunjukkan pengunjung **1** (Anda) — tanda penghitungnya berjalan.
- Coba pil bahasa → English → muat ulang: tetap English.
- Bila Google/Microsoft dipasang: coba masuk dengan akun yang surelnya
  sudah terdaftar di EQOHSEE.

# Update 23 — Audit SMKP: pembaruan DBEST, Evaluasi Audit, data demo lengkap

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-23.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build

# Opsional — muat ulang data contoh perusahaan demo (mis. PT DEMO) agar
# tiga audit SMKP contoh yang baru (tahun ini dan dua tahun sebelumnya) terpasang:
# Pusat Kendali → Sistem → Perusahaan demo → Muat data contoh.
```
Satu migrasi baru, hanya MENAMBAH tabel `smkp_rata_nasional` (acuan
nasional Surat Edaran; kosong berarti bawaan SE 2022 & SE 2025 berlaku).
Tidak ada tabel lama yang diubah, tidak ada penjadwal baru.

## Audit SMKP — yang baru
- **Evaluasi Audit** (tab baru *Evaluasi* di setiap audit, juga tombol
  *Evaluasi* di Dasbor): tingkat pencapaian dan selisihnya dari audit
  tahun lalu, catatan evaluasi otomatis, grafik capaian tujuh elemen vs
  tahun lalu (klik batang → penilaian elemen), sebaran kategori sub
  elemen (klik irisan → saring peta panas), peta panas capaian sub
  elemen, 10 sub elemen dengan poin hilang terbanyak, temuan per kategori
  & status beserta hitung mundur batas waktu, kinerja FR/SR/ASR/MFR
  terhadap rata-rata nasional, dan hasil elemen terkait yang tidak sejalan.
- **Formulir Kesesuaian otomatis**: setiap butir bernilai penuh menjadi
  satu uraian atas nama perusahaan ("PT X telah menetapkan …"). Auditor
  dapat menyunting, mengeluarkan dari formulir/laporan, atau
  **menjadikannya OFI** dengan justifikasi (tercetak di Formulir
  Rekomendasi & OFI). Uraian tambahan dan OFI lain tetap diisi manual;
  Laporan bagian 5.1.1 memakai daftar yang sama.
- **Kalkulator jumlah sampel** di Rencana Audit (Slovin, √N, triangulasi,
  one sample one population, sensus, persentase, ditetapkan auditor).
  Barisnya ("Jumlah sampel: 55 dari populasi 120 manpower (Slovin, e 10%)")
  ikut tercetak dan dihitung ulang server saat Rencana disimpan.
- **Keterkaitan antar elemen** di halaman Penilaian (panel per sub elemen,
  peringatan bila Kesesuaian ↔ Mayor) dan peta lengkapnya di Kriteria & Acuan.
- **Rata-rata nasional FR, SR, ASR, MFR** (Kriteria & Acuan →
  *Rata-rata nasional*): administrator menambah/memperbarui satu baris per
  tahun Surat Edaran. Tahap I menandai kondisi 4, 5, 7 faktor penyesuaian
  otomatis dari Data Kinerja, menampilkan posisi tiap angka terhadap
  nasional, dan menyediakan **kalkulator FR · SR · ASR · MFR**.
- **Petunjuk pengisian** di setiap bagian Tahap I (A–G).
- Data contoh SMKP: tiga audit (dua selesai, satu berjalan) dengan
  Tahap I lengkap, Rencana Audit (metode & sampel tiap kriteria), penilaian
  bercatatan & berbukti, Formulir Kesesuaian otomatis + OFI, temuan dengan
  tindak lanjut berbagai status (satu sengaja terlambat), daftar hadir,
  dan isian Laporan Audit.

# Update 22 — Aplikasi baru: MERANTI · Reklamasi & Nursery

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-22.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build
php artisan pembelian:katalog  # menambah APP-MERANTI (Rp0, tidak aktif)

# Muat data lembar Google Sheets "MERANTI" — paling mudah lewat halaman
# MERANTI → Data Master → Impor Google Sheets (unggah .xlsx dari ponsel).
# Atau dari terminal, sesudah berkas .xlsx diunggah ke VPS:
php artisan meranti:impor ~/MERANTI.xlsx --perusahaan="Cemerlang Asa Mandiri" --kering   # pratinjau dulu
php artisan meranti:impor ~/MERANTI.xlsx --perusahaan="Cemerlang Asa Mandiri"
```
Satu migrasi baru, hanya MENAMBAH: 25 tabel modul `meranti_*`, tabel
`meranti_log` dan `meranti_setelan`, serta kolom `users.meranti_role`.
Tidak ada tabel lama yang diubah, tidak ada penjadwal baru. Bila nama
perusahaannya cocok dengan lebih dari satu baris, perintah impor
menampilkan daftar ID-nya — ulangi dengan `--perusahaan=ID`.

## MERANTI (`/meranti`, pilar Environment)
Monitoring, Evaluation of Reclamation and Nursery Information —
aplikasi Google Apps Script/Supabase MERANTI v4 dipindahkan utuh ke
EQOHSEE, satu tabel bertipe per modul dengan batas perusahaan.
- **Dashboard Analitik**: total stok bibit, realisasi rehabilitasi DAS
  terhadap target, luas reklamasi dan PKAR, skor keberhasilan Matrik 17;
  tren realisasi per bulan, komposisi P0/P1/P2, realisasi per blok,
  rencana vs realisasi reklamasi, peta spasial, mutasi nursery 30 hari,
  jaminan, dan yang perlu ditangani (stok habis, pengajuan menunggu).
  Saringan tahun.
- **Nursery**: Stok Bibit, Bibit Masuk/Keluar/Kembali/Mati/Rusak, Master
  Tanaman. **Material Stok**: Stok Material, Material Masuk/Keluar.
- **Rehabilitasi DAS**: Progres Mingguan (tahun → bulan → minggu,
  P0 Penanaman · P1 Pemeliharaan I · P2 Pemeliharaan II), **Aktual
  Pencapaian** (Σ realisasi ÷ Σ Target Blok per blok, garis 100%),
  Target Blok, Arsip File Capaian (tombol folder Google Drive), dan Aktual
  Penanaman (lembar "Actual Penanaman" versi lama, tidak dibuang).
- **Reklamasi**: Rencana Reklamasi, **Penilaian Keberhasilan Matrik 17**
  (60% penatagunaan + 20% revegetasi + 20% penyelesaian; > 80 Baik,
  60–80 Sedang, < 60 Buruk — dihitung server, tidak dapat diketik),
  Jaminan Reklamasi.
- **Administrasi**: Surat, Pengajuan Dana & Control Budget, Berita Acara,
  Periode Pengajuan. **Data Master**: Project, Pelaksana, Project Vendor.
- **Peta Spasial**: unggah KML / KMZ / GeoJSON — tiap placemark jadi satu
  fitur, MultiPolygon dipecah, luas dihitung bila tidak disebut; ekspor
  GeoJSON. Dua tampilan: **Satelit 3D** — citra satelit di atas bola dunia,
  medan 3D yang dapat dimiringkan/diputar (klik kanan atau dua jari), kamera
  terbang ke lokasi saat dibuka, batas blok kuning seperti KML di Google
  Earth, popup per fitur, layar penuh — dan **Skema**, digambar tanpa
  internet untuk jaringan site yang tertutup. Bila WebGL atau citranya
  gagal, halaman kembali ke skema dengan sendirinya. Kartu peta di Dashboard
  Analitik ikut satelit dan baru dimuat saat digulir ke layar.
- **Setiap daftar**: cari, saring tahun/bulan, urut kolom, total, tambah /
  ubah / hapus (terkonfirmasi), saran isian dari data master, CSV, cetak.
- **Empat peran MERANTI** (`users.meranti_role`, diatur di Data Master →
  Pengguna & Peran atau form admin pengguna): Data Master (penuh + data
  master, peran, log, impor), EMC (tambah/ubah/hapus), Crew (tambah),
  Manager (lihat). Tanpa peran = bawaan setara Crew; administrator
  EQOHSEE selalu penuh. Semua perubahan tercatat di Log Aktivitas.

## Peta satelit — sumber ubin (`config/meranti.php`)
Bawaannya citra **Esri World Imagery** dan medan **Terrain Tiles (AWS Open
Data)**; peramban pengguna mengambilnya langsung, jadi perangkatnya perlu
internet (servernya tidak). Host di config otomatis menjadi kelonggaran CSP
`img-src`/`connect-src` — tidak pernah `script-src`. Pustaka petanya
(MapLibre GL) dan pekerjanya disajikan dari server sendiri.
```dotenv
MERANTI_PETA_SATELIT_AKTIF=true           # false = hanya peta skema
MERANTI_PETA_SATELIT=https://…/{z}/{y}/{x}  # ganti penyedia citra (mis. kunci ArcGIS/MapTiler)
MERANTI_PETA_LABEL=                       # kosong = tanpa label nama tempat
MERANTI_PETA_MEDAN=                       # kosong = tanpa medan 3D
```
Untuk pemakaian berat atau komersial, daftarkan kunci di penyedia citra
(ArcGIS Location Platform, MapTiler, dsb.) dan pakai alamatnya di atas;
sesudah mengubah .env jalankan `php artisan config:cache`.

## Data dari Google Sheets "MERANTI"
Data tidak ikut di repositori — data operasional perusahaan tempatnya di
basis data, bukan di riwayat Git. Pindahkan lewat **Data Master → Impor
Google Sheets**:
1. Buka lembar Google Sheets **MERANTI** → File → Download → Microsoft
   Excel (.xlsx). Di aplikasi Google Sheets ponsel: ⋮ → Bagikan & ekspor →
   Simpan sebagai → Excel.
2. Pilih perusahaan tujuan (administrator: pemilih perusahaan di atas),
   unggah berkasnya, tekan **Impor berkas**.
- Setiap lembar ("MERANTI - Stok Bibit", "MERANTI - Peta Spasial", …)
  masuk ke modulnya; nama lembar yang terpotong 31 karakter tetap
  dikenali; lembar "Actual Penanaman" versi lama masuk ke Aktual Penanaman;
  Log Aktivitas lama ikut sebagai riwayat. **Lembar Users tidak dimuat** —
  akun MERANTI lama tidak dipindahkan; beri peran kepada akun EQOHSEE.
- Aman diulang: baris membawa asal (`stok_bibit#7`) dan diperbarui, bukan
  digandakan; data yang diketik langsung di EQOHSEE tidak disentuh.
- Jalan lain: tautan lembar yang dibagikan "siapa saja yang memiliki link"
  (server mengambilnya sendiri), atau **CSV dari tombol Export CSV MERANTI**
  (satu modul per berkas, dikenali dari nama berkasnya).
- Lembar Google Sheets versi Apps Script **tidak memuat Progres Mingguan dan
  Target Blok** (dibuat MERANTI v4 versi Supabase). Bila datanya ada di
  aplikasi MERANTI Supabase, ekspor CSV kedua modul itu dari sana lalu
  unggah di halaman Impor — Aktual Pencapaian baru terisi sesudahnya.

## Sesudah deploy — wajib dikerjakan orang
1. **Impor lembar MERANTI** (langkah di atas) untuk PT Cemerlang Asa
   Mandiri, lalu periksa angkanya di Dashboard Analitik.
2. **Beri peran MERANTI**: minimal satu Data Master per perusahaan; EMC
   untuk yang boleh mengubah/menghapus; Manager untuk yang hanya melihat.
3. **Isi folder Google Drive** arsip capaian di halaman Arsip File Capaian
   (tombol "Atur folder Drive").
4. **Aktifkan APP-MERANTI** di katalog pembelian untuk perusahaan yang
   memakainya.

---

# Update 21 — Aplikasi baru: Rehabilitasi DAS

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-21.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build
php artisan pembelian:katalog  # menambah APP-RDAS (Rp0, tidak aktif)
php artisan demo:pasang        # opsional: data contoh rehabilitasi DAS
```
Satu migrasi baru, hanya MENAMBAH tabel `rdas_*` (ppkh, blok, petak,
pantau, kegiatan, penilaian, laporan, kejadian). Tidak ada tabel lama
yang diubah, tidak ada penjadwal baru — fase blok, sisa waktu kewajiban,
dan keadaan laporan semesteran dihitung dari tanggal setiap kali dibaca.

## Rehabilitasi DAS (`/rehab-das`, pilar Environment)
Diadaptasi dari bahan Bimtek RDAS BPDAS Mahakam Berau (24 November 2026)
dan modul RehabDAS, mengacu PP 26/2020, Permen LHK P.59/2019, Permen LHK
7/2021, Permenhut P.60/2009, Permen LHK 10/2022, dan SE MenLHK 1/2024.
- **Kewajiban PPKH**: luas kewajiban dihitung otomatis 1 : 1 luas PAK
  (rasio dapat diubah), batas penyelesaian ½ jangka waktu PPKH (> 5 tahun)
  atau ½N + 1 tahun (≤ 5 tahun), sisa hari aman / mendesak (≤ 180 hari) /
  lewat. Corong kewajiban → ditetapkan → ditanam → diserahterimakan.
- **Lokasi & petak tanam**: blok dengan SK penetapan lokasi, DAS/Sub-DAS,
  fungsi kawasan, ekosistem (daratan, riparian, mangrove, gambut),
  jarak tanam dan kerapatan, komposisi jenis (lokal ≥ 40%, cepat tumbuh
  ≤ 60%), RKP, kontraktor, dan anggaran. Poligon petak dapat ditempel
  sebagai GeoJSON atau daftar "lat, lng"; peta poligon interaktif
  (geser, perbesar, warna menurut fase atau persen tumbuh) dan ekspor
  GeoJSON.
- **Fase TIDAK dipilih**: P0 / P1 / P2 / siap dinilai diturunkan dari
  tanggal tanam; penilaian dan serah terima dari status permohonan.
- **Petak Ukur**: intensitas sampling 5%, PU 0,1 ha; persen tumbuh,
  batang sehat/ha, status berhasil (≥ 80%) / peringatan (75–80%) /
  sulam (< 75%) dan kebutuhan bibit sulam dihitung langsung di form.
- **Kegiatan lapangan** (penanaman, penyulaman, pemupukan, penyiangan,
  patroli, sekat bakar, dll.) dengan HOK, bibit, dan biaya; verifikasi
  empat mata — pencatat tidak dapat memverifikasi sendiri, penolakan
  wajib beralasan.
- **Kelayakan penilaian 10 prasyarat** (SK penlok, RKP, usia ≥ 36 bulan,
  tumbuh ≥ 75%, ≥ 500 batang sehat/ha, geotagging 100% tanpa duplikasi,
  petak berpeta, tidak ada gangguan terbuka, laporan tertib, komposisi).
  Blok yang belum memenuhi tidak dapat diajukan.
- **Penilaian & BAST**: SK tim penilai → hasil tim (berhasil bila ≥ 75%
  dan ≥ 500 batang sehat/ha) → BAST. Serah terima dapat bertahap; blok
  selesai bila seluruh tahap BAST menutup luasnya.
- **Laporan semesteran** (31 Juli & 31 Januari) dengan status tepat /
  terlambat / jatuh tempo; **kejadian & sanksi** 4 tahap (teguran I–III,
  pembatalan lokasi, pencabutan PPKH, penindakan hukum). Kebakaran tidak
  dapat ditutup sebelum dilaporkan dan exit strategy dipilih (pemeliharaan
  lanjutan/penanaman ulang, pengusulan relokasi, atau serah terima
  bertahap).
- **Reklamasi & RURH**: luas terganggu vs direklamasi dan nilai
  keberhasilan (baik ≥ 80, sedang 60–79, buruk < 60).
- **Dasbor**: corong kewajiban, peta poligon, sebaran fase, tren persen
  tumbuh per kuartal, histogram petak, HOK/bibit/biaya per bulan,
  komposisi jenis, serapan biaya vs progres fisik, dan peringatan
  (batas mendekat, petak wajib sulam, laporan terlambat). Ekspor CSV.

## Sesudah deploy — wajib dikerjakan orang
1. **Daftarkan setiap PPKH** di **Kewajiban PPKH** (nomor & tanggal SK,
   jangka, luas PAK). Jadwal laporan semesteran terbentuk otomatis sejak
   tahun SK; tandai yang sudah dikirim.
2. **Samakan angka batas** di `app/Support/Rdas/Katalog.php` bila
   BPDAS setempat memakai ketentuan lain (mis. kerapatan 1.100 batang/ha
   untuk mangrove, ambang peringatan 180 hari).
3. **Aktifkan APP-RDAS** di katalog pembelian untuk perusahaan pemegang
   PPKH.

---

# Update 20 — Aplikasi baru: Lifting & Rigging Management

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-20.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + build
php artisan pembelian:katalog  # menambah APP-ANGKAT (Rp0, tidak aktif)
php artisan demo:pasang        # opsional: data contoh pengangkatan
```
Satu migrasi baru, hanya MENAMBAH tabel `angkat_*` (alat, gear, riksa,
rencana, kajian, jejak). Tidak ada tabel lama yang diubah, tidak ada
penjadwal baru — status kelayakan crane dan alat bantu dihitung dari
tanggal riksa uji setiap kali dibaca.

## Lifting & Rigging Management (`/pengangkatan`, pilar Safety & Engineering)
Diadaptasi dari LiftGuard Mining Pro (Permenaker 8/2020 tentang K3
Pesawat Angkat & Angkut, Kepmen ESDM 1827 K/30/MEM/2018, ASME B30.5 /
B30.9 / B30.26, BS 7121) untuk pengangkatan di tambang.
- **Register PAA & alat bantu**: crane (mobile, crawler, overhead, truck
  crane, hoist) dengan SUKET dan operator ber-SIO; sling, rantai,
  webbing, shackle, spreader dengan WLL, faktor keamanan, dan kode warna
  triwulan. Status efektif: layak / segera riksa (≤ 30 hari) /
  kedaluwarsa / karantina / afkir.
- **Riksa uji**: beban uji dihitung otomatis (crane 125% statis + 110%
  dinamis 10 menit; sling/rantai/shackle 200% 5 menit; spreader 125%),
  butir visual & fungsi per kategori, ukuran (keausan, kawat putus,
  pemuluran rantai, bukaan kait, deformasi), NDT. Putusan TIDAK dipilih
  pemeriksa: satu butir kritis gagal, NDT cacat, atau satu ukuran
  melewati batas ASME → TIDAK LAYAK DIGUNAKAN dan alat langsung
  dikarantina (label merah). Laporan siap cetak dengan riwayat uji.
- **Rencana & simulasi**: beban kotor (bersih + rigging + kait) × DAF,
  kapasitas pada radius & boom, utilisasi (batas 85%, tandem 75%,
  man-basket 50%), tegangan kaki sling (sudut, CoG asimetris, hitch,
  spreader), tekanan outrigger vs daya dukung tanah tambang, ruang bebas
  ujung boom, angin, jarak SUTT. Klasifikasi rutin/rekayasa/kritis
  otomatis, simulasi 4 fase → GO / GO bersyarat / NO-GO, kurva beban
  interaktif dengan radius maksimum aman dan berat maksimum.
- **Alat yang tidak layak digunakan tidak dapat dipilih** — crane
  ber-SUKET habis atau sling yang dikarantina ditolak saat rencana
  disimpan, dan disembunyikan dari pilihan form.
- **Kajian teknis 6 pilar** (geoteknik, PAA, rekayasa, lingkungan
  tambang, kompetensi, IBPR/JSA): butir yang terbukti dari angka dinilai
  sistem; butir lapangan dinilai peninjau. Dihitung ulang setiap rincian
  dibuka selama rencana belum disetujui.
- **Alur persetujuan** draf → diajukan → disetujui → selesai. NO-GO
  dan kajian "tidak memenuhi" tidak dapat diajukan; pengangkatan kritis
  wajib seluruh butir lapangan terisi dan disetujui KTT; pembuat tidak
  dapat menyetujui rencananya sendiri; penolakan wajib beralasan.
- **Dasbor**: pengangkatan per bulan per klasifikasi, sebaran beban vs
  radius (klik untuk membuka), histogram utilisasi, radar 6 pilar, alat
  bantu per status, Pareto penyebab tidak layak riksa uji, jadwal 14 hari,
  dan riksa uji yang jatuh tempo. Ekspor CSV rencana.

## Sesudah deploy — wajib dikerjakan orang
1. **Daftarkan crane dan alat bantu** di **Register PAA & Alat Bantu**,
   lalu catat riksa uji terakhir masing-masing. Alat yang baru didaftarkan
   belum ber-SUKET dan tidak dapat dipilih di rencana sampai riksa ujinya
   dicatat LAYAK.
2. **Samakan angka batas** di `app/Support/Angkat/Katalog.php` bila
   prosedur perusahaan lebih ketat (mis. utilisasi kritis 70%, angin
   maksimum 30 km/jam).

# Update 19 — Aplikasi baru: Scaffolding Management & Life Cycle Assessment

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-19.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # migrate + lca:pasang + build
php artisan pembelian:katalog  # menambah APP-PERANCAH & APP-LCA (Rp0, tidak aktif)
php artisan demo:pasang        # opsional: data contoh kedua aplikasi
```
Dua migrasi baru, keduanya hanya MENAMBAH tabel: `perancah_*` (unit,
hitung, kajian, inspeksi, tag) dan `lca_*` (faktor, studi, inventori,
hasil, skenario, jejak). Tidak ada tabel lama yang diubah.

## Scaffolding Management (`/perancah`, pilar Safety)
Diadaptasi dari ScaffGuard Pro (OSHA 1926 Subpart L, BS EN 12811-1,
Permenaker 01/MEN/1980) untuk tambang dan fasilitas pengolahannya.
- **Daftarkan & Hitung**: kalkulator BoM (standard, ledger, transom,
  bracing, plank, coupler, tangga), beban mati/hidup, beban kaki, faktor
  keamanan, rasio H/B, tekanan tumpuan — dihitung server dan tampil
  langsung bersama sketsa tampak depan. GPS diambil dari perangkat.
- **Kajian kelayakan** lima kriteria: SF ≥ 4, H/B & ikatan, daya dukung
  tumpuan, angin & desain khusus (> 15 m / kantilever wajib P.E.), dan
  proteksi jatuh.
- **Inspeksi 16 butir** di ponsel, tombol besar, putusan tag berubah
  seketika: satu butir KRITIS gagal = merah.
- **Scafftag otomatis** hijau/kuning/merah — warnanya diputuskan sistem,
  tidak dapat dipilih tangan; hijau hanya bila kajian layak DAN inspeksi
  lulus penuh. Berlaku 7 hari; kartu siap cetak dengan QR.
- **Verifikasi QR tanpa masuk** di `/scafftag/{token}`: menjawab "layak
  digunakan / tidak layak digunakan" dari tag yang BERLAKU saat dipindai.
- **Daftar & Peta** titik pemasangan (tanpa ubin peta dari luar), ekspor
  GeoJSON & CSV; dasbor kepatuhan inspeksi, tren 12 minggu, Pareto butir
  gagal, zona, dan material terpasang.
- **Penjadwal**: `perancah:kedaluwarsa` tiap jam (menit ke-7) menurunkan
  tag yang lewat 7 hari menjadi merah. Pratinjau: `php artisan
  perancah:kedaluwarsa --pratinjau`. Pastikan cron `schedule:run` aktif.

## Life Cycle Assessment (`/lca`, pilar Environment)
Diadaptasi dari EcoTrace LCA (ISO 14040/14044, ISO 14067) untuk produk
tambang (batubara, nikel, emas, batu gamping).
- **Studi** goal & scope: unit fungsional, batas sistem (cradle-to-gate /
  grave / gate-to-gate / cradle-to-cradle), metode, alokasi, cut-off.
- **Inventori lima tahap** (ekstraksi, angkutan, pengolahan, distribusi,
  akhir hidup) dengan pratinjau dampak langsung, konversi satuan, t·km,
  alokasi, konten daur ulang, dan pedigree matrix → DQR & ketidakpastian.
- **Tarik dari Energy Performance**: solar per kategori alat, listrik,
  genset, ANFO/emulsi, bensin, LPG — dibagi produksi periode studi.
- **LCIA enam kategori** (GWP100, asidifikasi, eutrofikasi, kelangkaan
  air, energi kumulatif, ozon), matriks kategori × tahap, hotspot Pareto,
  radar profil dampak.
- **Simulator skenario** lima tuas (PLTS, efisiensi BBM, logistik,
  material, limbah) dengan nilai karbon Rp dan potensi EU CBAM.
- **Tinjauan kritis ISO 14044**, alur draf → tinjauan → terverifikasi →
  terbit, pembuat tidak dapat memverifikasi sendiri, studi terverifikasi
  dikunci (revisi = versi baru), jejak audit.

## Sesudah deploy — wajib dikerjakan orang
1. **Cocokkan faktor LCA** di **Life Cycle Assessment → Faktor Dampak**.
   Pustaka bawaan (`lca:pasang`) bertanda "belum dicocokkan"; faktor grid
   per sistem kelistrikan terutama harus disamakan dengan penetapan
   Ditjen Gatrik terbaru. Faktor yang sudah dicocokkan tidak ditimpa
   saat `lca:pasang` dijalankan lagi.
2. **Kapasitas tiang** di `App\Support\Perancah\Katalog::JENIS` adalah
   nilai tipikal; samakan dengan lembar data pabrikan sistem perancah
   yang dipakai kontraktor sebelum hasil kajian dijadikan acuan.

# Update 18 — Carbon Management jadi aplikasi sendiri, tampilan Energi & Karbon diperbarui

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh          # tidak ada migrasi baru; cukup pull + build
php artisan pembelian:katalog  # menambah butir APP-KARBON (Rp0, tidak aktif)
```
Tidak ada perubahan skema. Yang berubah:

- **Carbon Management** kini aplikasi terpisah di pemilih aplikasi
  (pilar Environment), dengan dasbornya sendiri di `/karbon`: jejak karbon
  Scope 1–3, intensitas tCO₂e/ton, komposisi scope, emisi bulanan, kategori
  IPCC, sumber emisi terbesar, emisi per gas, jalur dekarbonisasi, biaya
  karbon tiga skenario harga, aksi mitigasi, dan kewajiban pelaporan emisi.
  Halamannya pindah dari Energy Performance:

  | Lama | Baru |
  |---|---|
  | `/energi/grk` | `/karbon/inventaris` |
  | `/energi/grk/batas` | `/karbon/batas` |
  | `/energi/grk/scope3` | `/karbon/scope3` |
  | `/energi/grk/mitigasi` | `/karbon/mitigasi` |
  | `/energi/faktor` | `/karbon/faktor` |
  | `/energi/karbon` | `/karbon/inventaris` |

  Alamat lama **dialihkan permanen (301)**, jadi markah dan tautan di
  laporan lama tetap sampai. Data aktivitas (BBM, listrik, produksi) tetap
  diinput di Energy Performance; Carbon Management membaca dan
  menghitungnya dengan mesin yang sama dengan laporan GRK resmi.
- **Tampilan Energi & Karbon**: panel utama bergradien dengan siluet
  tambang dan motif kontur, kartu KPI berwarna per kategori dengan ikon,
  status target, arah perubahan terhadap tahun lalu, dan sparkline; Control
  Tower direksi mendapat ringkasan status di bagian atas. Ikon dari Lucide
  (ISC), disimpan lokal — tidak memanggil CDN.
- **Perbaikan angka**: saat administrator memilih satu perusahaan di
  "perusahaan dilihat", catatan BBM kini ikut tersaring (sebelumnya
  terjumlah dari semua perusahaan); grafik harian tidak lagi bergerigi
  karena format tanggal campuran; tahun berjalan pada jalur dekarbonisasi
  diproyeksikan setahun penuh, bukan dibandingkan mentah dengan target
  tahunan; peringkat unit boros membandingkan tiap unit dengan rata-rata
  kategori di perusahaannya sendiri.
- **Data contoh** Energi & Karbon dibuat ulang agar realistis (armada
  PC2000/HD785/D375A, produksi ±4.800 t/hari, genset musim hujan, PLTS,
  rekonsiliasi BBM, baseline & target). Muat ulang perusahaan contoh bila
  ingin melihatnya: `php artisan demo:pasang` (hanya menyentuh perusahaan
  contoh).

# Update 17 — Modul Manajemen Energi & Karbon (PRD/FSD Energi-Karbon)

```bash
# Di VPS, dari /var/www/EQOHSEE
cp database/database.sqlite ~/cadangan-sebelum-update-17.sqlite   # pgsql: pg_dump
bash deploy/deploy.sh          # menjalankan migrate, energi:pasang, build
```
Atau manual:
```bash
git pull && composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan energi:pasang      # paket faktor bersama — WAJIB, aman diulang
npm ci && npm run build && php artisan optimize:clear
```
Dua migrasi baru, keduanya hanya MENAMBAH: 15 tabel `energi_*`, kolom alur
(status, sumber data, verifikator, site, persen FAME) pada lima tabel
catatan harian, kolom M&V pada `energy_opportunities`, kolom status
persetujuan pada `energy_baselines`, dan `users.energi_role`. Baris lama
diberi status **terverifikasi**; baseline lama **disetujui BOD**.

## Sesudah deploy — wajib dikerjakan orang
1. **Cocokkan faktor acuan.** `energi:pasang` memasang nilai bawaan IPCC
   2006 (NCV, EF CO₂/CH₄/N₂O), GWP AR5/AR6, campuran B30–B50, dan konversi
   TOE/SBM. Yang bertanda **"perlu dicocokkan"** (densitas, NCV FAME,
   harga, faktor grid, ANFO) disebut perintahnya di akhir keluaran. Buka
   **Energi → Registri Faktor** dan ganti/cocokkan dengan dokumen sumbernya.
2. **Faktor grid per sistem.** Yang terpasang hanya nilai warisan 0,87
   tCO₂e/MWh. Salin nilai per sistem ketenagalistrikan dari lampiran Kepmen
   ESDM 163.K/HK.02/MEM.S/2021 (atau penetapan terbaru Ditjen Gatrik) sebagai
   versi faktor `listrik_pln / ef_grid` berwilayah, lalu isi **sistem grid**
   tiap site di Master Data.
3. **Tetapkan peran** di Admin → Pengguna → *Peran Energi & Karbon*:
   operator, verifikator, manajer_energi, petugas_grk, keuangan, bod,
   auditor_tamu. Akun **tanpa** peran tetap dapat menginput seperti
   sebelumnya; fitur tata kelola (faktor, kunci periode, laporan, Control
   Tower) hanya terbuka bagi peran yang sesuai dan administrator.
4. **Atur Manajemen Energi → Pengaturan**: kategori pengguna energi
   (ambang 4.000/6.000 TOE — kategorisasi tambang belum dipastikan [A-01]),
   sistem grid bawaan, emiten (POJK 51/PSPK 2), target dekarbonisasi.

## Yang baru di menu Energy Performance
- **Input Lapangan**: formulir *Gas & Energi Lain* (bensin, LPG, gas alam,
  ANFO/emulsi, refrigeran, SF₆), site, persen FAME per pengiriman, sumber
  data. Baris baru berstatus *diajukan* sampai diverifikasi.
- **Karbon & GRK**: inventarisasi Scope 1/2 (location & market-based)/3,
  per gas (CO₂, CH₄, N₂O, HFC, PFC, SF₆), CO₂ biogenik FAME terpisah,
  ketidakpastian IPCC Approach 1; batas organisasi & tahun dasar; Scope 3
  per kategori (kat. 11 disajikan terpisah); registri aksi mitigasi SRN PPI;
  registri faktor berversi dengan persetujuan & uji dampak.
- **Manajemen Energi**: status wajib PP 33/2023 (TOE tahun lalu, proyeksi),
  checklist Permen ESDM 8/2025, Manajer & Auditor Energi bersertifikat,
  program konservasi, audit energi + rekomendasi (tenggat 3 tahun, masuk
  Tindak Lanjut), monev; EnPI/EnB regresi ISO 50006; Pareto SEU.
- **Pelaporan**: verifikasi massal & kunci periode bulanan (4 syarat),
  koreksi pasca-kunci; Pusat Pelaporan 10 templat (Laporan Manajemen Energi
  ke ESDM, Monev, Inventarisasi GRK, ISO 14064-1, PROPER, Laporan
  Keberlanjutan, PSPK 2, SRN PPI, kinerja bulanan, board pack) dengan alur
  draf → diajukan → disetujui → terbit, snapshot beku ber-hash SHA-256,
  ekspor XLSX/CSV/JSON dan cetak PDF; kalender kepatuhan.
- **Kontrol Direksi → Control Tower** (`/energi/bod`): kartu KPI ber-RAG,
  filter di alamat, tren & proyeksi akhir tahun, jalur dekarbonisasi, peta
  panas kepatuhan, drill-down sampai catatan harian + faktornya, pusat
  peringatan, portofolio inisiatif, eksposur biaya karbon, simulator
  skenario, instruksi BOD (→ Tindak Lanjut), persetujuan target, board pack,
  mode layar besar.

## Perubahan perilaku yang perlu diketahui
- Angka GJ/tCO₂e/Rp di halaman lama kini dihitung dari registri faktor:
  1 L solar B0 = 36,12 MJ (sebelumnya 35,8; selisih ±0,9%), dan solar
  dengan FAME dipisah CO₂ fosil vs biogenik — emisi B50 per liter hampir separuh dari
  angka lama. Jalankan Pusat Pelaporan untuk perbandingan.
- **Hapus unit alat** yang sudah punya catatan BBM kini **menonaktifkan**
  unit, bukan menghapus catatannya (cacat D5).
- Peluang hemat berstatus **selesai** mensyaratkan hasil M&V (IPMVP A–D).
- Kalkulator energi menghitung di server (cacat D2); bug status peluang
  `diusulkan` diperbaiki (D1).

## Penjadwal
`energi:pengingat` harian 07:10 (zona aplikasi): tenggat kewajiban H-60,
H-30, H-7, H-1, terlambat; sertifikat manajer/auditor energi H-90, H-30.
Pratinjau tanpa mengirim: `php artisan energi:pengingat --pratinjau`.

## Belum termasuk (PRD §4.2 / fase F4)
Aplikasi seluler Flutter, ingest API bertoken untuk FMS/flow meter, akses
tamu verifikator bertoken, notifikasi dorong, dan integrasi API portal
pemerintah (POME/SRN PPI) — v1 menyediakan berkas siap unggah.

# Update 16 — Celah keamanan npm ditutup, Node 24 LTS

```bash
# Di VPS, dari /var/www/EQOHSEE
bash deploy/deploy.sh
```
Tanpa migrasi. `npm audit` kini 0 (sebelumnya 7: 2 critical, 4 high,
1 moderate) — Vue 3.5.45, Vite 8.3.8, concurrently 9.2.5, beserta
shell-quote, source-map-js, dan postcss-selector-parser di dalamnya.

Peringatan `EBADENGINE` (pdfjs-dist, nanoid) muncul karena VPS memakai
Node 20 bawaan Debian, yang sudah habis masa dukungannya April 2026.
`deploy.sh` kini memeriksa versinya: bila di bawah 22.13, ia memasang
Node 24 LTS dari repositori NodeSource SEKALI (sebelum situs diturunkan),
lalu deploy berikutnya melewatinya. Bila pemasangannya gagal, repositori
itu dicabut lagi, Node lama dipulihkan, dan deploy tetap berlanjut.
Jalur lain: `EQOHSEE_NODE_MAYOR=22 bash deploy/deploy.sh`.

Memasangnya sendiri tanpa deploy:
```bash
curl -fsSL https://deb.nodesource.com/setup_24.x | bash -
apt-get remove -y npm; apt-get install -y nodejs
node -v   # v24.x
```

# Update 15 — Fitur audit DBEST: susunan kegiatan, simpan otomatis, akses, grup

```bash
# Di VPS, dari /var/www/EQOHSEE (atau dari mesin lokal: bash deploy/kirim.sh)
cp database/database.sqlite ~/cadangan-sebelum-update-15.sqlite   # pgsql: pg_dump
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize:clear
```
Dua migrasi baru, keduanya hanya MENAMBAH: tabel `audit_akses` dan kolom
`lingkup`, `perusahaan_luar`, `jenis_luar` pada `smkp_audits`. Data lama
tidak diubah.

## Rencana Audit — susunan kegiatan terstruktur
- Tiap sesi: tanggal, waktu, **metode**, **area**, **fungsi/jabatan**,
  **kriteria** (mis. `I.1, III.2.1` atau `1.1, 3.2.1`), kegiatan lain, dan
  auditor. Lembar cetak dan unduhan Word menyusunnya seperti formulir:
  "1. Audit Elemen I Kebijakan — Sub Elemen 1.1, 1.5". Baris lama tetap terbaca.
- **Unduh templat Excel / Unggah Excel** di bagian susunan kegiatan. Hasil
  unggahan masuk ke formulir dan baru tersimpan setelah Simpan.
- Sampel per kriteria boleh multi-baris. Tulis "Wawancara 5 orang:" lalu
  rinciannya ("2 orang KTT", "3 orang Operator") — jumlahnya dicocokkan.

## Simpan otomatis formulir audit
Tahap I, Rencana Audit, Penilaian, Isian Laporan, dan Formulir tersimpan
otomatis beberapa detik setelah berhenti mengetik ("Tersimpan otomatis
pukul …"). Bila isian sudah diubah akun/tab lain, simpan otomatis berhenti
agar tidak saling menimpa — muat ulang halaman, atau tekan Simpan untuk
menimpanya. Ketikan yang belum tersimpan ditawarkan kembali saat halaman
dibuka lagi.

## Word
Unduhan Word kini Arial 11 pt; **Laporan Audit Arial 12 pt**.

## Aturan Akses Audit (Pusat Kendali → Aturan Akses Audit)
Per perusahaan: **auditor** yang boleh mengaudit dan **pengunggah data**
yang mengunggah bukti/menjawab temuan. Perusahaan tanpa penugasan tetap
memakai aturan lama — tidak ada yang berubah sampai Anda mulai menugaskan.
Auditor dari luar grup (mis. konsultan) yang ditugaskan ikut menjangkau
audit perusahaan itu saja. Satu akun tidak boleh menjadi auditor sekaligus
pengunggah perusahaan yang sama.

## Audit SMKP → Perusahaan Grup (administrator)
Audit perusahaan satu grup dengan **nama diketik manual** (Pemegang IUP /
Jasa pertambangan). Isinya lengkap seperti audit biasa, tetapi tidak ikut
Daftar Audit, Dasbor, statistik, tindak lanjut lintas audit, lonceng, dan
pengingat email.

# Update 14 — Dasbor SMKP, RTP Audit Lingkungan, Miners ala DBEST

```bash
# Di VPS, dari /var/www/EQOHSEE (atau dari mesin lokal: bash deploy/kirim.sh)
cp database/database.sqlite ~/cadangan-sebelum-update-14.sqlite   # pgsql: pg_dump
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize:clear
```
Dua migrasi baru, keduanya hanya MENAMBAH (tidak mengubah data lama):
`env_audit_rtps` (tabel baru) dan kolom `sebab_nonaktif`,
`rekomendasi_rekrut`, `nonaktif_oleh` pada `mnr_pekerja` + tabel
`mnr_pelanggaran`.

Acuan modul audit kini **DBEST** (keputusan pemilik, 16 Nov 2026).

## Audit SMKP → Dasbor (baru)
Menu **Audit SMKP → Dasbor** (`/smkp/dasbor`), port dasbor v2 DBEST:
KPI per babak, rata-rata nilai akhir dan selisihnya terhadap tahun
pembanding (pilih tahun atau "tanpa pembanding"), tren empat tahun,
sebaran tingkat, sorotan otomatis, benchmark per perusahaan dengan rincian
tujuh elemen, radar elemen, temuan per elemen & kategori, analisis temuan
& tindak lanjut (Top 10 sub-elemen, status, tren per bulan/kuartal/tahun),
tindakan mendesak, agenda 30 hari, dan **Ekspor Excel** empat lembar.
Hanya audit dalam jangkauan pengguna yang dihitung.

## Audit Lingkungan → RTP (baru)
Tombol **⚑ RTP** di ikhtisar audit (`/audit-lingkungan/{id}/rtp`).
- Kriteria dengan nilai **verifikasi 0–2** otomatis menerbitkan RTP saat
  nilai disimpan; naik ke 3 menutup/menghapusnya.
- Auditee mengisi rencana, PIC, target, lalu mengunggah bukti (otomatis
  diajukan). Auditor (admin/auditor) **Setujui** sekaligus memberi nilai
  baru, atau **Tolak** dengan alasan.
- **Aturan target:** nilai hanya dapat naik bila diverifikasi paling
  lambat pada target selesai RTP. Target yang sudah lewat hanya dapat
  diubah auditor.
- Audit lama: migrasi menerbitkan RTP untuk nilai verifikasi 0–2 yang sudah ada.

## Miners — isi mengikuti DBEST
- **Menu** disusun seperti bilah samping DBEST: Register, Penambahan,
  History, Outstanding, Master Data, Master Penambahan, Monitoring,
  Aktivitas. SPIP/Uji Kelayakan/Unit Commissioning menaut ke modul KO;
  Hazard Report, Inspeksi, Perizinan Kerja, Cuti Tahunan, dan Field Break
  (Pengumuman) menaut ke modulnya masing-masing.
- **Riwayat Karyawan** (Miners → Monitoring): cek orang lewat NIK/nama
  lintas perusahaan **dalam satu grup IUP** (induk + mitranya), daftar
  karyawan nonaktif beserta alasan & rekomendasi rekrut kembali, dan
  rekap pelanggaran. Catatan pelanggaran dari mitra **menunggu
  verifikasi** admin/HSE IUP sebelum terlihat perusahaan lain. NIK
  perusahaan lain disamarkan. Data pribadi (UU 27/2022): hanya untuk
  pertimbangan rekrutmen dan keselamatan kerja.

# Update 13 — Audit SMKP baru dan Kelayakan Karyawan (Miners) baru

```bash
# Di VPS, dari /var/www/EQOHSEE (atau dari mesin lokal: bash deploy/kirim.sh)
cp database/database.sqlite ~/cadangan-sebelum-update-13.sqlite   # pgsql: pg_dump
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize:clear
php artisan storage:link        # hanya bila public/storage belum ada
```
`deploy/deploy.sh` mengerjakan semua langkah itu (termasuk cadangan database
otomatis sebelum migrasi, `npm ci`, dan `storage:link`) — pakai `kirim.sh`
bila biasanya deploy dari mesin lokal. Tanpa `storage:link`, logo pada kartu
cetak mengembalikan 403.

## Sebelum migrasi — wajib
Data SMKP lama **dipindahkan ke struktur baru**. Cadangkan database, lalu
**latih migrasinya pada salinan data produksi** dulu. Data lama yang tidak
punya padanan disimpan utuh di tabel arsip `smkp_arsip_eqohsee`
(kolom `asli`); jangan dihapus sebelum audit lama diperiksa di aplikasi baru.
Jalur pembaruan dari versi sebelumnya sudah dilatih dengan data contoh di
SQLite, PostgreSQL 16, dan MariaDB 10.11. Migrasi selesai tanpa galat,
jumlah datanya sama di ketiganya, dan `migrate:rollback` juga berjalan.
MySQL 8 belum diuji.

## Audit SMKP (menu: Audit SMKP)
Modul diganti dengan alur audit baru (porting Aurorasys). Menu sampingnya:
**Daftar Audit**, **Audit Baru**, **Tindak Lanjut Temuan**, **Kriteria &
Acuan**. Langkah per audit dibuka dari halaman audit itu sendiri:
Tahap I (Permulaan Audit), Rencana Audit, Rapat, Penilaian per elemen,
Bukti, Temuan, Formulir, Laporan. Status audit berjalan lewat tiga tahap:
Tahap I — Permulaan Audit, Tahap II — Audit Lapangan, dan Pelaporan.
Kriteria memakai `resources/data/smkp/elemen.json`: 7 elemen, 100 butir,
nilai maksimal 339.

- **Cetak:** paket tujuh formulir (Rencana Audit, Kriteria Audit,
  Kesesuaian, Ketidaksesuaian & Tindak Lanjut, Rekapitulasi, Rekomendasi &
  OFI, Rencana Tindak Lanjut), ditambah berita acara dan daftar hadir rapat.
- **Asisten AI** (rekomendasi, akar masalah, RTP): hidup setelah kunci API
  diisi di **Pusat Kendali → Integrasi AI** (`/admin/ai`). Tanpa kunci,
  asisten mati; bagian lain tidak terpengaruh.
- **Kop formulir per perusahaan:** Admin → Kelola Perusahaan → isian
  **Kop Formulir Audit SMKP**. Kosong berarti kop bawaan EQOHSEE.
- **Peran:** dipegang `users.audit_role` — `auditor` (menyusun audit) atau
  `company` (auditi: unggah bukti dan tindak lanjut). Migrasi memberi peran
  auditor kepada **semua akun non-admin yang belum berperan audit**.
  **Tinjau** di Admin → Kelola Pengguna (isian *Peran Audit*) siapa yang
  seharusnya auditor dan siapa auditi; auditi harus terhubung ke perusahaan.
- **Akun nonaktif kini benar-benar tertutup** di semua halaman, termasuk
  sesi yang sedang terbuka dan cookie "Ingat saya" (middleware
  `PastikanAktif`). Sebelumnya akun nonaktif masih bisa bekerja.
- **Pengingat tindak lanjut:** `smkp:pengingat-tindak-lanjut` mengirim
  surel batas waktu ke akun auditi setiap hari pukul 07.15 WIB. Perlu
  `MAIL_*` yang sungguhan di `.env` dan cron penjadwal (lihat bawah).
  Sakelar dan pratinjaunya ada di halaman **Pengingat Tindak Lanjut**
  (`/admin/pengingat`).
- **Yang sudah tidak ada:** Dasbor SMKP (Performa SMKP) dan fitur Banding.
  Metode & Sampel serta OFI tidak lagi berupa halaman menu sendiri —
  keduanya kini bagian Rencana Audit dan Formulir Rekomendasi & OFI.

## Kelayakan Karyawan (menu: Miners)
Modul dibangun ulang. Alurnya: **MCU → Induksi → Mine Permit → SIMPER**,
dengan SIMPER Lanjutan (Penambahan Unit, Upgrade, Perpanjangan SIMPER, dan
Perpanjangan Mine Permit). Penyetuju tiap alur:

| Alur | Penyetuju berurutan |
|---|---|
| MCU | Pengaju → Dokter Pemeriksa |
| Induksi, Upgrade | Pengaju → HSE (Verifikasi) |
| Mine Permit, SIMPER, Penambahan Unit | Pengaju → HSE → Kepala Teknik Tambang |
| Perpanjangan SIMPER / Mine Permit | Pengaju → Dokter → HSE → KTT |

**Penyetuju diisi dengan NAMA per IUP** di **Miners → Administrasi → Alur
Persetujuan**. Selama satu IUP belum lengkap, pengajuannya tidak dapat
dikirim dan persetujuan tidak punya siapa-siapa untuk bertindak.

- **Identitas kartu:** Miners → Master Data → Perusahaan (hanya
  administrator): *Logo grup (kartu)* dan *Tanda tangan KTT*.
- **Kartu:** Miners → Monitoring → Cetak Kartu — CR80 54 × 86 mm atau
  lembar A4, menurut tata cetak yang disimpan.
- **Verifikasi publik:** kode QR di kartu membuka `/v/{kode}` tanpa login
  (30 permintaan per menit). Kodenya HMAC-SHA256 dari **`APP_KEY`** —
  mengganti `APP_KEY` membuat seluruh QR yang sudah tercetak tidak
  valid. Jangan diganti tanpa mencetak ulang kartu.
- **Monitoring:** Miners → Monitoring → **Masa Berlaku**.
- **Pengingat surel:** `miners:pengingat` setiap hari 07.25 waktu tambang
  (zona aplikasi, bawaan Asia/Makassar) untuk MCU, Induksi, Mine Permit,
  dan SIMPER yang berakhir ≤ 60 hari atau lewat. Isi di `.env`:
  `MINERS_SUREL_OHSE` (kotak surel tim OHSE) dan `MINERS_SUREL_TEMBUSAN`
  (tembusan tetap, dipisah koma). `miners:sinkron` (06.55, juga otomatis)
  menyelaraskan masa berlaku Mine Permit dengan MCU dan menandai yang
  kedaluwarsa.
- **Sekali jalan (opsional):** usulan masa berlaku SIM untuk SIMPER lama:
  `php artisan miners:deteksi-sim --uji-coba` (hanya menampilkan), lalu
  tanpa `--uji-coba` untuk menyimpan usulan. Tidak menimpa data apa pun.
- **Upload Data Lama:** Miners → Master Data → Upload Data Lama, dua templat
  Excel (Mine Permit dan SIMPER), untuk administrator dan HSE perusahaan.
  Daftar pada halaman Miners juga dapat diekspor ke Excel.
- **Siapa melihat apa:** admin dan HSE IUP melihat semua dalam jangkauannya.
  Pengguna lain hanya melihat karyawan yang mereka daftarkan, dokumen yang
  mereka ajukan, dan dokumen yang menunggu persetujuan mereka. Ini berlaku
  di daftar, monitoring, dasbor, ekspor, dan lampiran. Hasil MCU, catatan
  dokter, rujukan, sertifikat MCU, dan surat rujukan hanya untuk admin,
  HSE/OHSE, paramedis, dan dokter penyetuju. Nomor SIM disamarkan bagi
  selain admin/HSE. Cetak kartu hanya untuk admin/HSE.
- **Pendaftar karyawan** kini dicatat di kolom `dibuat_oleh`. Versi lama
  menyimpannya di `user_id`, kolom yang juga dipakai HR untuk menautkan
  akun layanan mandiri karyawan. Akibatnya, di data lama, pendaftar bisa
  tampak sebagai akun milik karyawan pertama yang ia daftarkan. Periksa di
  HR karyawan yang tertaut ke akun admin, HSE, atau staf administrasi, lalu
  lepaskan tautan yang keliru.

## Penjadwal
Dua pengingat di atas hanya berjalan bila `schedule:run` dipanggil tiap
menit oleh cron (satu baris, jalur mengikuti direktori aplikasi di VPS):
```
* * * * * cd /var/www/EQOHSEE && php artisan schedule:run >> /dev/null 2>&1
```
