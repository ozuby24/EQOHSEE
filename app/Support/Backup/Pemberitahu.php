<?php

namespace App\Support\Backup;

use App\Models\Backup\Jalan;
use Illuminate\Support\Facades\{Cache, Log, Mail};
use Throwable;

/**
 * Pemberitahuan surel modul backup. Memakai mailer Laravel yang sudah
 * dikonfigurasi (MAIL_*). Bila mailer masih `log`, surel hanya tercatat
 * di log; dashboard menampilkan peringatannya.
 */
final class Pemberitahu
{
    public static function mailerAktif(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    public static function jalanBermasalah(Jalan $jalan): void
    {
        $judul = $jalan->status === 'gagal'
            ? "[EQOHSEE] Backup GAGAL: {$jalan->kode}"
            : "[EQOHSEE] Backup sebagian: {$jalan->kode}";

        $baris = [
            'Backup '.(Jalan::PROFIL[$jalan->profil] ?? $jalan->profil).' ('.$jalan->pemicu.') berstatus '.strtoupper($jalan->status).'.',
            '',
            'Mulai: '.optional($jalan->mulai_pada)->timezone(\App\Support\Waktu::zona())?->format('d-m-Y H:i'),
            'Tahap terakhir: '.($jalan->tahap ?? '-'),
        ];
        if ($jalan->galat) $baris[] = 'Galat: '.$jalan->galat;

        foreach ($jalan->salinan()->with('tujuan')->get() as $s) {
            if ($s->status === 'gagal') $baris[] = "Salinan ke {$s->tujuan?->nama} gagal: ".($s->galat ?? '-');
        }

        $baris[] = '';
        $baris[] = 'Rincian: '.route('admin.backup.rinci', $jalan);

        self::kirim($judul, implode("\n", $baris));
    }

    /** Kirim paling sering sekali per $jam untuk kunci yang sama. */
    public static function sekaliPer(string $kunci, int $jam, string $judul, string $isi): bool
    {
        if (! Cache::add('backup:ingat:'.$kunci, 1, now()->addHours($jam))) return false;
        self::kirim($judul, $isi);

        return true;
    }

    public static function kirim(string $judul, string $isi): void
    {
        $penerima = Setelan::penerima();
        if ($penerima === []) {
            Log::warning('Backup: tidak ada penerima pemberitahuan.', ['judul' => $judul]);

            return;
        }

        try {
            Mail::raw($isi, function ($m) use ($penerima, $judul) {
                $m->to($penerima)->subject($judul);
            });
        } catch (Throwable $e) {
            Log::error('Backup: surel pemberitahuan gagal dikirim.', ['pesan' => $e->getMessage()]);
        }
    }
}
