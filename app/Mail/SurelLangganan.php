<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Address, Content, Envelope};

/**
 * Surel membership EQOHSEE Cloud (PASANG Update 30) — satu bentuk untuk
 * semua jenis: judul, paragraf, rincian, satu tombol. Isinya disusun
 * App\Support\Anggota\Surel; templatnya resources/views/mail/langganan.
 */
class SurelLangganan extends Mailable
{
    /**
     * @param list<string>          $paragraf
     * @param array<string,string>  $rincian label → nilai
     * @param array{label:string,url:string}|null $tombol
     */
    public function __construct(
        public string $judul,
        public string $sapaan,
        public array $paragraf,
        public array $rincian = [],
        public ?array $tombol = null,
        public ?string $catatan = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
            subject: $this->judul,
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.langganan');
    }
}
