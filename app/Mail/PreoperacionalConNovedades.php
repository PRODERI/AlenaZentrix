<?php

namespace App\Mail;

use App\Models\PreoperacionalMoto;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso a los correos de alerta de la empresa cuando un preoperacional de motocicleta tiene puntos No cumple.
 */
class PreoperacionalConNovedades extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public PreoperacionalMoto $preoperacional) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Preoperacional con novedades — '.$this->preoperacional->placa.' — '.$this->preoperacional->nombre_completo,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.preoperacional-con-novedades',
            with: [
                'preoperacional' => $this->preoperacional,
                'fallas' => $this->preoperacional->puntosNoCumple(),
            ],
        );
    }
}
