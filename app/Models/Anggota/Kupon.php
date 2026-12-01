<?php

namespace App\Models\Anggota;

use App\Models\Company;
use App\Models\Pembelian\Pesanan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Kupon promo checkout (PASANG Update 30).
 *
 * Satu pintu pemeriksaan — `periksa()` — dipakai pratinjau di layar DAN
 * penerbitan tagihan, sehingga potongan yang dijanjikan layar sama dengan
 * yang ditagihkan, dan kupon yang sudah tidak berlaku tidak lolos hanya
 * karena layarnya dibuka kemarin.
 */
class Kupon extends Model
{
    protected $table = 'anggota_kupon';

    public const PERSEN  = 'persen';
    public const NOMINAL = 'nominal';

    /** Tagihan yang masih menghitung terhadap batas pemakaian. */
    public const STATUS_TERHITUNG = [Pesanan::MENUNGGU_BAYAR, Pesanan::MENUNGGU_VERIFIKASI, Pesanan::LUNAS];

    /** Asal kupon: buatan admin, atau penawaran lanjut otomatis sesudah uji coba (Update 33). */
    public const ASAL_ADMIN  = 'admin';
    public const ASAL_LANJUT = 'lanjut';

    protected $fillable = [
        'kode', 'jenis', 'nilai', 'maks_potongan', 'paket', 'siklus', 'maks_pakai', 'maks_per_workspace',
        'mulai', 'berakhir', 'aktif', 'catatan', 'dibuat_oleh', 'company_id', 'asal',
    ];

    protected function casts(): array
    {
        return [
            'nilai' => 'integer', 'maks_potongan' => 'integer', 'paket' => 'array',
            'maks_pakai' => 'integer', 'maks_per_workspace' => 'integer',
            'mulai' => 'date', 'berakhir' => 'date', 'aktif' => 'boolean',
        ];
    }

    public static function bersihkanKode(?string $kode): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $kode));
    }

    public function company(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Penawaran lanjut yang masih dapat dipakai workspace ini (Update 33). */
    public static function penawaranUntuk(Company $c): ?self
    {
        $k = self::query()->where('company_id', $c->id)->where('asal', self::ASAL_LANJUT)->where('aktif', true)
            ->where(fn ($q) => $q->whereNull('berakhir')->orWhereDate('berakhir', '>=', today()))
            ->latest('id')->first();

        return $k && $k->terpakai($c->id) < max(1, $k->maks_per_workspace) ? $k : null;
    }

    /** Pemakaian yang masih terhitung (tagihan hidup atau lunas). */
    public function terpakai(?int $companyId = null): int
    {
        return (int) DB::table('anggota_kupon_pakai as k')
            ->join('beli_pesanan as p', 'p.id', '=', 'k.pesanan_id')
            ->where('k.kupon_id', $this->id)
            ->when($companyId, fn ($q) => $q->where('k.company_id', $companyId))
            ->whereIn('p.status', self::STATUS_TERHITUNG)
            ->count();
    }

    /** Potongan rupiah untuk subtotal ini — tidak pernah melebihi subtotal. */
    public function potongan(int $subtotal): int
    {
        $n = $this->jenis === self::PERSEN
            ? (int) floor($subtotal * min(100, max(0, $this->nilai)) / 100)
            : (int) $this->nilai;

        if ($this->jenis === self::PERSEN && $this->maks_potongan) $n = min($n, (int) $this->maks_potongan);

        return max(0, min($subtotal, $n));
    }

    /** "20%" / "Rp100.000" */
    public function label(): string
    {
        return $this->jenis === self::PERSEN
            ? $this->nilai.'%'.($this->maks_potongan ? ' (maks Rp'.number_format($this->maks_potongan, 0, ',', '.').')' : '')
            : 'Rp'.number_format($this->nilai, 0, ',', '.');
    }

    /**
     * Periksa kupon untuk workspace, paket, dan siklus ini.
     *
     * @return array{kupon: ?self, galat: ?string}
     */
    public static function periksa(?string $kode, Company $c, Paket $paket, string $siklus): array
    {
        $kode = self::bersihkanKode($kode);
        if ($kode === '') return ['kupon' => null, 'galat' => null];

        $k = self::query()->where('kode', $kode)->first();
        $tolak = fn (string $alasan) => ['kupon' => null, 'galat' => $alasan];

        /* Kupon personal (Update 33) milik workspace lain dijawab persis
           seperti kode yang tidak ada — tanpa membocorkan bahwa kodenya ada. */
        if (! $k || ! $k->aktif || ($k->company_id && (int) $k->company_id !== (int) $c->id)) {
            return $tolak("Kupon {$kode} tidak dikenal atau sudah dinonaktifkan.");
        }
        if ($k->mulai && today()->lt($k->mulai)) return $tolak("Kupon {$kode} baru berlaku mulai ".$k->mulai->translatedFormat('j F Y').'.');
        if ($k->berakhir && today()->gt($k->berakhir)) return $tolak("Kupon {$kode} sudah berakhir.");
        if ($k->paket && ! in_array($paket->kode, $k->paket, true)) return $tolak("Kupon {$kode} tidak berlaku untuk paket {$paket->nama}.");
        if ($k->siklus && $k->siklus !== $siklus) return $tolak("Kupon {$kode} hanya untuk pembayaran {$k->siklus}.");
        if ($k->maks_pakai !== null && $k->terpakai() >= $k->maks_pakai) return $tolak("Kuota kupon {$kode} sudah habis.");
        if ($k->terpakai($c->id) >= max(1, $k->maks_per_workspace)) return $tolak("Kupon {$kode} sudah dipakai workspace ini.");

        return ['kupon' => $k, 'galat' => null];
    }
}
