<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class UserPasswordResetMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $email,
        public readonly string $resetUrl,
        public readonly int $expiresInMinutes,
    ) {}

    public function build(): static
    {
        return $this
            ->subject('Redefina sua senha')
            ->view('emails.password-reset');
    }
}
