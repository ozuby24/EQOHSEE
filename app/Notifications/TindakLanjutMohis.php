<?php

namespace App\Notifications;

use App\Support\Mohis\Pemberitahuan;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Surel tindak lanjut MOHIS untuk dokter perusahaan.
 *
 * Isinya SENGAJA miskin: kode pekerja, tingkat prioritas, dan tenggat.
 * Tidak ada diagnosis, ICD-10, kategori skor, atau nilai laboratorium —
 * surel dapat terbaca orang lain di perangkat penerima, dan rinciannya
 * hanya boleh dibuka di MOHIS oleh pemegang hak klinis (ST-19).
 */
class TindakLanjutMohis extends Notification
{
    use Queueable;

    /** @param array{subjek: string, baris: list<string>, tautan: string} $isi */
    public function __construct(public readonly array $isi) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage())->subject($this->isi['subjek'])->greeting('Halo '.($notifiable->name ?? 'Dokter').',');
        foreach ($this->isi['baris'] as $b) $m->line($b);

        return $m->action('Buka antrean MOHIS', $this->isi['tautan'])
            ->line(Pemberitahuan::PENUTUP);
    }
}
