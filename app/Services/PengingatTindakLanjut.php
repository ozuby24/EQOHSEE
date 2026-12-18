<?php

namespace App\Services;

use App\Mail\PengingatTindakLanjut as SuratPengingat;
use App\Models\{Company, Pengaturan, SmkpFinding, SmkpPengingat, User};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pengingat email batas waktu tindak lanjut temuan audit SMKP.
 *
 * Setiap hari (penjadwal, routes/console.php) temuan yang belum ditutup
 * diperiksa terhadap jadwal pengingat — bawaan 2 bulan dan 1 bulan sebelum
 * target penyelesaiannya. Satu email per perusahaan dikirim ke akun auditi
 * aktifnya (PJP tanpa akun auditi: ke auditi IUP induknya), berisi seluruh
 * temuan perusahaan itu yang jatuh pada jadwal hari tersebut.
 *
 * Tiap jadwal tercatat per temuan & per target (smkp_pengingat) sehingga
 * tidak terkirim dua kali; bila target diundur, jadwal berlaku lagi untuk
 * target baru. Penjadwal yang terlewat menyusul pada jalannya berikutnya —
 * beberapa jadwal yang tersusul sekaligus cukup satu email (yang terdekat).
 * Perusahaan demo tidak pernah dikirimi.
 *
 * Penyesuaian EQOHSEE: pengaturan disimpan di app_settings (App\Models\
 * Pengaturan) dan diubah di Admin → Pengingat Tindak Lanjut; server email
 * memakai konfigurasi mail Laravel (.env). Penerima = akun yang DITETAPKAN
 * auditi (`audit_role` = User::ROLE_AUDITI, paling banyak User::MAKS_AUDITI
 * per perusahaan) — sama dengan `role = auditi` Aurorasys. Akun EQOHSEE
 * tanpa peran audit adalah pengguna modul lain dan tidak dikirimi.
 *
 * Port DBEST #53/#54: auditor dapat memilih email penerima per temuan
 * (menggantikan atau ditambahkan ke akun auditi, Admin → Pengingat Tindak
 * Lanjut) dan mematikan pengingat temuan tertentu. Halaman Temuan merekap
 * temuan per penanggung jawab dan dapat mengirim pengingat seketika untuk
 * seluruh temuan terbuka seorang penanggung jawab.
 *
 * Port DBEST #24 (aturan pengingat): bila diaktifkan, pengingat berlanjut
 * SETELAH target lewat, tiap N hari dan paling banyak M kali (kode L1..Ln
 * di smkp_pengingat). Jadwal sebelum target hanya berlaku selama target
 * belum lewat. Penerimanya sama dengan pengingat sebelum target.
 */
final class PengingatTindakLanjut
{
    /** Jadwal yang dapat dipilih: kode → jarak sebelum target ('b' bulan, 'm' minggu). */
    public const JADWAL = ['3b' => '3 bulan', '2b' => '2 bulan', '1b' => '1 bulan', '2m' => '2 minggu', '1m' => '1 minggu'];
    public const BAWAAN = ['2b', '1b'];

    /* Kunci tabel pengaturan. */
    public const AKTIF = 'pengingat.aktif';
    public const KUNCI_JADWAL = 'pengingat.jadwal';
    public const KUNCI_PILIHAN = 'pengingat.pilihan';
    public const KUNCI_LEWAT = 'pengingat.lewat';

    /** Pengingat setelah lewat batas waktu: selang (hari) yang dapat dipilih dan batas jumlahnya. */
    public const LEWAT_TIAP = [3, 7, 14, 30];
    public const LEWAT_MAKS = 12;
    public const LEWAT_BAWAAN = ['aktif' => false, 'tiap' => 7, 'maks' => 4];

    /** Email yang dipilih pada temuan: menggantikan atau ditambahkan ke akun auditi perusahaan. */
    public const PILIHAN = ['ganti' => 'Menggantikan akun auditi perusahaan', 'tambah' => 'Ditambahkan ke akun auditi perusahaan'];
    public const PILIHAN_BAWAAN = 'ganti';

    /** Kunci rekap untuk temuan tanpa penanggung jawab. */
    public const TANPA_PIC = '-';

    /** Jam kirim harian (lihat routes/console.php). */
    public const JAM = '07:15';

