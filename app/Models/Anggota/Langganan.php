<?php

namespace App\Models\Anggota;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Langganan satu workspace (perusahaan). Satu langganan HIDUP per
 * workspace — status selain 'berhenti' — ditegakkan oleh Langganan::hidupUntuk
 * dan oleh Siklus, karena indeks unik bersyarat tidak portabel.
 */
class Langganan extends Model
{
    protected $table = 'anggota_langganan';

    public const UJI_COBA = 'uji_coba';
    public const AKTIF    = 'aktif';
    public const TENGGANG = 'tenggang';
    public const TERBATAS = 'terbatas';
    public const BERHENTI = 'berhenti';

    /** Status yang masih memberi hak (terbatas: hanya baca + ekspor). */
    public const HIDUP = [self::UJI_COBA, self::AKTIF, self::TENGGANG, self::TERBATAS];

    public const LABEL = [
        self::UJI_COBA => 'Uji coba',
        self::AKTIF    => 'Aktif',
        self::TENGGANG => 'Masa tenggang',
        self::TERBATAS => 'Masa terbatas (hanya baca)',
        self::BERHENTI => 'Berhenti',
    ];

    protected $fillable = [
        'company_id', 'paket_id', 'siklus', 'status', 'mulai', 'berakhir', 'tenggang_sampai',
        'terbatas_sampai', 'perpanjang_otomatis', 'paket_berikutnya_id', 'siklus_berikutnya',
        'pesanan_terakhir_id', 'harga_terkunci', 'harga_terkunci_sampai', 'dibuat_oleh',
    ];

    protected function casts(): array
    {
        return [
            'mulai' => 'date',
            'berakhir' => 'date',
            'tenggang_sampai' => 'date',
            'terbatas_sampai' => 'date',
            'harga_terkunci_sampai' => 'date',
            'perpanjang_otomatis' => 'boolean',
            'harga_terkunci' => 'integer',
        ];
    }

    public function company()   { return $this->belongsTo(Company::class); }
    public function paket()     { return $this->belongsTo(Paket::class, 'paket_id'); }
    public function modul()     { return $this->hasMany(LanggananModul::class, 'langganan_id'); }
    public function tambahan()  { return $this->hasMany(Tambahan::class, 'langganan_id'); }
    public function riwayat()   { return $this->hasMany(Riwayat::class, 'langganan_id')->orderByDesc('id'); }
    public function pembuat()   { return $this->belongsTo(User::class, 'dibuat_oleh'); }

    /** Langganan hidup sebuah workspace, atau null (Bronze). */
    public static function hidupUntuk(?int $companyId): ?self
    {
        if (! $companyId) return null;

        return static::query()->with('paket')
            ->where('company_id', $companyId)
            ->whereIn('status', self::HIDUP)
            ->latest('id')->first();
    }

    /** Sisa hari periode berjalan (0 bila sudah lewat). */
    public function sisaHari(): int
    {
        return max(0, (int) now()->startOfDay()->diffInDays($this->berakhir, false));
    }

    public function label(): string
    {
        return self::LABEL[$this->status] ?? $this->status;
    }
}
