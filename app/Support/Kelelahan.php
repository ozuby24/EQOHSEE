<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Kesiapan kerja operator dan kelelahan (Update 76).
 *
 * Penilaian kesiapan memakai model tidur dan terjaga sebelumnya (prior
 * sleep/wake model, Dawson & McCulloch 2005) yang lazim dipakai sistem
 * manajemen risiko kelelahan. Tiga ambang:
 *  - tidur kurang dari 5 jam dalam 24 jam terakhir,
 *  - tidur kurang dari 12 jam dalam 48 jam terakhir,
 *  - jam terjaga pada akhir shift lebih lama dari jam tidur 48 jam
 *    terakhir.
 * Tiap jam kekurangan diberi poin (4, 2, dan 1 per jam) menjadi skor
 * kemungkinan lelah. Skor itu digabung dengan skala kantuk Karolinska
 * (KSS) yang diisi operator sendiri, obat yang menimbulkan kantuk,
 * keluhan kesehatan, dan uji alkohol.
 *
 * Batas hasil di bawah ini kebijakan bawaan yang konservatif, bukan
 * ketentuan peraturan. Situs dapat mengetatkannya lewat prosedur
 * manajemen kelelahannya sendiri.
 */
final class Kelelahan
{
    public const TIDUR_24_MIN = 5.0;
    public const TIDUR_48_MIN = 12.0;
    public const POIN_24 = 4;
    public const POIN_48 = 2;
    public const POIN_TERJAGA = 1;

    /** Skor sampai batas ini dipantau; di atasnya tidak layak. */
    public const SKOR_PANTAU_MAKS = 4;
    public const KSS_PANTAU = 7;
    public const KSS_TIDAK_LAYAK = 8;

    /**
     * Pemeriksaan sebelum jam ini dihitung ke tanggal shift kemarin.
     *
     * Pemeriksaan shift pagi berlangsung sekitar pukul 05.00 sampai
     * 06.00 dan shift malam sekitar pukul 17.00 sampai 18.00; keduanya
     * jatuh pada tanggal mulai shiftnya. Hanya pemeriksaan ulang lewat
     * tengah malam yang masih milik shift malam kemarin.
     */
    public const JAM_GANTI_TANGGAL = 3;

    /** Kejadian lain dalam jendela ini menaikkan tindakan minimum. */
    public const JENDELA_ULANG_JAM = 12;

    /** Pemeriksaan yang dianggap berlaku untuk kejadian sesudahnya. */
    public const JENDELA_PERIKSA_JAM = 16;

    /** Kejadian sebanyak ini dalam 30 hari menandai pola berulang. */
    public const BERULANG_30_HARI = 3;

    public const HASIL = [
        'layak'       => 'Layak bekerja',
        'pantau'      => 'Layak dengan pengendalian',
        'tidak-layak' => 'Tidak layak mengoperasikan unit',
    ];

    public const KSS = [
        1 => 'Sangat waspada sekali',
        2 => 'Sangat waspada',
        3 => 'Waspada',
        4 => 'Cukup waspada',
        5 => 'Biasa, tidak waspada dan tidak mengantuk',
        6 => 'Mulai ada tanda mengantuk',
        7 => 'Mengantuk, masih mudah terjaga',
        8 => 'Mengantuk, perlu usaha untuk tetap terjaga',
        9 => 'Sangat mengantuk, melawan kantuk',
    ];

    public const ALKOHOL = [
        'tidak-diuji' => 'Tidak diuji',
        'negatif'     => 'Negatif',
        'positif'     => 'Positif',
    ];

    public const PENGENDALIAN = [
        'kontak-radio'  => 'Pengawas menghubungi lewat radio tiap jam',
        'istirahat-2jam'=> 'Istirahat terjadwal tiap 2 jam',
        'tidur-singkat' => 'Tidur singkat 20 menit sebelum mulai',
        'rekan'         => 'Didampingi atau dipasangkan dengan rekan',
        'rute-pendek'   => 'Rute pendek, jauh dari tepi jenjang dan tanjakan curam',
        'tugas-ringan'  => 'Tugas ringan tanpa unit besar',
    ];

    public const KEPUTUSAN = [
        'istirahat'  => 'Istirahat, lalu diperiksa ulang sebelum boleh mengoperasikan unit',
        'tugas-lain' => 'Dialihkan ke tugas tanpa mengoperasikan unit',
        'pulang'     => 'Tidak bekerja pada shift ini',
    ];

    public const JENIS_LELAH = [
        'microsleep'      => 'Microsleep (mata terpejam, kepala terangguk)',
        'keluar-jalur'    => 'Keluar jalur atau hampir menyentuh tanggul',
        'menguap'         => 'Menguap atau mata berat berulang',
        'distraksi'       => 'Hilang fokus atau lambat bereaksi',
        'laporan-sendiri' => 'Operator melapor mengantuk',
        'lainnya'         => 'Lainnya',
    ];

    /** Jenis yang langsung menaikkan tindakan minimum satu tingkat. */
    public const JENIS_BERAT = ['microsleep', 'keluar-jalur'];

    public const SUMBER = [
        'sistem'     => 'Sistem pemantau kelelahan (kamera di kabin)',
        'pengawas'   => 'Pengawas',
        'dispatcher' => 'Dispatcher atau radio',
        'operator'   => 'Operator sendiri',
        'rekan'      => 'Rekan kerja',
    ];

    /** Tindakan atas kejadian, berurutan dari yang paling ringan. */
    public const TINDAKAN = [
        'dihubungi' => [1, 'Dihubungi dan diingatkan lewat radio'],
        'istirahat' => [2, 'Berhenti, istirahat atau tidur singkat 20 sampai 30 menit'],
        'berhenti'  => [3, 'Dihentikan dari mengoperasikan unit sampai akhir shift'],
    ];

