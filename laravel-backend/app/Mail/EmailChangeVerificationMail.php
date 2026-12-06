<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailChangeVerificationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public string $verificationUrl)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Confirma tu nuevo correo de Suplementor");
    }

    public function content(): Content
    {
        return new Content(
            text: "mail.email-change-verification",
            with: ["verificationUrl" => $this->verificationUrl]
        );
    }
}
