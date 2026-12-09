<?php

namespace App\Http\Controllers\Mohis;

use App\Models\Company;
use App\Models\Mohis\{Jejak, Keputusan, Pekerja, Pemeriksaan, Setelan, Skor, TindakLanjut};
use App\Models\User;
use App\Support\Mohis\{Agregat, Hasil, Katalog, Klinis, Konfigurasi, Observasi, Penilai, Prioritas, Privasi, Rahma, Registri};
use App\Support\Statistik\Mesin;
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log};
use Inertia\Inertia;

/**
 * Dasbor agregat, kohort pekerja, kalkulator skor, pengaturan modul,
 * dan jejak audit MOHIS.
 */
class MohisController extends BasisMohis
{
    /** Halaman pertama yang terbuka bagi peran tanpa hak agregat. */
    private const PINTU = [
        'klinis' => 'mohis.antrean',
        'kelayakan' => 'mohis.kelayakan',
        'pajanan' => 'mohis.surveilans',
        'tambah' => 'mohis.pekerja',
        'atur' => 'mohis.pengaturan',
    ];

    public function index(Request $request)
    {
        if (!$this->boleh('agregat')) {
            foreach (self::PINTU as $hak => $rute) {
                if ($this->boleh($hak)) return redirect()->route($rute, $request->only('perusahaan'));
            }
            $this->wajib($request, 'agregat');
        }

        $c = $this->perusahaanAktif($request);
        $saring = ['departemen' => $this->teksKueri($request, 'departemen'), 'site' => $this->teksKueri($request, 'site')];
        $admin = (bool) $request->user()?->isAdmin();

        return Inertia::render('Mohis/Dasbor', $this->bersama($request, $c) + [
            'dasbor' => Agregat::untuk($c, $this->boleh('klinis'), $saring)->dasbor(),
            'statistik' => $this->panelStatistik($c),
            'gabungan' => $c === null && $admin ? $this->ringkasGabungan() : null,
            /* Data contoh dimuat dari Admin › Sistem; tautannya hanya untuk administrator. */
            'tautanContoh' => $admin ? route('admin.system', absolute: false).'#data-contoh' : null,
            'perusahaanContoh' => $admin && $c !== null && (bool) Company::withoutGlobalScopes()->whereKey($c)->value('demo'),
        ]);
    }

    /** Batas kartu perusahaan pada dasbor gabungan. */
    private const KARTU_GABUNGAN = 12;

    /**
     * Ringkasan per perusahaan bagi administrator yang melihat "Semua
     * perusahaan". Dasbor gabungan menjumlahkan kohort seluruh perusahaan,
     * tetapi jam dan cuaca situs, setelan SLA, dan input pemeriksaan
     * selalu milik satu perusahaan. Dari kartu ini administrator memilihnya,
     * dan melihat perusahaan mana yang belum berisi data MOHIS sama sekali.
     * Hanya jumlah: tidak ada nama pekerja atau angka klinis.
     */
    private function ringkasGabungan(): array
    {
        $pekerja = Pekerja::withoutGlobalScopes()->where('status', 'Aktif')->whereNotNull('company_id')
            ->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');
        $terakhir = Pemeriksaan::withoutGlobalScopes()->whereNotNull('company_id')
            ->selectRaw('company_id, max(tanggal) as t')->groupBy('company_id')->pluck('t', 'company_id');

        /* Yang berisi data lebih dulu, lalu perusahaan contoh (tempat data
           contoh dimuat), lalu menurut nama. */
        $baris = Company::withoutGlobalScopes()->get(['id', 'name', 'demo'])
            ->map(fn (Company $p) => [
                'id' => $p->id, 'nama' => $p->name, 'contoh' => (bool) $p->demo,
                'pekerja' => (int) ($pekerja[$p->id] ?? 0),
                'terakhir' => isset($terakhir[$p->id]) ? substr((string) $terakhir[$p->id], 0, 10) : null,
            ])
            ->sort(fn ($a, $b) => [$b['pekerja'], $b['contoh'], mb_strtolower($a['nama'])] <=> [$a['pekerja'], $a['contoh'], mb_strtolower($b['nama'])])
            ->values();

        return [
            'perusahaan' => $baris->take(self::KARTU_GABUNGAN)->all(),
            'lainnya' => max(0, $baris->count() - self::KARTU_GABUNGAN),
            'jumlah' => $baris->count(),
            'berisi' => $baris->where('pekerja', '>', 0)->count(),
            'adaContoh' => $baris->contains('contoh', true),
        ];
    }

