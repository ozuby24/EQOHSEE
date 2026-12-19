# Lanjutan untuk agent berikutnya

Ditulis 9 Desember 2026, saat sesi sebelumnya kehabisan kuota. Baca ini dulu,
lalu `PASANG.md` (Update 41 = MOHIS).

## Status saat ditinggalkan

- **MOHIS · Kesehatan Kerja Tambang** (Update 41) selesai dan di-merge ke `main`.
  Tes penuh `php artisan test`: 3.496 tes lulus (±23 menit). Catatan deploy,
  peran, privasi, dan uji cepat ada di `PASANG.md` Update 41.
- Branch kerja sesi itu: `ccr-cb1d5617-a6v7g4`.
- Belum sempat dilihat di peramban sesudah build terakhir (tes, vue-tsc, dan build
  sudah lulus): siluet rendah di panel dasbor MOHIS (`Components/Energi/Panggung.vue`,
  tidak boleh berada di belakang teks ubin pada 1440, 1920, dan tablet) dan kolom
  tenggat Antrean Tindak Lanjut (`Pages/Mohis/Antrean.vue`, subgrid ≥ 901 px).
  Periksa sekali sebelum memotret deck.

## Pekerjaan yang tersisa (urut prioritas)

1. **PDF promo MOHIS** (deck 1920×1080). Rencana lengkap di bawah, tinggal dikerjakan.
2. **SMKP**: bandingkan modul SMKP di repo DBEST (`ohsecam-cloud/dbest`, versi
   terbaru) dengan EQOHSEE, port yang belum ada, tes, catat di `PASANG.md` (Update 42).
3. **PDF promo SMKP** dengan gaya dan aturan naskah yang sama dengan MOHIS.

Permintaan asli pengguna (MOHIS): modul baru dari blueprint MOHIS v2, halaman
pengaturan yang menunjukkan setelan terkunci dan yang dapat diubah, grafik
interaktif berwarna tapi tidak berlebihan, tanpa bug, dan PDF promo yang menarik
dengan detail demo, naskahnya tidak terdengar seperti tulisan AI, ukuran pas dan
proporsional. Permintaan SMKP: perbarui SMKP EQOHSEE mengikuti DBEST terbaru lalu
buat PDF promonya sama seperti MOHIS.

## 1. PDF promo MOHIS

### Menyiapkan data dan tangkapan

- Jalankan aplikasi dengan SQLite lokal (`DB_CONNECTION=sqlite DB_DATABASE=<berkas>`),
  migrasi, lalu muat data contoh perusahaan contoh (berisi 52 pekerja rekaan MOHIS).
  Untuk tangkapan, nama perusahaan contoh boleh diganti sementara menjadi
  "PT Contoh Tambang Sejahtera" langsung di basis data lokal, lalu dikembalikan.
- Buat pengguna lokal per peran MOHIS (`users.mohis_role`: dokter, paramedis, hse,
  hr, pengelola) **hanya di basis data lokal**. Jangan commit pengguna atau namanya.
  Peran dokter dibutuhkan untuk halaman klinis; peran hr untuk slide privasi.
- Playwright dan Chromium sudah terpasang di lingkungan cloud. Pakai
  `chromium.launch({ args: ['--lang=id-ID'], env: { ...process.env, LANG: 'id_ID.UTF-8', LANGUAGE: 'id' } })`
  supaya isian tanggal berformat Indonesia; context `locale: 'id-ID'`,
  `timezoneId: 'Asia/Makassar'`, `deviceScaleFactor: 2`.
- Viewport: laptop 1440×900, tablet 1194×834, ponsel 390×844 (`isMobile`, `hasTouch`).
- Mode gelap: `localStorage.setItem('eqTema', 'gelap')` lewat `addInitScript` dan
  `colorScheme: 'dark'`.
- Login: POST `/login` berbalas 409 (`Inertia::location`), itu normal. Tunggu URL
  meninggalkan `/login` sebelum membuka halaman.
