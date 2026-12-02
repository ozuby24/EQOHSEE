<?php

namespace App\Http\Controllers\Propertia;

use App\Http\Controllers\Aplikasi\KatalogController;
use App\Models\Propertia as P;
use App\Models\User;
use App\Support\Aplikasi\Foto;
use App\Support\BerkasUnggah;
use App\Support\Meranti\Geo;
use App\Support\Propertia\{Hitung, Katalog, Peta};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;
use RuntimeException;

/**
 * PROPERTIA — Property Management System developer perumahan.
 *
 * Daftar modulnya dikerjakan mesin bersama (KatalogController). Yang
 * ditulis di sini adalah alur PROPERTIA yang menghubungkan modul-modul
 * itu: booking mengunci kavling, akad menjadikannya terjual, SP3K
 * menandainya, progres tahapan menghitung persen unit, dan pembatalan
 * melepas kavling kembali. Ditambah dasbor, site plan, pipeline lead,
 * simulasi KPR, serta progres & biaya per unit.
 */
class PropertiaController extends KatalogController
{
    protected function katalog(): string
    {
        return Katalog::class;
    }

    /* ═══════════ aturan per modul ═══════════ */

    protected function olah(string $modul, array $data, ?Model $lama, ?int $c): array
    {
        return match ($modul) {
            'booking' => $this->olahBooking($data, $lama, $c),
            'penjualan' => $this->olahPenjualan($data, $lama, $c),
            'kpr' => [...$data, 'angsuran' => Hitung::angsuran((float) (($data['disetujui'] ?? null) ?: ($data['plafon'] ?? 0)), (float) ($data['bunga'] ?? 0), (int) ($data['tenor'] ?? 0))],
            'progres' => $this->olahProgres($data, $lama, $c),
            'lead' => $this->olahLead($data),
            'pembayaran' => [...$data, 'tanggal_bayar' => ($data['tanggal_bayar'] ?? null) ?? ($data['status'] === 'Lunas' ? today()->toDateString() : null)],
            'kasbon' => $this->olahKasbon($data, $lama),
            'material_masuk' => $this->olahMaterialMasuk($data, $c),
            'kavling' => $lama ? $data : [...$data, 'progres' => 0, 'tahap_bangun' => 'Persiapan'],
            'iklan' => [...$data, 'ctr' => self::ctr($data['tayangan'] ?? null, $data['klik'] ?? null)],
            default => $data,
        };
    }

    /** CTR (%) dari klik dan tayangan; kosong bila tayangannya belum ada. */
    public static function ctr(mixed $tayangan, mixed $klik): ?float
    {
        return (int) $tayangan > 0 ? round((int) $klik / (int) $tayangan * 100, 2) : null;
    }

    protected function sesudah(string $modul, Model $baris, string $aksi, array $lama, ?int $c): void
    {
        $kodeLama = $lama['kavling'] ?? null;
        $kodeBaru = $aksi === 'Hapus' ? null : $baris->getAttribute('kavling');

        match ($modul) {
            // Booking hanya boleh melepas kunci booking — kavling terjual dilepas lewat penjualan.
            'booking' => $this->segarkanKavlingDari([$kodeLama, $kodeBaru], $c, ['Booking', 'SP3K']),
            'penjualan' => $this->sesudahPenjualan($baris, $aksi, [$kodeLama, $kodeBaru], $c),
            'kpr' => $this->segarkanKavlingDari([$kodeLama, $kodeBaru], $c, []),
            'progres' => array_map(fn ($k) => $this->hitungProgres($k, $c), array_unique(array_filter([$kodeLama, $kodeBaru]))),
            // Berkasnya dibuang sesudah transaksi tersimpan: hapus yang batal tidak boleh meninggalkan baris tanpa foto.
            'foto' => $aksi === 'Hapus' ? DB::afterCommit(fn () => Foto::buang($lama['foto'] ?? null)) : null,
            default => null,
        };
    }

    private function kavling(?string $kode, ?int $c): ?P\Kavling
    {
        return $kode ? $this->kueri(P\Kavling::class, $c)->where('kode', $kode)->first() : null;
    }

    private function wajibKavling(?string $kode, ?int $c): P\Kavling
    {
        return $this->kavling($kode, $c) ?? throw ValidationException::withMessages(['kavling' => "Kavling {$kode} belum terdaftar di modul Kavling."]);
    }

    private function olahBooking(array $data, ?Model $lama, ?int $c): array
    {
        $data['kedaluwarsa'] ??= \Illuminate\Support\Carbon::parse($data['tanggal'])->addDays(Katalog::MASA_BOOKING)->toDateString();
        if ($data['status'] !== 'Aktif') return $data;

        $kav = $this->wajibKavling($data['kavling'], $c);
        $lain = $this->kueri(P\Booking::class, $c)->where('kavling', $kav->kode)->where('status', 'Aktif')
            ->when($lama, fn ($q) => $q->whereKeyNot($lama->getKey()))->first();
        if ($lain) throw ValidationException::withMessages(['kavling' => "Kavling {$kav->kode} sudah dibooking ({$lain->kode} · {$lain->customer})."]);

        $tetap = $lama && $lama->status === 'Aktif' && $lama->kavling === $kav->kode;
        if (!$tetap && $kav->status !== 'Tersedia') {
            throw ValidationException::withMessages(['kavling' => "Kavling {$kav->kode} berstatus {$kav->status} — hanya kavling Tersedia yang dapat dibooking."]);
        }

        return $data;
    }

