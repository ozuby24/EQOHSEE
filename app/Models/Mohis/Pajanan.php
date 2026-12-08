<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BarisKatalog;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Mohis\Katalog;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Hasil ukur pajanan per kelompok pajanan serupa (SEG). NAB diisi
 * pengukurnya sesuai Permenaker 5/2018 — tidak ditanam di kode — dan
 * rasio terhadap NAB dihitung saat disimpan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Pajanan extends Model
{
    use BarisKatalog;

    public const KATALOG = Katalog::class;
    public const KUNCI = 'pajanan';

    protected $table = 'mohis_pajanan';

    protected $guarded = ['id'];

    public function namaBaris(): string
    {
        return trim(($this->tanggal?->format('Y-m-d') ?? '').' · '.$this->agen.' · '.($this->seg ?? ''), ' ·');
    }
}
