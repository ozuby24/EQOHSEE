<?php

namespace App\Support\Mohis;

use App\Models\Mohis\{Observasi as Obs, Pekerja, Pemeriksaan, Setelan, Skor, TindakLanjut};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Mesin penilai MOHIS.
 *
 * nilai() murni: dari nilai baku dan konteks pekerja ke seluruh hasil
 * skor aktif. hitung() membaca observasi aktif satu pemeriksaan,
 * menyimpan hasilnya per versi, menetapkan prioritas pemeriksaan, dan
 * menjaga satu tugas tindak lanjut ber-SLA yang idempoten.
 *
 * Yang TIDAK pernah dilakukan di sini: mengubah keputusan kelayakan.
 * Prioritas setinggi apa pun hanya mengantrekan review dokter (ST-08).
 */
final class Penilai
{
    /**
     * Skor hanya dinilai bila pemeriksaannya memuat salah satu input-nya —
     * MCU tanpa spirometri tidak perlu berisi "spirometri tidak dihitung".
     * Sebaliknya MCU yang memuat panel kardiometabolik tetapi tanpa HDL
     * tetap menghasilkan RAHMA `tidak_dihitung` dengan daftar yang hilang.
     */
    public const PEMICU = [
        'RAHMA' => ['TD_SIS', 'TD_DIA', 'LP', 'TG', 'HDL', 'GDP', 'TINGGI', 'BERAT', 'MEROKOK', 'AKTIVITAS', 'DM'],
        'JCS' => ['TD_SIS', 'TD_DIA', 'LP', 'TG', 'HDL', 'GDP', 'TINGGI', 'BERAT', 'MEROKOK', 'AKTIVITAS', 'DM'],
        'METS' => ['TD_SIS', 'TD_DIA', 'LP', 'TG', 'HDL', 'GDP', 'TINGGI', 'BERAT', 'MEROKOK', 'AKTIVITAS', 'DM'],
        'BMI' => ['TINGGI', 'BERAT'],
        'WHTR' => ['LP'],
        'FIB4' => ['AST', 'ALT', 'TROMBOSIT'],
        'CKD_EPI' => ['KREATININ'],
        'KDIGO' => ['KREATININ', 'UACR'],
        'STOP_BANG' => ['STOP_BANG'],
        'ESS' => ['ESS'],
        'SPIRO' => ['SPIRO_MUTU', 'RASIO_Z', 'FEV1_Z', 'FVC_Z', 'FEV1', 'FVC', 'FEV1_PRED'],
        'AUDIO_STS' => null, // kode AUD_* apa pun
    ];

    /**
     * @param array<string, mixed> $x nilai baku per kode
     * @param array{jk?: ?string, usia?: ?int, kritis?: bool, kebijakan?: string, audio_dasar?: ?array, fev1_dasar?: ?float} $k
     * @return array<string, array<string, mixed>>
     */
    public static function nilai(array $x, array $k): array
    {
        $k += ['jk' => null, 'usia' => null, 'kritis' => false, 'kebijakan' => Rahma::KEBIJAKAN_TIDAK_DIHITUNG, 'audio_dasar' => null, 'fev1_dasar' => null];

        $h = Rahma::hitung($x, $k);
        $h['BMI'] = Klinis::bmiAsia($x);
        $h['WHTR'] = Klinis::whtr($x);
        $h['FIB4'] = Klinis::fib4($x, $k['usia']);
        $h['CKD_EPI'] = Klinis::ckdEpi($x, $k['usia'], $k['jk']);
        $h['KDIGO'] = Klinis::kdigo($h['CKD_EPI'], $x);
        // Satu temuan ginjal, satu pemicu: bila peta KDIGO lengkap, ia yang mengantrekan.
        if ($h['KDIGO']['status'] === Hasil::DIHITUNG) $h['CKD_EPI']['prioritas'] = null;
        $h['STOP_BANG'] = Klinis::stopBang($x, (bool) $k['kritis']);
        $h['ESS'] = Klinis::ess($x, (bool) $k['kritis']);
        $h['SPIRO'] = Klinis::spirometri($x, $k['fev1_dasar']);
        $h['AUDIO_STS'] = Klinis::audiometri($x, $k['audio_dasar']);

        $hasil = [];
        foreach (Registri::aktif() as $kode) {
            if (!isset($h[$kode]) || !self::berlaku($kode, $x)) continue;
            $hasil[$kode] = $h[$kode];
        }

        return $hasil;
    }

    private static function berlaku(string $kode, array $x): bool
    {
        // Bukan `?? []`: nilai null DI DALAM peta berarti "kode AUD_* apa pun",
        // dan `??` memperlakukannya sama dengan kunci yang tidak ada — STS
        // audiometri lalu tidak pernah dinilai sama sekali.
        if (!array_key_exists($kode, self::PEMICU)) return false;
        $pemicu = self::PEMICU[$kode];
        if ($pemicu === null) {
            // Ambang per telinga atau status kalibrasi; AUD_4K_MAKS dari impor
            // ringkas saja tidak cukup untuk STS dan tidak memicunya.
            foreach (array_keys($x) as $kx) {
                if (preg_match('/^AUD_(K|L)_\d+$/', $kx) || $kx === 'AUD_KALIBRASI') return true;
            }

            return false;
        }
        foreach ($pemicu as $kx) {
            if (isset($x[$kx])) return true;
        }

        return false;
    }

