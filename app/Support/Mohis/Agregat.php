<?php

namespace App\Support\Mohis;

use App\Models\Mohis\{Keputusan, Observasi as Obs, Pak, Pekerja, Pemeriksaan, Setelan, Skor, TindakLanjut};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Angka agregat dasbor MOHIS — seluruhnya dari pemeriksaan TERAKHIR tiap
 * pekerja aktif, kecuali tren kuartalan dan aliran kohort yang memang
 * membaca riwayat. Setiap kelompok kecil disupresi (Privasi).
 */
final class Agregat
{
    public const KATEGORI = ['Low', 'Medium', 'High', 'Critical'];

    /** Saat ini — pembanding tenggat (kolom waktu, UTC). */
    private CarbonImmutable $kini;

    /**
     * Tanggal hari ini menurut waktu tambang, sebagai tengah malam UTC —
     * bentuk yang sama dengan kolom DATE yang terbaca dari basis data.
     * Tanpa ini, pukul 00.00–08.00 WITA masih terhitung "kemarin".
     */
    private CarbonImmutable $hari;

    private int $ambang;

    /** @param array{departemen?: ?string, site?: ?string} $saring */
    public function __construct(private ?int $c, private Setelan $s, private bool $klinis, private array $saring = [], ?CarbonImmutable $kini = null)
    {
        $this->kini = $kini ?? CarbonImmutable::now();
        $this->hari = CarbonImmutable::parse($this->kini->setTimezone(Waktu::zona())->toDateString(), 'UTC');
        $this->ambang = Privasi::ambang($s);
    }

    public static function untuk(?int $c, bool $klinis, array $saring = []): self
    {
        return new self($c, Setelan::untuk($c), $klinis, $saring);
    }

    private function dasarPekerja(): Builder
    {
        return Pekerja::query()->when($this->c, fn ($q) => $q->where('mohis_pekerja.company_id', $this->c))->where('status', 'Aktif');
    }

    private function kohort(): Builder
    {
        return $this->dasarPekerja()
            ->when($this->saring['departemen'] ?? null, fn ($q, $d) => $q->where('departemen', $d))
            ->when($this->saring['site'] ?? null, fn ($q, $d) => $q->where('site', $d));
    }

    /** Pilihan saringan dari seluruh pekerja aktif. */
    public function pilihan(): array
    {
        $p = $this->dasarPekerja()->get(['departemen', 'site']);

        return [
            'departemen' => $p->pluck('departemen')->filter()->unique()->sort(fn ($a, $b) => strnatcasecmp($a, $b))->values()->all(),
            'site' => $p->pluck('site')->filter()->unique()->sort(fn ($a, $b) => strnatcasecmp($a, $b))->values()->all(),
        ];
    }

    /** Skor versi berjalan untuk sekumpulan pemeriksaan, per kode. */
    private function skor(array $idPeriksa, array $kode): Collection
    {
        $hasil = collect();
        foreach (array_chunk($idPeriksa, 500) as $potong) {
            $hasil = $hasil->concat(Skor::query()->whereIn('pemeriksaan_id', $potong)
                ->where(function ($q) use ($kode) {
                    foreach ($kode as $k) $q->orWhere(fn ($w) => $w->where('kode', $k)->where('versi', Registri::versi($k)));
                })
                ->get(['pemeriksaan_id', 'kode', 'status', 'nilai', 'kategori', 'tingkat', 'sumbu_x', 'sumbu_y']));
        }

        return $hasil;
    }

    private function sel(int $v): ?int
    {
        return Privasi::sel($v, $this->ambang, $this->klinis);
    }

    private static function persen(int $a, int $b): ?float
    {
        return $b > 0 ? round($a / $b * 100, 1) : null;
    }

    private static function kuartal(CarbonImmutable $t): string
    {
        return 'TW'.$t->quarter.' '.$t->year;
    }

