<?php

namespace App\Http\Controllers\Aplikasi;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Energi\BantuEnergi;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Aplikasi\Katalog;
use App\Support\{Ekspor, Keamanan};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Mesin bersama aplikasi berkatalog — PROPERTIA dan Crocolie.
 *
 * Satu halaman daftar untuk seluruh modul sebuah aplikasi: tambah, ubah,
 * hapus, ekspor CSV, log aktivitas, dan pengaturan peran. Yang khas
 * aplikasinya — kavling yang terkunci saat dibooking, barang yang
 * terjual saat dipesan — dikerjakan subkelas lewat olah() dan sesudah(),
 * di dalam transaksi yang sama dengan penyimpanannya.
 *
 * Perusahaan aktif mengikuti aplikasi lain: milik pengguna; administrator
 * memilihnya lewat ?perusahaan=.
 */
abstract class KatalogController extends Controller
{
    use BantuEnergi;

    /** @return class-string<Katalog> */
    abstract protected function katalog(): string;

    protected function aplikasi(): string
    {
        return $this->katalog()::APLIKASI;
    }

    /* ═══════════ kait untuk subkelas ═══════════ */

    /**
     * Isian tervalidasi sebelum disimpan: tambah kolom hitung, periksa
     * aturan yang melibatkan baris lain. Melempar ValidationException
     * bila tidak boleh disimpan.
     */
    protected function olah(string $modul, array $data, ?Model $lama, ?int $c): array
    {
        return $data;
    }

    /** Akibat penyimpanan pada modul lain. $aksi: Tambah, Ubah, Hapus. */
    protected function sesudah(string $modul, Model $baris, string $aksi, array $lama, ?int $c): void {}

    /** Isian saran (datalist) bernama — kode kavling, nama customer, SKU. */
    protected function saran(string $nama, ?int $c): Collection
    {
        return collect();
    }

    /* ═══════════ bantu ═══════════ */

    /** Kueri model aplikasi, dibatasi ke perusahaan aktif bila ada. */
    protected function kueri(string $kelas, ?int $c): Builder
    {
        return $kelas::query()->when($c, fn ($q) => $q->where((new $kelas)->getTable().'.company_id', $c));
    }

    /** Perusahaan tempat baris BARU disimpan. */
    protected function perusahaanSimpan(Request $request): ?int
    {
        $u = $request->user();

        return $u?->isAdmin() ? ($this->perusahaanAktif($request) ?? $u->company_id) : $u?->company_id;
    }

    /** @return array{tambah: bool, ubah: bool, hapus: bool, master: bool} */
    protected function izin(?array $modul = null): array
    {
        $a = $this->aplikasi();
        $master = Gate::allows("$a.master");
        $hanyaMaster = (bool) ($modul['master'] ?? false);

        return [
            'tambah' => $hanyaMaster ? $master : Gate::allows("$a.tambah"),
            'ubah'   => $hanyaMaster ? $master : Gate::allows("$a.ubah"),
            'hapus'  => $hanyaMaster ? $master : Gate::allows("$a.hapus"),
            'master' => $master,
        ];
    }

    protected function catat(?int $c, string $aksi, string $modul, string $detail = ''): void
    {
        $u = auth()->user();

        ActivityLog::create([
            'user_id' => $u?->id, 'username' => $u?->name, 'module' => $this->aplikasi(), 'action' => $aksi,
            'detail' => mb_substr($modul.($detail !== '' ? ' · '.$detail : ''), 0, 5000),
            'ip' => Keamanan::alamat(), 'user_agent' => Keamanan::perangkat(), 'company_id' => $c,
        ]);
    }

    /** Prop yang dipakai setiap halaman aplikasi. */
    protected function bersama(Request $request, ?int $c): array
    {
        $k = $this->katalog();

        return [
            'aplikasi' => ['kunci' => $k::APLIKASI, 'nama' => $k::NAMA, 'lencana' => $k::LENCANA],
            'nav' => $k::nav(), 'halaman' => $k::HALAMAN,
            'perusahaan' => $c, 'namaPerusahaan' => $this->namaPerusahaan($c), 'daftarPerusahaan' => $this->pilihanPerusahaan($request),
        ];
    }

