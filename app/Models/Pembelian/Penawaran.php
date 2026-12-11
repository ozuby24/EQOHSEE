<?php

namespace App\Models\Pembelian;

use App\Models\User;
use App\Support\{PenawaranHarga, Waktu};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu surat penawaran harga.
 *
 * ── TOTAL, NOMOR, DAN STATUS TIDAK DAPAT DIISI MASSAL ──
 *
 * Alasannya sama dengan Pesanan: angka yang menentukan nilai surat harus
 * lahir dari barisnya lewat hitungUlang(), bukan dari kiriman formulir.
 * Penjual boleh menyesuaikan harga satu baris atau memberi diskon, tetapi
 * jumlah akhirnya tetap dihitung peladen supaya angka di surat, di daftar,
 * dan di cetakan tidak pernah berbeda.
 */
class Penawaran extends Model
{
    protected $table = 'beli_penawaran';

    public const DRAF      = 'draf';
    public const TERKIRIM  = 'terkirim';
    public const DISETUJUI = 'disetujui';
    public const DITOLAK   = 'ditolak';

    /** Turunan, tidak pernah disimpan: lewat masa berlaku sebelum dijawab. */
    public const KEDALUWARSA = 'kedaluwarsa';

    public const LABEL = [
        self::DRAF        => 'Draf',
        self::TERKIRIM    => 'Terkirim',
        self::DISETUJUI   => 'Disetujui',
        self::DITOLAK     => 'Ditolak',
        self::KEDALUWARSA => 'Kedaluwarsa',
    ];

    public const DISKON_PERSEN  = 'persen';
    public const DISKON_NOMINAL = 'nominal';

    /**
     * Dari status apa ke status apa. Selain yang tertulis ditolak: surat
     * tidak melompat dari draf ke disetujui tanpa pernah dikirim.
     *
     * Jalan mundur sengaja ada. Salah menekan "disetujui" atau "ditolak"
     * harus dapat dibetulkan tanpa menghapus surat yang sudah bernomor,
     * dan surat terkirim yang ternyata salah ketik ditarik ke draf untuk
     * disunting (lihat dapatDiubah()).
     */
    public const GILIRAN = [
        self::DRAF      => [self::TERKIRIM],
        self::TERKIRIM  => [self::DISETUJUI, self::DITOLAK, self::DRAF],
        self::DISETUJUI => [self::TERKIRIM],
        self::DITOLAK   => [self::TERKIRIM],
    ];

    /**
     * Banyaknya baris masukan yang dilewati saat surat ini disusun terakhir:
     * produknya sudah tidak dijual. Bukan kolom, hanya untuk memberi tahu
     * penjual pada permintaan yang sama.
     */
    public int $dilewati = 0;

    /** `status`, `nomor`, dan seluruh angka hasil hitung sengaja tidak ada di sini. */
    protected $fillable = [
        'penerima_nama', 'penerima_jabatan', 'perusahaan', 'alamat', 'email', 'telepon',
        'perihal', 'pembuka', 'penutup', 'catatan', 'tanggal', 'berlaku_sampai',
        'diskon_jenis', 'diskon_bp', 'diskon_nominal', 'diskon_label', 'ppn_bp',
        'sertakan_pemeliharaan', 'termin',
    ];

    protected function casts(): array
    {
        return [
            'tanggal'        => 'date',
            'berlaku_sampai' => 'date',
            'dikirim_pada'   => 'datetime',
            'diskon_bp'      => 'integer',
            'diskon_nominal' => 'integer',
            'ppn_bp'         => 'integer',
            'subtotal'       => 'integer',
            'diskon'         => 'integer',
            'dpp'            => 'integer',
            'ppn'            => 'integer',
            'total'          => 'integer',
            'tahun'          => 'integer',
            'urut'           => 'integer',
            'sertakan_pemeliharaan' => 'boolean',
            'termin'         => 'array',
        ];
    }