- Sebelum memotret: matikan animasi/transisi lewat `addStyleTag`; saat memotret
  satu kartu, sembunyikan elemen `sticky`/`fixed` di luar kartu.
- Kartu di aplikasi adalah `<section class="... rounded-2xl ...">` dengan judul `<h3>`.
  Panel angka utama dasbor: `section.pg` (kelas `pg-mohis`). Langkah PAK: `#langkah-1` … `#langkah-7`.

Halaman dan judul kartu yang dipotret:

| Halaman | Judul kartu |
| --- | --- |
| `/mohis` | panel `section.pg`, Matriks RAHMA 3×3, Pergeseran kategori RAHMA, Tren kategori RAHMA per kuartal, Kelayakan kerja, Prevalensi faktor risiko per departemen, Peta risiko ginjal KDIGO, Antrean tindak lanjut |
| `/mohis/kohort` | Daftar pekerja |
| `/mohis/pekerja/22` (Ridwan Siregar, kasus PAK bising) | `section.mh-kepala`, Linimasa pemeriksaan, Audiogram, Observasi, Tren longitudinal, Kelayakan kerja, Tindak lanjut, Penyakit akibat kerja |
| `/mohis/pemeriksaan/baru?pekerja=7` | Pekerja & pemeriksaan |
| `/mohis/impor` | Unggah berkas, Pratinjau, Sebaran kategori RAHMA, Prioritas tindak lanjut, Baris diterima, Riwayat impor |
| `/mohis/antrean` | Tugas berjalan |
| `/mohis/kelayakan` | Sebaran status kelayakan, Jadwal berakhirnya keputusan |
| `/mohis/pak/1` | langkah 1 sampai 7, OHSEC Statistik |
| `/mohis/surveilans` | Matriks SEG × agen, Tren bulanan per agen |
| `/mohis/kalkulator` (klik "Isi kasus contoh") | Konteks pekerja, Hasil |
| `/mohis/pengaturan?tab=kunci`, `?tab=peran`, `?tab=registri` | Matriks peran × hak MOHIS, Registri skor |
| `/mohis/jejak` | Aktivitas 30 hari terakhir, Integritas rantai, Catatan |
| `/dashboard` | ubin "Kelayakan Kerja Kedaluwarsa" |

### Membangun deck

- Satu HTML, tiap slide `section.s` 1920×1080, `@page{size:1920px 1080px;margin:0}`.
- Font dari `public/fonts` (Inter, Archivo, IBM Plex Mono, berkas woff2 latin dan
  latin-ext), logo dari `public/brand` (`eqohsee-platform-dark.svg`,
  `eqohsee-icon.svg`, `eqohsee-icon-dark.svg`), ikon Lucide dari
  `resources/js/Components/Energi/ikon.ts`.
- Bingkai perangkat CSS (laptop, tablet, ponsel), kartu tangkapan berbayang,
  "cip" angka mengambang, kisi cetak biru tipis di slide gelap.
- Kaki tiap slide: "MOHIS · EQOHSEE Platform", tombol Sebelumnya / Menu (ke slide 3) /
  Berikutnya sebagai tautan `#sN`, nomor halaman `NN / 20`. Slide 2 dan 3 juga
  berisi tautan ke slide fiturnya.
- Cetak: Playwright `page.pdf({ width: '1920px', height: '1080px', printBackground: true, preferCSSPageSize: true, outline: true, tagged: true })`.
  Lalu pypdf: judul bookmark bernomor dari teks `h2`, metadata, `/PageMode /UseOutlines`.
- Cek luapan: elemen yang bawahnya lewat 990 px menabrak kaki halaman. Potret tiap
  slide jadi PNG dan periksa satu per satu.
