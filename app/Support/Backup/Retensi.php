<?php

namespace App\Support\Backup;

use App\Models\Backup\{Salinan, Tujuan};
use App\Models\ActivityLog;
use App\Support\Waktu;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Retensi GFS (kakek, ayah, anak) per tujuan dan per profil.
 *
 *   harian   = salinan terbaru pada N hari terakhir yang punya backup
 *   mingguan = salinan terbaru pada N minggu (ISO) terakhir
 *   bulanan  = salinan terbaru pada N bulan terakhir
 *
 * Yang selalu dipertahankan, apa pun aturannya: salinan terbaru, dan
 * backup bertanda "simpan permanen". Hari, minggu, dan bulan dihitung
 * dalam zona waktu aplikasi (Waktu::zona()), bukan UTC.
 */
final class Retensi
{
    /**
     * @param  list<array{id:int|string, waktu:Carbon, permanen:bool}>  $daftar
     * @param  array{harian:int,mingguan:int,bulanan:int}  $aturan
     * @return list<int|string> id yang dipertahankan
     */
    public static function dipertahankan(array $daftar, array $aturan): array
    {
        usort($daftar, fn ($a, $b) => $b['waktu'] <=> $a['waktu']);
        if ($daftar === []) return [];

        $simpan = [$daftar[0]['id'] => true];
        foreach ($daftar as $d) if ($d['permanen']) $simpan[$d['id']] = true;

        $zona = Waktu::zona();
        $pilih = function (string $format, int $n) use ($daftar, $zona, &$simpan) {
            if ($n <= 0) return;
            $terlihat = [];
            foreach ($daftar as $d) {
                $kunci = $d['waktu']->copy()->setTimezone($zona)->format($format);
                if (isset($terlihat[$kunci])) continue;
                if (count($terlihat) >= $n) break;
                $terlihat[$kunci] = true;
                $simpan[$d['id']] = true;
            }
        };

        $pilih('Y-m-d', $aturan['harian']);
        $pilih('o-W', $aturan['mingguan']);
        $pilih('Y-m', $aturan['bulanan']);

        return array_keys($simpan);
    }

    /** Jalankan retensi satu tujuan. @return int jumlah salinan yang dihapus */
    public static function terapkan(Tujuan $tujuan, bool $kering = false): int
    {
        $salinan = Salinan::query()->with('jalan')
            ->where('tujuan_id', $tujuan->id)->where('status', 'sukses')
            ->get()
            ->filter(fn (Salinan $s) => $s->jalan && in_array($s->jalan->status, ['sukses', 'sebagian'], true));

        $aturan = $tujuan->aturanRetensi();
        $hapus = 0;

        foreach ($salinan->groupBy(fn (Salinan $s) => $s->jalan->profil) as $kelompok) {
            $simpan = self::dipertahankan($kelompok->map(fn (Salinan $s) => [
                'id' => $s->id, 'waktu' => $s->jalan->created_at, 'permanen' => (bool) $s->jalan->simpan_permanen,
            ])->values()->all(), $aturan);

            foreach ($kelompok as $s) {
                if (in_array($s->id, $simpan, true)) continue;
                $hapus++;
                if ($kering) continue;

                try {
                    $tujuan->penggerak()->hapus((string) $s->id_jarak_jauh);
                    $s->update(['status' => 'dihapus', 'dihapus_pada' => now(), 'alasan_hapus' => 'retensi']);
                    ActivityLog::write('backup.retensi', "{$s->jalan->kode} dihapus dari {$tujuan->nama}", 'backup');
                } catch (Throwable $e) {
                    $s->update(['galat' => 'Retensi gagal menghapus: '.mb_substr($e->getMessage(), 0, 300)]);
                }
            }
        }

        return $hapus;
    }
}
