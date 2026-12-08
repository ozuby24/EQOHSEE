<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Keamanan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Jejak audit MOHIS — APPEND-ONLY dan berantai hash.
 *
 * Setiap baris menyimpan hash baris sebelumnya (per perusahaan) dan hash
 * dirinya sendiri atas isi yang dicatat. Menyunting atau menghapus satu
 * baris di basis data memutus rantai, dan halaman Jejak Audit menunjukkan
 * di baris mana rantainya putus. Model ini menolak diubah dan dihapus;
 * tidak ada rute yang menyunting jejak.
 *
 * Ringkasan TIDAK BOLEH berisi nilai klinis — cukup siapa, apa, objek
 * mana, dan untuk tujuan apa.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Jejak extends Model
{
    use BerpemilikPerusahaan;

    public const UPDATED_AT = null;

    protected $table = 'mohis_jejak';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public const AKSI = [
        'lihat_rekam' => 'Membuka rekam klinis',
        'akses_ditolak' => 'Akses ditolak',
        'periksa' => 'Input pemeriksaan',
        'koreksi' => 'Koreksi observasi',
        'hitung' => 'Hitung ulang skor',
        'tindak_lanjut' => 'Perbarui tindak lanjut',
        'kelayakan' => 'Tanda tangan kelayakan',
        'amandemen' => 'Amandemen kelayakan',
        'sinkron' => 'Kirim ke OHSEC Statistik',
        'pak' => 'Kasus PAK',
        'tetapkan_pak' => 'Penetapan PAK',
        'impor' => 'Impor MCU',
        'setelan' => 'Ubah setelan',
        'peran' => 'Ubah peran pengguna',
        'ekspor' => 'Ekspor data',
    ];

    /** Hash satu baris atas isi yang dicatat — urutan kolom tetap. */
    public static function hitungHash(?string $sebelum, array $isi): string
    {
        return hash('sha256', implode('|', [
            $sebelum ?? 'GENESIS',
            $isi['company_id'] ?? '',
            $isi['user_id'] ?? '',
            $isi['pengguna'] ?? '',
            $isi['peran'] ?? '',
            $isi['aksi'] ?? '',
            $isi['objek'] ?? '',
            $isi['objek_id'] ?? '',
            $isi['tujuan'] ?? '',
            $isi['ringkasan'] ?? '',
            $isi['waktu'] ?? '',
        ]));
    }

    /**
     * Catat satu kejadian. Hash sebelumnya dibaca di dalam transaksi yang
     * sama dengan penulisannya supaya dua catatan serentak tidak menunjuk
     * ke induk yang sama.
     */
    public static function catat(?int $c, string $aksi, ?string $objek = null, ?int $objekId = null, string $ringkasan = '', ?string $tujuan = null, ?\DateTimeInterface $waktu = null): self
    {
        $u = auth()->user();
        // Zona aplikasi (UTC) untuk hash DAN kolomnya — keduanya harus membaca jam yang sama.
        $waktu = ($waktu ? \Illuminate\Support\Carbon::instance($waktu) : now())->setTimezone(config('app.timezone'));

        return DB::transaction(function () use ($c, $aksi, $objek, $objekId, $ringkasan, $tujuan, $u, $waktu) {
            $sebelum = static::withoutGlobalScopes()->where('company_id', $c)->lockForUpdate()->orderByDesc('id')->value('hash');

            $isi = [
                'company_id' => $c, 'user_id' => $u?->id, 'pengguna' => $u ? mb_substr((string) $u->name, 0, 150) : null,
                'peran' => $u ? ($u->isAdmin() ? 'administrator' : ($u->mohis_role ?: 'tanpa peran')) : 'sistem',
                'aksi' => $aksi, 'objek' => $objek, 'objek_id' => $objekId, 'tujuan' => $tujuan,
                'ringkasan' => mb_substr($ringkasan, 0, 500), 'waktu' => $waktu->format('Y-m-d H:i:s'),
            ];

            $j = new static(collect($isi)->except('waktu')->all() + [
                'ip' => $u ? Keamanan::alamat() : null, 'hash_sebelum' => $sebelum, 'hash' => self::hitungHash($sebelum, $isi),
            ]);
            $j->created_at = $waktu;
            $j->save();

            return $j;
        });
    }

    /**
     * Periksa rantai satu perusahaan dari awal. Mengembalikan jumlah baris
     * yang diperiksa dan id baris pertama yang rantainya putus.
     *
     * @return array{baris: int, utuh: bool, putus_di: int|null}
     */
    public static function periksa(?int $c): array
    {
        $sebelum = null;
        $n = 0;
        foreach (static::withoutGlobalScopes()->where('company_id', $c)->orderBy('id')->lazy(500) as $j) {
            $n++;
            $isi = [
                'company_id' => $j->company_id, 'user_id' => $j->user_id, 'pengguna' => $j->pengguna, 'peran' => $j->peran,
                'aksi' => $j->aksi, 'objek' => $j->objek, 'objek_id' => $j->objek_id, 'tujuan' => $j->tujuan,
                'ringkasan' => $j->ringkasan, 'waktu' => $j->created_at?->format('Y-m-d H:i:s'),
            ];
            if ($j->hash_sebelum !== $sebelum || !hash_equals((string) $j->hash, self::hitungHash($sebelum, $isi))) {
                return ['baris' => $n, 'utuh' => false, 'putus_di' => $j->id];
            }
            $sebelum = $j->hash;
        }

        return ['baris' => $n, 'utuh' => true, 'putus_di' => null];
    }
}
