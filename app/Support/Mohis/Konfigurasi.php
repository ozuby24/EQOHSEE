<?php

namespace App\Support\Mohis;

/**
 * Peta setelan MOHIS: mana yang TERKUNCI dan mana yang DAPAT DIATUR.
 *
 * Yang terkunci menentukan arti angka klinis — poin JCS, kriteria MetS,
 * faktor konversi satuan, ambang STS — atau menjaga keselamatan data:
 * supresi minimum, HR minimum necessary, notifikasi tanpa nilai lab,
 * jejak berantai. Mengubahnya dari halaman pengaturan akan membuat dua
 * pekerja dengan nilai yang sama dinilai berbeda hanya karena tanggal
 * pemeriksaannya, jadi perubahan semacam itu harus lewat versi skor baru
 * yang disetujui Clinical Governance — dan hasil lama tetap berversi lama.
 *
 * Yang dapat diatur adalah operasional: SLA (hanya boleh diperketat dari
 * batas blueprint), ambang supresi (hanya boleh dinaikkan), interval MCU,
 * pengingat, sinkron ke OHSEC Statistik, satuan tampil, dan satu
 * kebijakan klinis yang memang diserahkan blueprint kepada Clinical
 * Governance: perlakuan usia/IMT di luar studi Kusmana 2002.
 */
final class Konfigurasi
{
    /**
     * kunci => [l label, ket, tipe angka|bool|pilih, min, maks, bawaan, satuan, opsi, hak]
     *
     * `hak` = hak MOHIS yang boleh mengubah: 'tinjau' (dokter) untuk butir
     * klinis, 'master' (pengelola data) untuk butir operasional.
     */
    public const DIATUR = [
        'kebijakan_rentang' => [
            'l' => 'Usia/IMT di luar studi Kusmana 2002', 'grup' => 'Kebijakan klinis', 'tipe' => 'pilih', 'bawaan' => Rahma::KEBIJAKAN_TIDAK_DIHITUNG,
            'opsi' => Rahma::KEBIJAKAN, 'hak' => 'tinjau',
            'ket' => 'Usia < 25 atau > 64 tahun dan IMT < 13,79: tidak dihitung, atau dihitung dengan pita terdekat. Keduanya selalu memunculkan peringatan; perubahan dicatat dengan nama dokter penetapnya.',
        ],
        'sla_urgent_jam' => [
            'l' => 'SLA Review klinis segera', 'grup' => 'Antrean tindak lanjut', 'tipe' => 'angka', 'min' => 12, 'maks' => 48, 'bawaan' => 48, 'satuan' => 'jam', 'hak' => 'tinjau',
            'ket' => 'Batas waktu review dokter untuk RAHMA Critical, STOP-BANG ≥ 6 pada jabatan safety-critical, dan eGFR G5. Hanya bisa diperketat — 48 jam batas atas blueprint.',
        ],
        'sla_tinggi_hari' => [
            'l' => 'SLA Prioritas tinggi', 'grup' => 'Antrean tindak lanjut', 'tipe' => 'angka', 'min' => 1, 'maks' => 7, 'bawaan' => 7, 'satuan' => 'hari', 'hak' => 'tinjau',
            'ket' => 'RAHMA High, STS OSHA, obstruksi sedang–berat, FIB-4 > 2,67, KDIGO tinggi.',
        ],
        'sla_tinjau_hari' => [
            'l' => 'SLA Perlu ditinjau', 'grup' => 'Antrean tindak lanjut', 'tipe' => 'angka', 'min' => 7, 'maks' => 30, 'bawaan' => 30, 'satuan' => 'hari', 'hak' => 'tinjau',
            'ket' => 'RAHMA Medium, peringatan dini NIOSH, notch 4 kHz, FIB-4 indeterminate.',
        ],
        'ambang_supresi' => [
            'l' => 'Ambang supresi sel kecil', 'grup' => 'Privasi', 'tipe' => 'angka', 'min' => 5, 'maks' => 20, 'bawaan' => 5, 'satuan' => 'orang', 'hak' => 'master',
            'ket' => 'Kelompok dengan anggota di bawah ambang ditampilkan sebagai "<n" di seluruh dasbor agregat. Tidak dapat diturunkan di bawah 5.',
        ],
        'interval_mcu_bulan' => [
            'l' => 'Interval MCU berkala', 'grup' => 'Jadwal', 'tipe' => 'angka', 'min' => 6, 'maks' => 12, 'bawaan' => 12, 'satuan' => 'bulan', 'hak' => 'master',
            'ket' => 'Dasar status "jatuh tempo" di kohort dan cakupan MCU di dasbor.',
        ],
        'pengingat_hari' => [
            'l' => 'Pengingat sebelum jatuh tempo', 'grup' => 'Jadwal', 'tipe' => 'angka', 'min' => 7, 'maks' => 90, 'bawaan' => 30, 'satuan' => 'hari', 'hak' => 'master',
            'ket' => 'Pekerja masuk daftar "segera jatuh tempo" sejak H-n.',
        ],
        'sinkron_statistik' => [
            'l' => 'Kirim kelayakan & PAK ke OHSEC Statistik', 'grup' => 'Integrasi', 'tipe' => 'bool', 'bawaan' => true, 'hak' => 'master',
            'ket' => 'Keputusan bertanda tangan mengisi Rekam MCU (Rasio Kelayakan Kerja) dan PAK yang ditetapkan mengisi FR PAK. Periode yang dikunci menahan pengiriman.',
        ],
        'satuan_tampil' => [
            'l' => 'Satuan tampil glukosa & lipid', 'grup' => 'Tampilan', 'tipe' => 'pilih', 'bawaan' => 'mg/dL', 'opsi' => ['mg/dL' => 'mg/dL', 'mmol/L' => 'mmol/L'], 'hak' => 'master',
            'ket' => 'Hanya tampilan. Mesin skor selalu menghitung dari nilai baku mg/dL.',
        ],
    ];

