<?php

namespace App\Http\Controllers\Crocolie;

use App\Http\Controllers\Aplikasi\KatalogController;
use App\Models\Crocolie as C;
use App\Support\Crocolie\{Hitung, Katalog};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;

/**
 * Crocolie Garage — sisi kerja toko thrift preloved satu-penjual.
 *
 * Daftar modulnya dikerjakan mesin bersama (KatalogController). Yang
 * ditulis di sini aturan toko Crocolie: barang satu-satunya per SKU,
 * syarat tayang AC-08, drop yang terkunci sampai jam rilis, pesanan yang
 * menahan dan melepas barangnya, komplain 2×24 jam, dan voucher. Ditambah
 * dasbor, antrean kemas, serta label kirim.
 */
class CrocolieController extends KatalogController
{
    protected function katalog(): string
    {
        return Katalog::class;
    }

    /* ═══════════ aturan per modul ═══════════ */

    protected function olah(string $modul, array $data, ?Model $lama, ?int $c): array
    {
        return match ($modul) {
            'produk' => $this->olahProduk($data, $lama),
            'pesanan' => $this->olahPesanan($data, $lama, $c),
            'komplain' => $this->olahKomplain($data, $lama, $c),
            'voucher' => $this->olahVoucher($data),
            default => $data,
        };
    }

    protected function sesudah(string $modul, Model $baris, string $aksi, array $lama, ?int $c): void
    {
        if ($modul === 'pesanan') $this->sesudahPesanan($baris, $aksi, $lama, $c);
        if ($modul === 'komplain' && $aksi !== 'Hapus') $this->sesudahKomplain($baris, $c);
    }

    private static function tolak(string $kolom, string $pesan): never
    {
        throw ValidationException::withMessages([$kolom => $pesan]);
    }

    /** AC-08: barang baru dapat tayang bila grade, ukuran, dan fotonya lengkap. */
    private function olahProduk(array $data, ?Model $lama): array
    {
        $tertahan = $lama?->pesanan;
        if ($tertahan && $data['status'] !== $lama->status) {
            self::tolak('status', "Barang ini ada di pesanan {$tertahan} — status mengikuti pesanannya. Batalkan pesanan untuk mengembalikannya ke etalase.");
        }
        if (!$tertahan && $data['status'] === 'Dipesan') self::tolak('status', 'Status Dipesan diatur oleh pesanan.');

        if ($data['status'] === 'Tersedia') {
            $kurang = [];
            foreach (['grade' => 'Isi grade kondisi.', 'ukuran_label' => 'Isi ukuran label.', 'ukuran_cm' => 'Isi ukuran dalam cm.', 'foto_depan' => 'Sertakan foto tampak depan.'] as $k => $p) {
                if (blank($data[$k] ?? null)) $kurang[$k] = $p;
            }
            if (($data['grade'] ?? null) === 'C' && blank($data['catatan_cacat'] ?? null)) $kurang['catatan_cacat'] = 'Grade C wajib punya catatan cacat.';
            if (in_array($data['grade'] ?? null, ['B', 'C'], true) && blank($data['foto_cacat'] ?? null)) $kurang['foto_cacat'] = 'Grade B/C wajib menyertakan foto area pudar atau cacat.';
            if ($kurang) throw ValidationException::withMessages($kurang);

            if (!$lama || $lama->status !== 'Tersedia') $data['terbit'] = now();
        }

        if ($data['status'] === 'Terjual') $data['terjual'] = $lama?->terjual ?? now();
        elseif (!$tertahan) $data['terjual'] = null;

        return $data;
    }