    public function dasbor(): array
    {
        $kohort = $this->kohort()->get(['id', 'departemen', 'site', 'kritis']);
        $n = $kohort->count();
        $dasar = [
            'n' => $n, 'ambang' => $this->ambang, 'klinis' => $this->klinis, 'pilihan' => $this->pilihan(),
            'saring' => ['departemen' => $this->saring['departemen'] ?? null, 'site' => $this->saring['site'] ?? null],
        ];

        if ($n > 0 && $n < $this->ambang) {
            return $dasar + ['disupresi' => true, 'n' => null];
        }

        $idKohort = $kohort->pluck('id')->all();
        $periksa = collect();
        foreach (array_chunk($idKohort, 500) as $potong) {
            $periksa = $periksa->concat(Pemeriksaan::query()->whereIn('pekerja_id', $potong)->get(['id', 'pekerja_id', 'tanggal', 'prioritas']));
        }
        $periksa = $periksa->sortBy([['tanggal', 'asc'], ['id', 'asc']])->values();
        $perPekerja = $periksa->groupBy('pekerja_id');
        $terakhir = $perPekerja->map(fn ($g) => $g->last());
        $idTerakhir = $terakhir->pluck('id')->all();

        $skor = $this->skor($idTerakhir, ['RAHMA', 'METS', 'BMI', 'KDIGO', 'CKD_EPI'])->groupBy('kode')->map(fn ($g) => $g->keyBy('pemeriksaan_id'));
        $obs = collect();
        foreach (array_chunk($idTerakhir, 500) as $potong) {
            $obs = $obs->concat(Obs::query()->whereIn('pemeriksaan_id', $potong)->where('aktif', true)
                ->whereIn('kode', ['TD_SIS', 'TD_DIA', 'TERAPI_HT', 'MEROKOK'])->get(['pemeriksaan_id', 'kode', 'nilai', 'teks']));
        }
        $obs = $obs->groupBy('pemeriksaan_id')->map(fn ($g) => $g->mapWithKeys(fn ($o) => [$o->kode => $o->nilaiBaku()]));

        return $dasar + [
            'disupresi' => false,
            'kpi' => $this->kpi($kohort, $terakhir),
            'rahma' => $this->petaRahma($terakhir, $skor['RAHMA'] ?? collect()),
            'tren' => $this->tren($periksa),
            'aliran' => $this->aliran($perPekerja),
            'prevalensi' => $this->prevalensi($kohort, $terakhir, $skor, $obs),
            'kdigo' => $this->petaKdigo($terakhir, $skor['KDIGO'] ?? collect(), $skor['CKD_EPI'] ?? collect()),
            'kelayakan' => $this->kelayakan($idKohort),
            'antrean' => $this->antrean($idKohort),
        ];
    }

    private function kpi(Collection $kohort, Collection $terakhir): array
    {
        $n = $kohort->count();
        // MCU berlaku bila tanggalnya sesudah (hari ini − interval); "segera" bila
        // jatuh temponya (tanggal + interval) tinggal pengingat_hari lagi.
        $batas = $this->hari->subMonthsNoOverflow($this->s->interval_mcu_bulan);
        $segera = $batas->addDays($this->s->pengingat_hari);

        $berlaku = 0;
        $segeraN = 0;
        foreach ($kohort as $w) {
            $t = $terakhir->get($w->id)?->tanggal;
            if ($t && $t->greaterThanOrEqualTo($batas)) {
                $berlaku++;
                if ($t->lessThan($segera)) $segeraN++;
            }
        }

        $idKohort = $kohort->pluck('id')->all();
        $tugas = $this->tabelTugas($idKohort);
        $kini = $this->kini;

        $sla = collect();
        foreach (array_chunk($idKohort, 500) as $potong) {
            $sla = $sla->concat(TindakLanjut::query()->whereIn('pekerja_id', $potong)
                ->whereIn('prioritas', [Prioritas::URGENT, Prioritas::TINGGI])
                ->where('created_at', '>=', $this->kini->subDays(180))
                ->whereIn('status', [TindakLanjut::SELESAI, TindakLanjut::TERBUKA, TindakLanjut::DIJADWALKAN])
                ->get(['status', 'tenggat', 'selesai_pada']));
        }
        $dinilai = $sla->filter(fn ($t) => $t->status === TindakLanjut::SELESAI || $t->tenggat?->lessThan($kini));
        $tepat = $dinilai->filter(fn ($t) => $t->status === TindakLanjut::SELESAI && $t->selesai_pada && $t->selesai_pada->lessThanOrEqualTo($t->tenggat))->count();

        $pak = 0;
        foreach (array_chunk($idKohort, 500) as $potong) {
            $pak += Pak::query()->whereIn('pekerja_id', $potong)->where('status', 'ditetapkan')->where('keputusan', Pak::PAK)
                ->whereBetween('tanggal', [$this->hari->startOfYear()->toDateString(), $this->hari->endOfYear()->toDateString()])->count();
        }

        return [
            'pekerja' => $n,
            'diperiksa' => $terakhir->count(),
            'cakupan' => self::persen($berlaku, $n),
            'jatuh_tempo' => $n - $berlaku,
            'segera' => $segeraN,
            // Hitungan temuan klinis: angka kecil disamarkan bagi peran non-klinis,
            // dari hasil supresi yang sama dengan tabel antrean.
            'urgent' => $tugas['urgent'],
            'tinggi' => $tugas['tinggi'],
            'terbuka' => $tugas['terbuka'],
            'lewat' => $tugas['lewat'],
            'sla' => self::persen($tepat, $dinilai->count()),
            'sla_n' => $dinilai->count(),
            'pak' => $this->sel($pak),
        ];
    }