    /** Aturan terkunci — tampil di halaman Pengaturan beserta alasannya. */
    public const TERKUNCI = [
        ['grup' => 'Skor klinis', 'l' => 'Matriks RAHMA 3×3', 'nilai' => 'Produk 1–2 Low · 3–4 Medium · 6 High · 9 Critical',
            'alasan' => 'Perbaikan bug ringkasan Excel lama; arti kategori harus sama untuk seluruh pekerja dan seluruh periode.'],
        ['grup' => 'Skor klinis', 'l' => 'Poin 7 variabel JCS', 'nilai' => 'Kusmana 2002 · tier ≤1 / 2–4 / ≥5',
            'alasan' => 'Instrumen tervalidasi; mengubah poin berarti instrumen baru.'],
        ['grup' => 'Skor klinis', 'l' => 'Kriteria sindrom metabolik', 'nilai' => 'LP ≥ 90/80 · TG ≥ 150 · HDL < 40/50 · TD ≥ 130/85 · GDP ≥ 100',
            'alasan' => 'Harmonized IDF/ATP III Asia tanpa celah batas.'],
        ['grup' => 'Skor klinis', 'l' => 'Bendera overlap RAHMA', 'nilai' => 'BLOOD_PRESSURE · DIABETES_GLUCOSE',
            'alasan' => 'TD dan DM/GDP masuk ke dua sumbu; pengungkapannya wajib agar matriks tidak dibaca sebagai probabilitas penyakit.'],
        ['grup' => 'Skor klinis', 'l' => 'CKD-EPI 2021 & peta KDIGO', 'nilai' => 'Bebas ras · G1–G5 × A1–A3',
            'alasan' => 'Persamaan resmi; satu kali pemeriksaan tidak menegakkan PGK.'],
        ['grup' => 'Skor klinis', 'l' => 'FIB-4', 'nilai' => '< 1,30 · 1,30–2,67 · > 2,67 · usia 35–65',
            'alasan' => 'Di luar rentang usia, nilai tampil tanpa kategori.'],
        ['grup' => 'Skor klinis', 'l' => 'STOP-BANG & ESS', 'nilai' => 'STOP-BANG ≥ 5 / ≥ 6 · ESS ≥ 11 / ≥ 16 (safety-critical)',
            'alasan' => 'Skrining kelelahan operator memicu review, bukan unfit.'],
        ['grup' => 'Skor klinis', 'l' => 'Spirometri ATS/ERS 2022', 'nilai' => 'z-score, LLN −1,645 · mutu D–F dikecualikan',
            'alasan' => 'Tidak memakai ambang kaku 80 % prediksi.'],
        ['grup' => 'Skor klinis', 'l' => 'Audiometri STS', 'nilai' => 'OSHA ≥ 10 dB rerata 2–3–4 kHz · NIOSH ≥ 15 dB · notch 4 kHz',
            'alasan' => 'Audiometer tanpa kalibrasi valid tidak menjadi baseline dan tidak memicu STS.'],
        ['grup' => 'Data', 'l' => 'Konversi satuan', 'nilai' => 'Glukosa ×18,016 · HDL ×38,67 · TG ×88,57 · kreatinin ÷88,4 · HbA1c IFCC→NGSP',
            'alasan' => 'Satuan tanpa aturan konversi diblokir, tidak pernah dianggap mg/dL.'],
        ['grup' => 'Data', 'l' => 'Koreksi observasi', 'nilai' => 'Baris revisi baru + alasan; nilai lama utuh',
            'alasan' => 'Riwayat klinis tidak boleh tertimpa.'],
        ['grup' => 'Data', 'l' => 'Versi skor', 'nilai' => 'Hasil lama tetap berversi lama',
            'alasan' => 'Perubahan algoritma tidak menulis ulang sejarah.'],
        ['grup' => 'Tata kelola', 'l' => 'Tanpa unfit otomatis', 'nilai' => 'Kelayakan hanya dari tanda tangan dokter',
            'alasan' => 'Skor mengatur antrean, bukan izin kerja seseorang.'],
        ['grup' => 'Tata kelola', 'l' => 'Amandemen kelayakan', 'nilai' => 'Versi baru + alasan; versi lama tersimpan',
            'alasan' => 'Jejak keputusan dapat diperiksa kapan pun.'],
        ['grup' => 'Tata kelola', 'l' => 'Skor berstatus draf', 'nilai' => 'WHO CVD 2019 SEAR · Framingham 2008 · FINDRISC',
            'alasan' => 'Belum disetujui Clinical Governance — tidak pernah dihitung pada data produksi.'],
        ['grup' => 'Privasi', 'l' => 'Supresi minimum', 'nilai' => 'n < 5 selalu disupresi + supresi sekunder',
            'alasan' => 'Mencegah identifikasi ulang dari selisih total.'],
        ['grup' => 'Privasi', 'l' => 'HR minimum necessary', 'nilai' => 'Status kelayakan & pembatasan non-medis saja',
            'alasan' => 'Diagnosis, nilai lab, dan skor tidak pernah terbuka untuk HR.'],
        ['grup' => 'Privasi', 'l' => 'Isi notifikasi', 'nilai' => 'Tanpa diagnosis, ICD-10, atau nilai lab',
            'alasan' => 'Surel dan pemberitahuan dapat terbaca orang lain di perangkat penerima.'],
        ['grup' => 'Privasi', 'l' => 'Jejak audit', 'nilai' => 'Append-only · SHA-256 berantai',
            'alasan' => 'Setiap pembukaan rekam dan setiap penolakan akses tercatat dan tidak dapat disunting.'],
    ];

    /** Aturan validasi untuk butir yang boleh diubah pemegang hak tertentu. */
    public static function aturan(array $boleh): array
    {
        $r = [];
        foreach (self::DIATUR as $k => $d) {
            if (!in_array($d['hak'], $boleh, true)) continue;
            $r[$k] = match ($d['tipe']) {
                'angka' => ['required', 'integer', 'min:'.$d['min'], 'max:'.$d['maks']],
                'bool' => ['required', 'boolean'],
                'pilih' => ['required', \Illuminate\Validation\Rule::in(array_keys($d['opsi']))],
            };
        }

        return $r;
    }
}
