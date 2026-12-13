<?php

namespace App\Support;

/**
 * Tip K3 singkat untuk layar pembuka (resources/views/bagian/pembuka.blade.php).
 *
 * Dipilih SERVER, bukan JavaScript: layar pembuka justru tampil selama
 * skrip aplikasi belum tiba, jadi tipnya harus sudah ada di HTML yang
 * pertama diterima peramban.
 *
 * Isinya pengingat umum di lapangan, bukan kutipan pasal peraturan:
 * layar ini terlihat dua atau tiga detik, dan yang sempat dibaca dalam
 * waktu itu hanyalah satu kalimat pendek.
 */
final class TipK3
{
    /** @var list<string> */
    public const ID = [
        'Periksa APD sebelum masuk area kerja: helm, rompi, sepatu, dan kacamata.',
        'Laporkan bahaya saat itu juga. Laporan kecil hari ini mencegah insiden besar besok.',
        'Jaga jarak aman dari alat berat dan pastikan operator melihat Anda.',
        'Pasang LOTO sebelum memperbaiki mesin. Satu kunci, satu orang, satu label.',
        'Minum air secara teratur. Lelah dan dehidrasi menurunkan kewaspadaan.',
        'Gunakan tiga titik tumpu saat naik atau turun dari unit.',
        'Kenali titik kumpul darurat di area kerja Anda hari ini.',
        'Berhenti bekerja bila kondisi tidak aman. Itu hak dan kewajiban setiap pekerja.',
        'Patuhi rambu dan batas kecepatan di jalan tambang.',
        'Ikuti P5M sebelum shift dimulai dan sampaikan bahaya yang Anda temukan.',
    ];

    /** @var list<string> */
    public const EN = [
        'Check your PPE before entering the work area: helmet, vest, boots, and glasses.',
        'Report hazards right away. A small report today prevents a big incident tomorrow.',
        'Keep a safe distance from heavy equipment and make sure the operator can see you.',
        'Apply LOTO before servicing machinery. One lock, one person, one tag.',
        'Drink water regularly. Fatigue and dehydration lower your alertness.',
        'Use three points of contact when climbing on or off a unit.',
        'Know the emergency assembly point for your work area today.',
        'Stop work when conditions are unsafe. It is every worker\'s right and duty.',
        'Follow the signs and speed limits on mine roads.',
        'Join the pre-shift safety talk and speak up about hazards you notice.',
    ];

    public static function acak(?string $bahasa = null): string
    {
        $daftar = ($bahasa ?? app()->getLocale()) === 'en' ? self::EN : self::ID;

        return $daftar[array_rand($daftar)];
    }
}