    private function tugasBerjalan(array $idKohort): Collection
    {
        $t = collect();
        foreach (array_chunk($idKohort, 500) as $potong) {
            $t = $t->concat(TindakLanjut::query()->whereIn('pekerja_id', $potong)->whereIn('status', TindakLanjut::BERJALAN)
                ->get(['id', 'prioritas', 'tenggat', 'created_at']));
        }

        return $t;
    }

    /** Peta 3×3: sel[y][x] — y tier MetS, x tier JCS. */
    private function petaRahma(Collection $terakhir, Collection $rahma): array
    {
        $sel = array_fill(1, 3, array_fill(1, 3, 0));
        $kat = array_fill_keys(self::KATEGORI, 0);
        $tidak = 0;

        foreach ($terakhir as $p) {
            $r = $rahma->get($p->id);
            if (!$r) continue;
            if ($r->status !== Hasil::DIHITUNG) {
                $tidak++;
                continue;
            }
            $sel[$r->sumbu_y][$r->sumbu_x]++;
            $kat[$r->kategori] = ($kat[$r->kategori] ?? 0) + 1;
        }

        // Kategori membagi total yang dinilai; sel 3×3 membagi kategorinya.
        $jenjang = array_fill_keys(self::KATEGORI, []);
        foreach ($sel as $y => $baris) {
            foreach ($baris as $x => $v) $jenjang[Rahma::kategori($x * $y)][$y.'-'.$x] = $v;
        }
        $s = Privasi::berjenjang($jenjang, $this->ambang, $this->klinis);
        $dinilai = array_sum($kat);

        $tampil = [];
        foreach ($sel as $y => $baris) {
            foreach ($baris as $x => $v) {
                $k = Rahma::kategori($x * $y);
                $tampil[] = ['x' => $x, 'y' => $y, 'produk' => $x * $y, 'kategori' => $k, 'n' => $s['sel'][$k][$y.'-'.$x]];
            }
        }

        return [
            'sel' => $tampil,
            'kategori' => array_map(fn ($k) => ['kategori' => $k, 'n' => $s['kelompok'][$k],
                'persen' => $s['kelompok'][$k] === null || !$s['total'] ? null : self::persen($kat[$k], $dinilai)], self::KATEGORI),
            // Total yang tidak boleh tampil ikut menyembunyikan pasangannya (dinilai + tidak dihitung = diperiksa).
            'dinilai' => $s['total'] ? $dinilai : null,
            'tidak_dihitung' => $s['total'] ? $tidak : null,
        ];
    }

