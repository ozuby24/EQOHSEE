<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\GudangHandak;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Gudang bahan peledak berizin (utama, sementara, atau MMU). */
#[ScopedBy(MilikPerusahaan::class)]
class LedakGudang extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'kode', 'nama', 'jenis', 'lokasi', 'nomor_izin', 'izin_berlaku_sampai', 'kapasitas_kg', 'kapasitas_detonator', 'aktif', 'catatan'];

    protected function casts(): array
    {
        return ['izin_berlaku_sampai' => 'date', 'kapasitas_kg' => 'float', 'kapasitas_detonator' => 'integer', 'aktif' => 'boolean'];
    }

    public function mutasi(): HasMany { return $this->hasMany(LedakMutasi::class, 'ledak_gudang_id'); }

    public function izinBerlaku(?Carbon $kini = null): bool
    {
        // Dibandingkan sebagai TANGGAL setempat (lihat Waktu::sisaHari).
        // Ujung hari UTC jatuh pukul 08.00 WITA esok harinya, sehingga
        // yang habis kemarin masih dianggap berlaku sampai pagi.
        return $this->izin_berlaku_sampai === null || Waktu::sisaHari($this->izin_berlaku_sampai, $kini ?? now()) >= 0;
    }

    public function izinSegeraHabis(?Carbon $kini = null): bool
    {
        $kini ??= now();

        return $this->izinBerlaku($kini) && $this->izin_berlaku_sampai !== null
            && $this->izin_berlaku_sampai->lte($kini->copy()->addDays(GudangHandak::SEGERA_HARI));
    }

    /** Stok satu barang di gudang ini, dihitung dari mutasinya. */
    public function stok(int $barangId): float
    {
        return round((float) LedakMutasi::withoutGlobalScopes()->where('ledak_gudang_id', $this->id)->where('ledak_barang_id', $barangId)
            ->get(['jenis', 'jumlah'])->sum(fn (LedakMutasi $m) => GudangHandak::arah($m->jenis, (float) $m->jumlah)), 3);
    }

    /**
     * Isi gudang menurut golongan: kg bahan peledak bersih dan jumlah detonator.
     *
     * @return array{kg:float,detonator:float}
     */
    public function isi(): array
    {
        $kg = 0.0;
        $det = 0.0;
        $mutasi = LedakMutasi::withoutGlobalScopes()->with(['barang' => fn ($q) => $q->withoutGlobalScopes()])->where('ledak_gudang_id', $this->id)->get();
        foreach ($mutasi as $m) {
            $b = $m->barang;
            if (!$b) continue;
            $n = GudangHandak::arah($m->jenis, (float) $m->jumlah);
            if ($b->golongan === 'detonator') $det += $n;
            elseif (GudangHandak::hitungKg($b->golongan)) $kg += $b->kgPer($n);
        }

        return ['kg' => round($kg, 2), 'detonator' => round($det, 0)];
    }

    public function toView(): array
    {
        $isi = $this->isi();

        return [
            'id' => $this->id, 'kode' => $this->kode, 'nama' => $this->nama, 'jenis' => $this->jenis,
            'labelJenis' => GudangHandak::JENIS_GUDANG[$this->jenis] ?? $this->jenis,
            'lokasi' => $this->lokasi, 'nomorIzin' => $this->nomor_izin,
            'izinBerlakuSampai' => $this->izin_berlaku_sampai?->toDateString(),
            'izinBerlaku' => $this->izinBerlaku(), 'izinSegeraHabis' => $this->izinSegeraHabis(),
            'kapasitasKg' => $this->kapasitas_kg, 'kapasitasDetonator' => $this->kapasitas_detonator,
            'isiKg' => $isi['kg'], 'isiDetonator' => $isi['detonator'],
            'persenKg' => $this->kapasitas_kg ? round($isi['kg'] / $this->kapasitas_kg * 100) : null,
            'persenDetonator' => $this->kapasitas_detonator ? round($isi['detonator'] / $this->kapasitas_detonator * 100) : null,
            'aktif' => $this->aktif,
        ];
    }
}
