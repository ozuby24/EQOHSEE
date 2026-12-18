<?php

namespace App\Support;

use App\Models\{SmkpAudit, SmkpFinding};

/**
 * Respon Manajemen auditi atas hasil Audit Internal SMKP Minerba, dalam
 * format surat (port DBEST #24): judul, paragraf pembuka, pengantar, butir
 * respon bernomor, penutup, tanda tangan, dan tembusan.
 *
 * Setiap bagian punya teks bawaan yang disusun dari data audit. Kolom
 * smkp_audits.respon hanya menyimpan bagian yang diubah; bagian yang sama
 * dengan teks bawaan disimpan kosong sehingga tetap mengikuti data audit
 * (nilai capaian, elemen dengan temuan terbanyak, nama penanda tangan).
 *
 * Penanda tangan surat hanya pihak auditi, tanpa auditor: PJO pada audit
 * perusahaan jasa (IUJP), KTT atau PTL pada pemegang IUP.
 */
final class SmkpRespon
{
    public const MAKS_TEKS = 4000;

    public const MAKS_BUTIR = 15;

    public const MAKS_TEMBUSAN = 10;

    public const SALAM = 'Hormat kami,';

    /** @return array{kunci: string, jabatan: string, nama: string} */
    public static function penandaTangan(SmkpAudit $a): array
    {
        $kunci = SmkpTtd::kunciAuditi($a);

        return [
            'kunci'   => $kunci,
            'jabatan' => $kunci === 'pjo' ? SmkpTtd::PJO : SmkpTtd::labelKtt($a),
            'nama'    => SmkpTtd::nama($a)[$kunci],
        ];
    }

    public static function perusahaan(SmkpAudit $a): string
    {
        return trim((string) $a->company?->name) ?: 'Perusahaan';
    }

    /** Nilai capaian audit (persen), null bila belum ada butir yang dinilai. */
    public static function capaian(SmkpAudit $a): ?float
    {
        $r = $a->rekap();

        return ($r['dinilai'] ?? 0) > 0 ? (float) $r['skor'] : null;
    }

    public static function persen(float $v): string
    {
        return number_format($v, 2, ',', '.').'%';
    }

    /** @return string[] tiga baris judul surat */
    public static function judul(SmkpAudit $a): array
    {
        return [
            'Respon Manajemen '.self::perusahaan($a),
            'Terhadap',
            'Pelaksanaan Hasil Audit Internal SMKP Minerba Tahun '.$a->tahun,
        ];
    }

    /** Tanggal pelaksanaan audit untuk kalimat pembuka, kosong bila belum ditetapkan. */
    public static function tanggalAudit(SmkpAudit $a): string
    {
        $mulai = $a->tanggal_mulai;
        if (!$mulai) return '';
        $selesai = $a->tanggal_selesai;
        if (!$selesai || $selesai->isSameDay($mulai)) return $mulai->translatedFormat('d F Y');

        return $mulai->translatedFormat('d F Y').' sampai dengan '.$selesai->translatedFormat('d F Y');
    }