    /** Nilai baku observasi aktif sebuah pemeriksaan. */
    public static function masukan(int $pemeriksaanId): array
    {
        $x = [];
        foreach (Obs::withoutGlobalScopes()->where('pemeriksaan_id', $pemeriksaanId)->where('aktif', true)->orderBy('id')->get(['kode', 'nilai', 'teks']) as $o) {
            $v = $o->nilaiBaku();
            if ($v !== null) $x[$o->kode] = $v;
        }

        return $x;
    }

    /** Konteks pekerja untuk satu pemeriksaan. */
    public static function konteks(Pemeriksaan $p, ?Pekerja $w, Setelan $s): array
    {
        $usia = $w?->tanggal_lahir ? Klinis::usia($w->tanggal_lahir, $p->tanggal) : $p->usia;

        return [
            'jk' => $w?->jk(), 'usia' => $usia, 'kritis' => (bool) $w?->kritis(), 'kebijakan' => $s->kebijakan_rentang,
            'audio_dasar' => self::audioDasar($p), 'fev1_dasar' => self::fev1Dasar($p),
        ];
    }

    /** Pemeriksaan sebelumnya milik pekerja yang sama, tertua dahulu. */
    private static function sebelumnya(Pemeriksaan $p): array
    {
        $tgl = $p->tanggal->toDateString();

        return Pemeriksaan::withoutGlobalScopes()->where('pekerja_id', $p->pekerja_id)
            ->where(fn ($q) => $q->where('tanggal', '<', $tgl)->orWhere(fn ($w) => $w->where('tanggal', $tgl)->where('id', '<', $p->id)))
            ->orderBy('tanggal')->orderBy('id')->get(['id', 'tanggal'])->all();
    }

    /**
     * Audiogram baseline: audiogram SAH pertama — audiometer terkalibrasi
     * dan ambang 2–3–4 kHz kedua telinga lengkap.
     */
    public static function audioDasar(Pemeriksaan $p): ?array
    {
        $kode = ['AUD_KALIBRASI'];
        foreach (['K', 'L'] as $s) foreach (Observasi::FREKUENSI as $hz) $kode[] = "AUD_{$s}_{$hz}";

        foreach (self::sebelumnya($p) as $q) {
            $x = [];
            foreach (Obs::withoutGlobalScopes()->where('pemeriksaan_id', $q->id)->where('aktif', true)->whereIn('kode', $kode)->get(['kode', 'nilai', 'teks']) as $o) {
                $x[$o->kode] = $o->nilaiBaku();
            }
            if (($x['AUD_KALIBRASI'] ?? null) !== Observasi::YA) continue;
            $k = Klinis::ambang($x, 'K');
            $l = Klinis::ambang($x, 'L');
            if (isset($k[2000], $k[3000], $k[4000], $l[2000], $l[3000], $l[4000])) {
                return ['K' => $k, 'L' => $l, 'tanggal' => $q->tanggal->toDateString()];
            }
        }

        return null;
    }

    /** FEV1 baseline: uji spirometri bermutu A–C pertama. */
    public static function fev1Dasar(Pemeriksaan $p): ?float
    {
        foreach (self::sebelumnya($p) as $q) {
            $x = Obs::withoutGlobalScopes()->where('pemeriksaan_id', $q->id)->where('aktif', true)->whereIn('kode', ['FEV1', 'SPIRO_MUTU'])
                ->get(['kode', 'nilai', 'teks'])->mapWithKeys(fn ($o) => [$o->kode => $o->nilaiBaku()]);
            if (in_array($x['SPIRO_MUTU'] ?? null, ['A', 'B', 'C'], true) && isset($x['FEV1'])) return (float) $x['FEV1'];
        }

        return null;
    }