    /**
     * Indikator kesehatan OHSEC Statistik bulan berjalan — Rasio
     * Kelayakan Kerja dan FR PAK yang diisi keputusan MOHIS. Kegagalan
     * mesin Statistik tidak boleh menjatuhkan dasbor MOHIS.
     */
    private function panelStatistik(?int $c): ?array
    {
        try {
            $bulan = Waktu::kini()->format('Y-m');
            $k = Mesin::untuk($c)->bulan($bulan)['kesehatan'] ?? null;

            if (!$k) return null;
            $ambang = Privasi::ambang(Setelan::untuk($c));
            $klinis = $this->boleh('klinis');

            /* Rasio kelayakan membuka dua jumlah sekaligus — yang layak dan
               sisanya — jadi keduanya diperlakukan seperti sel grafik
               kelayakan: satu sel kecil ikut menutup pasangannya, dan
               tenaga kerja ikut tertutup bila darinya sel itu dapat
               dihitung ulang. Tanpa ini panel ini membuka angka yang di
               grafik kelayakan sudah disamarkan. */
            $tenaga = (int) $k['tenaga'];
            $layak = (int) $k['layak'];
            $asli = ['layak' => $layak, 'lain' => max(0, $tenaga - $layak)];
            [$sel, $tenagaBoleh] = Privasi::partisi(array_map(fn ($v) => Privasi::sel($v, $ambang, $klinis), $asli), $asli);
            $rasioBoleh = $sel['layak'] !== null && $sel['lain'] !== null;

            // Jumlah kasus PAK sebulan hampir selalu kecil: disamarkan bagi peran non-klinis,
            // dan FR PAK ikut tertutup karena ia membuka keberadaan kasusnya — juga
            // bila tenaga kerja tertutup, karena PAK ÷ FR PAK mengembalikan tenaga kerja.
            $pak = Privasi::sel((int) $k['pak'], $ambang, $klinis);

            return ['bulan' => $bulan, 'rasio_kelayakan' => $rasioBoleh ? $k['rasio_kelayakan'] : null,
                'fr_pak' => $pak === null || !$tenagaBoleh ? null : $k['fr_pak'],
                'tenaga' => $tenagaBoleh ? $tenaga : null, 'layak' => $sel['layak'], 'pak' => $pak];
        } catch (\Throwable $e) {
            Log::warning('Panel Statistik di dasbor MOHIS gagal dihitung', ['galat' => $e->getMessage()]);

            return null;
        }
    }

    /* ═══════════ kohort ═══════════ */