    public static function bawaan(SmkpAudit $a): array
    {
        $pt = self::perusahaan($a);
        $th = $a->tahun;
        $skor = self::capaian($a);
        $tgl = self::tanggalAudit($a);
        $p = self::penandaTangan($a);
        $el = self::elemenTerbanyak($a);

        return [
            'pembuka' => $pt.' menyadari bahwa audit internal merupakan bagian dari langkah untuk mencapai peningkatan berkelanjutan. '
                .'Oleh karena itu, proses ini selalu mendapatkan dukungan penuh dari Top Management '.$pt.' dan harus dilaksanakan dengan sebaik-baiknya. '
                .'Dalam penerapan Sistem Manajemen Keselamatan Pertambangan (SMKP), audit internal merupakan kewajiban yang dipersyaratkan dan pelaksanaannya diatur dalam '
                .'Kepmen ESDM No. 1827.K/30/MEM/2018 dan Kepdirjen Minerba No. 185.K/37.04/DJB/2019. '
                .($tgl !== '' ? 'Pada tanggal '.$tgl : 'Pada tahun '.$th).' '.$pt.' telah melaksanakan Audit Internal SMKP Minerba.',
            'pengantar' => $skor !== null
                ? 'Melihat dari proses dan hasil penilaian kriteria Audit Internal SMKP Minerba Tahun '.$th.' yang mana pencapaiannya adalah '.self::persen($skor)
                    .', maka respon Manajemen '.$pt.' adalah sebagai berikut :'
                : 'Terhadap proses dan hasil Audit Internal SMKP Minerba tersebut beserta action plan-nya (terlampir), maka respon Manajemen '.$pt.' adalah sebagai berikut :',
            'butir' => [
                'Dengan hasil penilaian kriteria audit SMKP Minerba tersebut, '.$pt.' dapat mengetahui sejauh mana tingkat kesesuaian terhadap ketentuan yang dipersyaratkan dalam SMKP Minerba.',
                $pt.' berkomitmen untuk terus melakukan kontrol terhadap pelaksanaan tindak lanjut dari temuan ketidaksesuaian audit'
                    .($el !== '' ? ' khususnya dalam '.$el : '')
                    .' dan pelaksanaan evaluasi dari setiap penerapan yang dipersyaratkan dalam SMKP.',
                $pt.' akan terus memastikan peningkatan SMKP dapat diimplementasikan dalam setiap kegiatan operasionalnya yang melibatkan seluruh pekerja dalam penerapannya.',
            ],
            'penutup'  => 'Demikian tanggapan dan komitmen kami mewakili perusahaan atas pelaksanaan dan hasil Audit Internal SMKP Minerba '.$pt.' Tahun '.$th.'.',
            'nama'     => $p['nama'],
            'jabatan'  => $p['jabatan'],
            'tembusan' => ['Yth. Direksi '.$pt.'; dan', 'Arsip.'],
        ];
    }

    /** Nama elemen dengan temuan ketidaksesuaian terbanyak (segmen pertama kode kriteria). */
    public static function elemenTerbanyak(SmkpAudit $a): string
    {
        $n = [];
        foreach ($a->findings()->pluck('kode_kriteria') as $kode) {
            $el = strtoupper(trim((string) strtok((string) $kode, '.')));
            if ($el !== '') $n[$el] = ($n[$el] ?? 0) + 1;
        }
        if (!$n) return '';
        arsort($n);
        $kode = (string) array_key_first($n);
        foreach (Smkp::elemen() as $e) {
            if (strtoupper((string) $e['kode']) === $kode) return (string) $e['nama'];
        }

        return '';
    }

    /**
     * Isi surat: simpanan digabung teks bawaan. `otomatis` mendaftar bagian
     * yang masih memakai teks bawaan.
     */
    public static function isian(SmkpAudit $a, ?array $bawaan = null): array
    {
        $r = is_array($a->respon) ? $a->respon : [];
        $b = $bawaan ?? self::bawaan($a);
        $out = ['otomatis' => []];
        foreach (['pembuka', 'pengantar', 'penutup', 'nama', 'jabatan'] as $k) {
            $v = is_scalar($r[$k] ?? null) ? trim((string) $r[$k]) : '';
            $out[$k] = $v !== '' ? $v : $b[$k];
            if ($v === '') $out['otomatis'][] = $k;
        }
        foreach (['butir', 'tembusan'] as $k) {
            $v = array_values(array_filter(
                array_map('strval', array_filter((array) ($r[$k] ?? []), 'is_scalar')),
                fn ($x) => trim($x) !== '',
            ));
            $out[$k] = $v ?: $b[$k];
            if (!$v) $out['otomatis'][] = $k;
        }
        // Tanpa tembusan: seluruh baris tembusan sengaja dikosongkan.
        if (!empty($r['tanpa_tembusan'])) {
            $out['tembusan'] = [];
            $out['otomatis'] = array_values(array_diff($out['otomatis'], ['tembusan']));
        }
        $out['tanpa_tembusan'] = !empty($r['tanpa_tembusan']);
        $out['tempat'] = is_scalar($r['tempat'] ?? null) ? trim((string) $r['tempat']) : '';
        $out['tanggal'] = self::tanggalSah($r['tanggal'] ?? null) ? (string) $r['tanggal'] : '';
        $out['disimpan'] = $r !== [];

        return $out;
    }