    /** Modul katalog atau 404. */
    protected function modul(string $kunci): array
    {
        return $this->katalog()::modul($kunci) ?? abort(404);
    }

    /* ═══════════ daftar modul generik ═══════════ */

    public function daftar(Request $request, string $modul)
    {
        $k = $this->katalog();
        $m = $this->modul($modul);
        $c = $this->perusahaanAktif($request);

        $q = $this->kueri($m['kelas'], $c)->with('user:id,name');
        foreach ($m['urut'] ?? [] as [$kolom, $arah]) $q->orderBy($kolom, $arah);
        $q->orderByDesc('id');

        /* SELURUH kolom dikirim, termasuk yang tidak tampil di tabel: formulir
           Ubah diisi dari baris ini, dan kolom yang tidak terkirim akan
           tersimpan kosong saat formulirnya disimpan. Tabel sendiri hanya
           menggambar kolom bertanda `daftar`. Kecualinya kolom `sembunyi`
           (jalur berkas, geometri): tidak ada di formulir, jadi tidak ikut
           tersimpan dan tidak perlu dikirim. */
        $kolom = $k::kolomTampil($modul);
        $saran = [];
        foreach (array_unique(array_filter(array_column($m['kolom'], 'saran'))) as $s) {
            $saran[$s] = $this->saran($s, $c)->map(fn ($v) => trim((string) $v))->filter()
                ->unique(fn ($v) => mb_strtolower($v))->sort(fn ($a, $b) => strnatcasecmp($a, $b))->values()->all();
        }

        return Inertia::render('Aplikasi/Modul', $this->bersama($request, $c) + [
            'judul' => $m['judul'], 'subjudul' => $m['ket'],
            'modul' => $k::untukHalaman($modul),
            'baris' => $q->limit(5000)->get()->map(fn ($b) => $this->barisHalaman($b, $kolom))->values()->all(),
            'saran' => $saran,
            'izin' => $this->izin($m),
        ]);
    }

    /** @param list<array<string, mixed>> $kolom */
    protected function barisHalaman(Model $b, array $kolom): array
    {
        $d = ['id' => $b->getKey()];
        foreach ($kolom as $k) $d[$k['k']] = $this->nilai($b->getAttribute($k['k']), $k);
        $d['_oleh'] = $b->user?->name;
        $d['_dibuat'] = $b->created_at?->format('Y-m-d H:i');

        return $d;
    }

    /** Nilai kolom untuk halaman dan CSV: tanggal sebagai teks, sesuai tipenya. */
    protected function nilai(mixed $v, array $k): mixed
    {
        if (!$v instanceof \DateTimeInterface) return $v;

        return $v->format(($k['t'] === 'waktu' || ($k['tipe'] ?? null) === 'waktu') ? 'Y-m-d H:i' : 'Y-m-d');
    }

    public function simpan(Request $request, string $modul)
    {
        $m = $this->modul($modul);
        $a = $this->aplikasi();
        Gate::authorize(($m['master'] ?? false) ? "$a.master" : "$a.tambah");

        /* Modul ber-`tambahDi` hanya bertambah lewat halamannya sendiri:
           foto lewat unggahan, fitur peta lewat berkas KMZ. Baris yang
           dibuat formulir biasa tidak akan punya berkas maupun geometri. */
        if (isset($m['tambahDi'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'modul' => $m['judul'].' ditambahkan lewat halaman '.$m['tambahDi']['judul'].'.',
            ]);
        }

        $c = $this->perusahaanSimpan($request);
        $data = $this->isian($request, $modul, $c, null);

        $b = DB::transaction(function () use ($m, $modul, $data, $c, $request) {
            $data = $this->olah($modul, $data, null, $c);
            $b = $m['kelas']::create(array_merge($data, ['company_id' => $c, 'user_id' => $request->user()->id]));
            $this->sesudah($modul, $b, 'Tambah', [], $c);

            return $b;
        });
        $this->catat($c, 'Tambah', $m['judul'], '#'.$b->getKey().' · '.$b->namaBaris());

        return back()->with('ok', $m['judul'].': '.$b->namaBaris().' tersimpan.');
    }