    /** Sebaran kategori RAHMA per kuartal, delapan kuartal terakhir. */
    private function tren(Collection $periksa): array
    {
        $mulai = $this->hari->startOfQuarter()->subQuarters(7);
        $dalam = $periksa->filter(fn ($p) => $p->tanggal && $p->tanggal->greaterThanOrEqualTo($mulai) && $p->tanggal->lessThanOrEqualTo($this->hari));
        $rahma = $this->skor($dalam->pluck('id')->all(), ['RAHMA'])->where('status', Hasil::DIHITUNG)->keyBy('pemeriksaan_id');

        $kuartal = [];
        for ($t = $mulai; $t->lessThanOrEqualTo($this->hari); $t = $t->addQuarter()) {
            $kuartal[self::kuartal($t)] = array_fill_keys(self::KATEGORI, 0);
        }
        foreach ($dalam as $p) {
            $r = $rahma->get($p->id);
            if (!$r) continue;
            $kuartal[self::kuartal(CarbonImmutable::instance($p->tanggal))][$r->kategori]++;
        }

        $hasil = [];
        foreach ($kuartal as $label => $isi) {
            $total = array_sum($isi);
            $tersembunyi = $total > 0 && $total < $this->ambang;
            $hasil[] = ['label' => $label, 'n' => $tersembunyi ? null : $total, 'disupresi' => $tersembunyi]
                + array_combine(self::KATEGORI, array_map(fn ($v) => $tersembunyi || $total === 0 ? null : round($v / $total * 100, 1), $isi));
        }

        return $hasil;
    }

    /** Aliran kategori RAHMA: pemeriksaan sebelumnya → terakhir, per pekerja. */
    private function aliran(Collection $perPekerja): array
    {
        $pasangan = [];
        foreach ($perPekerja as $g) {
            if ($g->count() < 2) continue;
            $pasangan[] = $g->slice(-2)->values()->pluck('id')->all();
        }
        $rahma = $this->skor(array_merge(...($pasangan ?: [[]])), ['RAHMA'])->where('status', Hasil::DIHITUNG)->keyBy('pemeriksaan_id');

        $m = [];
        foreach (self::KATEGORI as $a) foreach (self::KATEGORI as $b) $m[$a][$b] = 0;
        $total = 0;
        foreach ($pasangan as [$lama, $baru]) {
            $ra = $rahma->get($lama);
            $rb = $rahma->get($baru);
            if (!$ra || !$rb) continue;
            $m[$ra->kategori][$rb->kategori]++;
            $total++;
        }

        // Arah membagi total pasangan; tiap aliran membagi arahnya.
        $arah = ['memburuk' => [], 'membaik' => [], 'tetap' => []];
        foreach ($m as $a => $baris) {
            foreach ($baris as $b => $v) {
                $d = array_search($b, self::KATEGORI, true) <=> array_search($a, self::KATEGORI, true);
                $arah[$d > 0 ? 'memburuk' : ($d < 0 ? 'membaik' : 'tetap')][$a.'>'.$b] = $v;
            }
        }
        $kecil = $total > 0 && $total < $this->ambang;
        $s = Privasi::berjenjang($arah, $this->ambang, $this->klinis);

        // Kohort berpasangan yang terlalu kecil tidak digambar sama sekali, untuk siapa pun:
        // keberadaan satu aliran "Low → Critical" saja sudah bercerita.
        $alir = [];
        foreach ($kecil ? [] : $arah as $kel => $isi) {
            foreach ($isi as $kunci => $v) {
                if ($v === 0) continue;
                [$a, $b] = explode('>', $kunci, 2);
                $alir[] = ['dari' => $a, 'ke' => $b, 'n' => $s['sel'][$kel][$kunci],
                    'arah' => $kel === 'memburuk' ? 1 : ($kel === 'membaik' ? -1 : 0)];
            }
        }

        return [
            'alir' => $alir, 'pekerja' => $kecil || !$s['total'] ? null : $total,
            'disupresi' => $kecil,
            'memburuk' => $kecil ? null : $s['kelompok']['memburuk'],
            'membaik' => $kecil ? null : $s['kelompok']['membaik'],
            'tetap' => $kecil ? null : $s['kelompok']['tetap'],
        ];
    }