    private static function rapat(string $t): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }

    /**
     * Isian formulir menjadi simpanan: bagian yang sama dengan teks bawaan
     * (setelah spasi dirapatkan) disimpan kosong.
     */
    public static function bersih(array $masuk, SmkpAudit $a, ?array $bawaan = null): array
    {
        $b = $bawaan ?? self::bawaan($a);
        $teks = function (mixed $v, int $maks): string {
            $v = is_scalar($v) ? str_replace(["\r\n", "\r"], "\n", trim((string) $v)) : '';

            return mb_substr((string) preg_replace("/\n{3,}/", "\n\n", $v), 0, $maks);
        };

        $out = [];
        foreach (['pembuka' => self::MAKS_TEKS, 'pengantar' => self::MAKS_TEKS, 'penutup' => self::MAKS_TEKS, 'nama' => 150, 'jabatan' => 150] as $k => $maks) {
            $v = $teks($masuk[$k] ?? '', $maks);
            $out[$k] = self::rapat($v) === self::rapat((string) $b[$k]) ? '' : $v;
        }
        foreach (['butir' => [self::MAKS_BUTIR, 2000], 'tembusan' => [self::MAKS_TEMBUSAN, 300]] as $k => [$jumlah, $panjang]) {
            $daftar = [];
            foreach ((array) ($masuk[$k] ?? []) as $x) {
                $x = $teks($x, $panjang);
                if ($x !== '' && count($daftar) < $jumlah) $daftar[] = $x;
            }
            $sama = count($daftar) === count($b[$k])
                && !array_filter(array_keys($daftar), fn ($i) => self::rapat($daftar[$i]) !== self::rapat((string) $b[$k][$i]));
            $out[$k] = $sama ? [] : $daftar;
        }
        // Formulir terkirim dengan seluruh baris tembusan kosong: surat tanpa tembusan.
        $out['tanpa_tembusan'] = array_key_exists('tembusan_ada', $masuk)
            && !array_filter((array) ($masuk['tembusan'] ?? []), fn ($x) => is_scalar($x) && trim((string) $x) !== '');
        $out['tempat'] = $teks($masuk['tempat'] ?? '', 100);
        $tgl = $masuk['tanggal'] ?? null;
        $out['tanggal'] = self::tanggalSah($tgl) ? (string) $tgl : '';

        return $out;
    }

    public static function tanggalSah(mixed $t): bool
    {
        return is_string($t) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** @return string[] bagian wajib yang masih kosong */
    public static function lengkap(array $isian): array
    {
        $kurang = [];
        if (trim((string) ($isian['nama'] ?? '')) === '') $kurang[] = 'nama penanda tangan';
        if (!array_filter((array) ($isian['butir'] ?? []), fn ($x) => trim((string) $x) !== '')) $kurang[] = 'butir respon';

        return $kurang;
    }

    /** @return array{0: string, 1: bool} teks status dan apakah surat siap */
    public static function status(SmkpAudit $a): array
    {
        $i = self::isian($a);
        if ($kurang = self::lengkap($i)) return [ucfirst(implode(', ', $kurang)).' belum diisi', false];

        return $i['disimpan'] ? ['Tersimpan', true] : ['Teks bawaan, belum ditinjau', false];
    }

    /** Data audit pendukung penyusunan respon (panel samping halaman isian). */
    public static function data(SmkpAudit $a): array
    {
        $temuan = $a->findings()->get(['id', 'jenis', 'status']);
        $kategori = [];
        foreach ($temuan as $t) {
            $kategori[$t->jenis] = ($kategori[$t->jenis] ?? 0) + 1;
        }
        $r = $a->rekap();

        return [
            'skor'     => self::capaian($a),
            'tingkat'  => ($r['dinilai'] ?? 0) > 0 ? ($r['tingkat']['label'] ?? null) : null,
            'temuan'   => ['jumlah' => $temuan->count(), 'kategori' => $kategori, 'ditutup' => $temuan->where('status', 'Closed')->count()],
            'kinerja'  => array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', array_intersect_key((array) ($a->kinerja ?? []), SmkpTahap::butirKinerja())),
            'nasional' => SmkpTahap::rataNasional((int) $a->tahun),
        ];
    }

    /** "5 temuan (1 mayor, 4 minor), 2 sudah ditutup". */
    public static function kalimatTemuan(array $t): string
    {
        $rinci = [];
        foreach (SmkpFinding::KATEGORI as $k => $label) {
            if (!empty($t['kategori'][$k])) $rinci[] = $t['kategori'][$k].' '.mb_strtolower($label);
        }

        return $t['jumlah'].' temuan'.($rinci ? ' ('.implode(', ', $rinci).')' : '').($t['jumlah'] ? ', '.$t['ditutup'].' sudah ditutup' : '');
    }

    /** Angka dengan koma desimal tanpa nol berlebih: 0.0900 menjadi "0,09". */
    public static function angka(mixed $v): string
    {
        if ($v === null || $v === '') return '';
        $s = rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');

        return $s === '' ? '0' : $s;
    }

    /**
     * Butir saran yang dapat ditambahkan ke daftar respon: evaluasi
     * keefektifan SMKP (SE KaIT B-9669/MB.07/DBT.KP/2025 butir 7b) dengan data
     * kinerja periode audit dan rata-rata nasional, serta tindak lanjut temuan.
     */
    public static function saran(SmkpAudit $a, ?array $data = null): array
    {
        $pt = self::perusahaan($a);
        $d = $data ?? self::data($a);
        $k = $d['kinerja'];
        $n = $d['nasional'];
        $nilai = fn (string $kk) => ($k[$kk] ?? '') !== '' ? $k[$kk] : null;

        $rinci = [];
        if ($nilai('fr') !== null || $nilai('sr') !== null) {
            $rinci[] = 'FR '.($nilai('fr') ?? '-').' dan SR '.($nilai('sr') ?? '-')
                .(($n['fr'] ?? null) !== null && ($n['sr'] ?? null) !== null ? ' terhadap rata-rata nasional '.self::angka($n['fr']).' dan '.self::angka($n['sr']) : '');
        }
        foreach (['berbahaya' => 'kejadian berbahaya', 'pak' => 'PAK', 'kptk' => 'KAPTK'] as $kk => $l) {
            if ($nilai($kk) !== null) $rinci[] = $nilai($kk).' '.$l;
        }
        $jumlah = (int) $d['temuan']['jumlah'];

        return [
            'evaluasi' => [
                'label' => 'Evaluasi keefektifan SMKP (SE KaIT 2025)',
                'teks'  => 'Berdasarkan evaluasi keefektifan implementasi SMKP Minerba dalam pencegahan kecelakaan, kejadian berbahaya, penyakit akibat kerja (PAK), dan kejadian akibat penyakit tenaga kerja (KAPTK) pada periode audit'
                    .($rinci ? ' ('.implode('; ', $rinci).')' : '')
                    .', '.$pt.' berkomitmen menyusun dan melaksanakan rencana peningkatan efektivitas implementasi SMKP Minerba.',
            ],
            'temuan' => [
                'label' => 'Tindak lanjut temuan',
                'teks'  => $jumlah > 0
                    ? $pt.' akan menindaklanjuti '.$jumlah.' temuan ketidaksesuaian hasil audit sesuai Rencana Tindak Lanjut dan batas waktu yang telah ditetapkan, serta memantau pelaksanaannya sampai tuntas.'
                    : $pt.' akan mempertahankan dan meningkatkan tingkat kesesuaian penerapan SMKP Minerba yang telah dicapai.',
            ],
        ];
    }
}