- Palet: slide gelap gradasi teal `#08434A → #04292E → #021A1D` dengan cahaya teal
  dan koral; aksen mint `#5EEAD4`, koral `#F0705A`; slide terang `#F3F6F5`.
  Warna RAHMA sama dengan aplikasi: Low `#16A34A`, Medium `#D97706`,
  High `#EA580C`, Critical `#DC2626`.

### Aturan naskah (wajib)

Ditulis seperti dokter perusahaan atau praktisi K3 tambang menjelaskan alatnya.
Tanpa tanda pisah panjang (— atau –), tanpa klise pemasaran ("solusi menyeluruh",
"revolusioner", "mulus", "canggih"), tanpa pola "bukan sekadar … tetapi",
tanpa daftar bertiga yang dipaksakan, judul huruf kalimat, tanda kutip lurus,
angka konkret dari data demo. Untuk rentang tulis "1 atau 2", "12 sampai 48 jam".
Sebelum mencetak, cari `—` dan `–` di teks deck; harus nol.

### Susunan 20 slide dan naskah draf

Angka diambil dari data demo; cocokkan lagi dengan tangkapan terakhir karena
membuka rekam menambah catatan jejak.

1. **Sampul** (gelap). Lencana "Mining Occupational Health Intelligence System".
   Judul "MOHIS", sub "Kesehatan kerja tambang". Lead: "Hasil MCU, skor risiko,
   keputusan fit kerja, dan kasus PAK tersimpan dalam satu rekam per pekerja.
   Dokter membaca nilai klinisnya, HR cukup melihat status kelayakan."
   Empat angka: 12 skor klinis aktif, tiap hasil menyimpan versinya · 48 jam batas
   review dokter untuk temuan kritis · 7 langkah diagnosis PAK dalam satu berkas ·
   6 peran, rekam klinis hanya untuk tenaga kesehatan. Laptop berisi panel dasbor,
   ponsel berisi antrean, cip "90,0% tepat waktu".
2. **Masalah** (terang). Judul: "Hasil MCU ada di PDF klinik, keputusan fit ada di
   map HR." Panel kiri: "Skor membantu membaca risiko. Keputusan fit atau unfit
   tetap ditandatangani dokter." Enam kartu bertaut ke slide solusinya:
   MCU kedaluwarsa tanpa tanda (slide 11) · Hasil lab terkunci di PDF (8) ·
   Skor dihitung di Excel, dua petugas bisa dapat kategori berbeda (9) ·
   Rujukan berhenti di kertas, tanpa tenggat (10) · PAK jarang diusulkan karena
   audiogram dan data pajanan tidak pernah dirangkai (12) · Rekam medis di folder
   bersama, tidak tercatat siapa membuka apa (16).
3. **Menu interaktif** (gelap). Tablet berisi 12 ubin bertaut: Dashboard, Kohort,
   Profil, Input pemeriksaan, Impor MCU, Kalkulator skor, Antrean, Kelayakan,
   Diagnosis PAK, Surveilans pajanan, Pengaturan modul, Jejak audit.
4. **Dashboard** (terang). "Empat angka yang selalu ditanya di rapat P2K3."
   MCU masih berlaku 92,0% (4 tanpa MCU berlaku, 7 segera jatuh tempo) · review
   klinis segera 1 tugas (2 prioritas tinggi, 6 berjalan) · tindak lanjut tepat
   waktu 90,0% (urgent dan tinggi, 180 hari) · PAK ditetapkan tahun ini 1 kasus,
   rasio kelayakan 95,8%. Saring departemen dan site mengubah semua grafik;
   kelompok di bawah 5 orang tidak ditampilkan dan sel kecil disamarkan bagi
   peran non-klinis.