    private function olahPesanan(array $data, ?Model $lama, ?int $c): array
    {
        $sku = Hitung::daftarSku($data['barang'] ?? '');
        if (!$sku) self::tolak('barang', 'Isi SKU barang yang dipesan.');
        $data['barang'] = implode(', ', $sku);

        $produk = $this->kueri(C\Produk::class, $c)->whereIn('sku', $sku)->get()->keyBy('sku');
        if ($hilang = array_diff($sku, $produk->keys()->all())) self::tolak('barang', 'SKU belum terdaftar: '.implode(', ', $hilang).'.');

        $berjalan = !in_array($data['status'], Katalog::PESANAN_BERHENTI, true);
        $kodeLama = $lama?->kode;

        if ($berjalan) {
            $drop = $this->kueri(C\Drop::class, $c)->get()->keyBy(fn ($d) => mb_strtolower($d->nama));
            foreach ($produk as $s => $p) {
                if ($p->pesanan && $p->pesanan !== $kodeLama) self::tolak('barang', "{$s} sudah ada di pesanan {$p->pesanan} — setiap barang hanya ada satu.");
                if ($p->pesanan === $kodeLama && $kodeLama) continue;   // sudah ditahan pesanan ini
                if ($p->status !== 'Tersedia') self::tolak('barang', "{$s} berstatus {$p->status}, bukan Tersedia.");
                $rilis = $p->drop ? $drop->get(mb_strtolower($p->drop))?->rilis : null;
                if ($rilis && $rilis->gt(now())) self::tolak('barang', "{$s} ada di {$p->drop} yang baru dapat dipesan ".$rilis->translatedFormat('j M Y H:i').'.');
            }

            if (!$lama || $lama->pelanggan !== $data['pelanggan']) {
                $diblokir = $this->kueri(C\Pelanggan::class, $c)->where('nama', $data['pelanggan'])->where('status', 'Diblokir')->exists();
                if ($diblokir) self::tolak('pelanggan', "Pelanggan {$data['pelanggan']} diblokir.");
            }
        }

        $subtotal = (int) $produk->sum('harga');
        $data['subtotal'] = $subtotal;
        $data['diskon'] = filled($data['voucher'] ?? null) ? $this->diskon($data, $lama, $subtotal, $c) : 0;
        $data['total'] = Hitung::total($subtotal, (int) ($data['ongkir'] ?? 0), (int) ($data['asuransi'] ?? 0), $data['diskon']);

        $s = $data['status'];
        $kurir = $data['kurir'] ?? null;
        if (in_array($s, ['Dikirim', 'Diterima', 'Selesai'], true) && $kurir !== 'Ambil Sendiri' && blank($data['resi'] ?? null)) {
            self::tolak('resi', 'Isi nomor resi sebelum pesanan ditandai '.$s.'.');
        }

        $data['dibayar'] = $lama?->dibayar ?? (in_array($s, Katalog::PESANAN_LUNAS, true) ? now() : null);
        $data['dikirim'] = $lama?->dikirim ?? (in_array($s, ['Dikirim', 'Diterima', 'Selesai'], true) ? now() : null);
        $data['diterima'] = $lama?->diterima ?? (in_array($s, ['Diterima', 'Selesai'], true) ? now() : null);

        return $data;
    }

    /**
     * Potongan voucher. Kelayakan (aktif, tanggal, minimal belanja, kuota,
     * batas per pelanggan) diperiksa saat voucher dipasang atau
     * pelanggannya berganti — bukan setiap kali pesanan dimajukan, supaya
     * voucher yang berakhir kemarin tidak menahan pengemasan hari ini.
     */
    private function diskon(array $data, ?Model $lama, int $subtotal, ?int $c): int
    {
        $v = $this->kueri(C\Voucher::class, $c)->where('kode', $data['voucher'])->first();
        if (!$v) self::tolak('voucher', "Voucher {$data['voucher']} tidak dikenal.");

        $baru = !$lama || $lama->voucher !== $data['voucher'] || $lama->pelanggan !== $data['pelanggan'];
        if ($baru) {
            $hari = Carbon::parse($data['tanggal'])->startOfDay();
            if ($v->status !== 'Aktif') self::tolak('voucher', "Voucher {$v->kode} tidak aktif.");
            if (($v->mulai && $hari->lt($v->mulai)) || ($v->berakhir && $hari->gt($v->berakhir))) self::tolak('voucher', "Voucher {$v->kode} tidak berlaku pada tanggal pesanan.");
            if ($subtotal < (int) $v->min_belanja) self::tolak('voucher', "Voucher {$v->kode} butuh belanja minimal Rp ".number_format((float) $v->min_belanja, 0, ',', '.').'.');

            $dipakai = $this->kueri(C\Pesanan::class, $c)->where('voucher', $v->kode)->whereNotIn('status', Katalog::PESANAN_BERHENTI)
                ->when($lama, fn ($q) => $q->whereKeyNot($lama->getKey()));
            if ($v->kuota && (clone $dipakai)->count() >= $v->kuota) self::tolak('voucher', "Kuota voucher {$v->kode} sudah habis.");
            if ($v->batas_pelanggan && (clone $dipakai)->where('pelanggan', $data['pelanggan'])->count() >= $v->batas_pelanggan) {
                self::tolak('voucher', "{$data['pelanggan']} sudah memakai voucher {$v->kode} sebanyak batasnya.");
            }
        }

        return Hitung::diskonVoucher($v->jenis, (int) $v->nilai, $v->maks_diskon ? (int) $v->maks_diskon : null, $subtotal);
    }

