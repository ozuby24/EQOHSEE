<?php

namespace App\Models\Pembelian;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris surat penawaran.
 *
 * Nama, harga, dan keterangan DISALIN dari produk saat surat disusun,
 * bukan dibaca ulang lewat relasi: menaikkan harga daftar bulan depan
 * tidak boleh mengubah isi surat yang sudah sampai ke calon pembeli.
 */
class PenawaranItem extends Model
{
    protected $table = 'beli_penawaran_item';

    public const KHUSUS = 'khusus';

    protected $fillable = [
        'penawaran_id', 'produk_id', 'urutan', 'jenis', 'nama', 'keterangan',
        'harga', 'harga_tambahan', 'cpu', 'ram', 'masa_bulan', 'jumlah', 'subtotal',
        'harga_disesuaikan', 'otomatis',
    ];

    protected function casts(): array
    {
        return [
            'harga' => 'integer', 'harga_tambahan' => 'integer', 'cpu' => 'integer', 'ram' => 'integer',
            'masa_bulan' => 'integer', 'jumlah' => 'integer', 'subtotal' => 'integer', 'urutan' => 'integer',
            'harga_disesuaikan' => 'boolean', 'otomatis' => 'boolean',
        ];
    }

    public function penawaran() { return $this->belongsTo(Penawaran::class, 'penawaran_id'); }
    public function produk()    { return $this->belongsTo(Produk::class, 'produk_id'); }

    /** Kelompok baris pada surat: apa jenis barang yang ditawarkan. */
    public function jenisSebutan(): string
    {
        return match ($this->jenis) {
            Produk::WEBSITE       => 'Paket website',
            Produk::APLIKASI      => 'Aplikasi',
            Produk::LAYANAN       => 'Layanan tahunan',
            Produk::PEMELIHARAAN  => 'Pemeliharaan',
            Produk::PAKET_ANGGOTA => 'Langganan Cloud',
            Produk::TAMBAHAN      => 'Tambahan',
            default               => 'Lainnya',
        };
    }

    /** Masa berlaku sebagai kalimat. Baris ketikan penjual memakai kata yang sama dengan katalog. */
    public function masa(): string
    {
        if ($this->jenis === self::KHUSUS) {
            return match ($this->masa_bulan) {
                0       => 'Sekali bayar',
                1       => 'Per bulan',
                12      => 'Per tahun',
                default => 'Berlaku '.$this->masa_bulan.' bulan',
            };
        }

        return (new Produk(['jenis' => $this->jenis, 'masa_bulan' => $this->masa_bulan]))->masaBerlaku();
    }

    /** Spesifikasi server, bila baris ini server yang dapat diatur. */
    public function spesifikasi(): ?string
    {
        return $this->cpu !== null && $this->ram !== null
            ? sprintf('%d vCPU, RAM %d GB', $this->cpu, $this->ram)
            : null;
    }
}