    /**
     * Seluruh pekerja dengan status MCU, kategori RAHMA terakhir, tugas
     * berjalan, dan status kelayakan — daftar kerja tenaga kesehatan.
     */
    public function kohort(Request $request)
    {
        $this->wajib($request, 'klinis');
        $c = $this->perusahaanAktif($request);
        $s = Setelan::untuk($c);
        $hari = Waktu::kini()->toDateString();

        $pekerja = Pekerja::query()->when($c, fn ($q) => $q->where('company_id', $c))
            ->orderBy('departemen')->orderBy('nama')->limit(5000)
            ->get(['id', 'kode', 'nama', 'jenis_kelamin', 'departemen', 'site', 'jabatan', 'seg', 'kritis', 'status']);
        $id = $pekerja->pluck('id')->all();

        $periksa = $this->perPotong($id, fn ($p) => Pemeriksaan::query()->whereIn('pekerja_id', $p)
            ->get(['id', 'pekerja_id', 'tanggal', 'prioritas']))
            ->sortBy([['tanggal', 'asc'], ['id', 'asc']])->groupBy('pekerja_id')->map(fn ($g) => ['n' => $g->count(), 'akhir' => $g->last()]);
        $rahma = $this->perPotong($periksa->pluck('akhir.id')->all(), fn ($p) => Skor::query()->whereIn('pemeriksaan_id', $p)
            ->where('kode', 'RAHMA')->where('versi', Registri::versi('RAHMA'))->get(['pemeriksaan_id', 'status', 'kategori']))->keyBy('pemeriksaan_id');
        $tugas = $this->perPotong($id, fn ($p) => TindakLanjut::query()->whereIn('pekerja_id', $p)->whereIn('status', TindakLanjut::BERJALAN)
            ->get(['pekerja_id', 'prioritas', 'tenggat']))->groupBy('pekerja_id');
        $kel = $this->perPotong($id, fn ($p) => Keputusan::query()->whereIn('pekerja_id', $p)->where('aktif', true)
            ->get(['pekerja_id', 'status', 'berlaku_sampai']))->keyBy('pekerja_id');

        $baris = $pekerja->map(function (Pekerja $w) use ($periksa, $rahma, $tugas, $kel, $s, $hari) {
            $p = $periksa->get($w->id);
            $akhir = $p['akhir'] ?? null;
            $tempo = $akhir ? CarbonImmutable::parse($akhir->tanggal->toDateString())->addMonthsNoOverflow($s->interval_mcu_bulan)->toDateString() : null;
            $sisa = $tempo ? Waktu::sisaHari($tempo) : null;
            $r = $akhir ? $rahma->get($akhir->id) : null;
            $t = $tugas->get($w->id, collect());
            $top = Prioritas::tertinggi($t->pluck('prioritas'));
            $k = $kel->get($w->id);

            return [
                'id' => $w->id, 'kode' => $w->kode, 'nama' => $w->nama, 'jk' => $w->jk(), 'departemen' => $w->departemen, 'site' => $w->site,
                'jabatan' => $w->jabatan, 'seg' => $w->seg, 'kritis' => $w->kritis(), 'status' => $w->status,
                'periksa_n' => $p['n'] ?? 0, 'periksa_akhir' => $akhir?->tanggal?->toDateString(), 'jatuh_tempo' => $tempo,
                'mcu' => match (true) {
                    !$akhir => 'belum',
                    $sisa < 0 => 'lewat',
                    $sisa <= $s->pengingat_hari => 'segera',
                    default => 'berlaku',
                },
                'rahma' => $r && $r->status === Hasil::DIHITUNG ? $r->kategori : null,
                'rahma_status' => $r?->status,
                'prioritas' => $akhir?->prioritas,
                'tugas' => $t->count(), 'tugas_prioritas' => $top,
                'tugas_lewat' => $t->filter(fn ($x) => $x->tenggat && $x->tenggat->isPast())->count(),
                'kelayakan' => $k?->status,
                'kelayakan_kedaluwarsa' => $k?->berlaku_sampai && $k->berlaku_sampai->toDateString() < $hari,
            ];
        })->values();

        return Inertia::render('Mohis/Kohort', $this->bersama($request, $c) + [
            'pekerja' => $baris,
            'setelan' => ['interval' => $s->interval_mcu_bulan, 'pengingat' => $s->pengingat_hari],
            'labelPrioritas' => Prioritas::LABEL,
            'labelKelayakan' => Keputusan::STATUS,
        ]);
    }

    /**
     * Jalankan kueri per potongan id: SQLite menolak lebih dari 999
     * parameter pada versi lama, dan daftar id kohort bisa ribuan.
     */
    private function perPotong(array $id, \Closure $kueri): \Illuminate\Support\Collection
    {
        $hasil = collect();
        foreach (array_chunk($id, 500) as $p) $hasil = $hasil->concat($kueri($p));

        return $hasil;
    }