    /**
     * Pesanan berjalan menahan barangnya: Dipesan selama menunggu bayar,
     * Terjual sesudah dibayar. Barang yang dikeluarkan dari pesanan, atau
     * pesanan yang batal/refund/dihapus, melepas barangnya — kembali
     * Tersedia bila belum pernah dikirim, atau Arsip bila sudah sempat
     * dikirim (barang retur diperiksa ulang sebelum tayang lagi).
     */
    private function sesudahPesanan(Model $o, string $aksi, array $lama, ?int $c): void
    {
        $berjalan = $aksi !== 'Hapus' && !in_array($o->status, Katalog::PESANAN_BERHENTI, true);
        $sku = $berjalan ? Hitung::daftarSku($o->barang) : [];
        $pernahKirim = $aksi === 'Hapus' ? filled($lama['dikirim'] ?? null) : filled($o->dikirim);

        $this->kueri(C\Produk::class, $c)->whereIn('pesanan', array_filter([$lama['kode'] ?? null, $o->kode]))
            ->when($sku, fn ($q) => $q->whereNotIn('sku', $sku))->get()
            ->each(fn ($p) => $p->forceFill(['status' => $pernahKirim ? 'Arsip' : 'Tersedia', 'pesanan' => null, 'terjual' => null])->save());

        if (!$sku) return;
        $status = $o->status === 'Menunggu Bayar' ? 'Dipesan' : 'Terjual';
        $this->kueri(C\Produk::class, $c)->whereIn('sku', $sku)->get()
            ->each(fn ($p) => $p->forceFill(['status' => $status, 'pesanan' => $o->kode, 'terjual' => $status === 'Terjual' ? ($p->terjual ?? now()) : null])->save());
    }

    /** AC-07: komplain hanya untuk pesanan diterima, paling lambat 2×24 jam, satu yang terbuka per pesanan. */
    private function olahKomplain(array $data, ?Model $lama, ?int $c): array
    {
        $o = $this->kueri(C\Pesanan::class, $c)->where('kode', $data['pesanan'])->first();
        if (!$o) self::tolak('pesanan', "Pesanan {$data['pesanan']} tidak ditemukan.");

        if (!$lama || $lama->pesanan !== $o->kode) {
            if (!$o->diterima || !in_array($o->status, ['Diterima', 'Selesai'], true)) self::tolak('pesanan', 'Komplain hanya untuk pesanan yang sudah diterima.');
            $batas = $o->diterima->copy()->addHours(Katalog::JENDELA_KOMPLAIN_JAM);
            if (Carbon::parse($data['tanggal'])->gt($batas)) {
                self::tolak('tanggal', 'Lewat 2×24 jam sejak pesanan diterima — batasnya '.$batas->translatedFormat('j M Y H:i').'.');
            }
        }

        $terbuka = ['Diajukan', 'Ditinjau', 'Disetujui'];
        if (in_array($data['status'], $terbuka, true)) {
            $lain = $this->kueri(C\Komplain::class, $c)->where('pesanan', $o->kode)->whereIn('status', $terbuka)
                ->when($lama, fn ($q) => $q->whereKeyNot($lama->getKey()))->value('kode');
            if ($lain) self::tolak('pesanan', "Pesanan {$o->kode} sudah punya komplain {$lain}.");
        }
        if ($data['status'] === 'Disetujui' && blank($data['penyelesaian'] ?? null)) self::tolak('penyelesaian', 'Pilih refund atau voucher untuk komplain yang disetujui.');
        if ($data['status'] === 'Ditolak' && blank($data['keputusan'] ?? null)) self::tolak('keputusan', 'Tulis alasan penolakan — pembeli berhak tahu.');
        if ($data['status'] === 'Disetujui' && ($data['penyelesaian'] ?? null) === 'Refund' && blank($data['nominal'] ?? null)) $data['nominal'] = (int) $o->total;

        return $data;
    }