    public function items()  { return $this->hasMany(PenawaranItem::class, 'penawaran_id')->orderBy('urutan')->orderBy('id'); }
    public function pembuat() { return $this->belongsTo(User::class, 'dibuat_oleh'); }

    /**
     * Terbitkan penawaran baru lengkap dengan barisnya, bernomor berurut.
     *
     * Nomor dihitung dari urut tertinggi tahun itu, lalu dijaga indeks unik
     * (tahun, urut). Dua penyimpanan yang bersamaan memperoleh urut yang
     * sama; yang kedua ditolak basis data dan mencoba lagi dengan urut
     * berikutnya, bukan menulis nomor kembar.
     *
     * @param array<string,mixed> $atribut  medan $fillable
     * @param list<array<string,mixed>> $butir  baris masukan, lihat PenawaranHarga::susun
     */
    public static function terbit(array $atribut, array $butir, ?User $oleh, string $awalan = 'EQO/PNW'): self
    {
        for ($coba = 1; ; $coba++) {
            try {
                return DB::transaction(function () use ($atribut, $butir, $oleh, $awalan) {
                    $p = new self($atribut);
                    $tanggal = Carbon::parse($atribut['tanggal'] ?? now());

                    $p->tahun = (int) $tanggal->year;
                    $p->urut  = (int) self::where('tahun', $p->tahun)->max('urut') + 1;
                    $p->nomor = self::bentukNomor($p->urut, $tanggal, $awalan);
                    $p->status = self::DRAF;
                    $p->dibuat_oleh = $oleh?->getKey();
                    $p->subtotal = $p->diskon = $p->dpp = $p->ppn = $p->total = 0;
                    $p->save();

                    $dilewati = PenawaranHarga::susun($p, $butir);

                    $p->refresh();
                    $p->dilewati = $dilewati;

                    return $p;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($coba >= 5) throw $e;
            }
        }
    }

    /** 14, 2026-12-03 → "014/EQO/PNW/XII/2026" */
    public static function bentukNomor(int $urut, \DateTimeInterface $tanggal, string $awalan): string
    {
        $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

        return sprintf('%03d/%s/%s/%s', $urut, trim($awalan, '/ ') ?: 'EQO/PNW',
            $romawi[(int) $tanggal->format('n') - 1], $tanggal->format('Y'));
    }

    /** Persen diskon sebagai angka yang dapat dibaca orang (1250 → 12,5). */
    public function diskonPersen(): float
    {
        return $this->diskon_bp / 100;
    }

    public function ppnPersen(): float
    {
        return $this->ppn_bp / 100;
    }

    /**
     * Hitung ulang seluruh angka dari barisnya.
     *
     * Dipanggil setiap kali baris berubah. Seluruhnya bilangan bulat:
     * persen dalam basis poin dibulatkan ke rupiah terdekat (setengah ke
     * atas), jadi hasilnya sama di setiap mesin basis data.
     */
    public function hitungUlang(): void
    {
        $subtotal = (int) $this->items()->sum('subtotal');

        /* Rumus yang sama dengan tagihan: PenawaranHarga::angka. */
        $this->forceFill(PenawaranHarga::angka(
            $subtotal, $this->diskon_jenis, (int) $this->diskon_bp, (int) $this->diskon_nominal, (int) $this->ppn_bp,
        ))->save();
    }

    /**
     * Tagihan yang masih hidup atas surat ini: belum dibatalkan dan belum
     * kedaluwarsa. Yang lunas dan yang buktinya ditolak (dapat diunggah ulang)
     * tetap hidup. Selama ada, surat tidak boleh ditagih lagi dan tidak boleh
     * ditarik ke draf untuk disunting, sebab tagihannya sudah membawa angka
     * yang sama.
     */
    public function tagihanAktif(): ?Pesanan
    {
        return Pesanan::query()
            ->where('penawaran_id', $this->id)
            ->whereNotIn('status', [Pesanan::BATAL, Pesanan::KEDALUWARSA])
            ->latest('id')->get()
            ->first(fn (Pesanan $t) => $t->keadaan() !== Pesanan::KEDALUWARSA);
    }

    public function tagihan() { return $this->hasMany(Pesanan::class, 'penawaran_id'); }

    /**
     * Status yang tampil, sudah memperhitungkan masa berlaku.
     *
     * Masa berlaku dibandingkan sebagai TANGGAL KALENDER menurut zona
     * tampilan (Waktu::sisaHari), bukan sebagai saat. Penawaran "berlaku
     * sampai 30 Desember" masih berlaku sepanjang tanggal 30 waktu setempat;
     * dibandingkan sebagai saat UTC, ia mati pukul 08.00 WITA tanggal 31.
     */
    public function keadaan(): string
    {
        if (in_array($this->status, [self::DRAF, self::TERKIRIM], true)) {
            $sisa = Waktu::sisaHari($this->berlaku_sampai);

            if ($sisa !== null && $sisa < 0) return self::KEDALUWARSA;
        }

        return $this->status;
    }

    public function keadaanLabel(): string
    {
        return self::LABEL[$this->keadaan()] ?? $this->keadaan();
    }

    public function bolehKe(string $status): bool
    {
        return in_array($status, self::GILIRAN[$this->status] ?? [], true);
    }

    /**
     * Ubah status. Waktu kirim dicatat saat surat ditandai terkirim dan
     * dihapus saat ditarik kembali ke draf: surat yang ditarik lalu
     * disunting adalah surat lain dari yang pernah dibaca penerimanya.
     */
    public function tandai(string $status): void
    {
        $this->status = $status;

        if ($status === self::TERKIRIM && $this->dikirim_pada === null) {
            $this->dikirim_pada = now();
        }

        if ($status === self::DRAF) {
            $this->dikirim_pada = null;
        }

        $this->save();
    }

    /**
     * Hanya draf yang dapat disunting. Yang sudah dikirim adalah apa yang
     * dibaca penerimanya; mengubah angkanya diam-diam berarti menjanjikan
     * harga yang tidak pernah ia lihat. Perubahan datang lewat penarikan
     * ke draf, atau lewat salinan baru yang bernomor sendiri.
     */
    public function dapatDiubah(): bool
    {
        return $this->status === self::DRAF;
    }

    /** Hanya draf yang boleh dihapus: surat yang sudah keluar tinggal sebagai arsip. */
    public function dapatDihapus(): bool
    {
        return $this->status === self::DRAF;
    }

    /**
     * Termin pembayaran lengkap dengan nominalnya.
     *
     * Tiap termin dibulatkan ke rupiah; sisa pembulatan jatuh ke termin
     * TERAKHIR sehingga jumlahnya selalu tepat sama dengan total: surat
     * yang menjumlahkan termin Rp 1 kurang dari totalnya terbaca sebagai
     * salah hitung oleh bagian keuangan penerimanya.
     *
     * @return list<array{label:string,persen:float,nominal:int}>
     */
    public function terminRinci(): array
    {
        $termin = array_values(array_filter(
            (array) $this->termin,
            fn ($t) => is_array($t) && isset($t['label'], $t['bp']),
        ));

        $hasil = [];
        $terpakai = 0;

        foreach ($termin as $i => $t) {
            $terakhir = $i === count($termin) - 1;
            $nominal  = $terakhir ? $this->total - $terpakai : intdiv($this->total * (int) $t['bp'] + 5000, 10000);
            $terpakai += $nominal;

            $hasil[] = ['label' => (string) $t['label'], 'persen' => (int) $t['bp'] / 100, 'nominal' => $nominal];
        }

        return $hasil;
    }

    /** Banyaknya modul yang tercakup surat ini, dengan aturan yang sama dengan pemeliharaan. */
    public function jumlahModul(): int
    {
        $baris = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        $website = (int) $baris->where('jenis', Produk::WEBSITE)->sum('jumlah');
        if ($website > 0) return $website * \App\Support\Pembelian::modulPaket();

        return (int) $baris->where('jenis', Produk::APLIKASI)->sum('jumlah');
    }
}