    private function olahPenjualan(array $data, ?Model $lama, ?int $c): array
    {
        $kav = $this->wajibKavling($data['kavling'], $c);

        if ($data['status'] !== 'Batal') {
            $lain = $this->kueri(P\Penjualan::class, $c)->where('kavling', $kav->kode)->where('status', '!=', 'Batal')
                ->when($lama, fn ($q) => $q->whereKeyNot($lama->getKey()))->first();
            if ($lain) throw ValidationException::withMessages(['kavling' => "Kavling {$kav->kode} sudah terjual ({$lain->kode} · {$lain->customer})."]);
            if ($kav->status === 'Hold') throw ValidationException::withMessages(['kavling' => "Kavling {$kav->kode} sedang Hold."]);
        }
        if (in_array($data['status'], ['Akad', 'Serah Terima'], true) && empty($data['tanggal_akad'])) {
            throw ValidationException::withMessages(['tanggal_akad' => 'Isi tanggal akad untuk penjualan berstatus '.$data['status'].'.']);
        }

        $data['total'] = Hitung::totalPenjualan((float) $data['harga'], (float) ($data['diskon'] ?? 0), (float) ($data['biaya_tambahan'] ?? 0));

        return $data;
    }

    private function sesudahPenjualan(Model $jual, string $aksi, array $kode, ?int $c): void
    {
        // Penjualan yang berjalan menuntaskan booking kavling yang sama.
        if ($aksi !== 'Hapus' && $jual->status !== 'Batal') {
            $this->kueri(P\Booking::class, $c)->where('kavling', $jual->kavling)->where('status', 'Aktif')->update(['status' => 'Dikonversi']);
        }

        $this->segarkanKavlingDari($kode, $c, ['Booking', 'SP3K', 'Terjual', 'Siap Huni']);
    }

    private function olahProgres(array $data, ?Model $lama, ?int $c): array
    {
        $kav = $this->wajibKavling($data['kavling'], $c);
        $ganda = $this->kueri(P\Progres::class, $c)->where('kavling', $kav->kode)->where('tahap', $data['tahap'])
            ->when($lama, fn ($q) => $q->whereKeyNot($lama->getKey()))->exists();
        if ($ganda) throw ValidationException::withMessages(['tahap' => "Tahap {$data['tahap']} kavling {$kav->kode} sudah dicatat — ubah baris yang ada."]);

        if ($data['status'] === 'Selesai') {
            $data['persen'] = 100;
            $data['selesai'] ??= today()->toDateString();
        } elseif ($data['status'] === 'Belum Mulai') {
            $data['persen'] = 0;
        }

        return $data;
    }

    private function olahLead(array $data): array
    {
        if ($data['tahap'] === 'Batal' && blank($data['alasan_batal'] ?? null)) {
            throw ValidationException::withMessages(['alasan_batal' => 'Isi alasan lead batal — dipakai membaca kualitas sumber lead.']);
        }

        return $data;
    }

    private function olahKasbon(array $data, ?Model $lama): array
    {
        $berubah = !$lama || $lama->status !== $data['status'];

        // Pengajuan dari lapangan tidak dapat menyetujui dirinya sendiri.
        if ($berubah && $data['status'] !== 'Diajukan' && !Gate::allows('propertia.ubah')) {
            throw ValidationException::withMessages(['status' => 'Kasbon baru selalu berstatus Diajukan; persetujuan oleh staf atau pengelola.']);
        }
        if ($berubah && in_array($data['status'], ['Disetujui', 'Dibayar', 'Lunas'], true) && blank($lama?->disetujui_oleh)) {
            $data['disetujui_oleh'] = mb_substr((string) auth()->user()?->name, 0, 100);
        }
        if ($data['status'] === 'Lunas' && blank($data['dilunasi'] ?? null)) $data['dilunasi'] = $data['jumlah'];
        if (($data['dilunasi'] ?? 0) > $data['jumlah']) {
            throw ValidationException::withMessages(['dilunasi' => 'Pelunasan melebihi jumlah kasbon.']);
        }

        return $data;
    }

    private function olahMaterialMasuk(array $data, ?int $c): array
    {
        if (blank($data['harga_satuan'] ?? null)) {
            $data['harga_satuan'] = $this->kueri(P\Material::class, $c)->where('nama', $data['material'])->value('harga_standar');
        }
        $data['total'] = (int) round((float) $data['jumlah'] * (float) ($data['harga_satuan'] ?? 0));

        return $data;
    }