    /** Nama sebagai kunci pencarian: huruf kecil, spasi dirapikan. */
    public static function kunci(?string $nama): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $nama)));
    }

    /** Tanggal shift sebuah saat: shift malam ikut tanggal mulainya. */
    public static function tanggalShift(?Carbon $pada = null): string
    {
        return Waktu::lokal($pada ?? now())->subHours(self::JAM_GANTI_TANGGAL)->toDateString();
    }

    /** Dugaan shift dari jam pemeriksaan: 1 untuk pagi, 2 untuk malam. */
    public static function shiftPada(?Carbon $pada = null): string
    {
        $jam = (int) Waktu::lokal($pada ?? now())->format('G');

        return $jam >= self::JAM_GANTI_TANGGAL && $jam < 14 ? '1' : '2';
    }

    /**
     * Nilai kesiapan dari isian pemeriksaan.
     *
     * @param  array{tidur_24:float|int|string,tidur_48:float|int|string,bangun_pada:Carbon,lama_shift_jam:float|int|string,kss:int|string,obat?:bool,keluhan?:?string,alkohol?:string}  $isi
     * @return array{skor:int,terjaga:float,hasil:string,alasan:list<string>}
     */
    public static function nilai(array $isi, Carbon $waktuPeriksa): array
    {
        $t24 = (float) $isi['tidur_24'];
        $t48 = (float) $isi['tidur_48'];
        $kss = (int) $isi['kss'];

        // Jam terjaga pada AKHIR shift, bukan saat diperiksa: yang
        // berbahaya jam-jam terakhir di balik kemudi.
        $terjaga = max(0.0, $isi['bangun_pada']->diffInMinutes($waktuPeriksa, false) / 60) + (float) $isi['lama_shift_jam'];
        $terjaga = round($terjaga, 1);

        $poin = 0.0;
        $alasan = [];

        if ($t24 < self::TIDUR_24_MIN) {
            $poin += (self::TIDUR_24_MIN - $t24) * self::POIN_24;
            $alasan[] = 'Tidur 24 jam terakhir '.self::jam($t24).', di bawah '.self::jam(self::TIDUR_24_MIN).'.';
        }
        if ($t48 < self::TIDUR_48_MIN) {
            $poin += (self::TIDUR_48_MIN - $t48) * self::POIN_48;
            $alasan[] = 'Tidur 48 jam terakhir '.self::jam($t48).', di bawah '.self::jam(self::TIDUR_48_MIN).'.';
        }
        if ($terjaga > $t48) {
            $poin += ($terjaga - $t48) * self::POIN_TERJAGA;
            $alasan[] = 'Pada akhir shift sudah terjaga '.self::jam($terjaga).', lebih lama dari tidur 48 jam terakhir ('.self::jam($t48).').';
        }

        // Dibulatkan ke atas: setengah jam kekurangan tidur tetap kekurangan.
        $skor = (int) ceil(round($poin, 2));

        $tidakLayak = $skor > self::SKOR_PANTAU_MAKS;
        $pantau = $skor > 0;

        if ($kss >= self::KSS_TIDAK_LAYAK) {
            $tidakLayak = true;
            $alasan[] = "Skala kantuk KSS {$kss}: ".mb_strtolower(self::KSS[$kss] ?? '').'.';
        } elseif ($kss >= self::KSS_PANTAU) {
            $pantau = true;
            $alasan[] = "Skala kantuk KSS {$kss}: ".mb_strtolower(self::KSS[$kss] ?? '').'.';
        }
        if (!empty($isi['obat'])) {
            $pantau = true;
            $alasan[] = 'Minum obat yang dapat menimbulkan kantuk.';
        }
        if (filled($isi['keluhan'] ?? null)) {
            $pantau = true;
            $alasan[] = 'Keluhan kesehatan: '.trim((string) $isi['keluhan']).'.';
        }
        if (($isi['alkohol'] ?? null) === 'positif') {
            $tidakLayak = true;
            $alasan[] = 'Uji alkohol positif.';
        }

        $hasil = $tidakLayak ? 'tidak-layak' : ($pantau ? 'pantau' : 'layak');

        return ['skor' => $skor, 'terjaga' => $terjaga, 'hasil' => $hasil, 'alasan' => $alasan];
    }

    /**
     * Tindakan paling ringan yang masih boleh dipilih atas sebuah kejadian.
     *
     * Kejadian pertama cukup ditegur; tiap kejadian lain pada operator
     * yang sama dalam 12 jam menaikkan satu tingkat, dan microsleep atau
     * keluar jalur langsung naik satu tingkat. Operator yang pada
     * pemeriksaan terakhirnya dinyatakan tidak layak semestinya tidak
     * berada di balik kemudi sama sekali.
     */
    public static function tingkatMinimum(int $kejadianSebelumnya, string $jenis, bool $tidakLayak = false): int
    {
        if ($tidakLayak) return 3;

        $t = 1 + max(0, $kejadianSebelumnya) + (in_array($jenis, self::JENIS_BERAT, true) ? 1 : 0);

        return min(3, $t);
    }

    public static function tingkat(string $tindakan): int
    {
        return self::TINDAKAN[$tindakan][0] ?? 0;
    }

    /** Tindakan paling ringan untuk sebuah tingkat. */
    public static function tindakanUntuk(int $tingkat): string
    {
        foreach (self::TINDAKAN as $k => [$t]) {
            if ($t >= $tingkat) return $k;
        }

        return 'berhenti';
    }

    private static function jam(float $x): string
    {
        return rtrim(rtrim(number_format($x, 1, ',', ''), '0'), ',').' jam';
    }
}