    /** Prevalensi lima indikator per departemen dengan supresi kelompok. */
    private function prevalensi(Collection $kohort, Collection $terakhir, Collection $skor, Collection $obs): array
    {
        $dept = [];
        foreach ($kohort as $w) {
            $d = $w->departemen ?: 'Tanpa departemen';
            $dept[$d] ??= ['diperiksa' => 0, 'risiko' => [0, 0], 'mets' => [0, 0], 'obesitas' => [0, 0], 'hipertensi' => [0, 0], 'perokok' => [0, 0]];
            $p = $terakhir->get($w->id);
            if (!$p) continue;
            $dept[$d]['diperiksa']++;

            $r = ($skor['RAHMA'] ?? collect())->get($p->id);
            if ($r && $r->status === Hasil::DIHITUNG) {
                $dept[$d]['risiko'][1]++;
                if (in_array($r->kategori, ['High', 'Critical'], true)) $dept[$d]['risiko'][0]++;
            }
            $m = ($skor['METS'] ?? collect())->get($p->id);
            if ($m && $m->status === Hasil::DIHITUNG) {
                $dept[$d]['mets'][1]++;
                if ((int) $m->tingkat === 3) $dept[$d]['mets'][0]++;
            }
            $b = ($skor['BMI'] ?? collect())->get($p->id);
            if ($b && $b->status === Hasil::DIHITUNG) {
                $dept[$d]['obesitas'][1]++;
                if ((float) $b->nilai >= 25.0) $dept[$d]['obesitas'][0]++;
            }
            $o = $obs->get($p->id, collect());
            if ($o->has('TD_SIS') && $o->has('TD_DIA')) {
                $dept[$d]['hipertensi'][1]++;
                if ($o['TD_SIS'] >= 140 || $o['TD_DIA'] >= 90 || $o->get('TERAPI_HT') === Observasi::YA) $dept[$d]['hipertensi'][0]++;
            }
            if ($o->has('MEROKOK')) {
                $dept[$d]['perokok'][1]++;
                if ($o['MEROKOK'] === 'AKTIF') $dept[$d]['perokok'][0]++;
            }
        }

        $supresi = Privasi::kelompok(array_map(fn ($d) => $d['diperiksa'], $dept), $this->ambang);
        $baris = [];
        foreach ($dept as $nama => $d) {
            if ($d['diperiksa'] === 0) continue;
            $s = $supresi[$nama] ?? false;
            $baris[] = ['departemen' => $nama, 'n' => $s ? null : $d['diperiksa'], 'disupresi' => $s]
                + collect(['risiko', 'mets', 'obesitas', 'hipertensi', 'perokok'])->mapWithKeys(fn ($k) => [$k => $s ? null : self::persen($d[$k][0], $d[$k][1])])->all();
        }
        usort($baris, fn ($a, $b) => [$a['disupresi'], -($a['risiko'] ?? 0), $a['departemen']] <=> [$b['disupresi'], -($b['risiko'] ?? 0), $b['departemen']]);

        return $baris;
    }

    /** Peta KDIGO G×A dari pemeriksaan terakhir. */
    private function petaKdigo(Collection $terakhir, Collection $kdigo, Collection $ckd): array
    {
        $sel = [];
        $hanyaG = array_fill(1, 6, 0);
        $dinilai = 0;
        foreach ($terakhir as $p) {
            $k = $kdigo->get($p->id);
            if ($k && $k->status === Hasil::DIHITUNG) {
                $sel[$k->sumbu_x][$k->sumbu_y] = ($sel[$k->sumbu_x][$k->sumbu_y] ?? 0) + 1;
                $dinilai++;
                continue;
            }
            $c = $ckd->get($p->id);
            if ($c && $c->status === Hasil::DIHITUNG) $hanyaG[$c->sumbu_x]++;
        }

        $asli = [];
        for ($g = 1; $g <= 6; $g++) {
            for ($a = 1; $a <= 3; $a++) $asli[$g.'-'.$a] = $sel[$g][$a] ?? 0;
        }
        [$n, $totalBoleh] = Privasi::partisi(array_map(fn ($v) => $this->sel($v), $asli), $asli);

        $tampil = [];
        for ($g = 1; $g <= 6; $g++) {
            for ($a = 1; $a <= 3; $a++) {
                $tampil[] = ['g' => $g, 'a' => $a, 'label_g' => Klinis::KATEGORI_G[$g - 1], 'label_a' => Klinis::KATEGORI_A[$a - 1],
                    'risiko' => Klinis::risikoKdigo($g, $a), 'n' => $n[$g.'-'.$a]];
            }
        }

        return ['sel' => $tampil, 'dinilai' => $totalBoleh ? $dinilai : null, 'tanpa_uacr' => array_sum($hanyaG)];
    }