    /**
     * Status kavling diturunkan dari transaksinya: penjualan akad →
     * Terjual (Siap Huni bila progres 100%), penjualan atau booking yang
     * berjalan → Booking, atau SP3K bila bank sudah menerbitkannya. Tanpa
     * transaksi, hanya status di $bolehLepas yang kembali Tersedia —
     * kavling Hold atau terjual yang dicatat tangan tidak dilepas
     * karena booking lama dibatalkan.
     */
    private function segarkanKavlingDari(array $kode, ?int $c, array $bolehLepas): void
    {
        foreach (array_unique(array_filter($kode)) as $k) {
            $kav = $this->kavling($k, $c);
            if (!$kav) continue;

            $jual = $this->kueri(P\Penjualan::class, $c)->where('kavling', $k)->where('status', '!=', 'Batal')->orderByDesc('tanggal')->first();
            $book = $this->kueri(P\Booking::class, $c)->where('kavling', $k)->where('status', 'Aktif')->orderByDesc('tanggal')->first();
            $sp3k = $this->kueri(P\Kpr::class, $c)->where('kavling', $k)->whereIn('status', ['SP3K Terbit', 'Akad'])->exists();

            if ($jual && in_array($jual->status, ['Akad', 'Serah Terima'], true)) $status = ($kav->progres ?? 0) >= 100 ? 'Siap Huni' : 'Terjual';
            elseif ($jual || $book) $status = $sp3k ? 'SP3K' : 'Booking';
            elseif (in_array($kav->status, $bolehLepas, true)) $status = 'Tersedia';
            else continue;

            $kav->forceFill([
                'status' => $status,
                'customer' => $status === 'Tersedia' ? null : ($jual->customer ?? $book->customer ?? $kav->customer),
            ])->save();
        }
    }

    /** Progres unit = bobot tahap terakhir yang selesai; unit terjual 100% menjadi Siap Huni. */
    private function hitungProgres(string $kode, ?int $c): void
    {
        $kav = $this->kavling($kode, $c);
        if (!$kav) return;

        [$tahap, $persen] = Hitung::progresUnit($this->kueri(P\Progres::class, $c)->where('kavling', $kode)->where('status', 'Selesai')->pluck('tahap')->all());
        $status = match (true) {
            $persen >= 100 && $kav->status === 'Terjual' => 'Siap Huni',
            $persen < 100 && $kav->status === 'Siap Huni' => 'Terjual',
            default => $kav->status,
        };

        $kav->forceFill(['progres' => $persen, 'tahap_bangun' => $tahap, 'status' => $status])->save();
    }

    protected function saran(string $nama, ?int $c): Collection
    {
        $nilai = fn (string $kelas, string $kolom) => $this->kueri($kelas, $c)->whereNotNull($kolom)->distinct()->orderBy($kolom)->limit(1000)->pluck($kolom);

        return match ($nama) {
            'proyek' => $nilai(P\Proyek::class, 'nama'),
            'tipe' => $nilai(P\TipeRumah::class, 'nama'),
            'kavling' => $nilai(P\Kavling::class, 'kode'),
            'blok' => $nilai(P\Kavling::class, 'blok'),
            'customer' => $nilai(P\Customer::class, 'nama'),
            'bank' => $nilai(P\Bank::class, 'nama'),
            'notaris' => $nilai(P\Notaris::class, 'nama'),
            'material' => $nilai(P\Material::class, 'nama'),
            'supplier' => $nilai(P\Supplier::class, 'nama'),
            'tukang' => $nilai(P\Tukang::class, 'nama'),
            'campaign' => $nilai(P\Campaign::class, 'nama'),
            'marketing' => User::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('active', true)->orderBy('name')->limit(300)->pluck('name'),
            default => collect(),
        };
    }

    /* ═══════════ dasbor ═══════════ */

    public function index(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $ambil = fn (string $kelas) => $this->kueri($kelas, $c)->get();

        return Inertia::render('Propertia/Dasbor', $this->bersama($request, $c) + [
            'subjudul' => 'Dari lead masuk, booking kavling, berkas KPR, akad, sampai progres pembangunan — '.$this->namaPerusahaan($c).'.',
            'dasbor' => Hitung::dasbor([
                'kavling' => $ambil(P\Kavling::class), 'lead' => $ambil(P\Lead::class), 'booking' => $ambil(P\Booking::class),
                'penjualan' => $ambil(P\Penjualan::class), 'pembayaran' => $ambil(P\Pembayaran::class), 'kpr' => $ambil(P\Kpr::class),
                'legal' => $ambil(P\Legal::class), 'kasbon' => $ambil(P\Kasbon::class), 'campaign' => $ambil(P\Campaign::class),
            ], today()),
            'warnaKavling' => Katalog::WARNA_KAVLING,
            'izin' => $this->izin(),
        ]);
    }

    /* ═══════════ site plan ═══════════ */

