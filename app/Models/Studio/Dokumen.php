<?php

namespace App\Models\Studio;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\{Company, Document, User};
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Studio\Template;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Satu draf atau revisi dokumen yang disusun di Studio Dokumen.
 *
 * Statusnya satu arah: draf → diajukan → diperiksa → terbit. Minta
 * revisi mengembalikannya ke draf dengan catatan pemeriksa. Dokumen yang
 * sudah terbit tidak disunting lagi; revisi berikutnya adalah baris
 * baru yang menunjuk baris register (`document_id`) yang sama.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Dokumen extends Model
{
    use BerpemilikPerusahaan;

    public const DRAF      = 'draf';
    public const DIAJUKAN  = 'diajukan';
    public const DIPERIKSA = 'diperiksa';
    public const TERBIT    = 'terbit';
    public const DITARIK   = 'ditarik';

    public const STATUS = [self::DRAF, self::DIAJUKAN, self::DIPERIKSA, self::TERBIT, self::DITARIK];

    public const LABEL_STATUS = [
        self::DRAF      => 'Draf',
        self::DIAJUKAN  => 'Menunggu pemeriksa',
        self::DIPERIKSA => 'Menunggu pengesah',
        self::TERBIT    => 'Terbit',
        self::DITARIK   => 'Ditarik',
    ];

    protected $table = 'studio_dokumen';

    protected $fillable = [
        'company_id', 'user_id', 'jenis', 'kode', 'judul', 'departemen', 'area', 'revisi', 'status',
        'bekal', 'skor_lengkap', 'induk_id', 'document_id',
        'berkas_asal', 'nama_berkas_asal', 'analisa_ringkasan', 'analisa_temuan',
        'catatan_revisi', 'diajukan_oleh', 'diajukan_pada', 'diperiksa_oleh', 'diperiksa_pada',
        'disahkan_oleh', 'disahkan_pada', 'tanggal_tinjau',
    ];

    protected function casts(): array
    {
        return [
            'bekal'          => 'array',
            'analisa_temuan' => 'array',
            'revisi'         => 'integer',
            'skor_lengkap'   => 'integer',
            'diajukan_pada'  => 'datetime',
            'diperiksa_pada' => 'datetime',
            'disahkan_pada'  => 'datetime',
            'tanggal_tinjau' => 'date',
        ];
    }

    public function bagian(): HasMany { return $this->hasMany(Bagian::class, 'dokumen_id')->orderBy('urutan'); }
    public function saran(): HasMany { return $this->hasMany(Saran::class, 'dokumen_id'); }
    public function turunan(): HasMany { return $this->hasMany(self::class, 'induk_id'); }
    public function induk(): BelongsTo { return $this->belongsTo(self::class, 'induk_id'); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function penyusun(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
    public function pemeriksa(): BelongsTo { return $this->belongsTo(User::class, 'diperiksa_oleh'); }
    public function pengesah(): BelongsTo { return $this->belongsTo(User::class, 'disahkan_oleh'); }
    public function register(): BelongsTo { return $this->belongsTo(Document::class, 'document_id'); }

    public function template(): array
    {
        return Template::jenis($this->jenis);
    }

    /** Masih boleh disunting: hanya draf. */
    public function dapatDisunting(): bool
    {
        return $this->status === self::DRAF;
    }

    public function labelRevisi(): string
    {
        return 'Rev. '.str_pad((string) $this->revisi, 2, '0', STR_PAD_LEFT);
    }
}
