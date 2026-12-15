<?php

namespace App\Support;

use App\Models\AngkutJalan;
use App\Models\AngkutPelanggaran;
use App\Models\AngkutSurvei;
use Illuminate\Support\Carbon;

/**
 * Peringatan lalu lintas tambang (Update 78), dalam bentuk yang sama
 * dengan PeringatanAngkutan supaya ikut di ringkasan Dispatch.
 */
final class PeringatanLaluLintas
{
    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function susun(?Carbon $pada = null): array
    {
        // Kolom waktu survei dan pelanggaran jam setempat (JamSetempat).
        $kini = Waktu::lokal($pada ?? now());
        $p = [];

        $adaSurvei = AngkutSurvei::query()->exists();
        $jalan = AngkutJalan::query()->where('aktif', true)->where('status', '!=', 'tutup')->orderBy('kode')->get();
        $terakhir = AngkutSurvei::query()->whereIn('angkut_jalan_id', $jalan->pluck('id'))
            ->where('waktu', '>=', $kini->copy()->subDays(LaluLintas::SURVEI_MAKS_HARI))
            ->orderByDesc('waktu')->orderByDesc('id')->get()->unique('angkut_jalan_id')->keyBy('angkut_jalan_id');

        foreach ($jalan as $j) {
            $s = $terakhir->get($j->id);
            if ($s && $s->v85_kmh !== null && $s->v85_kmh > $s->batas_kmh) {
                $p[] = [
                    'kode' => 'lalin-v85-'.$j->id.'-'.$s->id,
                    'level' => PeringatanAngkutan::TINGGI,
                    'judul' => "Kecepatan di {$j->kode} melampaui batas: V85 ".self::angka($s->v85_kmh)." km/jam, batas {$s->batas_kmh}",
                    'ket' => "Survei {$s->waktu?->format('d M H:i')}: {$s->jumlah_lebih} dari {$s->jumlah} pembacaan di atas batas, tertinggi ".self::angka((float) $s->maks_kmh).' km/jam.',
                    'saran' => 'Sebagian besar pengemudi tidak mengikuti batas ini. Perketat pengawasan dan pengingat di ruas itu, lalu tinjau apakah batasnya sesuai keadaan jalan.',
                ];
            } elseif ($s && ($s->persenLebih() ?? 0) >= LaluLintas::PERSEN_LEBIH_WASPADA) {
                $p[] = [
                    'kode' => 'lalin-lebih-'.$j->id.'-'.$s->id,
                    'level' => PeringatanAngkutan::SEDANG,
                    'judul' => "{$s->persenLebih()}% pembacaan di {$j->kode} di atas batas {$s->batas_kmh} km/jam",
                    'ket' => "Survei {$s->waktu?->format('d M H:i')}, {$s->jumlah} pembacaan.",
                    'saran' => 'Tegur pengemudinya lewat radio dan ulangi survei pada shift lain.',
                ];
            } elseif (!$s && $adaSurvei && $j->batas_kecepatan_kmh) {
                $p[] = [
                    'kode' => 'lalin-survei-'.$j->id,
                    'level' => PeringatanAngkutan::SEDANG,
                    'judul' => "Kecepatan di {$j->kode} belum disurvei ".LaluLintas::SURVEI_MAKS_HARI.' hari',
                    'ket' => "{$j->nama}, batas {$j->batas_kecepatan_kmh} km/jam.",
                    'saran' => 'Jadwalkan survei kecepatan dengan speed gun pada ruas ini, termasuk pada shift malam.',
                ];
            }
        }

        $jendela = $kini->copy()->subDays(LaluLintas::JENDELA_HARI);
        $pelanggaran = AngkutPelanggaran::query()->where('waktu', '>=', $jendela)->orderByDesc('waktu')->get();

        foreach ($pelanggaran->groupBy('kunci') as $kunci => $baris) {
            if ($baris->count() < LaluLintas::BERULANG) continue;
            $p[] = [
                'kode' => 'lalin-ulang-'.substr(md5((string) $kunci), 0, 10).'-'.$baris->count(),
                'level' => $baris->contains('tingkat', 'berat') ? PeringatanAngkutan::TINGGI : PeringatanAngkutan::SEDANG,
                'judul' => "Pelanggar berulang: {$baris->first()->nama}, {$baris->count()} kali dalam ".LaluLintas::JENDELA_HARI.' hari',
                'ket' => $baris->map(fn (AngkutPelanggaran $x) => (LaluLintas::JENIS[$x->jenis][0] ?? $x->jenis).' ('.$x->waktu?->format('d M').')')->implode('; ').'.',
                'saran' => 'Pembinaan khusus oleh atasan langsung dan tinjau kelayakan SIMPER-nya.',
            ];
        }

        foreach ($pelanggaran->where('tingkat', 'berat')->whereNotNull('mnr_pekerja_id')->whereNull('mnr_pelanggaran_id') as $x) {
            $p[] = [
                'kode' => 'lalin-miners-'.$x->id,
                'level' => PeringatanAngkutan::SEDANG,
                'judul' => "Pelanggaran berat {$x->nama} belum diajukan ke Riwayat Karyawan",
                'ket' => (LaluLintas::JENIS[$x->jenis][0] ?? $x->jenis).', '.$x->waktu?->format('d M H:i').'.',
                'saran' => 'Ajukan dari halaman Pelanggaran Lalu Lintas supaya diverifikasi OHSE dan tercatat di riwayat pekerja.',
            ];
        }

        return $p;
    }

    private static function angka(float $x): string
    {
        return rtrim(rtrim(number_format($x, 1, ',', ''), '0'), ',');
    }
}
