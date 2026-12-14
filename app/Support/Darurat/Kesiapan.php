<?php

namespace App\Support\Darurat;

use App\Models\Darurat\{Anggota, Latihan, Sarana, Skenario, Temuan};
use App\Models\TindakLanjut;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Keadaan siap modul Tanggap Darurat, dihitung, tidak disimpan.
 *
 * Status sarana yang tersimpan adalah hasil cek terakhirnya. Yang
 * ditampilkan adalah status EFEKTIF: sarana yang kedaluwarsa, atau yang
 * cek terakhirnya sudah lebih tua dari jadwalnya, terbaca tidak siap
 * walau cek terakhirnya lulus. Status yang disimpan sebagai "tidak siap
 * karena lewat jadwal" akan basi pada hari berikutnya; yang dihitung
 * dari tanggal tidak pernah basi.
 */
final class Kesiapan
{
    public const MODUL = 'darurat';

    /** @return array{status:string,alasan:?string} */
    public static function sarana(Sarana $s, ?Carbon $kini = null): array
    {
        $hari = ($kini ?? now())->copy()->startOfDay();

        if ($s->kedaluwarsa && $s->kedaluwarsa->lt($hari)) {
            return ['status' => Sarana::TIDAK_SIAP, 'alasan' => 'Kedaluwarsa sejak '.$s->kedaluwarsa->translatedFormat('d M Y')];
        }

        if (!$s->cek_terakhir) {
            return ['status' => Sarana::TIDAK_SIAP, 'alasan' => 'Belum pernah diperiksa'];
        }

        $batas = $s->cek_terakhir->copy()->addDays(max(1, (int) $s->jadwal_cek_hari));
        if ($batas->lt($hari)) {
            return ['status' => Sarana::TIDAK_SIAP, 'alasan' => 'Lewat jadwal cek sejak '.$batas->translatedFormat('d M Y')];
        }

        return ['status' => $s->status ?: Sarana::SIAP, 'alasan' => null];
    }

    /**
     * Skenario tingkat 2 dan 3 yang belum dilatih dalam rentangnya:
     * frekuensi yang diisi perusahaan, atau tahun berjalan bila kosong.
     *
     * @return list<Skenario>
     */
    public static function belumDilatih(?Carbon $kini = null): array
    {
        $kini ??= now();
        $keluar = [];

        $skenario = Skenario::query()->where('aktif', true)->where('tingkat', '>=', 2)
            ->with(['latihan' => fn ($q) => $q->whereIn('status', [Latihan::DILAKSANAKAN, Latihan::DIAJUKAN, Latihan::DISAHKAN])])
            ->orderBy('kode')->get();

        foreach ($skenario as $s) {
            $sejak = $s->frekuensi_latihan_bulan
                ? $kini->copy()->subMonths($s->frekuensi_latihan_bulan)->startOfDay()
                : $kini->copy()->startOfYear();

            $ada = $s->latihan->contains(fn (Latihan $l) => ($l->tanggal_pelaksanaan ?? $l->rencana_tanggal)?->gte($sejak));
            if (!$ada) $keluar[] = $s;
        }

        return $keluar;
    }

    /** Angka dasbor. @return array<string,mixed> */
    public static function ringkas(?Carbon $kini = null): array
    {
        $kini ??= now();

        $sarana = Sarana::query()->get();
        $siap = $sarana->filter(fn (Sarana $s) => self::sarana($s, $kini)['status'] === Sarana::SIAP)->count();

        $tahun = Latihan::query()->whereYear('rencana_tanggal', $kini->year)->where('status', '!=', Latihan::BATAL)->get();
        $terlaksana = $tahun->whereIn('status', [Latihan::DILAKSANAKAN, Latihan::DIAJUKAN, Latihan::DISAHKAN])->count();

        $dalamTarget = 0;
        $terukur = 0;
        foreach (Latihan::query()->with('skenario')->whereNotNull('kumpul_pada')->get() as $l) {
            $d = $l->durasiKumpulDetik();
            $target = $l->skenario?->target_evakuasi_menit;
            if ($d === null || !$target) continue;
            $terukur++;
            if ($d <= $target * 60) $dalamTarget++;
        }

        $anggota = Anggota::query()->get();

        return [
            'sarana'      => ['siap' => $siap, 'total' => $sarana->count()],
            'latihan'     => ['terlaksana' => $terlaksana, 'program' => $tahun->count(), 'tahun' => $kini->year],
            'evakuasi'    => ['dalamTarget' => $dalamTarget, 'terukur' => $terukur],
            'anggota'     => ['siap' => $anggota->filter(fn (Anggota $a) => $a->siap($kini))->count(), 'total' => $anggota->count()],
            'tindakLanjut'=> TindakLanjut::query()->where('modul', self::MODUL)->whereIn('status', TindakLanjut::TERBUKA)->count(),
        ];
    }

    /** Tindak lanjut bersama untuk temuan latihan atau butir cek yang gagal. */
    public static function tindakLanjut(?int $companyId, ?User $u, string $judul, ?string $uraian, string $prioritas, $sumber): TindakLanjut
    {
        return TindakLanjut::create([
            'company_id' => $companyId, 'user_id' => $u?->id,
            'sumber_type' => $sumber ? $sumber::class : null, 'sumber_id' => $sumber?->id,
            'modul' => self::MODUL, 'judul' => mb_substr($judul, 0, 250), 'kategori' => 'Tanggap darurat',
            'prioritas' => in_array($prioritas, TindakLanjut::PRIORITAS, true) ? $prioritas : 'sedang',
            'status' => 'rencana', 'target_selesai' => now()->addDays($prioritas === 'tinggi' ? 3 : 14)->toDateString(),
            'uraian' => $uraian,
        ]);
    }

    /**
     * Temuan "Waktu evakuasi melebihi target" yang dikelola sistem.
     *
     * Ada selama durasinya melampaui target. Bila cap waktunya dibetulkan
     * dan durasinya kini dalam target, temuan otomatis yang tindak
     * lanjutnya belum dikerjakan ikut dibuang; yang sudah dikerjakan
     * dibiarkan sebagai jejak.
     */
    public static function periksaDurasi(Latihan $l, ?User $u): void
    {
        $l->loadMissing('skenario');
        $target = $l->skenario?->target_evakuasi_menit;
        $d = $l->durasiKumpulDetik();
        $lewat = $target && $d !== null && $d > $target * 60;

        $ada = Temuan::query()->where('latihan_id', $l->id)->where('otomatis', true)->first();

        if ($lewat && !$ada) {
            $uraian = sprintf('Waktu evakuasi %s melebihi target %d menit skenario %s.', self::menit($d), $target, $l->skenario->kode);
            $t = Temuan::create(['company_id' => $l->company_id, 'latihan_id' => $l->id, 'uraian' => $uraian, 'tingkat' => 'tinggi', 'otomatis' => true]);
            $tl = self::tindakLanjut($l->company_id, $u, 'Waktu evakuasi melebihi target · '.$l->kode, $uraian, 'tinggi', $t);
            $t->update(['tindak_lanjut_id' => $tl->id]);
        } elseif (!$lewat && $ada) {
            $tl = $ada->tindakLanjut;
            if (!$tl || $tl->status === 'rencana') {
                $tl?->delete();
                $ada->delete();
            }
        }
    }

    public static function menit(?int $detik): string
    {
        if ($detik === null) return '—';

        return sprintf('%d:%02d', intdiv($detik, 60), $detik % 60);
    }
}
