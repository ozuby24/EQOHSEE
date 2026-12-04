<?php

namespace App\Support\Statistik;

use App\Models\Statistik\{AbsenSakit, Jejak, Spell};
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Mesin spell sakit (Kepdirjen 185/2019; FSD §2.3 B).
 *
 *  1. Absensi MENERUS — surat sakit yang bersambung atau beririsan tanpa
 *     masuk kerja di antaranya — satu spell.
 *  2. Absensi TERPUTUS — sudah masuk kerja minimal satu shift lalu sakit
 *     lagi — spell baru secara bawaan.
 *  3. Dokter perusahaan dapat menautkan absensi kedua ke spell sebelumnya
 *     (≤ 30 hari) bila episode penyakitnya sama; alasan dan dokternya
 *     tercatat, dan jejaknya append-only.
 *  4. Absensi asal kecelakaan tidak pernah punya spell — hari hilangnya
 *     milik SR keselamatan.
 */
final class MesinSpell
{
    /** Jangka riwayat yang ditampilkan kepada dokter saat surat sakit kedua diinput. */
    public const HARI_RIWAYAT = 30;

    public static function hari(mixed $mulai, mixed $selesai): int
    {
        $a = CarbonImmutable::parse(substr((string) ($mulai instanceof \DateTimeInterface ? $mulai->format('Y-m-d') : $mulai), 0, 10));
        $b = CarbonImmutable::parse(substr((string) ($selesai instanceof \DateTimeInterface ? $selesai->format('Y-m-d') : $selesai), 0, 10));

        return $b->lessThan($a) ? 0 : (int) $a->diffInDays($b) + 1;
    }

    /** Tempatkan sebuah absensi pada spell yang benar sesudah disimpan atau diubah. */
    public static function pasang(AbsenSakit $a): void
    {
        $lama = $a->spell_id;

        if ($a->asal !== AbsenSakit::PENYAKIT) {
            if ($lama) {
                $a->forceFill(['spell_id' => null])->save();
                self::segarkan($lama);
            }

            return;
        }

        // Menerus: absensi penyakit pekerja yang sama yang bersambung (selisih ≤ 1 hari) atau beririsan.
        $tetangga = AbsenSakit::withoutGlobalScopes()
            ->where('company_id', $a->company_id)->where('nrp', $a->nrp)->where('asal', AbsenSakit::PENYAKIT)
            ->whereKeyNot($a->getKey())->whereNotNull('spell_id')
            ->whereDate('mulai', '<=', $a->selesai->copy()->addDay()->toDateString())
            ->whereDate('selesai', '>=', $a->mulai->copy()->subDay()->toDateString())
            ->orderBy('mulai')->first();

        if ($tetangga) {
            $tujuan = $tetangga->spell_id;
        } elseif ($lama && AbsenSakit::withoutGlobalScopes()->where('spell_id', $lama)->whereKeyNot($a->getKey())->doesntExist()) {
            $tujuan = $lama; // satu-satunya absensi spell ini — spellnya tetap
        } elseif ($lama && Spell::withoutGlobalScopes()->whereKey($lama)->whereNotNull('digabung_pada')->exists()) {
            $tujuan = $lama; // ditautkan dokter — keputusan medis dihormati
        } else {
            $tujuan = Spell::withoutGlobalScopes()->create([
                'company_id' => $a->company_id, 'user_id' => $a->user_id, 'pekerja' => $a->pekerja, 'nrp' => $a->nrp,
                'perusahaan' => $a->perusahaan, 'golongan_icd' => $a->golongan_icd, 'diagnosis' => $a->diagnosis,
                'mulai' => $a->mulai, 'selesai' => $a->selesai, 'hari_hilang' => $a->hari, 'jumlah_absen' => 1,
            ])->id;
        }

        if ($tujuan !== $lama) $a->forceFill(['spell_id' => $tujuan])->save();
        self::segarkan($tujuan);
        if ($lama && $lama !== $tujuan) self::segarkan($lama);
    }

    /** Hitung ulang rentang, hari, dan jumlah absensi sebuah spell; hapus bila kosong. */
    public static function segarkan(?int $id): void
    {
        if (!$id) return;
        $s = Spell::withoutGlobalScopes()->find($id);
        if (!$s) return;

        $absen = AbsenSakit::withoutGlobalScopes()->where('spell_id', $id)->orderBy('mulai')->get();
        if ($absen->isEmpty()) {
            $s->delete();

            return;
        }

        $awal = $absen->first();
        $s->forceFill([
            'pekerja' => $awal->pekerja, 'nrp' => $awal->nrp, 'perusahaan' => $awal->perusahaan,
            'golongan_icd' => $s->golongan_icd ?: $awal->golongan_icd, 'diagnosis' => $s->diagnosis ?: $awal->diagnosis,
            'mulai' => $absen->min(fn ($x) => $x->mulai->toDateString()), 'selesai' => $absen->max(fn ($x) => $x->selesai->toDateString()),
            'hari_hilang' => (int) $absen->sum('hari'), 'jumlah_absen' => $absen->count(),
        ])->save();
    }

    /** Spell pekerja yang sama dalam 30 hari sebelum absensi ini — riwayat untuk dokter. */
    public static function riwayat(AbsenSakit $a): \Illuminate\Support\Collection
    {
        return Spell::withoutGlobalScopes()->where('company_id', $a->company_id)->where('nrp', $a->nrp)
            ->when($a->spell_id, fn ($q) => $q->whereKeyNot($a->spell_id))
            ->whereDate('selesai', '>=', $a->mulai->copy()->subDays(self::HARI_RIWAYAT)->toDateString())
            ->whereDate('mulai', '<=', $a->mulai->toDateString())
            ->orderByDesc('mulai')->get();
    }

    /** Dokter menautkan absensi ke spell sebelumnya: episode penyakit yang sama. */
    public static function gabung(AbsenSakit $a, Spell $induk, string $alasan, User $dokter): void
    {
        $lama = $a->spell_id;
        $a->forceFill(['spell_id' => $induk->id])->save();
        $induk->forceFill(['digabung_oleh' => $dokter->id, 'digabung_pada' => now(), 'alasan_gabung' => $alasan])->save();
        self::segarkan($induk->id);
        if ($lama && $lama !== $induk->id) self::segarkan($lama);

        Jejak::catat($a->company_id, 'spell', $induk->id, 'gabung', ['absen' => $a->id, 'spell_lama' => $lama], ['spell' => $induk->id], $alasan);
    }

    /** Lepaskan absensi dari spell gabungan menjadi spell sendiri. */
    public static function pisah(AbsenSakit $a, string $alasan): void
    {
        $lama = $a->spell_id;
        $baru = Spell::withoutGlobalScopes()->create([
            'company_id' => $a->company_id, 'user_id' => $a->user_id, 'pekerja' => $a->pekerja, 'nrp' => $a->nrp,
            'perusahaan' => $a->perusahaan, 'golongan_icd' => $a->golongan_icd, 'diagnosis' => $a->diagnosis,
            'mulai' => $a->mulai, 'selesai' => $a->selesai, 'hari_hilang' => $a->hari, 'jumlah_absen' => 1,
        ]);
        $a->forceFill(['spell_id' => $baru->id])->save();
        self::segarkan($baru->id);
        self::segarkan($lama);

        Jejak::catat($a->company_id, 'spell', $baru->id, 'pisah', ['absen' => $a->id, 'spell_lama' => $lama], ['spell' => $baru->id], $alasan);
    }
}