    /* ═══════════ kalkulator ═══════════ */

    /**
     * Kalkulator skor — mesin yang sama dengan rekam klinis, tanpa
     * menyimpan apa pun. Nilai dibaca dari kueri (GET), jadi hasilnya
     * dapat ditautkan dan dibuka ulang.
     */
    public function kalkulator(Request $request)
    {
        $this->wajib($request, 'klinis');
        $c = $this->perusahaanAktif($request);
        $s = Setelan::untuk($c);

        $isian = [];
        $x = [];
        $galat = [];
        foreach (Observasi::semua() as $kode => $d) {
            $v = $request->query($kode);
            if (!is_scalar($v) || trim((string) $v) === '') continue;
            $satuan = $request->query('satuan_'.$kode);
            $satuan = is_string($satuan) ? $satuan : null;
            $isian[$kode] = ['nilai' => mb_substr((string) $v, 0, 40), 'satuan' => $satuan];
            $b = Observasi::baku($kode, $v, $satuan);
            if (!$b['ok']) {
                $galat[$kode] = $b['galat'];
                continue;
            }
            $x[$kode] = $b['teks'] ?? $b['nilai'];
        }

        $jk = in_array($request->query('jk'), ['L', 'P'], true) ? $request->query('jk') : null;
        $usia = $request->query('usia');
        $usia = is_string($usia) && ctype_digit($usia) && (int) $usia >= 15 && (int) $usia <= 80 ? (int) $usia : null;
        if ($request->filled('usia') && $usia === null) $galat['usia'] = 'Usia harus bilangan bulat 15–80 tahun.';
        $kritis = $request->query('kritis') === '1';
        $kebijakan = array_key_exists((string) $request->query('kebijakan'), Rahma::KEBIJAKAN) ? (string) $request->query('kebijakan') : $s->kebijakan_rentang;

        $hasil = $x !== [] ? Penilai::nilai($x, ['jk' => $jk, 'usia' => $usia, 'kritis' => $kritis, 'kebijakan' => $kebijakan]) : [];

        return Inertia::render('Mohis/Kalkulator', $this->bersama($request, $c) + [
            'kamus' => $this->kamusObservasi(),
            'isian' => $isian, 'konteks' => ['jk' => $jk, 'usia' => $usia, 'kritis' => $kritis, 'kebijakan' => $kebijakan],
            'kebijakanOpsi' => Rahma::KEBIJAKAN,
            'galat' => $galat,
            'hasil' => array_values(array_map(fn ($h) => $h + ['nama' => Registri::nama($h['kode'])], $hasil)),
            'matriks' => $this->matriksRahma(),
            'labelPrioritas' => Prioritas::LABEL,
            'labelStatus' => Hasil::LABEL_STATUS,
        ]);
    }

    /** Kamus observasi untuk formulir: kode, label, grup, satuan, opsi, rentang. */
    public static function kamusObservasi(): array
    {
        $k = [];
        foreach (Observasi::semua() as $kode => $d) {
            $k[] = ['kode' => $kode, 'l' => $d['l'], 'g' => $d['g'], 'satuan' => Observasi::satuan($kode), 'opsi' => $d['opsi'] ?? null,
                'min' => $d['min'] ?? null, 'maks' => $d['maks'] ?? null, 'des' => $d['des'] ?? null, 'bulat' => $d['bulat'] ?? false];
        }

        return $k;
    }

    /** Sel matriks RAHMA 3×3 dengan kategori dan saran tindak lanjutnya. */
    public static function matriksRahma(): array
    {
        $m = [];
        for ($y = 1; $y <= 3; $y++) {
            for ($x = 1; $x <= 3; $x++) {
                $kat = Rahma::kategori($x * $y);
                $m[] = ['x' => $x, 'y' => $y, 'produk' => $x * $y, 'kategori' => $kat, 'saran' => Rahma::SARAN[$kat] ?? null];
            }
        }

        return $m;
    }

