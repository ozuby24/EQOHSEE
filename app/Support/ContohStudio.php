<?php

namespace App\Support;

use App\Models\Studio\{Bagian as StudioBagian, Dokumen as StudioDokumen, Saran as StudioSaran};
use App\Support\Studio\{Kelengkapan, Penomoran, Template};

/**
 * Data contoh Studio Dokumen.
 *
 * Tiga dokumen dalam tiga keadaan yang perlu diperiksa tampilannya:
 * SOP draf yang masih punya temuan kritis (langkah tanpa PIC, bagian
 * wajib kosong) dan satu usulan AI yang menunggu keputusan; JSEA yang
 * sudah lengkap dan menunggu paraf pemeriksa; dan IBPR draf dengan satu
 * risiko sisa yang masih Ekstrem, sehingga tanda kritisnya menyala.
 *
 * Tidak ada yang dibuat TERBIT: terbitan menulis ke register ISO &
 * Dokumen, dan register itu sudah punya data contohnya sendiri.
 * Meteran kredit AI sengaja tidak diisi; pemakaian karangan akan
 * memotong kuota sungguhan perusahaan contoh.
 */
trait ContohStudio
{
    private function studio(): int
    {
        $n = 0;
        $penyusun = $this->pengaju?->id ?? $this->peninjau?->id;

        /* ── SOP draf: belum lengkap, satu usulan AI menunggu ── */
        $sop = $this->studioDraf('sop', 'Pengoperasian Settling Pond', 'Mining Operation', 'Settling pond R2 Pit 2', $penyusun, [
            'ruang_lingkup' => 'Prosedur ini berlaku untuk pengoperasian dan pemeliharaan settling pond di area tambang, mulai dari pemeriksaan harian sampai pengurasan lumpur.',
            'tujuan' => 'Memastikan air limpasan tambang diolah di settling pond sebelum dialirkan ke badan air, sehingga kualitas air keluaran memenuhi baku mutu.',
            'tanggung_jawab' => [
                ['posisi' => 'Dept Head Mining', 'tugas' => 'Menyetujui jadwal pengurasan dan anggaran pemeliharaan.'],
                ['posisi' => 'Supervisor Dewatering', 'tugas' => 'Memastikan pemeriksaan harian dilakukan dan dicatat.'],
                ['posisi' => 'Operator Pompa', 'tugas' => 'Mengoperasikan pompa dan melaporkan kelainan.'],
            ],
            'prosedur' => [
                ['aktivitas' => 'Periksa level air dan kondisi tanggul settling pond.', 'penjelasan' => 'Catat ketinggian air pada papan duga.', 'dokumen' => 'Form pemeriksaan harian', 'pic' => 'Supervisor Dewatering'],
                ['aktivitas' => 'Ukur pH dan TSS air keluaran.', 'penjelasan' => 'Ambil sampel di titik penaatan.', 'dokumen' => 'Logbook kualitas air', 'pic' => 'Operator Pompa'],
                ['aktivitas' => 'Tambahkan kapur bila pH di bawah 6.', 'penjelasan' => '', 'dokumen' => '', 'pic' => ''],
            ],
        ]);
        $n += 1 + count(Template::jenis('sop')['bagian']);

        $this->baru(StudioSaran::class, [
            'dokumen_id' => $sop->id, 'user_id' => $penyusun, 'bagian_kunci' => 'definisi', 'aksi' => 'definisi',
            'usulan_baris' => [
                ['istilah' => 'Settling pond', 'arti' => 'Kolam pengendapan untuk menurunkan padatan tersuspensi dari air limpasan tambang.'],
                ['istilah' => 'TSS', 'arti' => 'Total Suspended Solid, padatan tersuspensi dalam air.'],
                ['istilah' => 'pH', 'arti' => 'Derajat keasaman air.'],
            ],
            'alasan' => 'Istilah teknis dan singkatan yang dipakai di Prosedur belum didefinisikan.',
            'perlu_cek' => ['Sesuaikan definisi TSS dengan izin pembuangan air limbah perusahaan.'],
            'status' => StudioSaran::BARU, 'kredit' => 1,
        ]);
        $n++;

        /* ── JSEA: lengkap, menunggu paraf pemeriksa ── */
        $jsea = $this->studioDraf('jsea', 'Penggantian ban belakang HD785', 'Plant', 'Workshop Pit 2', $penyusun, [
            'pekerjaan' => 'Penggantian ban belakang dump truck HD785 di workshop, dikerjakan tim mekanik tyre dengan tyre handler.',
            'apd' => 'Helm, sepatu keselamatan, sarung tangan, kacamata, rompi reflektif.',
            'langkah' => [
                ['langkah' => 'Parkir unit di area datar dan pasang LOTO.', 'bahaya' => 'Unit bergerak tiba-tiba', 'lingkungan' => '', 'pengendalian' => 'Pasang LOTO dan ganjal roda.', 'pj' => 'Mekanik'],
                ['langkah' => 'Kempiskan ban sebelum mur roda dilepas.', 'bahaya' => 'Ledakan tekanan ban', 'lingkungan' => 'Kebisingan', 'pengendalian' => 'Kempiskan penuh, berdiri di samping tapak ban.', 'pj' => 'Mekanik tyre'],
                ['langkah' => 'Lepas dan pasang ban dengan tyre handler.', 'bahaya' => 'Terjepit atau tertimpa ban', 'lingkungan' => '', 'pengendalian' => 'Zona aman 5 m, satu pemberi aba-aba.', 'pj' => 'Operator tyre handler'],
            ],
        ]);
        $jsea->load('bagian');
        $jsea->update([
            'status' => StudioDokumen::DIAJUKAN, 'skor_lengkap' => Kelengkapan::periksa($jsea)['skor'],
            'diajukan_oleh' => $penyusun, 'diajukan_pada' => $this->kini->copy()->subDay(),
        ]);
        $n += 1 + count(Template::jenis('jsea')['bagian']);

        /* ── IBPR draf: satu risiko sisa masih Ekstrem ── */
        $this->studioDraf('ibpr', 'IBPR Kegiatan Pengupasan Overburden', 'Mining Operation', 'Pit 2', $penyusun, [
            'lingkup' => 'Kegiatan pengupasan overburden dengan excavator dan dump truck di Pit 2, termasuk jalan angkut sampai disposal.',
            'risiko' => [
                ['aktivitas' => 'Pemuatan overburden ke dump truck', 'kondisi' => 'Rutin', 'bahaya' => 'Material jatuh dari bucket', 'risiko' => 'Tertimpa material',
                 'k_awal' => 3, 'p_awal' => 4, 'pengendalian' => 'Operator truk tetap di kabin, posisi muat dari samping.', 'hierarki' => 'Administratif',
                 'k_sisa' => 2, 'p_sisa' => 3, 'pic' => 'Pengawas Produksi'],
                ['aktivitas' => 'Pengangkutan di jalan tambang', 'kondisi' => 'Rutin', 'bahaya' => 'Jalan licin saat hujan', 'risiko' => 'Unit tergelincir dan terguling',
                 'k_awal' => 4, 'p_awal' => 5, 'pengendalian' => 'Batasi kecepatan saat hujan.', 'hierarki' => 'Administratif',
                 'k_sisa' => 3, 'p_sisa' => 5, 'pic' => 'Pengawas Jalan Tambang'],
            ],
        ]);
        $n += 1 + count(Template::jenis('ibpr')['bagian']);

        return $n;
    }

    /** @param array<string,string|array> $isi */
    private function studioDraf(string $jenis, string $judul, string $departemen, string $area, ?int $penyusun, array $isi): StudioDokumen
    {
        $d = $this->baru(StudioDokumen::class, [
            'user_id' => $penyusun, 'jenis' => $jenis, 'kode' => Penomoran::berikut($jenis, $this->c),
            'judul' => $judul, 'departemen' => $departemen, 'area' => $area, 'revisi' => 0, 'status' => StudioDokumen::DRAF,
        ]);

        foreach (Template::jenis($jenis)['bagian'] as $i => $b) {
            $nilai = $isi[$b['kunci']] ?? null;
            $this->baru(StudioBagian::class, [
                'dokumen_id' => $d->id, 'kunci' => $b['kunci'], 'urutan' => $i,
                'teks' => is_string($nilai) ? $nilai : null,
                'baris' => is_array($nilai) ? Template::rapikanBaris($b, $nilai) : null,
                'asal' => $nilai === null ? 'manual' : 'contoh',
                'diubah_oleh' => $nilai === null ? null : $penyusun,
            ]);
        }

        $d->load('bagian');
        $d->update(['skor_lengkap' => Kelengkapan::periksa($d)['skor']]);

        return $d;
    }
}
