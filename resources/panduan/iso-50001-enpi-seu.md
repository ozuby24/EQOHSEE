---
judul: ISO 50001 di tambang: SEU, EnPI, dan baseline energi
ringkas: Menentukan penggunaan energi signifikan (SEU), menyusun EnPI dan baseline energi, serta menormalkan data terhadap produksi, dengan contoh hitungan operasi tambang.
kategori: lingkungan-dan-energi
terbit: 2026-12-11
diperbarui: 2026-12-11
urutan: 30
modul:
  - Energy Performance Center | Konsumsi BBM dan listrik, intensitas energi, EnPI dan SEU, kepatuhan manajemen energi PP 33/2023, laporan ESDM, serta Control Tower direksi.
  - Carbon Management Center | Inventarisasi emisi GRK Scope 1 sampai 3, registri faktor emisi berversi, jalur dekarbonisasi, aksi mitigasi SRN PPI, dan biaya karbon.
rujukan:
  - ISO 50001:2018, Sistem manajemen energi, persyaratan dengan panduan penggunaan, klausul 6.3 sampai 6.6 (tinjauan energi, indikator kinerja energi, baseline energi, dan perencanaan pengumpulan data energi).
  - ISO 50006, Sistem manajemen energi, pengukuran kinerja energi menggunakan baseline energi (EnB) dan indikator kinerja energi (EnPI), prinsip umum dan panduan.
  - Peraturan Pemerintah Nomor 33 Tahun 2023 tentang Konservasi Energi.
---

Biaya bahan bakar sering menjadi salah satu komponen biaya operasi terbesar di tambang, tetapi laporan konsumsi energi biasanya berhenti pada satu angka: total liter dan total kWh sebulan. Angka itu naik ketika produksi naik dan turun ketika hujan menghentikan kerja, jadi ia tidak menjawab pertanyaan yang sebenarnya: apakah operasi menjadi lebih efisien?

ISO 50001 menjawabnya dengan tiga alat yang saling bergantung: penggunaan energi signifikan (SEU), indikator kinerja energi (EnPI), dan baseline energi (EnB). Artikel ini menjelaskan cara menyusun ketiganya untuk operasi tambang.

## Mulai dengan tinjauan energi

Klausul 6.3 ISO 50001:2018 meminta organisasi menganalisis penggunaan dan konsumsi energinya: sumber energi apa yang dipakai, di mana dipakai, berapa banyak, dan faktor apa yang memengaruhinya. Hasilnya adalah daftar penggunaan energi yang bisa diukur atau diperkirakan.

Pada tambang terbuka, daftar itu biasanya berisi pengangkutan material, penggalian dan pemuatan, pengeboran, pemecahan dan konveyor, pemompaan air tambang, penerangan dan bengkel, serta kantor dan mess. Untuk tiap penggunaan, catat jenis energi (solar, listrik), jumlah, dan cara mengetahuinya: terukur dengan alat ukur, atau perkiraan dari jam operasi dan spesifikasi. Penggunaan yang hanya diperkirakan perlu ditandai, karena kualitas datanya berbeda.

## Menentukan SEU

SEU adalah penggunaan energi yang menyerap bagian besar konsumsi, atau yang memiliki potensi perbaikan yang besar. Dua kriteria itu bersifat "atau": penggunaan yang kecil tetapi punya potensi perbaikan besar juga dapat menjadi SEU.

Tabel berikut adalah ilustrasi dengan angka rekaan. Total konsumsi sebesar 100.000 GJ memudahkan membaca persentasenya.

| Penggunaan energi | Konsumsi (GJ) | Bagian | Kumulatif |
|---|---|---|---|
| Pengangkutan material | 48.000 | 48% | 48% |
| Penggalian dan pemuatan | 22.000 | 22% | 70% |
| Pemecahan dan konveyor | 15.000 | 15% | 85% |
| Pemompaan air tambang | 6.000 | 6% | 91% |
| Penerangan, bengkel, kantor, mess | 5.000 | 5% | 96% |
| Pengeboran | 4.000 | 4% | 100% |

Bila organisasi memakai kriteria bagian kumulatif sekitar 80% (satu cara yang lazim, bukan keharusan), tiga penggunaan pertama menjadi SEU. Pemompaan air tambang bisa ditambahkan sebagai SEU kedua karena kriteria potensi perbaikan: efisiensi pompa dan tinggi angkat sering bisa diperbaiki. Tuliskan kriteria yang Anda pakai dan alasannya, sehingga penentuan SEU dapat diulang dan diperiksa auditor.

## EnPI: nilai yang membandingkan kinerja