    /* ═══════════ pengaturan ═══════════ */

    public function pengaturan(Request $request)
    {
        $this->wajib($request, 'atur');
        $c = $this->perusahaanAktif($request);
        $s = Setelan::untuk($c);

        $diatur = [];
        foreach (Konfigurasi::DIATUR as $k => $d) {
            $diatur[] = ['kunci' => $k, 'l' => $d['l'], 'grup' => $d['grup'], 'ket' => $d['ket'], 'tipe' => $d['tipe'],
                'min' => $d['min'] ?? null, 'maks' => $d['maks'] ?? null, 'satuan' => $d['satuan'] ?? null, 'bawaan' => $d['bawaan'],
                'opsi' => isset($d['opsi']) ? collect($d['opsi'])->map(fn ($l, $v) => ['nilai' => $v, 'label' => $l])->values()->all() : null,
                'hak' => $d['hak'], 'hak_label' => $d['hak'] === 'tinjau' ? 'Dokter (hak tinjau)' : 'Pengelola data (hak master)',
                'boleh' => $this->boleh($d['hak']), 'nilai' => $s->getAttribute($k)];
        }

        $peran = User::PERAN_MOHIS;
        $jumlah = User::query()->when($c, fn ($q) => $q->where('company_id', $c))->whereNotNull('mohis_role')
            ->selectRaw('mohis_role, count(*) as n')->groupBy('mohis_role')->pluck('n', 'mohis_role');

        return Inertia::render('Mohis/Pengaturan', $this->bersama($request, $c) + [
            'diatur' => $diatur,
            'terkunci' => Konfigurasi::TERKUNCI,
            'tersimpan' => $s->exists,
            'kebijakan' => ['penetap' => $s->kebijakan_penetap, 'pada' => $s->kebijakan_pada?->toIso8601String()],
            'diubah' => $s->exists ? $s->updated_at?->toIso8601String() : null,
            'peranMatriks' => [
                'hak' => collect(Katalog::HAK)->map(fn ($h) => ['kunci' => $h, 'label' => Katalog::LABEL_HAK[$h] ?? $h])->all(),
                'peran' => collect($peran)->map(fn ($l, $k) => ['kunci' => $k, 'label' => $l, 'hak' => Katalog::HAK_PERAN[$k] ?? [], 'n' => (int) ($jumlah[$k] ?? 0)])->values()->all(),
            ],
            'registri' => Registri::untukHalaman(),
        ]);
    }

    public function simpanPengaturan(Request $request)
    {
        $this->wajib($request, 'atur');
        $boleh = array_values(array_filter(['tinjau', 'master'], fn ($h) => $this->boleh($h)));
        if ($boleh === []) $this->wajib($request, 'tinjau', 'master');

        $c = $this->perusahaanSimpan($request);
        $aturan = Konfigurasi::aturan($boleh);
        $label = collect(Konfigurasi::DIATUR)->map(fn ($d) => $d['l'])->all();
        $data = $request->validate($aturan, [], $label);

        $s = Setelan::withoutGlobalScopes()->firstOrNew(['company_id' => $c]);
        if (!$s->exists) {
            foreach (Konfigurasi::DIATUR as $k => $d) $s->setAttribute($k, $d['bawaan']);
        }

        $ubah = [];
        $kebijakanBerubah = false;
        foreach ($data as $k => $v) {
            $d = Konfigurasi::DIATUR[$k];
            $baru = self::rapiSetelan($d, $v);
            $lama = self::rapiSetelan($d, $s->getAttribute($k));
            if ($lama === $baru) continue;
            $ubah[] = $d['l'].': '.self::teksSetelan($d, $lama).' → '.self::teksSetelan($d, $baru);
            $s->setAttribute($k, $baru);
            if ($k === 'kebijakan_rentang') $kebijakanBerubah = true;
        }

        if ($ubah === [] && $s->exists) return back()->with('ok', 'Tidak ada setelan yang berubah.');

        // Penetap kebijakan klinis hanya dicatat bila kebijakannya sendiri yang diubah.
        if ($kebijakanBerubah) {
            $s->kebijakan_oleh = $request->user()->id;
            $s->kebijakan_penetap = mb_substr((string) $request->user()->name, 0, 150);
            $s->kebijakan_pada = now();
        }
        $s->user_id = $request->user()->id;
        $s->save();

        Jejak::catat($c, 'setelan', 'setelan', $s->id, mb_substr(implode(' · ', $ubah) ?: 'Setelan awal disimpan', 0, 500));
        $this->catat($c, 'Ubah', 'Pengaturan MOHIS', implode(' · ', $ubah));

        return back()->with('ok', 'Pengaturan MOHIS disimpan. Perubahan berlaku untuk perhitungan berikutnya; hasil yang sudah tersimpan tidak ikut berubah sampai dihitung ulang.');
    }

