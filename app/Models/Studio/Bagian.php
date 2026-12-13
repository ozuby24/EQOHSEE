<?php

namespace App\Models\Studio;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isi satu bagian dokumen Studio: teks (Tujuan, Ruang Lingkup) atau
 * baris tabel (Prosedur, IBPR, JSEA).
 *
 * `asal` menyimpan dari mana isi terakhirnya datang — ketik sendiri,
 * saran AI yang diterima, atau impor berkas. Tidak tercetak pada lembar
 * terbit; dibaca bila suatu hari ada yang bertanya kalimat mana yang
 * ditulis mesin.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Bagian extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'studio_bagian';

    protected $fillable = ['company_id', 'dokumen_id', 'kunci', 'urutan', 'teks', 'baris', 'asal', 'diubah_oleh'];

    protected function casts(): array
    {
        return ['baris' => 'array', 'urutan' => 'integer'];
    }

    public function dokumen(): BelongsTo { return $this->belongsTo(Dokumen::class, 'dokumen_id'); }

    /** Bagian ini kosong: teks tanpa huruf, atau tabel tanpa baris berisi. */
    public function kosong(): bool
    {
        if (trim((string) $this->teks) !== '') return false;

        foreach ((array) $this->baris as $b) {
            foreach ((array) $b as $v) {
                if (trim(is_scalar($v) ? (string) $v : '') !== '') return false;
            }
        }

        return true;
    }
}
