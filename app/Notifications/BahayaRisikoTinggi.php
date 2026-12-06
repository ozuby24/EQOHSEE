<?php

namespace App\Notifications;

use App\Models\HazardReport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Surel "HAZARD RISIKO TINGGI" — padanan peringatan Hazard Report v3.0
 * yang terkirim begitu laporan berisiko tinggi masuk.
 *
 * Sengaja tidak diantrekan, sama seperti pemberitahuan Miners: pemasangan
 * tanpa pekerja antrean akan menahannya diam-diam, sementara temuan
 * berisiko tinggi justru bertenggat 1 × 24 jam.
 */
class BahayaRisikoTinggi extends Notification
{
    use Queueable;

    public function __construct(public readonly HazardReport $laporan) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->laporan;

        return (new MailMessage())
            ->subject('HAZARD RISIKO TINGGI - '.$r->kode)
            ->greeting('Halo '.($notifiable->name ?? 'Bapak/Ibu').',')
            ->line('Laporan bahaya berisiko TINGGI baru masuk dan harus diproses dalam 1 × 24 jam.')
            ->line('ID: '.$r->kode)
            ->line('Pelapor: '.($r->pelapor_nama ?: '-'))
            ->line('Lokasi: '.($r->lokasi ?: '-'))
            ->line('Ditujukan kepada: '.($r->company?->name ?: ($r->terlapor ?: '-')))
            ->line('Deskripsi: '.\Illuminate\Support\Str::limit((string) $r->deskripsi, 300))
            ->line('Batas akhir: '.($r->batas_akhir?->format('d/m/Y') ?? '-'))
            ->action('Buka laporan', route('hazard.show', $r))
            ->line('Surel ini dikirim otomatis oleh EQOHSEE. Tidak perlu dibalas.');
    }
}
