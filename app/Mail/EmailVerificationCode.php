<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EmailVerificationCode extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $verificationCode)
    {
    }

    public function build(): static
    {
        return $this->subject('Verify your ExamBlueprint email')
            ->view('emails.email-verification');
    }
}