    /**
     * Server email siap mengirim: mailer bawaan bukan 'log'/'array'
     * (MAIL_MAILER di .env). Pengganti KonfigurasiSurel::siap() Aurorasys.
     */
    public static function suratSiap(): bool
    {
        return !in_array(config('mail.default'), [null, '', 'log', 'array'], true);
    }

    /** Alamat & nama pengirim yang berlaku. @return array{address:string, name:string} */
    public static function pengirim(): array
    {
        return ['address' => (string) config('mail.from.address'), 'name' => (string) config('mail.from.name')];
    }

    public static function aktif(): bool
    {
        return Pengaturan::ambil(self::AKTIF, '1') === '1';
    }

    /** Jadwal terpilih, terjauh dari target lebih dulu. @return list<string> */
    public static function jadwal(): array
    {
        $j = json_decode((string) Pengaturan::ambil(self::KUNCI_JADWAL, ''), true);

        return is_array($j) ? array_values(array_intersect(array_keys(self::JADWAL), $j)) : self::BAWAAN;
    }

    public static function modePilihan(): string
    {
        $m = (string) Pengaturan::ambil(self::KUNCI_PILIHAN, self::PILIHAN_BAWAAN);

        return isset(self::PILIHAN[$m]) ? $m : self::PILIHAN_BAWAAN;
    }

    /** Aturan pengingat setelah lewat batas waktu. @return array{aktif: bool, tiap: int, maks: int} */
    public static function lewat(): array
    {
        $j = json_decode((string) Pengaturan::ambil(self::KUNCI_LEWAT, ''), true);

        return self::aturanLewat(is_array($j) ? $j : []);
    }

    /** Isian aturan lewat batas waktu ke bentuk sah (dipakai juga saat menyimpan). @return array{aktif: bool, tiap: int, maks: int} */
    public static function aturanLewat(array $j): array
    {
        $tiap = (int) ($j['tiap'] ?? self::LEWAT_BAWAAN['tiap']);

        return [
            'aktif' => (bool) ($j['aktif'] ?? self::LEWAT_BAWAAN['aktif']),
            'tiap'  => in_array($tiap, self::LEWAT_TIAP, true) ? $tiap : self::LEWAT_BAWAAN['tiap'],
            'maks'  => max(1, min(self::LEWAT_MAKS, (int) ($j['maks'] ?? self::LEWAT_BAWAAN['maks']))),
        ];
    }

    /** Ringkasan aturan untuk pesan dan log, mis. "2 bulan & 1 bulan sebelum batas waktu tindak lanjut, lalu tiap 7 hari setelahnya (paling banyak 4 kali)". */
    public static function labelAturan(?array $jadwal = null, ?array $lewat = null): string
    {
        $jadwal ??= self::jadwal();
        $lewat ??= self::lewat();
        $sebelum = implode(' & ', array_map(fn (string $k) => self::JADWAL[$k], $jadwal));

        return trim(($sebelum !== '' ? $sebelum.' sebelum batas waktu tindak lanjut' : '')
            .($lewat['aktif'] ? ($sebelum !== '' ? ', lalu ' : '')."tiap {$lewat['tiap']} hari setelah lewat batas waktu (paling banyak {$lewat['maks']} kali)" : ''));
    }

    /** Kode jadwal L1..Ln setelah lewat batas waktu. @return list<string> */
    private static function kodeLewat(array $lewat): array
    {
        return $lewat['aktif'] ? array_map(fn (int $n) => 'L'.$n, range(1, $lewat['maks'])) : [];
    }

    /** Label jadwal berkode $kode, mis. "2 bulan" atau "Lewat 14 hari". */
    public static function labelKode(string $kode, ?int $tiap = null): string
    {
        if (str_starts_with($kode, 'L')) return 'Lewat '.(($tiap ?? self::lewat()['tiap']) * (int) substr($kode, 1)).' hari';

        return self::JADWAL[$kode] ?? $kode;
    }

    /** Tanggal kirim pengingat berkode $kode untuk target $target. */
    public static function tanggal(CarbonInterface $target, string $kode, ?int $tiap = null): CarbonImmutable
    {
        $t = CarbonImmutable::parse($target->toDateString());
        if (str_starts_with($kode, 'L')) return $t->addDays(($tiap ?? self::lewat()['tiap']) * (int) substr($kode, 1));
        $n = (int) $kode;

        return str_ends_with($kode, 'b') ? $t->subMonthsNoOverflow($n) : $t->subWeeks($n);
    }