    /** Nilai setelan dalam tipe katalognya — "24" dari formulir sama dengan 24 tersimpan. */
    private static function rapiSetelan(array $d, mixed $v): int|bool|string|null
    {
        if ($v === null) return null;

        return match ($d['tipe']) { 'angka' => (int) $v, 'bool' => (bool) $v, default => (string) $v };
    }

    private static function teksSetelan(array $d, mixed $v): string
    {
        return match ($d['tipe']) {
            'bool' => $v ? 'aktif' : 'nonaktif',
            'pilih' => (string) ($d['opsi'][$v] ?? $v),
            default => $v.(isset($d['satuan']) ? ' '.$d['satuan'] : ''),
        };
    }

    /* ═══════════ jejak audit ═══════════ */

    public function jejak(Request $request)
    {
        $this->wajib($request, 'atur');
        $c = $this->perusahaanAktif($request);
        $aksi = $this->teksKueri($request, 'aksi', 40);
        $cari = $this->teksKueri($request, 'cari', 100);

        $q = Jejak::query()->when($c, fn ($q) => $q->where('company_id', $c))
            ->when($aksi && isset(Jejak::AKSI[$aksi]), fn ($q) => $q->where('aksi', $aksi))
            ->when($cari, fn ($q) => $q->where(fn ($w) => $w->where('ringkasan', 'like', '%'.addcslashes($cari, '%_\\').'%')
                ->orWhere('pengguna', 'like', '%'.addcslashes($cari, '%_\\').'%')))
            ->orderByDesc('id');

        // Rantai diperiksa per perusahaan: tiap perusahaan punya rantainya sendiri.
        $rantai = [];
        $perusahaan = $c ? [$c] : Jejak::query()->distinct()->pluck('company_id')->all();
        foreach ($perusahaan as $p) {
            $r = Jejak::periksa($p);
            $rantai[] = $r + ['perusahaan' => $p, 'nama' => $this->namaPerusahaan($p)];
        }

        $ringkas = Jejak::query()->when($c, fn ($q) => $q->where('company_id', $c))
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('aksi, count(*) as n')->groupBy('aksi')->pluck('n', 'aksi');

        return Inertia::render('Mohis/Jejak', $this->bersama($request, $c) + [
            'jejak' => $q->paginate(50)->withQueryString()->through(fn (Jejak $j) => [
                'id' => $j->id, 'waktu' => $j->created_at?->toIso8601String(), 'pengguna' => $j->pengguna, 'peran' => $j->peran,
                'aksi' => $j->aksi, 'aksi_label' => Jejak::AKSI[$j->aksi] ?? $j->aksi, 'objek' => $j->objek, 'objek_id' => $j->objek_id,
                'tujuan' => $j->tujuan, 'ringkasan' => $j->ringkasan, 'ip' => $j->ip,
                'hash' => substr((string) $j->hash, 0, 12), 'hash_sebelum' => $j->hash_sebelum ? substr($j->hash_sebelum, 0, 12) : null,
            ]),
            'rantai' => $rantai,
            'ringkas' => collect(Jejak::AKSI)->map(fn ($l, $k) => ['aksi' => $k, 'label' => $l, 'n' => (int) ($ringkas[$k] ?? 0)])->values()->all(),
            'aksi' => collect(Jejak::AKSI)->map(fn ($l, $k) => ['nilai' => $k, 'label' => $l])->values()->all(),
            'saring' => ['aksi' => $aksi, 'cari' => $cari],
        ]);
    }

