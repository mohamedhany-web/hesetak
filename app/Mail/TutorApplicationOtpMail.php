<?php

namespace App\Mail;

use App\Models\TutorApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TutorApplicationOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public TutorApplication $application,
        public string $code,
        public string $channel = 'email',
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->channel === 'phone'
            ? 'رمز التحقق من الجوال — تقديم معلم'
            : 'رمز التحقق من البريد — تقديم معلم';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.tutor-application-otp');
    }
}