    /**
     * Hitung, simpan, dan jaga tugas tindak lanjut satu pemeriksaan.
     *
     * @return array{hasil: array<string, array>, prioritas: ?string, tugas: ?TindakLanjut, naik: bool}
     */
    public static function hitung(Pemeriksaan $p, ?\DateTimeInterface $pada = null): array
    {
        // Disimpan dalam zona aplikasi (UTC): Eloquent menyimpan jam dinding, bukan saatnya.
        $pada = ($pada ? CarbonImmutable::instance($pada) : CarbonImmutable::now())->setTimezone(config('app.timezone'));
        $s = Setelan::untuk($p->company_id);
        $w = Pekerja::withoutGlobalScopes()->find($p->pekerja_id);
        $k = self::konteks($p, $w, $s);
        $hasil = self::nilai(self::masukan($p->id), $k);

        return DB::transaction(function () use ($p, $w, $s, $k, $hasil, $pada) {
            foreach ($hasil as $kode => $h) {
                Skor::withoutGlobalScopes()->updateOrCreate(
                    ['pemeriksaan_id' => $p->id, 'kode' => $kode, 'versi' => $h['versi']],
                    ['company_id' => $p->company_id, 'status' => $h['status'], 'nilai' => $h['nilai'], 'kategori' => $h['kategori'] !== null ? mb_substr($h['kategori'], 0, 60) : null,
                        'tingkat' => $h['tingkat'], 'sumbu_x' => $h['sumbu_x'], 'sumbu_y' => $h['sumbu_y'], 'prioritas' => $h['prioritas'], 'rincian' => $h['rincian']],
                );
            }

            // Hasil versi BERJALAN yang tidak lagi berlaku (observasinya dikoreksi
            // menjadi tidak ada) dibuang; hasil versi lama tidak disentuh (ST-07).
            foreach (Registri::aktif() as $kode) {
                if (isset($hasil[$kode])) continue;
                Skor::withoutGlobalScopes()->where('pemeriksaan_id', $p->id)->where('kode', $kode)->where('versi', Registri::versi($kode))->delete();
            }

            $prio = Prioritas::tertinggi(array_map(fn ($h) => in_array($h['status'], [Hasil::DIHITUNG, Hasil::BASELINE], true) ? $h['prioritas'] : null, $hasil));
            $p->forceFill(['usia' => $k['usia'], 'prioritas' => $prio, 'dihitung_pada' => $pada])->save();

            [$tugas, $naik] = self::tugas($p, $w, $hasil, $s, $pada);

            return ['hasil' => $hasil, 'prioritas' => $prio, 'tugas' => $tugas, 'naik' => $naik];
        });
    }

    /** Ringkasan pemicu untuk antrean — kategori skor, tanpa nilai lab. */
    public static function pemicu(array $hasil): string
    {
        $p = array_filter($hasil, fn ($h) => Hasil::memicu($h));
        uasort($p, fn ($a, $b) => Prioritas::peringkat($b['prioritas']) <=> Prioritas::peringkat($a['prioritas']));

        return mb_substr(implode(' · ', array_map(fn ($h) => Registri::nama($h['kode']).': '.$h['kategori'], $p)), 0, 300);
    }

    /**
     * Satu tugas berjalan per pemeriksaan. Hitung ulang tidak pernah
     * menggandakan tugas dan tidak pernah memundurkan tenggat; review yang
     * sudah selesai tidak dibuka lagi kecuali temuannya naik tingkat.
     *
     * @return array{0: ?TindakLanjut, 1: bool} tugas, dan apakah baru/naik ke URGENT
     */
    private static function tugas(Pemeriksaan $p, ?Pekerja $w, array $hasil, Setelan $s, CarbonImmutable $pada): array
    {
        $top = Prioritas::tertinggi(array_map(fn ($h) => Hasil::memicu($h) ? $h['prioritas'] : null, $hasil));
        $buka = TindakLanjut::withoutGlobalScopes()->where('pemeriksaan_id', $p->id)->whereIn('status', TindakLanjut::BERJALAN)->orderByDesc('id')->first();

        if (!Prioritas::perluTugas($top)) {
            if ($buka) {
                $buka->forceFill(['status' => TindakLanjut::BATAL, 'selesai_pada' => $pada,
                    'catatan' => 'Dibatalkan otomatis: sesudah hitung ulang tidak ada lagi temuan yang perlu ditinjau.'])->save();
            }

            return [null, false];
        }

        $tenggat = match ($top) {
            Prioritas::URGENT => $pada->addHours($s->sla_urgent_jam),
            Prioritas::TINGGI => $pada->addDays($s->sla_tinggi_hari),
            default => $pada->addDays($s->sla_tinjau_hari),
        };
        $pemicu = self::pemicu($hasil);

        if ($buka) {
            $naik = Prioritas::peringkat($top) > Prioritas::peringkat($buka->prioritas) && $top === Prioritas::URGENT;
            $lama = $buka->tenggat ? CarbonImmutable::instance($buka->tenggat) : null;
            $buka->forceFill([
                'prioritas' => $top, 'jenis' => Prioritas::TUGAS[$top], 'pemicu' => $pemicu,
                'tenggat' => $lama && $lama->lessThan($tenggat) ? $lama : $tenggat,
            ])->save();

            return [$buka, $naik];
        }

        $sudah = TindakLanjut::withoutGlobalScopes()->where('pemeriksaan_id', $p->id)->where('status', TindakLanjut::SELESAI)->pluck('prioritas');
        if ($sudah->contains(fn ($x) => Prioritas::peringkat($x) >= Prioritas::peringkat($top))) return [null, false];

        $t = new TindakLanjut([
            'company_id' => $p->company_id, 'user_id' => auth()->id(), 'pekerja_id' => $p->pekerja_id, 'pemeriksaan_id' => $p->id,
            'prioritas' => $top, 'jenis' => Prioritas::TUGAS[$top], 'pemicu' => $pemicu, 'tenggat' => $tenggat, 'status' => TindakLanjut::TERBUKA,
        ]);
        $t->created_at = $pada;
        $t->updated_at = $pada;
        $t->save();

        return [$t, $top === Prioritas::URGENT];
    }
}