5. **Matriks RAHMA** (gelap). "Jantung dan metabolik dalam satu kotak 3×3."
   Sumbu datar Jakarta Cardiovascular Score, sumbu tegak tingkat sindrom metabolik,
   hasil kali 1 atau 2 Low, 3 atau 4 Medium, 6 High, 9 Critical. Demo: 47 dinilai,
   Critical 4, High 4, Medium 10, Low 29. Pergeseran: 46 pekerja, 3 memburuk,
   0 membaik, 43 tetap. Data kurang tidak diisi nol: 2 pemeriksaan "tidak dihitung"
   beserta kolom yang hilang.
6. **Kohort dan profil** (terang). "Satu pekerja, semua pemeriksaannya berurutan."
   Tujuan akses wajib dipilih sebelum rekam terbuka (review klinis, tindak lanjut,
   kelayakan, PAK, koreksi data). Audiogram dibandingkan baseline: STS dan takik
   4 kHz ditandai. Contoh Ridwan Siregar, operator crusher.
7. **Input pemeriksaan** (gelap). "Ketik angka seperti di hasil lab, pilih
   satuannya." Nilai mentah dan satuan asli disimpan, konversi baku terkunci
   (glukosa ×18,016, HDL ×38,67, TG ×88,57, kreatinin ÷88,4, HbA1c IFCC ke NGSP).
   Koreksi membuat baris revisi beralasan, nilai lama tetap ada. Pemeriksaan ganda
   (pekerja, tanggal, jenis sama) ditolak.
8. **Impor MCU** (terang). "Berkas klinik diperiksa dulu, baru masuk rekam."
   Pratinjau berkas `mcu-berkala-geologi-2026-12.csv`: 8 baris, 6 diterima,
   2 ditolak dengan alasan. Belum ada yang tersimpan sebelum Terapkan. Berkas yang
   sama persis (sidik SHA-256) tidak diterapkan dua kali.
9. **Mesin skor** (gelap). "Dua belas skor klinis, masing-masing dengan versinya."
   RAHMA v1.0, JCS Kusmana 2002, sindrom metabolik IDF/ATP III Asia, IMT
   Asia-Pasifik, rasio lingkar perut terhadap tinggi, FIB-4 Sterling 2006, eGFR
   CKD-EPI 2021, peta KDIGO, STOP-BANG, Epworth, spirometri ATS/ERS 2022,
   audiometri STS OSHA/NIOSH. Draf, tidak dipakai di rekam: WHO CVD 2019,
   Framingham 2008, FINDRISC. Kalkulator menghitung tanpa menyimpan.
10. **Antrean tindak lanjut** (terang). "Temuan kritis punya tenggat, dan tenggatnya
    kelihatan." Review klinis segera 48 jam (RAHMA Critical, STOP-BANG ≥ 6 pada
    jabatan safety-critical, eGFR G5) · Prioritas tinggi 7 hari (RAHMA High, STS
    OSHA, obstruksi sedang sampai berat, FIB-4 > 2,67, KDIGO tinggi) · Perlu
    ditinjau 30 hari (RAHMA Medium, peringatan dini NIOSH, takik 4 kHz, FIB-4
    indeterminate). Contoh: Andika Wirawan, operator ekskavator, ESS 17; Edi
    Suhendra, KDIGO G3a·A2, lewat tenggat. Tugas ditutup dengan catatan, tidak dihapus.
11. **Kelayakan kerja** (gelap). "Fit atau unfit selalu diputuskan dokter."
    Hanya peran dokter (hak `tinjau`) yang menandatangani. Amandemen menambah versi
    beralasan. Demo: Fit 39, Fit dengan pembatasan 7, Unfit sementara 1, Unfit 1,
    belum ada keputusan 2; 5 lewat masa berlaku muncul sebagai ubin di dasbor utama.
12. **Diagnosis PAK** (terang). "Tujuh langkah diagnosis PAK dalam satu berkas kasus."
    Langkah: Diagnosis klinis · Pajanan di tempat kerja · Hubungan pajanan dengan
    diagnosis · Besarnya pajanan · Faktor individu · Pajanan di luar pekerjaan ·
    Keputusan PAK / bukan PAK. Contoh PAK-2026-001, Ridwan Siregar, gangguan
    pendengaran akibat bising (H83.3), ditetapkan.