    /* ═══════════ peran ═══════════ */

    /** Peran yang membuka rekam klinis individu. */
    public const PERAN_KLINIS = ['dokter', 'paramedis'];

    public function log(Request $request)
    {
        $this->wajib($request, 'master');

        return parent::log($request);
    }

    public function pengguna(Request $request)
    {
        $this->wajib($request, 'master');
        $c = $this->perusahaanAktif($request);
        $peran = $this->daftarPeran();

        $akun = User::query()->when($c, fn ($q) => $q->where('company_id', $c))->orderBy('name')->limit(500)
            ->get(['id', 'name', 'email', 'position', 'is_admin', 'active', 'mohis_role'])
            ->map(fn (User $u) => ['id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'jabatan' => $u->position,
                'admin' => (bool) $u->is_admin, 'aktif' => (bool) $u->active, 'peran' => $u->mohis_role,
                'efektif' => $u->is_admin ? 'Administrator — akses penuh' : ($peran[$u->mohis_role ?? ''] ?? 'Tanpa peran — tidak dapat membuka MOHIS')]);

        return Inertia::render('Aplikasi/Pengguna', $this->bersama($request, $c) + [
            'judul' => 'Pengguna & Peran',
            'subjudul' => 'Minimum necessary: rekam klinis hanya untuk dokter dan paramedis, HR hanya status kelayakan, manajemen hanya angka agregat. Peran dokter dan paramedis diberikan administrator sistem.',
            'akun' => $akun,
            'peran' => collect($peran)->map(fn ($l, $k) => ['nilai' => $k, 'label' => $l])->values()->all(),
        ]);
    }

    /**
     * Perubahan peran ikut tercatat di jejak berantai — ia membuka atau
     * menutup rekam klinis. Peran klinis hanya diberikan atau dicabut
     * administrator sistem, dan tidak ada yang mengubah perannya sendiri:
     * pengelola modul tidak boleh dapat menaikkan dirinya menjadi dokter.
     */
    public function aturPeran(Request $request, int $user)
    {
        $this->wajib($request, 'master');
        $saya = $request->user();
        $lama = User::query()->whereKey($user)->value('mohis_role');
        $baru = $request->input('peran');

        if (!$saya->isAdmin()) {
            $alasan = match (true) {
                $user === $saya->id => 'Peran MOHIS sendiri hanya dapat diubah administrator sistem.',
                in_array($lama, self::PERAN_KLINIS, true) || in_array($baru, self::PERAN_KLINIS, true)
                    => 'Peran dokter dan paramedis membuka rekam klinis — hanya administrator sistem yang dapat memberikan atau mencabutnya.',
                default => null,
            };
            if ($alasan) {
                Jejak::catat($saya->company_id, 'akses_ditolak', 'pengguna', $user, 'Ubah peran ditolak · '.(is_string($baru) ? $baru : 'tanpa peran'));

                return back()->with('galat', $alasan);
            }
        }

        $hasil = parent::aturPeran($request, $user);
        $u = User::query()->whereKey($user)->first(['id', 'name', 'company_id', 'mohis_role']);

        if ($u && $lama !== $u->mohis_role) {
            Jejak::catat($u->company_id, 'peran', 'pengguna', $u->id,
                $u->name.': '.(User::PERAN_MOHIS[$lama ?? ''] ?? 'tanpa peran').' → '.(User::PERAN_MOHIS[$u->mohis_role ?? ''] ?? 'tanpa peran'));
        }

        return $hasil;
    }
}