    public function sitePlan(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $kavling = $this->kueri(P\Kavling::class, $c)->get();
        $proyek = $kavling->pluck('proyek')->filter()->unique()->sort(fn ($a, $b) => strnatcasecmp($a, $b))->values();
        $pilih = (string) $request->query('proyek', '');
        if (!$proyek->contains($pilih)) $pilih = (string) ($proyek->first() ?? '');
        $diProyek = $kavling->where('proyek', $pilih);

        return Inertia::render('Propertia/SitePlan', $this->bersama($request, $c) + [
            'judul' => 'Site Plan', 'subjudul' => 'Peta kavling per blok — warnanya status terkini, klik untuk rincian unit.',
            'proyek' => $proyek->all(), 'pilihan' => $pilih,
            'blok' => $diProyek->groupBy('blok')->sortKeys(SORT_NATURAL)->map(fn ($g, $blok) => [
                'blok' => $blok,
                'kavling' => $g->sortBy([fn ($a, $b) => ($a->nomor ?? PHP_INT_MAX) <=> ($b->nomor ?? PHP_INT_MAX), fn ($a, $b) => strnatcasecmp($a->kode, $b->kode)])
                    ->map(fn (P\Kavling $k) => $k->only(['id', 'kode', 'nomor', 'tipe', 'status', 'harga', 'customer', 'progres', 'tahap_bangun', 'luas_tanah', 'luas_bangunan', 'hadap', 'hook']))->values()->all(),
            ])->values()->all(),
            'ringkas' => collect(Katalog::STATUS_KAVLING)->map(fn ($s) => ['status' => $s, 'n' => $diProyek->where('status', $s)->count(), 'warna' => Katalog::WARNA_KAVLING[$s]])->all(),
        ]);
    }

    /* ═══════════ pipeline lead ═══════════ */

    public function pipeline(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $lead = $this->kueri(P\Lead::class, $c)->orderByDesc('tanggal')->orderByDesc('id')->limit(2000)->get();

        return Inertia::render('Propertia/Pipeline', $this->bersama($request, $c) + [
            'judul' => 'Pipeline Penjualan', 'subjudul' => 'Sembilan tahap dari lead baru sampai akad. Geser kartu dengan tombol panah; pesan WhatsApp diambil dari Template WhatsApp.',
            'tahap' => Katalog::TAHAP_LEAD,
            'lead' => $lead->map(fn (P\Lead $l) => $l->only(['id', 'nama', 'telepon', 'sumber', 'proyek', 'tipe_minat', 'anggaran', 'tahap', 'marketing']) + [
                'tanggal' => $l->tanggal?->format('Y-m-d'), 'tindak_lanjut' => $l->tindak_lanjut?->format('Y-m-d'),
                'wa' => \App\Support\Ekspor::nomorWa($l->telepon),
            ])->all(),
            'template' => $this->kueri(P\TemplateWa::class, $c)->where('status', 'Aktif')->orderBy('nama')->get(['nama', 'pemicu', 'isi'])->all(),
            'izin' => $this->izin(),
        ]);
    }

    public function pindahTahap(Request $request, int $id)
    {
        Gate::authorize('propertia.ubah');
        $data = $request->validate(['tahap' => ['required', Rule::in(Katalog::TAHAP_LEAD)], 'alasan_batal' => ['nullable', 'string', 'max:300']]);
        $l = P\Lead::query()->whereKey($id)->firstOrFail();
        $this->olahLead($data + ['alasan_batal' => $l->alasan_batal]);

        $dari = $l->tahap;
        $l->forceFill(array_filter($data, fn ($v) => $v !== null))->save();
        $this->catat($l->company_id, 'Ubah', 'Pipeline', "{$l->nama}: {$dari} → {$l->tahap}");

        return back()->with('ok', "{$l->nama} dipindah ke {$l->tahap}.");
    }

    /* ═══════════ simulasi KPR ═══════════ */

    public function simulasi(Request $request)
    {
        $c = $this->perusahaanAktif($request);

        return Inertia::render('Propertia/Simulasi', $this->bersama($request, $c) + [
            'judul' => 'Simulasi KPR', 'subjudul' => 'Angsuran anuitas dari harga, uang muka, bunga, dan tenor — sama dengan kalkulator di website PROPERTIA.',
            'tipe' => $this->kueri(P\TipeRumah::class, $c)->where('status', '!=', 'Nonaktif')->orderBy('harga_dasar')->get(['nama', 'proyek', 'harga_dasar'])->all(),
            'bank' => $this->kueri(P\Bank::class, $c)->where('status', '!=', 'Nonaktif')->orderBy('nama')->get(['nama', 'bunga'])->all(),
        ]);
    }

    /* ═══════════ progres & biaya per unit ═══════════ */