    /** Refund yang disetujui menandai pesanannya Refund; barangnya masuk Arsip untuk diperiksa ulang. */
    private function sesudahKomplain(Model $k, ?int $c): void
    {
        if ($k->status !== 'Disetujui' || $k->penyelesaian !== 'Refund') return;

        $o = $this->kueri(C\Pesanan::class, $c)->where('kode', $k->pesanan)->first();
        if (!$o || $o->status === 'Refund') return;

        $lama = $o->getAttributes();
        $o->forceFill(['status' => 'Refund'])->save();
        $this->sesudahPesanan($o, 'Ubah', $lama, $c);
    }

    private function olahVoucher(array $data): array
    {
        if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $data['kode'])) self::tolak('kode', 'Kode voucher hanya huruf kapital, angka, - dan _ (3–32 karakter).');
        if ($data['jenis'] === 'Persen' && $data['nilai'] > 100) self::tolak('nilai', 'Voucher persen paling besar 100.');

        return $data;
    }

    protected function saran(string $nama, ?int $c): Collection
    {
        $nilai = fn (string $kelas, string $kolom) => $this->kueri($kelas, $c)->whereNotNull($kolom)->distinct()->orderBy($kolom)->limit(1000)->pluck($kolom);

        return match ($nama) {
            'kategori' => $nilai(C\Kategori::class, 'nama')->merge($nilai(C\Produk::class, 'kategori')),
            'merek' => $nilai(C\Produk::class, 'merek'),
            'drop' => $nilai(C\Drop::class, 'nama'),
            'sumber' => $nilai(C\Sumber::class, 'kode'),
            'pelanggan' => $nilai(C\Pelanggan::class, 'nama'),
            'sku' => $this->kueri(C\Produk::class, $c)->where('status', 'Tersedia')->orderBy('sku')->limit(1000)->pluck('sku'),
            'voucher' => $this->kueri(C\Voucher::class, $c)->where('status', 'Aktif')->orderBy('kode')->pluck('kode'),
            'pesanan' => $this->kueri(C\Pesanan::class, $c)->orderByDesc('tanggal')->limit(1000)->pluck('kode'),
            default => collect(),
        };
    }

    /* ═══════════ dasbor ═══════════ */

    public function index(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $ambil = fn (string $kelas) => $this->kueri($kelas, $c)->get();

        return Inertia::render('Crocolie/Dasbor', $this->bersama($request, $c) + [
            'subjudul' => 'Ringkasan kerja toko '.$this->namaPerusahaan($c).': antrean kemas, omzet, drop, dan stok.',
            'dasbor' => Hitung::dasbor([
                'produk' => $ambil(C\Produk::class), 'pesanan' => $ambil(C\Pesanan::class),
                'drop' => $ambil(C\Drop::class), 'komplain' => $ambil(C\Komplain::class),
            ], now()),
            'izin' => $this->izin(),
        ]);
    }

    /* ═══════════ antrean pesanan ═══════════ */

    /** Langkah berikutnya tiap status di antrean kerja. */
    private const LANGKAH = ['Menunggu Bayar' => 'Dibayar', 'Dibayar' => 'Dikemas', 'Dikemas' => 'Dikirim', 'Dikirim' => 'Diterima', 'Diterima' => 'Selesai'];

    public function antrean(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $pesanan = $this->kueri(C\Pesanan::class, $c)->whereIn('status', array_keys(self::LANGKAH))->orderBy('tanggal')->limit(500)->get();
        $produk = $this->kueri(C\Produk::class, $c)->whereIn('sku', $pesanan->flatMap(fn ($o) => Hitung::daftarSku($o->barang))->all())->get()->keyBy('sku');

        return Inertia::render('Crocolie/Antrean', $this->bersama($request, $c) + [
            'judul' => 'Antrean Pesanan', 'subjudul' => 'Kemas, kirim, dan tuntaskan pesanan — urut dari yang paling lama menunggu.',
            'langkah' => self::LANGKAH,
            'pesanan' => $pesanan->map(fn (C\Pesanan $o) => $o->only(['id', 'kode', 'pelanggan', 'status', 'kurir', 'layanan', 'resi', 'total']) + [
                'tanggal' => $o->tanggal?->format('Y-m-d H:i'),
                'barang' => collect(Hitung::daftarSku($o->barang))->map(fn ($s) => ['sku' => $s, 'nama' => $produk->get($s)?->nama, 'grade' => $produk->get($s)?->grade,
                    'ukuran' => $produk->get($s)?->ukuran_label])->all(),
            ])->all(),
            'izin' => $this->izin() + ['kemas' => Gate::allows('crocolie.kemas')],
        ]);
    }

    public function majukan(Request $request, int $id)
    {
        Gate::authorize('crocolie.kemas');
        $o = C\Pesanan::query()->whereKey($id)->firstOrFail();
        $ke = self::LANGKAH[$o->status] ?? self::tolak('status', "Pesanan berstatus {$o->status} tidak ada di antrean.");
        $data = $request->validate([
            'status' => ['required', Rule::in([$ke])],
            'resi' => ['nullable', 'string', 'max:60'],
            'kurir' => ['nullable', Rule::in(Katalog::kolom('pesanan', 'kurir')['opsi'])],
        ], ['status.in' => "Langkah berikutnya untuk pesanan ini adalah {$ke}."]);

        DB::transaction(function () use ($o, $data) {
            $lama = $o->getAttributes();
            $isian = array_merge($o->only(['kode', 'pelanggan', 'barang', 'ongkir', 'asuransi', 'voucher', 'kurir', 'resi']), ['tanggal' => $o->tanggal?->format('Y-m-d H:i')],
                array_filter($data, fn ($v) => $v !== null && $v !== ''));
            $o->fill($this->olah('pesanan', $isian, $o, $o->company_id))->save();
            $this->sesudah('pesanan', $o, 'Ubah', $lama, $o->company_id);
        });
        $this->catat($o->company_id, 'Ubah', 'Antrean Pesanan', "{$o->kode} → {$o->status}");

        return back()->with('ok', "{$o->kode} ditandai {$o->status}.");
    }

    /* ═══════════ label kirim & slip packing ═══════════ */

    public function label(Request $request, int $id)
    {
        $o = C\Pesanan::query()->whereKey($id)->firstOrFail();
        $c = $o->company_id;
        $produk = $this->kueri(C\Produk::class, $c)->whereIn('sku', Hitung::daftarSku($o->barang))->get();

        return Inertia::render('Crocolie/Label', [
            'toko' => $this->namaPerusahaan($c),
            'pesanan' => $o->only(['kode', 'pelanggan', 'alamat', 'kurir', 'layanan', 'resi', 'catatan', 'status']) + ['tanggal' => $o->tanggal?->format('Y-m-d H:i')],
            'telepon' => $this->kueri(C\Pelanggan::class, $c)->where('nama', $o->pelanggan)->value('telepon'),
            'barang' => $produk->map(fn ($p) => $p->only(['sku', 'nama', 'grade', 'ukuran_label', 'berat_g']))->values()->all(),
            'berat' => (int) $produk->sum(fn ($p) => $p->berat_g ?: 300),
        ]);
    }
}
