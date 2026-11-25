<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ZipPdfAuditoriasListoNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $url,
        public int $cantidad,
        public int $omitidos = 0,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'zip_pdf_auditorias_listo',
            'url' => $this->url,
            'cantidad' => $this->cantidad,
            'omitidos' => $this->omitidos,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