EnPI adalah nilai terukur yang ditentukan organisasi untuk mewakili kinerja energi. Ada beberapa bentuk umum:

- **Konsumsi absolut**, misalnya GJ per bulan. Mudah dihitung, tetapi tidak memperhitungkan beban kerja.
- **Rasio**, misalnya liter solar per bank cubic meter (BCM) material dipindahkan. Lebih adil terhadap perubahan produksi.
- **Model statistik**, misalnya regresi konsumsi terhadap produksi dan jarak angkut. Berguna bila sebagian konsumsi tidak bergantung pada produksi.

### Contoh rasio dan alasan perlu normalisasi (angka rekaan)

| Bulan | Solar (liter) | Material dipindahkan (BCM) | EnPI (liter per BCM) |
|---|---|---|---|
| Maret | 410.000 | 1.000.000 | 0,410 |
| April | 450.000 | 1.150.000 | 0,391 |

Konsumsi solar April naik 9,8% dibanding Maret, tetapi EnPI turun 4,6% (dari 0,410 menjadi 0,391 liter per BCM). Pembaca laporan yang hanya melihat total akan menyimpulkan efisiensi memburuk. Pembaca yang melihat EnPI akan menyimpulkan sebaliknya, dengan catatan bahwa faktor lain tidak berubah.

Catatan itu penting. ISO 50001 menyebut faktor yang berpengaruh nyata pada kinerja energi sebagai variabel relevan, dan menuntut penyesuaian (normalisasi) bila perbandingan dilakukan ketika variabel itu berubah. Pada tambang, variabel relevan yang lazim adalah volume material, jarak angkut rata-rata, rasio kupas, kondisi jalan, dan curah hujan. Dua bulan dengan jarak angkut berbeda tidak sebanding secara langsung, walaupun volumenya sama.

## Baseline energi

Baseline energi (EnB) adalah acuan kuantitatif untuk membandingkan kinerja energi: biasanya data satu periode representatif, misalnya dua belas bulan operasi normal, beserta nilai variabel relevan pada periode itu. Perbandingan kinerja dilakukan terhadap baseline yang sudah disesuaikan dengan kondisi periode berjalan.

Baseline perlu disesuaikan bila EnPI tidak lagi mencerminkan penggunaan energi organisasi, bila terjadi perubahan besar pada proses, pola operasi, atau sistem energi (misalnya armada diganti atau rencana tambang berubah), atau menurut metode yang ditetapkan sebelumnya. Catat setiap penyesuaian beserta alasannya.

## Dari analisis ke tindakan

Klausul 6.2 meminta sasaran energi dan rencana tindakan: apa yang dikerjakan, siapa penanggung jawabnya, sumber daya yang dibutuhkan, kapan selesai, dan bagaimana hasilnya dinilai. Contoh tindakan pada SEU pengangkutan: perbaikan kondisi jalan angkut, pengurangan waktu tunggu dan idling, pelatihan operator, penyesuaian jumlah armada dengan alat muat, dan penjadwalan perawatan yang menjaga kondisi mesin. Nilai hasil tindakan dengan EnPI, bukan dengan total konsumsi.

Klausul 9.1 mengatur pemantauannya: EnPI dan baseline dipantau, dianalisis, dan dievaluasi, dengan alat ukur yang terkalibrasi dan kualitas data yang dikelola.

## Hubungan dengan PP 33/2023

Peraturan Pemerintah tentang konservasi energi menetapkan ambang konsumsi tahunan, dinyatakan dalam ton setara minyak (TOE), yang mewajibkan penerapan manajemen energi. Kewajibannya mencakup penunjukan manajer energi, audit energi, dan pelaporan. Ambang yang berlaku bergantung pada kategori pengguna energi, jadi periksa teks peraturan untuk kategori perusahaan Anda. Satu TOE setara 41,868 GJ, sehingga konsumsi dalam GJ dapat dikonversi dan dibandingkan dengan ambang.

ISO 50001 tidak menggantikan kewajiban itu, tetapi memberi kerangka kerja sistematis untuk memenuhinya: data konsumsi yang tertata, SEU yang jelas, dan EnPI yang dapat ditunjukkan kepada auditor.

## Kesalahan yang sering terjadi

- EnPI hanya berupa total konsumsi, tanpa memperhitungkan produksi.
- SEU ditetapkan tanpa kriteria tertulis.
- Penggunaan yang hanya diperkirakan diperlakukan seperti data terukur.
- Baseline tidak disesuaikan setelah armada atau rencana tambang berubah.
- Variabel relevan dipilih karena datanya mudah, bukan karena pengaruhnya.
- Tindakan perbaikan tidak punya cara menilai hasilnya.