    /**
     * Kode yang berlaku untuk temuan pada $hari: jadwal sebelum target hanya
     * selama target belum lewat; L1..Ln bila pengingat lewat batas waktu aktif.
     *
     * @return list<string> urut dari yang terjauh sebelum target sampai lewat terakhir
     */
    private static function kodeTemuan(SmkpFinding $t, CarbonImmutable $hari, array $jadwal, array $lewat): array
    {
        $sebelum = $t->target_selesai->toDateString() >= $hari->toDateString() ? $jadwal : [];

        return [...$sebelum, ...self::kodeLewat($lewat)];
    }

    /**
     * Pengingat yang jatuh tempo pada $hari, dikelompokkan per perusahaan audit
     * dan per himpunan penerima (email pilihan temuan dapat berbeda-beda).
     * Temuan yang pengingatnya dimatikan dilewati.
     *
     * @return list<array{perusahaan: Company, penerima: list<string>, butir: list<array{temuan: SmkpFinding, kode: string, lewati: list<string>}>}>
     */
    public function jatuhTempo(?CarbonInterface $hari = null): array
    {
        $hari = self::hari($hari);
        $jadwal = self::jadwal();
        $lewat = self::lewat();
        $cache = [];

        $grup = [];
        foreach ($this->terbuka($hari, $jadwal, null, $lewat) as $t) {
            if (!$t->pengingatAktif()) continue;
            $sudah = $this->sudah($t);
            $jatuh = array_values(array_filter(self::kodeTemuan($t, $hari, $jadwal, $lewat),
                fn (string $k) => !in_array($k, $sudah, true) && self::tanggal($t->target_selesai, $k, $lewat['tiap'])->lte($hari)));
            if (!$jatuh) continue;

            $c = $t->audit->company;
            $penerima = $this->penerimaTemuan($t, $cache);
            $kunci = $c->id.'|'.implode(',', $penerima);
            $grup[$kunci] ??= ['perusahaan' => $c, 'penerima' => $penerima, 'butir' => []];
            // Beberapa jadwal yang tersusul sekaligus cukup satu email: yang paling dekat ke target.
            $grup[$kunci]['butir'][] = ['temuan' => $t, 'kode' => array_pop($jatuh), 'lewati' => $jatuh];
        }

        return array_values($grup);
    }

    /**
     * Kirim seluruh pengingat yang jatuh tempo. Temuan baru dicatat setelah
     * emailnya diterima server SMTP; perusahaan tanpa akun auditi dilewati
     * dan dicoba lagi esok hari (setelah akunnya dibuat).
     *
     * @return array{email:int, temuan:int, tanpaPenerima:list<string>, gagal:list<string>}
     */
    public function kirim(?CarbonInterface $hari = null): array
    {
        $hari = self::hari($hari);
        $hasil = ['email' => 0, 'temuan' => 0, 'tanpaPenerima' => [], 'gagal' => []];

        foreach ($this->jatuhTempo($hari) as $g) {
            $nama = (string) $g['perusahaan']->name;
            if (!$g['penerima']) {
                if (!in_array($nama, $hasil['tanpaPenerima'], true)) $hasil['tanpaPenerima'][] = $nama;
                continue;
            }
            try {
                Mail::to($g['penerima'])->send(new SuratPengingat($g['perusahaan'], $this->baris($g['butir'], $hari)));
            } catch (Throwable $e) {
                report($e);
                $hasil['gagal'][] = $nama.': '.mb_substr($e->getMessage(), 0, 200);
                continue;
            }
            $this->catat($g['butir'], implode(', ', $g['penerima']));
            $hasil['email']++;
            $hasil['temuan'] += count($g['butir']);
        }

        return $hasil;
    }

