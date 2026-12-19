<?php

namespace App\Services;

use App\Mail\PengingatTindakLanjut as SuratPengingat;
use App\Models\{Company, Pengaturan, SmkpAudit, SmkpFinding, SmkpPengingat, User};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pengingat email batas waktu tindak lanjut temuan audit SMKP.
 *
 * Setiap hari (penjadwal, routes/console.php) temuan yang belum ditutup
 * diperiksa terhadap jadwal pengingat — bawaan 2 bulan dan 1 bulan sebelum
 * target penyelesaiannya. Penerima per temuan: akun auditi aktif
 * perusahaannya (PJP tanpa akun auditi: auditi IUP induknya), atau penerima
 * yang dipilih auditor pada temuan itu (port DBEST #54) — menggantikan atau
 * menambah akun auditi menurut pengaturan (modePilihan). Penerima dengan
 * temuan yang sama berbagi satu email per perusahaan; penerima pilihan hanya
 * menerima temuan yang menjadi bagiannya. Temuan yang pengingatnya dimatikan
 * auditor (pengingat_aktif) tidak dikirimi.
 *
 * Tiap jadwal tercatat per temuan & per target (smkp_pengingat) sehingga
 * tidak terkirim dua kali; bila target diundur, jadwal berlaku lagi untuk
 * target baru. Penjadwal yang terlewat menyusul pada jalannya berikutnya —
 * beberapa jadwal yang tersusul sekaligus cukup satu email (yang terdekat).
 * Perusahaan demo tidak pernah dikirimi.
 *
 * Rekap & "Kirim pengingat" per PIC (penanggung jawab) di halaman Temuan
 * (port DBEST #53/#56) memakai penerima yang sama; kiriman manual itu tidak
 * dicatat sebagai jadwal, sehingga pengingat terjadwal tetap berjalan.
 *
 * Penyesuaian EQOHSEE: pengaturan disimpan di app_settings (App\Models\
 * Pengaturan) dan diubah di Admin → Pengingat Tindak Lanjut; server email
 * memakai konfigurasi mail Laravel (.env). Penerima = akun yang DITETAPKAN
 * auditi (`audit_role` = User::ROLE_AUDITI, paling banyak User::MAKS_AUDITI
 * per perusahaan) — sama dengan `role = auditi` Aurorasys. Akun EQOHSEE
 * tanpa peran audit adalah pengguna modul lain dan tidak dikirimi. Calon
 * penerima pilihan hanya akun auditi perusahaan audit dan induknya: akun
 * penyewa lain tidak pernah terbaca auditor; email lain cukup diketik.
 */
final class PengingatTindakLanjut
{
    /** Jadwal yang dapat dipilih: kode → jarak sebelum target ('b' bulan, 'm' minggu). */
    public const JADWAL = ['3b' => '3 bulan', '2b' => '2 bulan', '1b' => '1 bulan', '2m' => '2 minggu', '1m' => '1 minggu'];
    public const BAWAAN = ['2b', '1b'];

    /** Penerima yang dipilih auditor pada temuan: menggantikan atau menambah akun auditi. */
    public const PILIHAN = [
        'ganti'  => 'Hanya penerima pilihan — akun auditi perusahaan tidak dikirimi untuk temuan itu',
        'tambah' => 'Penerima pilihan ditambahkan ke akun auditi perusahaan',
    ];
    public const PILIHAN_BAWAAN = 'ganti';

    /** Sebutan penerima pada pratinjau & rekap PIC. */
    public const LABEL_PERAN = ['auditi' => 'Auditi', 'pilihan' => 'Dipilih pada temuan'];

    /* Kunci tabel pengaturan. */
    public const AKTIF = 'pengingat.aktif';
    public const KUNCI_JADWAL = 'pengingat.jadwal';
    public const KUNCI_PILIHAN = 'pengingat.pilihan';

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

    /** Label jadwal terpilih, mis. "2 bulan & 1 bulan". */
    public static function labelJadwal(): string
    {
        return implode(' & ', array_map(fn (string $k) => self::JADWAL[$k], self::jadwal()));
    }

    /** Penerima pilihan pada temuan menggantikan ('ganti') atau menambah ('tambah') akun auditi. */
    public static function modePilihan(): string
    {
        $m = (string) Pengaturan::ambil(self::KUNCI_PILIHAN, self::PILIHAN_BAWAAN);

        return isset(self::PILIHAN[$m]) ? $m : self::PILIHAN_BAWAAN;
    }

    /** Tanggal kirim pengingat berkode $kode untuk target $target. */
    public static function tanggal(CarbonInterface $target, string $kode): CarbonImmutable
    {
        $t = CarbonImmutable::parse($target->toDateString());
        $n = (int) $kode;

        return str_ends_with($kode, 'b') ? $t->subMonthsNoOverflow($n) : $t->subWeeks($n);
    }

    /**
     * Pengingat yang jatuh tempo pada $hari, dikelompokkan per perusahaan audit.
     * 'penerima' kelompok = gabungan penerima seluruh butirnya.
     *
     * @return list<array{perusahaan: Company, penerima: list<array{email:string, nama:string, peran:string}>, butir: list<array{temuan: SmkpFinding, kode: string, lewati: list<string>, penerima: list<array{email:string, nama:string, peran:string}>}>}>
     */
    public function jatuhTempo(?CarbonInterface $hari = null): array
    {
        $hari = self::hari($hari);
        $jadwal = self::jadwal();
        $cache = [];

        $grup = [];
        foreach ($this->terbuka($hari, $jadwal) as $t) {
            $sudah = $this->sudah($t);
            $jatuh = array_values(array_filter($jadwal, fn (string $k) => !in_array($k, $sudah, true) && self::tanggal($t->target_selesai, $k)->lte($hari)));
            if (!$jatuh) continue;

            $c = $t->audit->company;
            $grup[$c->id] ??= ['perusahaan' => $c, 'butir' => []];
            // Beberapa jadwal yang tersusul sekaligus cukup satu email: yang paling dekat ke target.
            $grup[$c->id]['butir'][] = ['temuan' => $t, 'kode' => array_pop($jatuh), 'lewati' => $jatuh, 'penerima' => $this->penerimaTemuan($t, $cache)];
        }

        return array_values(array_map(fn (array $g) => $g + ['penerima' => self::gabung(array_column($g['butir'], 'penerima'))], $grup));
    }

    /**
     * Kirim seluruh pengingat yang jatuh tempo. Temuan baru dicatat setelah
     * emailnya diterima server SMTP; temuan tanpa penerima dilewati dan
     * dicoba lagi esok hari (setelah akun auditinya dibuat).
     *
     * @return array{email:int, temuan:int, tanpaPenerima:list<string>, gagal:list<string>}
     */
    public function kirim(?CarbonInterface $hari = null): array
    {
        $hari = self::hari($hari);
        $hasil = ['email' => 0, 'temuan' => 0, 'tanpaPenerima' => [], 'gagal' => []];

        foreach ($this->jatuhTempo($hari) as $g) {
            $nama = (string) $g['perusahaan']->name;
            if (array_filter($g['butir'], fn (array $b) => !$b['penerima'])) $hasil['tanpaPenerima'][] = $nama;

            $h = $this->kirimKelompok($g['perusahaan'], $g['butir'], $hari);
            foreach ($h['terkirim'] as $i => $alamat) $this->catat($g['butir'][$i], implode(', ', $alamat));
            foreach ($h['gagal'] as $pesan) $hasil['gagal'][] = $nama.': '.$pesan;
            $hasil['email'] += $h['email'];
            $hasil['temuan'] += count($h['terkirim']);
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
        $cache = [];

        $daftar = [];
        foreach ($this->terbuka($akhir, $jadwal, $hari) as $t) {
            $sudah = $this->sudah($t);
            $tunda = array_values(array_filter($jadwal, fn (string $k) => !in_array($k, $sudah, true)));
            // Jadwal yang sudah jatuh tempo tetapi belum terkirim tersusul bersama pada jalan
            // berikutnya — hanya yang terdekat ke target yang benar-benar dikirim.
            $jatuh = array_values(array_filter($tunda, fn (string $k) => self::tanggal($t->target_selesai, $k)->lte($hari)));
            $berikut = array_values(array_filter($tunda, fn (string $k) => !in_array($k, array_slice($jatuh, 0, -1), true)));
            $penerima = null;

            foreach ($berikut as $k) {
                $tgl = self::tanggal($t->target_selesai, $k);
                if ($tgl->gt($akhir)) continue;
                $penerima ??= array_column($this->penerimaTemuan($t, $cache), 'email');
                $daftar[] = [
                    'tanggal'    => ($tgl->lt($hari) ? $hari : $tgl)->toDateString(),
                    'jadwal'     => self::JADWAL[$k],
                    'temuan'     => self::nomor($t),
                    'perusahaan' => (string) $t->audit->company->name,
                    'target'     => $t->target_selesai->toDateString(),
                    'penerima'   => $penerima,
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
     * Penerima satu temuan, tanpa alamat ganda: penerima pilihan auditor pada temuan itu —
     * menggantikan atau menambah akun auditi perusahaan (modePilihan) — lalu akun auditi
     * perusahaan (PJP tanpa auditi: auditi IUP induknya). Temuan harus memuat audit.company.
     *
     * @param array<int, list<array{email:string, nama:string, peran:string}>> $cache akun auditi per perusahaan
     * @return list<array{email:string, nama:string, peran:string}>
     */
    public function penerimaTemuan(SmkpFinding $t, array &$cache = []): array
    {
        $out = [];
        foreach ($t->penerimaPengingat() as $p) $out[$p['email']] = ['email' => $p['email'], 'nama' => $p['nama'], 'peran' => 'pilihan'];
        if ($out && self::modePilihan() === 'ganti') return array_values($out);

        $c = $t->audit?->company;
        if (!$c) return array_values($out);
        $cache[$c->id] ??= $this->penerima($c)
            ->map(fn (User $u) => ['email' => (string) $u->email, 'nama' => (string) $u->name, 'peran' => 'auditi'])->all();
        foreach ($cache[$c->id] as $p) $out[mb_strtolower($p['email'])] ??= $p;

        return array_values($out);
    }

    /* ---------- rekap & pengingat per PIC (port DBEST #53/#56) ---------- */

    /** Nama PIC seperti tercetak, spasi dirapikan; '' bila belum ditetapkan. */
    public static function labelPic(?string $pj): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $pj));
    }

    /** Kunci pengelompokan PIC: huruf kecil, spasi tunggal; '' bila belum ditetapkan. */
    public static function kunciPic(?string $pj): string
    {
        return mb_strtolower(self::labelPic($pj));
    }

    /**
     * Rekap temuan per PIC untuk halaman Temuan: PIC dengan temuan belum ditutup terbanyak
     * dulu, "PJ belum ditetapkan" paling akhir. 'mati' = temuan belum ditutup yang
     * pengingatnya dimatikan. $denganPenerima (auditor): 'penerima' = alamat penerima
     * pengingat temuan terbuka PIC itu, 'email' = gabungan penerima pilihan pada temuannya
     * (terbuka maupun closed), 'emailBeda' = pilihan antar temuannya belum seragam.
     *
     * @param iterable<SmkpFinding> $daftar
     * @return list<array{kunci:string, label:string, total:int, terbuka:int, lewat:int, closed:int, mati:int, penerima:list<string>, email:list<array{email:string, nama:string, users_id:int|null}>, emailBeda:bool}>
     */
    public function rekapPic(SmkpAudit $audit, iterable $daftar, bool $denganPenerima = false): array
    {
        $grup = [];
        $set = [];
        $aktif = [];
        foreach ($daftar as $t) {
            $k = self::kunciPic($t->penanggung_jawab);
            $grup[$k] ??= ['kunci' => $k, 'label' => $k === '' ? 'PJ belum ditetapkan' : self::labelPic($t->penanggung_jawab),
                'total' => 0, 'terbuka' => 0, 'lewat' => 0, 'closed' => 0, 'mati' => 0, 'penerima' => [], 'email' => [], 'emailBeda' => false];
            $grup[$k]['total']++;
            if ($denganPenerima) {
                $pilihan = $t->penerimaPengingat();
                $e = array_column($pilihan, 'email');
                sort($e);
                $set[$k][implode(',', $e)] = true;
                foreach ($pilihan as $p) $grup[$k]['email'][$p['email']] ??= $p;
            }
            if ($t->status === 'Closed') {
                $grup[$k]['closed']++;
                continue;
            }
            $grup[$k]['terbuka']++;
            if ($t->terlambat()) $grup[$k]['lewat']++;
            if ($t->pengingatAktif()) $aktif[$k][] = $t;
            else $grup[$k]['mati']++;
        }

        $audit->loadMissing('company');
        $cache = [];
        foreach ($grup as $k => $g) {
            if ($denganPenerima && !empty($aktif[$k])) {
                $grup[$k]['penerima'] = array_map(fn (array $p) => $p['email'].' ('.self::LABEL_PERAN[$p['peran']].')',
                    $this->penerimaPic($audit, $aktif[$k], $cache));
            }
            $grup[$k]['email'] = array_values($g['email']);
            $grup[$k]['emailBeda'] = count($set[$k] ?? []) > 1;
        }
        uasort($grup, fn (array $a, array $b) => [$a['kunci'] === '' ? 1 : 0, -$a['terbuka'], -$a['lewat'], mb_strtolower($a['label'])]
            <=> [$b['kunci'] === '' ? 1 : 0, -$b['terbuka'], -$b['lewat'], mb_strtolower($b['label'])]);

        return array_values($grup);
    }

    /**
     * Kirim sekarang pengingat temuan terbuka satu PIC (kunciPic) pada satu audit: penerima
     * dengan temuan yang sama berbagi satu email. Temuan yang pengingatnya dimatikan tidak
     * ikut ('mati'). Tidak dicatat sebagai jadwal — pengingat terjadwal tetap berjalan.
     *
     * @return array{email:int, temuan:int, mati:int, tanpaPenerima:int, pic:string, penerima:list<string>, gagal:list<string>}
     */
    public function kirimPic(SmkpAudit $audit, string $kunci): array
    {
        $audit->loadMissing('company');
        $semua = $audit->findings()->where('status', '<>', 'Closed')->orderBy('id')->get()
            ->filter(fn (SmkpFinding $t) => self::kunciPic($t->penanggung_jawab) === $kunci)->values();
        $temuan = $semua->filter(fn (SmkpFinding $t) => $t->pengingatAktif())->values();
        $label = $semua->isNotEmpty() ? (self::labelPic($semua[0]->penanggung_jawab) ?: 'PJ belum ditetapkan') : '';
        $hasil = ['email' => 0, 'temuan' => $temuan->count(), 'mati' => $semua->count() - $temuan->count(), 'tanpaPenerima' => 0,
            'pic' => $label, 'penerima' => [], 'gagal' => []];
        if ($temuan->isEmpty()) return $hasil;

        $cache = [];
        $butir = [];
        foreach ($temuan as $t) {
            $t->setRelation('audit', $audit);
            $butir[] = ['temuan' => $t, 'kode' => 'manual', 'lewati' => [], 'penerima' => $this->penerimaTemuan($t, $cache)];
        }
        $hasil['tanpaPenerima'] = count(array_filter($butir, fn (array $b) => !$b['penerima']));

        $h = $this->kirimKelompok($audit->company, $butir, self::hari(null), $label);
        $hasil['email'] = $h['email'];
        $hasil['gagal'] = $h['gagal'];
        $hasil['penerima'] = array_values(array_unique(array_merge([], ...array_values($h['terkirim']))));

        return $hasil;
    }

    /**
     * Calon penerima pilihan untuk formulir temuan & baris PIC (auditor): akun auditi aktif
     * perusahaan audit dan IUP induknya, lalu email yang sudah dipilih pada temuan lain audit
     * ini. Sengaja tidak mencari akun lain — akun perusahaan/penyewa lain tidak boleh terbaca
     * auditor; email lain cukup diketik.
     *
     * @return list<array{email:string, nama:string, users_id:int|null, ket:string}>
     */
    public function calonPenerima(SmkpAudit $audit): array
    {
        $audit->loadMissing('company.induk');
        $c = $audit->company;
        $out = [];
        $tambah = function (string $email, string $nama, ?int $id, string $ket) use (&$out) {
            $k = mb_strtolower(trim($email));
            if ($k === '' || isset($out[$k]) || filter_var($k, FILTER_VALIDATE_EMAIL) === false) return;
            $out[$k] = ['email' => $k, 'nama' => $nama, 'users_id' => $id, 'ket' => $ket];
        };

        foreach (array_filter([$c, $c?->induk]) as $p) {
            $akun = User::where('company_id', $p->id)->where('is_admin', false)->where('audit_role', User::ROLE_AUDITI)
                ->where('active', true)->orderBy('name')->get(['id', 'name', 'email']);
            foreach ($akun as $u) $tambah((string) $u->email, (string) $u->name, (int) $u->id, 'Auditi '.$p->name);
        }
        foreach ($audit->findings()->whereNotNull('penerima_pengingat')->orderBy('id')->get(['id', 'penerima_pengingat']) as $t) {
            foreach ($t->penerimaPengingat() as $p) $tambah($p['email'], $p['nama'], $p['users_id'], 'Dipakai pada temuan audit ini');
        }

        return array_values($out);
    }

    /**
     * Temuan terbuka yang pengingatnya diatur per temuan — penerima pilihan atau
     * dimatikan — untuk ringkasan di Admin → Pengingat (paling banyak $batas).
     *
     * @return list<array{temuan:string, kode:string, perusahaan:string, pic:string, target:string, aktif:bool, penerima:list<string>, url:string}>
     */
    public function perTemuan(int $batas = 100): array
    {
        $daftar = SmkpFinding::withoutGlobalScopes()
            ->where('status', '<>', 'Closed')
            ->where(fn ($w) => $w->where('pengingat_aktif', false)->orWhereNotNull('penerima_pengingat'))
            ->whereHas('audit', fn ($a) => $a->withoutGlobalScopes()->whereHas('company', fn ($c) => $c->where('demo', false)))
            ->with(['audit' => fn ($a) => $a->withoutGlobalScopes()->with('company')])
            ->orderBy('audit_id')->orderBy('id')->limit($batas)->get();

        $out = [];
        foreach ($daftar as $t) {
            $penerima = $t->penerimaPengingat();
            if ($t->pengingatAktif() && !$penerima) continue;   // isian kosong = mengikuti aturan
            $out[] = [
                'temuan'     => self::nomor($t),
                'kode'       => (string) $t->kode_kriteria,
                'perusahaan' => (string) $t->audit?->company?->name,
                'pic'        => self::labelPic($t->penanggung_jawab),
                'target'     => (string) $t->target_selesai?->toDateString(),
                'aktif'      => $t->pengingatAktif(),
                'penerima'   => array_map(fn (array $p) => $p['nama'] !== '' ? "{$p['nama']} <{$p['email']}>" : $p['email'], $penerima),
                'url'        => route('smkp.temuan', [$t->audit_id, 'buka' => $t->id]),
            ];
        }

        return $out;
    }

    /* ================= internal ================= */

    /**
     * Penerima temuan terbuka satu PIC, tanpa alamat ganda.
     *
     * @param iterable<SmkpFinding> $temuan
     * @param array<int, list<array{email:string, nama:string, peran:string}>> $cache
     * @return list<array{email:string, nama:string, peran:string}>
     */
    private function penerimaPic(SmkpAudit $audit, iterable $temuan, array &$cache): array
    {
        $daftar = [];
        foreach ($temuan as $t) {
            $t->setRelation('audit', $audit);
            $daftar[] = $this->penerimaTemuan($t, $cache);
        }

        return self::gabung($daftar);
    }

    /**
     * Kirim butir pengingat satu perusahaan. Penerima dengan himpunan temuan yang sama
     * berbagi satu email — seluruh akun auditi tetap dalam satu email seperti sebelumnya —
     * sedangkan penerima pilihan hanya menerima temuan yang menjadi bagiannya.
     *
     * @param list<array{temuan: SmkpFinding, kode: string, penerima: list<array{email:string, nama:string, peran:string}>}> $butir
     * @return array{email:int, terkirim: array<int, list<string>>, gagal: list<string>}
     */
    private function kirimKelompok(Company $perusahaan, array $butir, CarbonImmutable $hari, string $pic = ''): array
    {
        $per = [];
        foreach ($butir as $i => $b) {
            foreach ($b['penerima'] as $p) {
                $k = mb_strtolower($p['email']);
                $per[$k]['p'] ??= $p;
                $per[$k]['i'][] = $i;
            }
        }
        $kelompok = [];
        foreach ($per as $x) {
            $kunci = implode(',', $x['i']);
            $kelompok[$kunci]['i'] = $x['i'];
            $kelompok[$kunci]['p'][] = $x['p'];
        }

        $hasil = ['email' => 0, 'terkirim' => [], 'gagal' => []];
        foreach ($kelompok as $k) {
            $isi = array_map(fn (int $i) => $butir[$i], $k['i']);
            try {
                Mail::to(array_map(fn (array $p) => new Address($p['email'], $p['nama'] !== '' ? $p['nama'] : null), $k['p']))
                    ->send(new SuratPengingat($perusahaan, $this->baris($isi, $hari), $k['p'], $pic));
            } catch (Throwable $e) {
                report($e);
                $hasil['gagal'][] = mb_substr($e->getMessage(), 0, 200);
                continue;
            }
            $hasil['email']++;
            foreach ($k['i'] as $i) $hasil['terkirim'][$i] = [...($hasil['terkirim'][$i] ?? []), ...array_column($k['p'], 'email')];
        }
        ksort($hasil['terkirim']);

        return $hasil;
    }

    /**
     * Gabungan beberapa daftar penerima tanpa alamat ganda (huruf besar/kecil diabaikan).
     *
     * @param list<list<array{email:string, nama:string, peran:string}>> $daftar
     * @return list<array{email:string, nama:string, peran:string}>
     */
    private static function gabung(array $daftar): array
    {
        $out = [];
        foreach ($daftar as $penerima) {
            foreach ($penerima as $p) $out[mb_strtolower($p['email'])] ??= $p;
        }

        return array_values($out);
    }

    /**
     * Temuan belum ditutup yang targetnya belum lewat ($sejak) dan masuk
     * rentang jadwal terjauh dari $hari. Batas atasnya dilebihkan beberapa
     * hari karena pengurangan bulan di akhir bulan tidak simetris; ketepatan
     * jadwal diperiksa per temuan oleh pemanggil. Temuan yang pengingatnya
     * dimatikan auditor tidak ikut.
     *
     * @param list<string> $jadwal
     * @return Collection<int,SmkpFinding>
     */
    private function terbuka(CarbonImmutable $hari, array $jadwal, ?CarbonImmutable $sejak = null): Collection
    {
        if (!$jadwal) return collect();
        $maks = collect($jadwal)->map(fn (string $k) => str_ends_with($k, 'b') ? $hari->addMonthsNoOverflow((int) $k) : $hari->addWeeks((int) $k))
            ->max()->addDays(4);

        return SmkpFinding::withoutGlobalScopes()
            ->where('status', '<>', 'Closed')
            ->where('pengingat_aktif', true)
            ->whereNotNull('target_selesai')
            ->whereDate('target_selesai', '>=', ($sejak ?? $hari)->toDateString())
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

    /** @param array{temuan: SmkpFinding, kode: string, lewati: list<string>} $b */
    private function catat(array $b, string $penerima): void
    {
        $kini = now();
        $t = $b['temuan'];
        foreach ([...$b['lewati'], $b['kode']] as $k) {
            $dikirim = $k === $b['kode'];
            SmkpPengingat::firstOrCreate(
                ['finding_id' => $t->id, 'target' => $t->target_selesai->toDateString(), 'jadwal' => $k],
                ['penerima' => $dikirim ? $penerima : null, 'dikirim_pada' => $dikirim ? $kini : null],
            );
        }
    }

    /**
     * Baris email, urut target terdekat. Kiriman manual per PIC ('manual') dapat memuat
     * temuan tanpa target atau yang sudah lewat target (sisa negatif).
     *
     * @param list<array{temuan: SmkpFinding, kode: string}> $butir
     * @return list<array{nomor:string, kode:string, kategori:string, uraian:string, target:string, sisa:int|null, jadwal:string, status:string, audit:string, url:string}>
     */
    private function baris(array $butir, CarbonImmutable $hari): array
    {
        return collect($butir)->sortBy(fn (array $b) => [$b['temuan']->target_selesai?->toDateString() ?? '9999-12-31', $b['temuan']->id])
            ->map(fn (array $b) => [
                'nomor'    => self::nomor($b['temuan']),
                'kode'     => (string) $b['temuan']->kode_kriteria,
                'kategori' => $b['temuan']->labelKategori(),
                'uraian'   => (string) $b['temuan']->uraian,
                'target'   => $b['temuan']->target_selesai?->translatedFormat('d F Y') ?? 'Belum ditetapkan',
                'sisa'     => $b['temuan']->target_selesai ? (int) $hari->diffInDays($b['temuan']->target_selesai->toDateString()) : null,
                'jadwal'   => self::JADWAL[$b['kode']] ?? 'Dikirim auditor',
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