    private function kelayakan(array $idKohort): array
    {
        $aktif = collect();
        foreach (array_chunk($idKohort, 500) as $potong) {
            $aktif = $aktif->concat(Keputusan::query()->whereIn('pekerja_id', $potong)->where('aktif', true)->get(['pekerja_id', 'status', 'berlaku_sampai']));
        }
        $aktif = $aktif->keyBy('pekerja_id');
        $hari = $this->hari->toDateString();

        $per = array_fill_keys(array_keys(Keputusan::STATUS), 0);
        $kedaluwarsa = 0;
        foreach ($aktif as $k) {
            $per[$k->status] = ($per[$k->status] ?? 0) + 1;
            if ($k->berlaku_sampai && $k->berlaku_sampai->toDateString() < $hari) $kedaluwarsa++;
        }
        $dengan = $aktif->count();

        // Layak/tidak layak membagi yang sudah berkeputusan; rasio kelayakan = bagian layak,
        // jadi ia hanya tampil bila kedua kelompok tampil.
        $s = Privasi::berjenjang([
            'layak' => [Keputusan::FIT => $per[Keputusan::FIT], Keputusan::TERBATAS => $per[Keputusan::TERBATAS]],
            'tidak' => [Keputusan::SEMENTARA => $per[Keputusan::SEMENTARA], Keputusan::UNFIT => $per[Keputusan::UNFIT]],
        ], $this->ambang, $this->klinis);
        $n = $s['sel']['layak'] + $s['sel']['tidak'];

        return [
            'status' => array_map(fn ($st) => ['status' => $st, 'label' => Keputusan::STATUS[$st], 'n' => $n[$st]], array_keys(Keputusan::STATUS)),
            // Jumlah berkeputusan dapat dihitung dari kohort − belum; ikut tertutup bila totalnya tidak boleh tampil.
            'belum' => $s['total'] ? count($idKohort) - $dengan : null,
            'rasio' => $s['total'] && $s['kelompok']['layak'] !== null && $s['kelompok']['tidak'] !== null
                ? self::persen($per[Keputusan::FIT] + $per[Keputusan::TERBATAS], $dengan) : null,
            'kedaluwarsa' => $kedaluwarsa,
        ];
    }

    private function antrean(array $idKohort): array
    {
        return $this->tabelTugas($idKohort)['baris'];
    }

    /** @var array<string, array>|null */
    private ?array $tabelTugas = null;

    /**
     * Tugas berjalan: prioritas × (masih dalam tenggat / lewat). Ubin KPI
     * dan tabel antrean membaca SATU hasil supresi — dua perhitungan
     * terpisah dapat saling membuka sel yang ditutup yang lain.
     */
    private function tabelTugas(array $idKohort): array
    {
        if ($this->tabelTugas !== null) return $this->tabelTugas;

        $kini = $this->kini;
        $tugas = $this->tugasBerjalan($idKohort);
        $urut = [Prioritas::URGENT, Prioritas::TINGGI, Prioritas::TINJAU];
        $kel = [];
        foreach ([...$urut, 'lain'] as $p) {
            $g = $p === 'lain' ? $tugas->whereNotIn('prioritas', $urut) : $tugas->where('prioritas', $p);
            $kel[$p] = [
                'tepat' => $g->filter(fn ($t) => !$t->tenggat || $t->tenggat->greaterThanOrEqualTo($kini))->count(),
                'lewat' => $g->filter(fn ($t) => $t->tenggat && $t->tenggat->lessThan($kini))->count(),
            ];
        }
        $s = Privasi::berjenjang($kel, $this->ambang, $this->klinis);

        // Kolom "lewat" dijumlah lintas prioritas: tepat satu sel lewat yang tertutup
        // dapat dihitung dari jumlahnya, jadi jumlah itu ikut disembunyikan.
        $lewatTutup = count(array_filter($s['sel'], fn ($b) => $b['lewat'] === null));
        $lewat = array_sum(array_column($kel, 'lewat'));
        $total = $tugas->count();

        return $this->tabelTugas = [
            'baris' => array_map(fn ($p) => ['prioritas' => $p, 'label' => Prioritas::LABEL[$p],
                'tepat' => $s['sel'][$p]['tepat'], 'lewat' => $s['sel'][$p]['lewat']], $urut),
            'urgent' => $s['kelompok'][Prioritas::URGENT],
            'tinggi' => $s['kelompok'][Prioritas::TINGGI],
            'terbuka' => $s['total'] ? $this->sel($total) : null,
            'lewat' => $lewatTutup === 1 ? null : $this->sel($lewat),
        ];
    }
}
