<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EventosCcuWeeklyMail extends Mailable
{
    public function __construct(public array $report, private array $files) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address('notificaciones@saep.cl', 'SAEP notificaciones'),
            subject: 'SAEP | Eventos CCU · '.$this->report['total'].' eventos · '.substr($this->report['end'],0,10),
        );
    }

    public function content(): Content
    {
        return new Content(view:'emails.eventos_ccu_weekly');
    }

    public function attachments(): array
    {
        return array_map(fn($path)=>Attachment::fromPath($path),$this->files);
    }
}