13. **Surveilans pajanan** (gelap). "Bising crusher 94,2 dBA. Dosisnya 838% NAB."
    Dosis bising = 2^((L − 85) ÷ 3) × 100% (nilai tukar 3 dB). Matriks SEG × agen
    dalam persen NAB; tren bulanan memakai hasil ukur terakhir tiap SEG yang masih
    berlaku 12 bulan; skala log otomatis bila ada nilai di atas 300% NAB.
14. **Pengaturan modul** (terang). "Sembilan setelan bisa diubah, sembilan belas
    sengaja dikunci." Dapat diubah: kebijakan usia/IMT di luar studi Kusmana
    (tidak dihitung atau clamp) · SLA review klinis segera 12 sampai 48 jam ·
    SLA prioritas tinggi 1 sampai 7 hari · SLA perlu ditinjau 7 sampai 30 hari ·
    ambang supresi 5 sampai 20 orang · interval MCU 6 sampai 12 bulan · pengingat
    7 sampai 90 hari · kirim kelayakan & PAK ke OHSEC Statistik · satuan tampil
    mg/dL atau mmol/L. SLA hanya bisa diperketat. Terkunci (19): sembilan aturan
    skor klinis, tiga aturan data (konversi, koreksi, versi skor), tiga tata kelola
    (tanpa unfit otomatis, amandemen, skor draf), empat privasi (supresi minimum,
    HR minimum necessary, isi notifikasi, jejak audit). Sumber: `app/Support/Mohis/Konfigurasi.php`.
15. **Peran dan privasi** (gelap). "HR melihat status kelayakan, bukan hasil labnya."
    Matriks dari `Katalog::HAK_PERAN`: dokter semua hak klinis + atur; paramedis
    klinis, periksa, kelayakan, agregat; HSE pajanan, kelayakan, agregat; HR
    kelayakan saja; eksekutif agregat; pengelola master, agregat, atur. Peran dokter
    dan paramedis hanya diberikan administrator. Notifikasi surel tanpa nama,
    diagnosis, ICD-10, atau nilai lab.
16. **Jejak audit** (terang). "Setiap rekam klinis yang dibuka tercatat beserta
    tujuannya." Hanya bisa ditambah, hash SHA-256 berantai; menyunting atau
    menghapus satu baris memutus rantai dan barisnya ditunjuk. Angka dari kartu
    jejak (catatan tersimpan, rekam dibuka 30 hari, akses ditolak, "Utuh").
17. **Integrasi** (gelap). "Kelayakan yang kedaluwarsa muncul di dasbor utama."
    Keputusan kelayakan mengisi Rekam MCU OHSEC Statistik (rasio kelayakan kerja,
    Kepdirjen 185/2019), PAK yang ditetapkan mengisi register PAK. Amandemen
    memperbarui baris yang sama; periode Statistik yang terkunci dihormati.
18. **Perangkat dan mode gelap**. "Laptop di klinik, ponsel saat ke pit."
19. **Data demo** (terang). "Coba dengan 50 pekerja fiktif." 52 pekerja (50 aktif)
    di 6 departemen, 131 pemeriksaan sejak 2023, 3.646 observasi aktif, 130 keputusan
    kelayakan, 53 tugas, 5 kasus PAK, 184 hasil ukur pajanan (6 SEG, 8 agen),
    3 berkas impor. Semua nama rekaan.
20. **Ajakan** (gelap). "Mulai dari MCU tahun ini." Langkah: unduh templat CSV di
    Impor MCU dan minta klinik rekanan mengisinya · unggah, periksa pratinjau, lalu
    terapkan (skor, kategori RAHMA, dan antrean terbentuk) · atur SLA, interval MCU,
    dan peran di Pengaturan modul.

