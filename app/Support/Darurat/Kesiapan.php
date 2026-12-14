<?php

namespace App\Support\Darurat;

use App\Models\Darurat\{Anggota, Kompetensi, Latihan, Roster, Sarana, Skenario, Temuan, Zona};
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

        if ($s->kalibrasi_sampai && $s->kalibrasi_sampai->lt($hari)) {
            return ['status' => Sarana::TIDAK_SIAP, 'alasan' => 'Kalibrasi lewat sejak '.$s->kalibrasi_sampai->translatedFormat('d M Y')];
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

    /* ═══════════ anggota, roster, zona (Update 64) ═══════════ */

    /** Hari sebelum tanggal berakhir yang sudah ditandai "segera habis". */
    public const AMBANG_SEGERA = 30;

    /**
     * Kesiapan penuh satu anggota terhadap kompetensi wajib regunya,
     * MCU, dan fit test (bila regunya mewajibkan SCBA).
     *
     * Anggota yang kurang satu syarat tetap tercatat, hanya tidak
     * dihitung siap. Alasannya disebut satu per satu supaya koordinator
     * tahu apa yang harus diurus, bukan hanya bahwa ada yang kurang.
     *
     * @param  list<string>  $wajib
     * @return array{status:string,kurang:list<string>,segera:list<string>}
     */
    public static function anggota(Anggota $a, array $wajib, ?Carbon $kini = null): array
    {
        $hari = ($kini ?? now())->copy()->startOfDay();
        $ambang = $hari->copy()->addDays(self::AMBANG_SEGERA);
        $kurang = [];
        $segera = [];

        $milik = $a->relationLoaded('kompetensi') ? $a->kompetensi : $a->kompetensi()->get();

        foreach ($wajib as $kunci) {
            $label = Katalog::KOMPETENSI[$kunci] ?? $kunci;
            $sah = $milik->filter(fn (Kompetensi $k) => $k->kompetensi === $kunci && $k->berlaku($hari));
            if ($sah->isEmpty()) {
                $kurang[] = $label.($milik->contains('kompetensi', $kunci) ? ' kedaluwarsa' : ' belum ada');
                continue;
            }
            $terlama = $sah->sortByDesc(fn (Kompetensi $k) => $k->berlaku_sampai?->timestamp ?? PHP_INT_MAX)->first();
            if ($terlama->berlaku_sampai && $terlama->berlaku_sampai->lte($ambang)) {
                $segera[] = $label.' habis '.$terlama->berlaku_sampai->translatedFormat('d M Y');
            }
        }

        if (!$a->mcu_hasil) {
            $kurang[] = 'MCU belum tercatat';
        } elseif (in_array($a->mcu_hasil, ['unfit', 'unfit_sementara'], true)) {
            $kurang[] = 'MCU '.strtolower(Katalog::HASIL_MCU[$a->mcu_hasil]);
        } elseif ($a->mcu_berlaku_sampai && $a->mcu_berlaku_sampai->lt($hari)) {
            $kurang[] = 'MCU lewat masa berlaku';
        } elseif ($a->mcu_berlaku_sampai && $a->mcu_berlaku_sampai->lte($ambang)) {
            $segera[] = 'MCU habis '.$a->mcu_berlaku_sampai->translatedFormat('d M Y');
        }

        if (in_array('scba', $wajib, true)) {
            if ($a->fit_test_hasil !== 'lulus') {
                $kurang[] = $a->fit_test_hasil === 'gagal' ? 'Fit test gagal' : 'Fit test belum tercatat';
            } elseif ($a->fit_test_berlaku_sampai && $a->fit_test_berlaku_sampai->lt($hari)) {
                $kurang[] = 'Fit test lewat masa berlaku';
            }
        }

        return [
            'status' => $kurang ? 'belum' : ($segera ? 'segera' : 'siap'),
            'kurang' => $kurang,
            'segera' => $segera,
        ];
    }

    /**
     * Shift yang sedang berjalan dan tanggal roster yang dipakainya.
     * Shift malam yang lewat tengah malam tetap milik tanggal kemarin.
     *
     * @return array{shift:string,tanggal:Carbon}
     */
    public static function shiftKini(?Carbon $kini = null): array
    {
        $kini ??= now();
        $jam = (int) $kini->format('G');

        if ($jam >= Katalog::JAM_SIANG && $jam < Katalog::JAM_MALAM) {
            return ['shift' => 'siang', 'tanggal' => $kini->copy()->startOfDay()];
        }

        return ['shift' => 'malam', 'tanggal' => ($jam < Katalog::JAM_SIANG ? $kini->copy()->subDay() : $kini->copy())->startOfDay()];
    }

    /** Baris roster yang sedang siaga. @return \Illuminate\Support\Collection<int,Roster> */
    public static function siaga(?Carbon $kini = null)
    {
        ['shift' => $shift, 'tanggal' => $tgl] = self::shiftKini($kini);

        return Roster::query()->with(['mitra:id,nama,singkatan', 'zona:id,kode,nama'])
            ->where('shift', $shift)
            ->whereDate('mulai', '<=', $tgl->toDateString())
            ->whereDate('selesai', '>=', $tgl->toDateString())
            ->orderByRaw("case posisi when 'leader' then 0 when 'paramedis' then 1 when 'pengemudi' then 2 else 3 end")
            ->orderBy('nama')->get();
    }

    /** Zona yang mencakup kilometer itu, atau null. */
    public static function zonaUntuk(float $km): ?Zona
    {
        return Zona::query()->orderBy('km_awal')->get()->first(fn (Zona $z) => $z->mencakup($km));
    }

    public static function menit(?int $detik): string
    {
        if ($detik === null) return '—';

        return sprintf('%d:%02d', intdiv($detik, 60), $detik % 60);
    }
}