    /**
     * Pengingat yang akan dikirim dalam $rentang hari ke depan (termasuk yang
     * jatuh tempo tetapi belum terkirim), untuk pratinjau di menu Server.
     *
     * @return list<array{tanggal:string, jadwal:string, temuan:string, perusahaan:string, target:string, penerima:list<string>, url:string}>
     */
    public function mendatang(int $rentang = 90, int $batas = 50, ?CarbonInterface $hari = null): array
    {
        $hari = self::hari($hari);
        $akhir = $hari->addDays($rentang);
        $jadwal = self::jadwal();
        $lewat = self::lewat();
        $cache = [];

        $daftar = [];
        foreach ($this->terbuka($akhir, $jadwal, $hari, $lewat) as $t) {
            if (!$t->pengingatAktif()) continue;
            $sudah = $this->sudah($t);
            $tunda = array_values(array_filter(self::kodeTemuan($t, $hari, $jadwal, $lewat), fn (string $k) => !in_array($k, $sudah, true)));
            // Jadwal yang sudah jatuh tempo tetapi belum terkirim tersusul bersama pada jalan
            // berikutnya; hanya yang terakhir jatuh tempo yang benar-benar dikirim.
            $jatuh = array_values(array_filter($tunda, fn (string $k) => self::tanggal($t->target_selesai, $k, $lewat['tiap'])->lte($hari)));
            $berikut = array_values(array_filter($tunda, fn (string $k) => !in_array($k, array_slice($jatuh, 0, -1), true)));

            foreach ($berikut as $k) {
                $tgl = self::tanggal($t->target_selesai, $k, $lewat['tiap']);
                if ($tgl->gt($akhir)) continue;
                // Jadwal sebelum target yang baru jatuh tempo setelah target lewat tidak pernah dikirim.
                if (!str_starts_with($k, 'L') && $t->target_selesai->toDateString() < $tgl->toDateString()) continue;
                $c = $t->audit->company;
                $daftar[] = [
                    'tanggal'    => ($tgl->lt($hari) ? $hari : $tgl)->toDateString(),
                    'jadwal'     => self::labelKode($k, $lewat['tiap']),
                    'temuan'     => self::nomor($t),
                    'perusahaan' => (string) $c->name,
                    'target'     => $t->target_selesai->toDateString(),
                    'penerima'   => $this->penerimaTemuan($t, $cache),
                    'url'        => route('smkp.temuan', [$t->audit_id, 'buka' => $t->id]),
                ];
            }
        }
        usort($daftar, fn ($a, $b) => [$a['tanggal'], $a['target']] <=> [$b['tanggal'], $b['target']]);

        return array_slice($daftar, 0, $batas);
    }

    /** Akun auditi aktif perusahaan itu; bila belum ada, auditi IUP induknya. @return Collection<int,User> */
    public function penerima(Company $c): Collection
    {
        $cari = fn (?int $id) => $id === null ? collect() : User::where('company_id', $id)->where('is_admin', false)
            ->where('audit_role', User::ROLE_AUDITI)->where('active', true)->orderBy('id')->get()
            ->filter(fn (User $u) => filter_var($u->email, FILTER_VALIDATE_EMAIL) !== false)->values();

        $u = $cari($c->id);

        return $u->isNotEmpty() ? $u : $cari($c->parent_id);
    }

    /**
     * Email penerima pengingat satu temuan: email pilihan pada temuan
     * menggantikan atau ditambahkan ke akun auditi perusahaannya
     * (modePilihan); tanpa pilihan, akun auditi perusahaan.
     *
     * @param array<int, list<string>> $cache email auditi per perusahaan
     * @return list<string>
     */
    public function penerimaTemuan(SmkpFinding $t, array &$cache): array
    {
        $pilihan = $t->penerimaPengingat();
        if ($pilihan && self::modePilihan() === 'ganti') return $pilihan;

        $c = $t->audit->company;
        $cache[$c->id] ??= $this->penerima($c)->pluck('email')->map(fn ($e) => mb_strtolower((string) $e))->values()->all();

        return array_values(array_unique([...$cache[$c->id], ...$pilihan]));
    }

