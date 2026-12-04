<?php

namespace App\Models\Statistik\Concerns;

use App\Support\Statistik\Regulasi;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Status masa berlaku dihitung saat dibaca, bukan disimpan: status yang
 * disimpan menjadi basi tepat pada hari dokumennya habis, dan justru hari
 * itulah status EXPIRED paling dibutuhkan (FSD SLA — H-0).
 */
trait MasaBerlaku
{
    protected function masa(): Attribute
    {
        return Attribute::get(fn () => Regulasi::masaBerlaku($this->berlaku_sampai));
    }
}
