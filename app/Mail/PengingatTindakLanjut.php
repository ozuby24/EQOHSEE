<?php

namespace App\Mail;

use App\Models\Company;
use App\Services\PengingatTindakLanjut as PengingatTindakLanjutLayanan;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Address, Content, Envelope};

/**
 * Email pengingat batas waktu tindak lanjut temuan satu perusahaan: daftar
 * temuan yang targetnya sudah dekat beserta tautannya
 * (App\Services\PengingatTindakLanjut). Penerimanya akun auditi perusahaan
 * atau penerima yang dipilih auditor pada temuan; $pic terisi untuk kiriman
 * manual "Kirim pengingat" per PIC di halaman Temuan. Dikirim langsung,
 * tanpa antrean — server tidak menjalankan pekerja antrean.
 */
class PengingatTindakLanjut extends Mailable
{
    /**
     * @param list<array{nomor:string, kode:string, kategori:string, uraian:string, target:string, sisa:int|null, jadwal:string, status:string, audit:string, url:string}> $temuan
     * @param list<array{email:string, nama:string, peran:string}> $penerima
     */
    public function __construct(public Company $perusahaan, public array $temuan, public array $penerima = [], public string $pic = '') {}

    public function envelope(): Envelope
    {
        $n = count($this->temuan);
        $dari = PengingatTindakLanjutLayanan::pengirim();

        return new Envelope(
            from: new Address($dari['address'], $dari['name']),
            subject: $this->pic !== ''
                ? "Pengingat tindak lanjut: {$n} temuan audit SMKP {$this->perusahaan->name} — PIC {$this->pic}"
                : "Pengingat tindak lanjut: {$n} temuan audit SMKP {$this->perusahaan->name} mendekati batas waktu",
        );
    }

    public function content(): Content
    {
        $peran = array_unique(array_column($this->penerima, 'peran'));

        return new Content(markdown: 'mail.pengingat-tindak-lanjut', with: [
            'daftar' => route('smkp.tindak-lanjut'),
            'jadwal' => PengingatTindakLanjutLayanan::labelJadwal(),
            // Sapaan: akun auditi (bawaan) atau penerima yang dipilih auditor pada temuan.
            'auditi' => !$peran || $peran === ['auditi'],
            'nama'   => count($this->penerima) === 1 ? trim((string) $this->penerima[0]['nama']) : '',
            'lewat'  => count(array_filter($this->temuan, fn (array $t) => $t['sisa'] !== null && $t['sisa'] < 0)),
        ]);
    }
}