    public function unit(Request $request)
    {
        $c = $this->perusahaanAktif($request);

        return Inertia::render('Propertia/Unit', $this->bersama($request, $c) + [
            'judul' => 'Progres & Biaya per Unit',
            'subjudul' => 'Progres berbobot, realisasi biaya terhadap anggaran, dan material yang dipakai melebihi standar lebih dari '.Katalog::AMBANG_MATERIAL.'%.',
            'unit' => Hitung::perUnit(
                $this->kueri(P\Kavling::class, $c)->get(), $this->kueri(P\Biaya::class, $c)->get(),
                $this->kueri(P\MaterialPakai::class, $c)->get(), $this->kueri(P\Material::class, $c)->get(), today(),
            ),
            'tahap' => Katalog::TAHAP_BANGUN,
        ]);
    }

    /* ═══════════ peta satelit — KMZ, KML, GeoJSON ═══════════ */

    /** Proyek terpilih di halaman peta/studio: ?proyek=, atau yang pertama. @return array{0: Collection, 1: string} */
    private function pilihProyek(Request $request, Collection $proyek): array
    {
        $proyek = $proyek->filter()->unique()->sort(fn ($a, $b) => strnatcasecmp($a, $b))->values();
        $pilih = (string) $request->query('proyek', '');

        return [$proyek, $proyek->contains($pilih) ? $pilih : (string) ($proyek->first() ?? '')];
    }

    /**
     * Fitur peta satu proyek, digabung dengan status dan luas tanah kavlingnya.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fiturPeta(?int $c, string $proyek, ?int $maksTitik = null): Collection
    {
        $kavling = $this->kueri(P\Kavling::class, $c)->get()->keyBy(fn (P\Kavling $k) => mb_strtoupper($k->kode));

        return $this->kueri(P\Peta::class, $c)
            ->when($proyek !== '', fn ($q) => $q->where(fn ($w) => $w->where('proyek', $proyek)->orWhereNull('proyek')))
            ->orderBy('id')->get()
            ->map(function (P\Peta $f) use ($kavling, $maksTitik) {
                $k = $f->kavling ? $kavling->get(mb_strtoupper($f->kavling)) : null;

                return [
                    'id' => $f->id, 'nama' => $f->nama, 'kategori' => $f->kategori ?: 'Lainnya', 'kavling' => $k?->kode ?? $f->kavling,
                    'tersambung' => $k !== null, 'luas' => $f->luas, 'keterangan' => $f->keterangan, 'sumber' => $f->sumber,
                    'status' => $k?->status, 'tipe' => $k?->tipe, 'harga' => $k?->harga, 'luas_tanah' => $k?->luas_tanah,
                    'luas_bangunan' => $k?->luas_bangunan, 'progres' => $k?->progres, 'tahap_bangun' => $k?->tahap_bangun,
                    'selisih' => $k ? Peta::selisih($f->luas, $k->luas_tanah) : null,
                    'geometri' => Geo::untukPeta($f->geojson, $maksTitik),
                ];
            })
            ->filter(fn ($f) => $f['geometri'] !== null)->values();
    }

    public function peta(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        [$proyek, $pilih] = $this->pilihProyek($request, $this->kueri(P\Peta::class, $c)->pluck('proyek')
            ->merge($this->kueri(P\Kavling::class, $c)->pluck('proyek')));
        $fitur = $this->fiturPeta($c, $pilih);
        $kav = $fitur->where('kategori', 'Kavling');
        $kodeTerpeta = $kav->where('tersambung', true)->pluck('kavling')->map(fn ($k) => mb_strtoupper($k))->all();
        $belum = $this->kueri(P\Kavling::class, $c)->when($pilih !== '', fn ($q) => $q->where('proyek', $pilih))->orderBy('kode')->pluck('kode')
            ->reject(fn ($k) => in_array(mb_strtoupper($k), $kodeTerpeta, true))->values();

        return Inertia::render('Propertia/PetaSatelit', $this->bersama($request, $c) + [
            'judul' => 'Peta Satelit', 'subjudul' => 'Batas kavling di atas citra satelit, berwarna status terkini. Unggah KMZ, KML, atau GeoJSON dari surveyor; ekspor KMZ untuk dibuka di Google Earth.',
            'proyek' => $proyek->all(), 'pilihan' => $pilih,
            'fitur' => $fitur->all(),
            'ringkas' => [
                'kawasan' => (int) $fitur->where('kategori', 'Batas Kawasan')->sum('luas'),
                'kavling' => $kav->count(), 'tersambung' => $kav->where('tersambung', true)->count(),
                'luasKavling' => (int) $kav->sum('luas'),
                'selisih' => $kav->filter(fn ($f) => $f['selisih'] !== null && abs($f['selisih']) > Peta::AMBANG_SELISIH)->count(),
                'status' => collect(Katalog::STATUS_KAVLING)->map(fn ($s) => ['status' => $s, 'n' => $kav->where('status', $s)->count(), 'warna' => Katalog::WARNA_KAVLING[$s]])
                    ->filter(fn ($r) => $r['n'] > 0)->values()->all(),
            ],
            'belumTerpeta' => $belum->all(),
            'ambangSelisih' => Peta::AMBANG_SELISIH,
            'warnaStatus' => Katalog::WARNA_KAVLING, 'warnaKategori' => Katalog::WARNA_PETA, 'kategori' => Katalog::KATEGORI_PETA,
            'ubin' => Geo::ubin(),
            'izin' => $this->izin(Katalog::modul('peta')),
        ]);
    }

    public function unggahPeta(Request $request)
    {
        Gate::authorize('propertia.tambah');
        $request->validate([
            'berkas' => ['required', 'file', 'max:20480'],
            'proyek' => ['nullable', 'string', 'max:150'],
            'ganti' => ['nullable', 'boolean'],
        ], [], ['berkas' => 'berkas peta']);

        $berkas = $request->file('berkas');
        $nama = BerkasUnggah::namaAman($berkas->getClientOriginalName(), strtolower($berkas->getClientOriginalExtension()) ?: 'kml', 'peta');
        if (!preg_match('/\.(kml|kmz|geojson|json|xml)$/i', $nama)) {
            return back()->withErrors(['berkas' => 'Format tidak dikenali. Gunakan .kmz, .kml, atau .geojson.']);
        }

        try {
            $fitur = Geo::bacaBerkas($berkas->getRealPath(), $nama);
        } catch (RuntimeException $e) {
            return back()->withErrors(['berkas' => $e->getMessage()]);
        }
        if (!$fitur) return back()->withErrors(['berkas' => 'Tidak ada placemark atau geometri pada berkas.']);

        /* Tanpa perusahaan, "ganti peta" akan menghapus proyek bernama sama
           di semua perusahaan — administrator memilih perusahaannya dulu. */
        $c = $this->perusahaanSimpan($request);
        if ($c === null) return back()->withErrors(['berkas' => 'Pilih perusahaan lebih dulu.']);
        $proyek = trim((string) $request->input('proyek', '')) ?: null;
        $indeks = Peta::indeksKode($this->kueri(P\Kavling::class, $c)->when($proyek, fn ($q) => $q->where('proyek', $proyek))->pluck('kode'));
        $baris = Peta::keBaris($fitur, $indeks, $nama, $proyek);
        if (!$baris) return back()->withErrors(['berkas' => 'Berkas hanya berisi label — tidak ada batas kavling yang dapat disimpan.']);