Kirim PDF akhir ke pengguna lewat SendUserFile.

## 2. SMKP dari DBEST

- Tambahkan repo DBEST ke sesi (`add_repo` owner `ohsecam-cloud`, repo `dbest`)
  bila belum ada, lalu bandingkan rute, controller, model, migrasi, halaman Vue,
  dan tes SMKP di kedua repo. Di EQOHSEE mulai dari
  `grep -rli smkp app routes resources/js tests database/migrations`.
- Ikuti pola EQOHSEE: Laravel + Inertia + Vue 3 TypeScript + Tailwind 4; isolasi
  per `company_id`; indeks migrasi diawali `company_id`.
- Setelah port: tes terarah, lalu tes penuh, `npx vue-tsc --noEmit`, `npm run build`,
  periksa tampilan di peramban, catat di `PASANG.md`, commit, push, dan tawarkan merge.

### Kemajuan port (18 Desember 2026)

Sudah masuk: penanda tangan dan format pengesahan, Formulir sebagai pusat berkas,
halaman Kesesuaian & OFI (Update 89, PR #99), dan Respon Manajemen format surat
(Update 90, `app/Support/SmkpRespon.php`, `SmkpResponController`, `Pages/Smkp/Respon.vue`,
`Pages/Print/Smkp/ResponManajemen.vue`; Word memakai `OpsiWord.surat`).

Commit squash di DBEST `main` yang belum dibawa, urut kerja:

| PR DBEST | Isi | Commit |
|---|---|---|
| #24 sisa | SELESAI: pengingat setelah lewat batas waktu (Update 99) dan impor akun massal Aturan Akses Audit (Update 100). Kontak PJO/kepala departemen per perusahaan tidak dipindah (EQOHSEE memakai email pilihan per temuan, Update 98) | 21c209d |
| #28, #29, #31 | #28 dan #29 masuk di Update 103 sebagai lapisan lembar audit biru (`KepalaAudit.vue`, kelas `sk-kepala`, `sk-tab`, garis kartu di `app.css`; huruf IBM Plex tidak dibawa). #31: area dari ruang lingkup sudah masuk di Update 91 (`smkp/lib/susunan.ts`, `SmkpSusunan::lokasiLingkup`); dokumen/rekaman bernomor tidak berlaku karena EQOHSEE tanpa Daftar Dokumen; editor rincian wawancara ditunda. (#27 dan #36 sudah masuk di Update 91: `app/Support/SmkpPakaiUlang.php`, `SmkpPakaiUlangController`, `Components/Smkp/Tahap1/DialogPakaiUlang.vue`, `smkp/lib/kop.ts`) | 42849dd, c36c2fb, 2fec03d |
| #34, #55 | Laporan dan lampiran format KaIT 2025, ukuran huruf 2025, gambar laporan (#55). Berkas Sah dan departemen Daftar Hadir sudah masuk di Update 92 (`app/Support/SmkpBerkasSah.php`, `SmkpFormulirController::unggahSah`, `SmkpSusunan::infoRapat`), juga Lingkup Audit laporan dari Ruang Lingkup bila kosong (`SmkpController::areaLingkup`); gambar laporan (#55) masuk di Update 93 (`app/Support/SmkpGambarLaporan.php`, `SmkpGambarLaporanController`, blok `gambar` di `smkp/lib/blokCetak.ts`); ukuran huruf 2025 selesai di Update 101 (`wordCetak.ts` opsi `laporan2025`, kelas `lap-2025` di `Print/Smkp/LaporanAudit.vue`); sistematika laporan 2025 (bab 1 sampai 6, 5.1.1, 5.1.2, 5.2, lampiran, penutup Dibuat/Diketahui Oleh) sudah dipakai `Print/Smkp/LaporanAudit.vue`; sisa di DBEST khusus PT CAM (sampul IUJP site PT CAM, KTT/PJO PT CAM) tidak diport. SELESAI | e651613, 4603b69 |
| #37 sampai #44, #47, #48, #50 sampai #52 | #37 temuan Minor/Mayor otomatis selesai (Update 94, tanpa pengangkatan data lama oleh migrasi). #38 bukti objektif, bagian umum #40 (bukti formulir dari Rencana Audit) dan #42 (akar masalah tidak diisi catatan auditor) selesai (Update 95; daftar bukti PT CAM dan slot unggah per dokumen #39/#41 tidak diport). #47 dan bagian deskripsi #51 (pola Laporan, uraian berbutir) serta #50 (nomor selalu urut, usulan memegang nomor) selesai (Update 96, tanpa migrasi; deskripsi rumus lama dibaca otomatis lewat SmkpFinding::deskripsiTersimpan). Cetak #48 selesai di Update 97. Pengingat temuan tahun lalu #51 selesai di Update 101 (`app/Support/SmkpTemuanLalu.php`, prop `temuanLalu` di Temuan dan Nilai). Penilaian ringkas dan unggahan ulang berkas sama #51 selesai di Update 102 (prop `ringkas` di `BerkasBukti.vue`, `BuktiAuditController::sidikButir`, tanpa kolom `sidik`). Sisa: Google Drive, PLOR | 749dc8c … e17daa5 |
| #46, #49 | tidak diport: isinya daftar bukti dan departemen PT CAM, tanpa bagian umum yang berlaku di EQOHSEE | e53204a, 57133e6 |
| #53 tampilan formal (kotak per sub-sub elemen di Penilaian, Update 103); #57 sampai #59 (urutan dan sebutan penanda tangan, KTT/PTL) sudah ada di `SmkpTtd`; #60 simpan temuan panjang (Update 103, `SmkpFinding::MAKS_TEKS`) | 2f30afb … 82a07e5 |
| #53, #54, lalu rekap PIC dari #56 | Selesai di Update 98: email pengingat per temuan (maks. 10, menggantikan atau ditambahkan ke akun auditi, diatur di Admin Pengingat), sakelar pengingat per temuan, rekap penanggung jawab di halaman Temuan dengan tombol Kirim pengingat. Tidak diport: aturan peran DBEST (pjo/dept/cam) dan saran catatan AI. | d9a6f29, 69081a5 |

Impor akun massal (DBEST `app/Services/Sistem/ImporAkses.php`) perlu disesuaikan ke aturan akun EQOHSEE
(`Admin/UserController`): sandi minimal 8, auditi wajib `company_id` dan tunduk `User::MAKS_AUDITI`,
auditor butuh `audit_role` auditor, dan tiap akun baru dicatat `ActivityLog` agar tidak ditandai Perisai Akun.
Logo kop dirapikan dan posisi gulir sudah ada (`smkp/lib/logoRapi.ts`, `preserveScroll`).

Jangan pernah membawa #30, #32, #33 (data PT CAM). #35 sudah ada; #25, #26, #45 bukan SMKP.
Lihat isi satu PR dengan `git -C <klon DBEST> show --stat <commit>`.

## Aturan kerja yang berlaku di repo ini

- Hanya data rekaan di commit. Jangan commit nama/perusahaan/lokasi nyata pengguna,
  pengguna lokal untuk tangkapan, `composer.lokal.*`, atau perubahan `vendor/`.
- Jangan menjalankan `npm run build` saat tes PHP berjalan (tes membaca manifest Vite).
- Penjaga statis di tes: `LapisanTampilanTest` (span tepat sebelum input wajib berkelas
  `block`), `MigrasiIndeksTest` (indeks diawali `company_id`), `LabelMentahTest`,
  `LapanganTest`.
- `composer.lock` memakai Guzzle 7; vendor lokal bisa Guzzle 8. Kode harus sah di keduanya.
- Pesan commit diakhiri baris atribusi yang diminta sesi.
