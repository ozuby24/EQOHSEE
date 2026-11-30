<?php

namespace App\Models\Anggota;

use App\Models\{Company, User};
use App\Support\Anggota\{Hak, PeranWorkspace};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Undangan anggota tim workspace (PASANG Update 30).
 *
 * Kuota pengguna paket (kuota.pengguna) dihitung dari anggota aktif DITAMBAH
 * undangan yang masih berlaku: tanpa itu, sepuluh undangan dapat dikirim
 * untuk kuota tiga kursi, dan tujuh orang terakhir baru tahu saat menekan
 * "Terima".
 */
class Undangan extends Model
{
    protected $table = 'anggota_undangan';

    public const HARI_BERLAKU = 7;

    protected $fillable = ['company_id', 'email', 'peran', 'tujuan_company_id', 'token_hash', 'diundang_oleh', 'kedaluwarsa_pada'];

    protected function casts(): array
    {
        return ['kedaluwarsa_pada' => 'datetime', 'diterima_pada' => 'datetime', 'dibatalkan_pada' => 'datetime'];
    }

    public function company() { return $this->belongsTo(Company::class); }
    public function pengundang() { return $this->belongsTo(User::class, 'diundang_oleh'); }
    public function tujuan() { return $this->belongsTo(Company::class, 'tujuan_company_id'); }

    /** @param Builder<self> $q */
    public function scopeBerlaku(Builder $q): void
    {
        $q->whereNull('diterima_pada')->whereNull('dibatalkan_pada')->where('kedaluwarsa_pada', '>', now());
    }

    public function berlaku(): bool
    {
        return ! $this->diterima_pada && ! $this->dibatalkan_pada && $this->kedaluwarsa_pada->isFuture();
    }

    public static function sidik(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function dariToken(string $token): ?self
    {
        return strlen($token) === 48 ? self::query()->where('token_hash', self::sidik($token))->first() : null;
    }

    /** Buat (atau perbarui) undangan untuk alamat ini; token mentah dikembalikan SEKALI. */
    public static function buat(Company $c, string $email, User $oleh, ?string $peran = null, ?int $tujuan = null): array
    {
        $token = Str::random(48);
        $email = strtolower(trim($email));

        self::query()->where('company_id', $c->id)->where('email', $email)->berlaku()
            ->update(['dibatalkan_pada' => now()]);

        $u = self::create([
            'company_id' => $c->id, 'email' => $email, 'token_hash' => self::sidik($token),
            'peran' => $peran, 'tujuan_company_id' => $tujuan && $tujuan !== $c->id ? $tujuan : null,
            'diundang_oleh' => $oleh->id, 'kedaluwarsa_pada' => now()->addDays(self::HARI_BERLAKU),
        ]);

        return [$u, $token];
    }

    /** Anggota aktif workspace beserta IUJP terhubungnya (Update 31). */
    public static function anggota(Company $c): int
    {
        $akar = PeranWorkspace::akar($c) ?? $c;

        return User::query()->whereIn('company_id', PeranWorkspace::lingkup($akar))
            ->where(fn ($q) => $q->where('active', true)->orWhereNull('active'))->count();
    }

    /** Kursi terpakai = anggota aktif + undangan yang masih berlaku. */
    public static function kursiTerpakai(Company $c): int
    {
        $akar = PeranWorkspace::akar($c) ?? $c;

        return self::anggota($akar) + self::query()->where('company_id', $akar->id)->berlaku()->count();
    }

    /** Batas kursi paket workspace ini; -1 = tak terbatas. */
    public static function kuota(Company $c): int
    {
        $pemilik = (PeranWorkspace::akar($c) ?? $c)->pemilik;
        if (! $pemilik || ! Hak::cloud()) return -1;

        return Hak::kuota($pemilik, 'kuota.pengguna');
    }
}
