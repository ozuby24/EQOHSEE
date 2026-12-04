<?php

namespace App\Support\Statistik;

use App\Models\Company;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LingkupLintas;
use Illuminate\Database\Eloquent\Builder as Eloquent;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lingkup data statistik: perusahaan aktif beserta anak-anaknya (IUJP
 * yang berakun sendiri), SATU tingkat ke bawah — tidak pernah induk,
 * tidak pernah saudara.
 *
 * Setiap pembacaan lintas perusahaan lewat kelas ini, dan kelas ini
 * menolak tabel yang tidak tercantum di LingkupLintas::STATISTIK.
 * Menambah tabel ke statistik gabungan karena itu tetap keputusan sadar
 * yang terlihat di satu berkas.
 *
 * ids null = tanpa batas (administrator yang tidak memilih perusahaan,
 * atau pemasangan satu-perusahaan tanpa penempatan).
 */
final class Lingkup
{
    /** @var array<int, string>|null */
    private ?array $nama = null;

    /** @param list<int>|null $ids */
    private function __construct(public readonly ?array $ids, public readonly ?int $pusat) {}

    public static function untuk(?int $c): self
    {
        if (!$c) return new self(null, null);

        $anak = Company::withoutGlobalScopes()->where('parent_id', $c)->pluck('id')->map(fn ($v) => (int) $v)->all();

        return new self(array_values(array_unique([$c, ...$anak])), $c);
    }

    private static function jaga(string $tabel): void
    {
        if (!LingkupLintas::statistik($tabel)) {
            throw new \LogicException("Tabel {$tabel} tidak terdaftar di LingkupLintas::STATISTIK.");
        }
    }

    /** Kueri tabel statistik yang dibatasi ke lingkup. */
    public function tabel(string $tabel, ?string $alias = null): Builder
    {
        self::jaga($tabel);
        $q = DB::table($alias ? "{$tabel} as {$alias}" : $tabel);

        return $this->batasi($q, ($alias ?? $tabel).'.company_id');
    }

    /**
     * Kueri model statistik lintas perusahaan dalam lingkup. Global scope
     * perusahaan dilepas DENGAN TEGAS di sini dan digantikan daftar id
     * lingkup — jadi yang terbaca tetap sendiri + anak sendiri.
     *
     * @param class-string<\Illuminate\Database\Eloquent\Model> $kelas
     */
    public function model(string $kelas): Eloquent
    {
        $tabel = (new $kelas)->getTable();
        self::jaga($tabel);

        return $kelas::query()->withoutGlobalScope(MilikPerusahaan::class)
            ->when($this->ids !== null, fn ($q) => $q->whereIn($tabel.'.company_id', $this->ids));
    }

    public function batasi(Builder $q, string $kolom): Builder
    {
        return $this->ids === null ? $q : $q->whereIn($kolom, $this->ids);
    }

    public function memuat(?int $company): bool
    {
        return $this->ids === null || in_array((int) $company, $this->ids, true);
    }

    /** Lingkup ini menaungi lebih dari satu akun perusahaan. */
    public function gabungan(): bool
    {
        return $this->ids === null || count($this->ids) > 1;
    }

    /** @return array<int, string> id akun perusahaan => nama */
    public function namaAkun(): array
    {
        return $this->nama ??= Company::withoutGlobalScopes()
            ->when($this->ids !== null, fn ($q) => $q->whereIn('id', $this->ids))
            ->pluck('name', 'id')->map(fn ($v) => (string) $v)->all();
    }

    /**
     * Nama perusahaan efektif sebuah baris: kolom `perusahaan` bila diisi,
     * selain itu nama akun perusahaan pemilik barisnya — IUJP berakun
     * sendiri tidak perlu menulis namanya di setiap baris.
     */
    public function namaEfektif(?string $tertulis, ?int $company): string
    {
        $t = trim((string) $tertulis);

        return $t !== '' ? $t : ($this->namaAkun()[(int) $company] ?? 'Tanpa perusahaan');
    }
}