        $dihapus = 0;
        DB::transaction(function () use ($request, $c, $proyek, $baris, &$dihapus) {
            if ($request->boolean('ganti')) {
                $dihapus = $this->kueri(P\Peta::class, $c)->when($proyek, fn ($q) => $q->where('proyek', $proyek), fn ($q) => $q->whereNull('proyek'))->delete();
            }
            foreach ($baris as $b) P\Peta::create($b + ['company_id' => $c, 'user_id' => $request->user()->id]);
        });

        $kav = collect($baris)->where('kategori', 'Kavling');
        $sambung = $kav->whereNotNull('kavling')->count();
        $this->catat($c, 'Tambah', 'Peta Kavling', $nama.' · '.count($baris).' fitur, '.$sambung.' kavling tersambung'.($dihapus ? ', '.$dihapus.' fitur lama diganti' : ''));

        $pesan = count($baris).' fitur dari '.$nama.' tersimpan · '.$sambung.' kavling tersambung';
        if ($kav->count() > $sambung) $pesan .= ' · '.($kav->count() - $sambung).' placemark berbentuk kavling belum cocok dengan kode mana pun';

        return back()->with('ok', $pesan.'.');
    }

    public function kmz(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        [, $pilih] = $this->pilihProyek($request, $this->kueri(P\Peta::class, $c)->pluck('proyek'));
        $fitur = $this->fiturPeta($c, $pilih);

        // Belum ada fitur: tetap KMZ yang sah (dokumen kosong), bukan 404 — tautan unduhannya selalu berujung berkas.
        $judul = ($pilih ?: 'Peta Kavling').' — Site Plan';
        $kml = Peta::kml($judul, $fitur->all(), ($fitur->isEmpty() ? 'Belum ada batas kavling — unggah KMZ dari surveyor di halaman Peta Satelit. ' : '')
            .'Diekspor dari EQOHSEE · PROPERTIA, '.now()->translatedFormat('j F Y H:i').'. Warna kavling menunjukkan status saat diekspor.');
        $berkas = \Illuminate\Support\Str::slug($pilih ?: 'peta-kavling').'-'.now()->format('Ymd').'.kmz';

        return response(Peta::kmz($kml), 200, [
            'Content-Type' => 'application/vnd.google-earth.kmz',
            'Content-Disposition' => 'attachment; filename="'.$berkas.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function geojson(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        [, $pilih] = $this->pilihProyek($request, $this->kueri(P\Peta::class, $c)->pluck('proyek'));
        $fitur = $this->fiturPeta($c, $pilih)->map(fn ($f) => ['type' => 'Feature', 'geometry' => $f['geometri'], 'properties' => [
            'nama' => $f['nama'], 'kategori' => $f['kategori'], 'kode' => $f['kavling'], 'status' => $f['status'], 'tipe' => $f['tipe'],
            'luas_m2' => $f['luas'], 'luas_tanah_data' => $f['luas_tanah'],
        ]])->all();

        return response()->json(['type' => 'FeatureCollection', 'features' => $fitur], 200, [
            'Content-Disposition' => 'attachment; filename="'.\Illuminate\Support\Str::slug($pilih ?: 'peta-kavling').'-'.now()->format('Ymd').'.geojson"',
        ], JSON_UNESCAPED_UNICODE);
    }

    /* ═══════════ galeri kegiatan ═══════════ */

    /** @return array<string, mixed> */
    private function fotoHalaman(P\Foto $f): array
    {
        return [
            'id' => $f->id, 'url' => Foto::url($f, 'ppf'), 'tanggal' => $f->tanggal?->format('Y-m-d'), 'judul' => $f->judul,
            'kategori' => $f->kategori, 'jenis' => $f->jenis, 'proyek' => $f->proyek, 'kavling' => $f->kavling,
            'publikasi' => $f->publikasi, 'keterangan' => $f->keterangan, 'lebar' => $f->lebar, 'tinggi' => $f->tinggi,
        ];
    }

    public function galeri(Request $request)
    {
        $c = $this->perusahaanAktif($request);

        return Inertia::render('Propertia/Galeri', $this->bersama($request, $c) + [
            'judul' => 'Galeri Kegiatan', 'subjudul' => 'Foto progres, serah terima kunci, open house, dan fasilitas. Foto berizin publikasi menjadi pilihan gambar di Studio Iklan.',
            'foto' => $this->kueri(P\Foto::class, $c)->orderByDesc('tanggal')->orderByDesc('id')->limit(600)->get()->map(fn (P\Foto $f) => $this->fotoHalaman($f))->all(),
            'kategori' => Katalog::KATEGORI_FOTO, 'jenis' => Katalog::JENIS_FOTO,
            'saranProyek' => $this->saran('proyek', $c)->values()->all(), 'saranKavling' => $this->saran('kavling', $c)->values()->all(),
            'maksSekali' => Foto::MAKS_SEKALI,
            'izin' => $this->izin(Katalog::modul('foto')),
        ]);
    }

    public function unggahFoto(Request $request)
    {
        Gate::authorize('propertia.tambah');
        $request->validate([
            'foto' => ['required', 'array', 'min:1', 'max:'.Foto::MAKS_SEKALI],
            'foto.*' => ['required', 'file', ...Foto::ATURAN],
            'tanggal' => ['required', 'date'],
            'judul' => ['required', 'string', 'max:150'],
            'kategori' => ['required', Rule::in(Katalog::KATEGORI_FOTO)],
            'jenis' => ['required', Rule::in(Katalog::JENIS_FOTO)],
            'publikasi' => ['required', Rule::in(['Boleh', 'Internal'])],
            'proyek' => ['nullable', 'string', 'max:150'],
            'kavling' => ['nullable', 'string', 'max:40'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ], [], BerkasUnggah::namaAtribut($request, 'foto') + ['foto' => 'foto']);

        abort_unless(BerkasUnggah::diskCukup(BerkasUnggah::ukuranKiriman($request, 'foto')), 507, 'Ruang penyimpanan server hampir penuh.');

        $c = $this->perusahaanSimpan($request);
        if ($c === null) return back()->withErrors(['foto' => 'Pilih perusahaan lebih dulu.']);
        $isi = [
            'tanggal' => $request->input('tanggal'), 'judul' => trim((string) $request->input('judul')),
            'kategori' => $request->input('kategori'), 'jenis' => $request->input('jenis'), 'publikasi' => $request->input('publikasi'),
            'proyek' => trim((string) $request->input('proyek', '')) ?: null,
            'kavling' => ($k = mb_strtoupper(trim((string) $request->input('kavling', '')))) !== '' ? $k : null,
            'keterangan' => trim((string) $request->input('keterangan', '')) ?: null,
        ];

        $n = 0;
        foreach ((array) $request->file('foto') as $f) {
            if (!$f instanceof \Illuminate\Http\UploadedFile || !($simpan = Foto::simpan($f, 'propertia/foto'))) continue;
            P\Foto::create($isi + $simpan + ['company_id' => $c, 'user_id' => $request->user()->id]);
            $n++;
        }
        $this->catat($c, 'Tambah', 'Foto Kegiatan', $isi['judul'].' · '.$n.' foto');

        return back()->with('ok', $n.' foto "'.$isi['judul'].'" tersimpan di Galeri Kegiatan.');
    }

    /* ═══════════ studio iklan ═══════════ */

    public function studio(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        [$proyek, $pilih] = $this->pilihProyek($request, $this->kueri(P\Proyek::class, $c)->pluck('nama')
            ->merge($this->kueri(P\Kavling::class, $c)->pluck('proyek')));
        $dataProyek = $this->kueri(P\Proyek::class, $c)->where('nama', $pilih)->first();
        $kavling = $this->kueri(P\Kavling::class, $c)->when($pilih !== '', fn ($q) => $q->where('proyek', $pilih))->get();
        $bunga = (float) ($this->kueri(P\Bank::class, $c)->where('status', '!=', 'Nonaktif')->min('bunga') ?: 7.5);

        $tipe = $this->kueri(P\TipeRumah::class, $c)->when($pilih !== '', fn ($q) => $q->where('proyek', $pilih))->where('status', '!=', 'Nonaktif')
            ->orderBy('harga_dasar')->get()->map(function (P\TipeRumah $t) use ($kavling, $bunga) {
                $unit = $kavling->where('tipe', $t->nama);
                $sisa = $unit->where('status', 'Tersedia');
                $harga = (int) ($sisa->min('harga') ?: $t->harga_dasar);

                return [
                    'nama' => $t->nama, 'luas_tanah' => $t->luas_tanah, 'luas_bangunan' => $t->luas_bangunan, 'kamar_tidur' => $t->kamar_tidur,
                    'kamar_mandi' => $t->kamar_mandi, 'lantai' => $t->lantai, 'harga' => $harga, 'unit' => $unit->count(), 'tersedia' => $sisa->count(),
                    // Simulasi KPR yang tertulis di iklan: DP 10%, 20 tahun, bunga bank termurah yang aktif.
                    'angsuran' => Hitung::angsuran($harga * 0.9, $bunga, 240),
                    'kode' => $sisa->sortBy('kode', SORT_NATURAL)->pluck('kode')->take(8)->values()->all(),
                ];
            })->values();

        // "Rumah yang sudah terjual": SP3K, akad, dan siap huni — booking belum tentu mulai dibangun.
        $bangun = $kavling->filter(fn ($k) => in_array($k->status, ['SP3K', 'Terjual', 'Siap Huni'], true));
        $sedang = $bangun->filter(fn ($k) => $k->progres > 0 && $k->progres < 100);
        $foto = $this->kueri(P\Foto::class, $c)->where('publikasi', 'Boleh')
            ->when($pilih !== '', fn ($q) => $q->where(fn ($w) => $w->where('proyek', $pilih)->orWhereNull('proyek')))
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(120)->get();

        return Inertia::render('Propertia/Studio', $this->bersama($request, $c) + [
            'judul' => 'Studio Iklan', 'subjudul' => 'Kartu iklan siap unggah ke LinkedIn dari data proyek: unit tersedia, progres pembangunan, site plan, dan momen kegiatan — lengkap dengan caption yang dapat disunting.',
            'proyek' => $proyek->all(), 'pilihan' => $pilih,
            'infoProyek' => [
                'nama' => $pilih, 'kota' => $dataProyek?->kota, 'alamat' => $dataProyek?->alamat, 'status' => $dataProyek?->status,
                'kavling' => $kavling->count(), 'tersedia' => $kavling->where('status', 'Tersedia')->count(),
                'terjual' => $kavling->whereIn('status', ['SP3K', 'Terjual', 'Siap Huni'])->count(), 'booking' => $kavling->where('status', 'Booking')->count(),
                'siapHuni' => $kavling->where('status', 'Siap Huni')->count(),
                'dibangun' => $sedang->count(), 'progresRata' => $bangun->count() ? (int) round($bangun->avg('progres')) : 0,
                'selesaiBangun' => $bangun->where('progres', '>=', 100)->count(),
                'tahap' => $sedang->groupBy('tahap_bangun')->map->count()->sortDesc()->all(),
            ],
            'tipe' => $tipe->all(),
            'bunga' => $bunga,
            'foto' => $foto->map(fn (P\Foto $f) => $this->fotoHalaman($f))->all(),
            'peta' => $this->fiturPeta($c, $pilih, 400)->map(fn ($f) => [
                'nama' => $f['nama'], 'kategori' => $f['kategori'], 'kavling' => $f['kavling'], 'status' => $f['status'], 'luas' => $f['luas'], 'geometri' => $f['geometri'],
            ])->all(),
            'warnaStatus' => Katalog::WARNA_KAVLING, 'warnaKategori' => Katalog::WARNA_PETA,
            'ubin' => Geo::ubin(),
            'perusahaanNama' => $this->namaPerusahaan($c),
            'iklan' => $this->kueri(P\Iklan::class, $c)->orderByDesc('tanggal')->orderByDesc('id')->limit(6)
                ->get(['id', 'tanggal', 'judul', 'saluran', 'templat', 'status', 'tayangan', 'klik', 'lead', 'ctr'])
                ->map(fn (P\Iklan $i) => $i->only(['id', 'judul', 'saluran', 'templat', 'status', 'tayangan', 'klik', 'lead', 'ctr']) + ['tanggal' => $i->tanggal?->format('Y-m-d')])->all(),
            'izin' => $this->izin(Katalog::modul('iklan')),
        ]);
    }
}