    /** Kunci pengelompokan penanggung jawab: huruf kecil, spasi dirapikan; kosong = TANPA_PIC. */
    public static function kunciPic(?string $pj): string
    {
        $k = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $pj)));

        return $k === '' ? self::TANPA_PIC : $k;
    }

    /**
     * Rekap temuan per penanggung jawab (port DBEST #53): jumlah temuan,
     * yang masih terbuka, yang lewat target, target terbuka terdekat,
     * temuan yang pengingatnya dimatikan, dan email penerimanya. Urut:
     * paling banyak lewat target, lalu paling banyak terbuka, lalu nama.
     *
     * @param iterable<SmkpFinding> $daftar temuan audit (relasi audit.company dimuat)
     * @return list<array{kunci:string, nama:string, jumlah:int, terbuka:int, lewat:int, mati:int, terdekat:?string, penerima:list<string>}>
     */
    public function rekapPic(iterable $daftar, ?CarbonInterface $hari = null): array
    {
        $hari = self::hari($hari);
        $cache = [];
        $grup = [];
        foreach ($daftar as $t) {
            $k = self::kunciPic($t->penanggung_jawab);
            $g = &$grup[$k];
            $g ??= ['kunci' => $k, 'nama' => $k === self::TANPA_PIC ? 'Belum ditetapkan' : trim((string) $t->penanggung_jawab),
                    'jumlah' => 0, 'terbuka' => 0, 'lewat' => 0, 'mati' => 0, 'terdekat' => null, 'penerima' => []];
            $g['jumlah']++;
            if ($t->status !== 'Closed') {
                $g['terbuka']++;
                $target = $t->target_selesai?->toDateString();
                if ($target !== null && $target < $hari->toDateString()) $g['lewat']++;
                if ($target !== null && ($g['terdekat'] === null || $target < $g['terdekat'])) $g['terdekat'] = $target;
                if (!$t->pengingatAktif()) {
                    $g['mati']++;
                } else {
                    $g['penerima'] = array_values(array_unique([...$g['penerima'], ...$this->penerimaTemuan($t, $cache)]));
                }
            }
            unset($g);
        }
        $grup = array_values($grup);
        usort($grup, fn (array $a, array $b) => [$b['lewat'], $b['terbuka'], $a['kunci'] === self::TANPA_PIC, $a['nama']]
            <=> [$a['lewat'], $a['terbuka'], $b['kunci'] === self::TANPA_PIC, $b['nama']]);

        return $grup;
    }

    /**
     * Kirim pengingat seketika untuk seluruh temuan terbuka seorang
     * penanggung jawab pada satu audit (tombol "Kirim pengingat" di rekap).
     * Temuan dengan pengingat dimatikan dilewati; satu email per himpunan
     * penerima. Tidak dicatat sebagai jadwal, sehingga pengingat terjadwal
     * tetap berjalan.
     *
     * @param iterable<SmkpFinding> $daftar temuan audit (relasi audit.company dimuat)
     * @return array{email:int, temuan:int, mati:int, tanpaPenerima:int, gagal:list<string>, penerima:list<string>}
     */
    public function kirimPic(iterable $daftar, string $kunciPic, ?CarbonInterface $hari = null): array
    {
        $hari = self::hari($hari);
        $hasil = ['email' => 0, 'temuan' => 0, 'mati' => 0, 'tanpaPenerima' => 0, 'gagal' => [], 'penerima' => []];
        $cache = [];
        $grup = [];
        foreach ($daftar as $t) {
            if ($t->status === 'Closed' || self::kunciPic($t->penanggung_jawab) !== $kunciPic) continue;
            if (!$t->pengingatAktif()) { $hasil['mati']++; continue; }
            $penerima = $this->penerimaTemuan($t, $cache);
            if (!$penerima) { $hasil['tanpaPenerima']++; continue; }
            $k = implode(',', $penerima);
            $grup[$k] ??= ['penerima' => $penerima, 'butir' => [], 'perusahaan' => $t->audit->company];
            $grup[$k]['butir'][] = ['temuan' => $t, 'kode' => null, 'lewati' => []];
        }

        foreach ($grup as $g) {
            try {
                Mail::to($g['penerima'])->send(new SuratPengingat($g['perusahaan'], $this->baris($g['butir'], $hari), true));
            } catch (Throwable $e) {
                report($e);
                $hasil['gagal'][] = mb_substr($e->getMessage(), 0, 200);
                continue;
            }
            $hasil['email']++;
            $hasil['temuan'] += count($g['butir']);
            $hasil['penerima'] = array_values(array_unique([...$hasil['penerima'], ...$g['penerima']]));
        }

        return $hasil;
    }

    /**
     * Temuan belum ditutup yang targetnya belum lewat ($sejak) dan masuk
     * rentang jadwal terjauh dari $hari; bila pengingat lewat batas waktu
     * aktif, juga yang targetnya lewat paling lama tiap x maks hari. Batas
     * atasnya dilebihkan beberapa hari karena pengurangan bulan di akhir
     * bulan tidak simetris; ketepatan jadwal diperiksa per temuan oleh
     * pemanggil.
     *
     * @param list<string> $jadwal
     * @param array{aktif: bool, tiap: int, maks: int}|null $lewat
     * @return Collection<int,SmkpFinding>
     */
    private function terbuka(CarbonImmutable $hari, array $jadwal, ?CarbonImmutable $sejak = null, ?array $lewat = null): Collection
    {
        $lewatAktif = (bool) ($lewat['aktif'] ?? false);
        if (!$jadwal && !$lewatAktif) return collect();
        $maks = $jadwal
            ? collect($jadwal)->map(fn (string $k) => str_ends_with($k, 'b') ? $hari->addMonthsNoOverflow((int) $k) : $hari->addWeeks((int) $k))->max()->addDays(4)
            : $hari;
        $bawah = $sejak ?? $hari;
        if ($lewatAktif) $bawah = $bawah->subDays($lewat['tiap'] * $lewat['maks'] + 6);

        return SmkpFinding::withoutGlobalScopes()
            ->where('status', '<>', 'Closed')
            ->whereNotNull('target_selesai')
            ->whereDate('target_selesai', '>=', $bawah->toDateString())
            ->whereDate('target_selesai', '<=', $maks->toDateString())
            ->whereHas('audit', fn ($a) => $a->withoutGlobalScopes()->whereHas('company', fn ($c) => $c->where('demo', false)))
            ->with(['audit' => fn ($a) => $a->withoutGlobalScopes()->with('company'), 'pengingat'])
            ->orderBy('target_selesai')->orderBy('id')
            ->get();
    }

    /** Kode jadwal yang sudah diproses untuk target temuan saat ini. @return list<string> */
    private function sudah(SmkpFinding $t): array
    {
        $target = $t->target_selesai->toDateString();

        return $t->pengingat->filter(fn (SmkpPengingat $p) => substr((string) $p->target, 0, 10) === $target)->pluck('jadwal')->values()->all();
    }

    /** @param list<array{temuan: SmkpFinding, kode: string, lewati: list<string>}> $butir */
    private function catat(array $butir, string $penerima): void
    {
        $kini = now();
        foreach ($butir as $b) {
            $t = $b['temuan'];
            foreach ([...$b['lewati'], $b['kode']] as $k) {
                $dikirim = $k === $b['kode'];
                SmkpPengingat::firstOrCreate(
                    ['finding_id' => $t->id, 'target' => $t->target_selesai->toDateString(), 'jadwal' => $k],
                    ['penerima' => $dikirim ? $penerima : null, 'dikirim_pada' => $dikirim ? $kini : null],
                );
            }
        }
    }

    /**
     * Baris email, urut target terdekat.
     *
     * @param list<array{temuan: SmkpFinding, kode: ?string, lewati: list<string>}> $butir kode null = dikirim manual
     * @return list<array{nomor:string, kode:string, kategori:string, uraian:string, target:string, sisa:?int, jadwal:string, status:string, audit:string, url:string}>
     */
    private function baris(array $butir, CarbonImmutable $hari): array
    {
        return collect($butir)->sortBy(fn (array $b) => [$b['temuan']->target_selesai?->toDateString() ?? '9999', $b['temuan']->id])
            ->map(fn (array $b) => [
                'nomor'    => self::nomor($b['temuan']),
                'kode'     => (string) $b['temuan']->kode_kriteria,
                'kategori' => $b['temuan']->labelKategori(),
                'uraian'   => (string) $b['temuan']->uraian,
                'target'   => $b['temuan']->target_selesai?->translatedFormat('d F Y') ?? 'Belum ditetapkan',
                'sisa'     => $b['temuan']->target_selesai ? (int) $hari->diffInDays($b['temuan']->target_selesai->toDateString()) : null,
                'jadwal'   => $b['kode'] === null ? 'Dikirim manual' : self::labelKode($b['kode']),
                'status'   => (string) $b['temuan']->status,
                'audit'    => $b['temuan']->audit->namaTampil(),
                'url'      => route('smkp.temuan', [$b['temuan']->audit_id, 'buka' => $b['temuan']->id]),
            ])->values()->all();
    }

    private static function nomor(SmkpFinding $t): string
    {
        return trim((string) $t->nomor) ?: 'Temuan '.$t->kode_kriteria;
    }

    private static function hari(?CarbonInterface $hari): CarbonImmutable
    {
        return CarbonImmutable::parse(($hari ?? Waktu::kini())->toDateString());
    }
}