    public function perbarui(Request $request, string $modul, int $id)
    {
        $m = $this->modul($modul);
        $a = $this->aplikasi();
        Gate::authorize(($m['master'] ?? false) ? "$a.master" : "$a.ubah");
        $b = $m['kelas']::query()->whereKey($id)->firstOrFail();
        $data = $this->isian($request, $modul, $b->company_id, $b->getKey());

        DB::transaction(function () use ($b, $modul, $data) {
            $lama = $b->getAttributes();
            $b->fill($this->olah($modul, $data, $b, $b->company_id))->save();
            $this->sesudah($modul, $b, 'Ubah', $lama, $b->company_id);
        });
        $this->catat($b->company_id, 'Ubah', $m['judul'], '#'.$b->getKey().' · '.$b->namaBaris());

        return back()->with('ok', $m['judul'].': '.$b->namaBaris().' diperbarui.');
    }

    public function hapus(Request $request, string $modul, int $id)
    {
        $m = $this->modul($modul);
        $a = $this->aplikasi();
        Gate::authorize(($m['master'] ?? false) ? "$a.master" : "$a.hapus");
        $b = $m['kelas']::query()->whereKey($id)->firstOrFail();
        $nama = $b->namaBaris();

        DB::transaction(function () use ($b, $modul) {
            $lama = $b->getAttributes();
            $b->delete();
            $this->sesudah($modul, $b, 'Hapus', $lama, $b->company_id);
        });
        $this->catat($b->company_id, 'Hapus', $m['judul'], '#'.$id.' · '.$nama);

        return back()->with('ok', $m['judul'].': '.$nama.' dihapus.');
    }

    /** Isian formulir tervalidasi dan dirapikan. */
    protected function isian(Request $request, string $modul, ?int $c, ?int $abaikan): array
    {
        $k = $this->katalog();
        $m = $k::modul($modul);

        // Huruf kapital dirapikan SEBELUM validasi: keunikan "a-01" dan "A-01" adalah satu kode.
        foreach ($k::kolomIsian($modul) as $kol) {
            if (($kol['besar'] ?? false) && is_string($request->input($kol['k']))) {
                $request->merge([$kol['k'] => mb_strtoupper(trim($request->input($kol['k'])))]);
            }
        }

        $data = $request->validate($k::aturan($modul, $c, $abaikan), [], collect($m['kolom'])->pluck('l', 'k')->all());

        foreach ($k::kolomIsian($modul) as $kol) {
            $v = $data[$kol['k']] ?? null;
            if ($kol['t'] === 'angka' && $v !== null && $v !== '') $data[$kol['k']] = ($kol['des'] ?? 2) === 0 ? (int) round((float) $v) : (float) $v;
            if (is_string($v) && $kol['t'] !== 'angka') $data[$kol['k']] = trim($v) === '' ? null : trim($v);
        }

        return $data;
    }

    /** Ekspor CSV sebuah modul — kolom berlabel seperti tabelnya. */
    public function csv(Request $request, string $modul)
    {
        $m = $this->modul($modul);
        $c = $this->perusahaanAktif($request);
        $q = $this->kueri($m['kelas'], $c);
        foreach ($m['urut'] ?? [] as [$kolom, $arah]) $q->orderBy($kolom, $arah);

        $kolom = $this->katalog()::kolomTampil($modul);
        $judul = array_merge(['ID'], array_map(fn ($k) => $k['l'].(isset($k['satuan']) ? ' ('.$k['satuan'].')' : ''), $kolom), ['Waktu Input']);
        $baris = $q->orderBy('id')->lazy()->map(function ($b) use ($kolom) {
            $r = [$b->getKey()];
            foreach ($kolom as $k) $r[] = self::selAman($this->nilai($b->getAttribute($k['k']), $k));
            $r[] = $b->created_at?->format('Y-m-d H:i');

            return $r;
        });

        return Ekspor::csv($this->aplikasi().'-'.$m['slug'].'-'.now()->format('Ymd'), $judul, $baris);
    }

    /**
     * Sel teks yang diawali = + - @ dibuka spreadsheet sebagai rumus.
     * Isian pengguna (nama customer, catatan) tidak boleh menjadi rumus
     * di komputer orang yang mengunduh ekspornya.
     */
    public static function selAman(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }

    /* ═══════════ log aktivitas ═══════════ */

    public function log(Request $request)
    {
        Gate::authorize($this->aplikasi().'.master');
        $c = $this->perusahaanAktif($request);
        $q = ActivityLog::query()->where('module', $this->aplikasi())
            ->when($c, fn ($q) => $q->where('company_id', $c))
            ->when($request->query('aksi'), fn ($q, $a) => $q->where('action', $a))
            ->when($request->query('cari'), fn ($q, $s) => $q->where(fn ($w) => $w->where('detail', 'like', '%'.addcslashes($s, '%_\\').'%')
                ->orWhere('username', 'like', '%'.addcslashes($s, '%_\\').'%')))
            ->orderByDesc('id');

        return Inertia::render('Aplikasi/Log', $this->bersama($request, $c) + [
            'judul' => 'Log Aktivitas', 'subjudul' => 'Riwayat tambah, ubah, dan hapus data '.$this->katalog()::NAMA.'.',
            'log' => $q->paginate(50)->withQueryString()->through(fn (ActivityLog $l) => [
                'id' => $l->id, 'waktu' => $l->created_at?->format('Y-m-d H:i'), 'pengguna' => $l->username,
                'aksi' => $l->action, 'detail' => $l->detail,
            ]),
            'aksi' => ['Tambah', 'Ubah', 'Hapus', 'Peran'],
            'saring' => ['aksi' => $request->query('aksi'), 'cari' => $request->query('cari')],
        ]);
    }

    /* ═══════════ pengguna & peran ═══════════ */

    /** @return array<string, string> peran => label */
    protected function daftarPeran(): array
    {
        return User::peranAplikasi($this->aplikasi());
    }

    public function pengguna(Request $request)
    {
        Gate::authorize($this->aplikasi().'.master');
        $c = $this->perusahaanAktif($request);
        $kolom = $this->aplikasi().'_role';
        $peran = $this->daftarPeran();

        $akun = User::query()->when($c, fn ($q) => $q->where('company_id', $c))->orderBy('name')->limit(500)
            ->get(['id', 'name', 'email', 'position', 'is_admin', 'active', $kolom])
            ->map(fn (User $u) => ['id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'jabatan' => $u->position,
                'admin' => (bool) $u->is_admin, 'aktif' => (bool) $u->active, 'peran' => $u->{$kolom},
                'efektif' => $u->is_admin ? 'Administrator — akses penuh' : ($peran[$u->{$kolom} ?? ''] ?? 'Bawaan — lihat dan tambah data')]);

        return Inertia::render('Aplikasi/Pengguna', $this->bersama($request, $c) + [
            'judul' => 'Pengguna & Peran', 'subjudul' => 'Peran menentukan siapa yang boleh menambah, mengubah, menghapus, dan mengelola data master.',
            // `akun`, bukan `pengguna`: nama itu prop bersama untuk pengguna yang sedang masuk.
            'akun' => $akun,
            'peran' => collect($peran)->map(fn ($l, $k) => ['nilai' => $k, 'label' => $l])->values()->all(),
        ]);
    }

    public function aturPeran(Request $request, int $user)
    {
        Gate::authorize($this->aplikasi().'.master');
        $kolom = $this->aplikasi().'_role';
        $data = $request->validate(['peran' => ['nullable', Rule::in(array_keys($this->daftarPeran()))]]);

        // Lingkup User membatasi pengguna biasa ke perusahaannya sendiri.
        $u = User::query()->whereKey($user)->firstOrFail();
        if (!$request->user()->isAdmin() && $u->company_id !== $request->user()->company_id) abort(404);

        $u->forceFill([$kolom => $data['peran'] ?: null])->save();
        $label = $this->daftarPeran()[$u->{$kolom} ?? ''] ?? 'bawaan';
        $this->catat($u->company_id, 'Peran', 'Pengguna & Peran', $u->name.' → '.$label);

        return back()->with('ok', 'Peran '.$this->katalog()::NAMA.' '.$u->name.' diperbarui.');
    }
}
