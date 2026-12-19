<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Thư gửi liên kết đặt lại mật khẩu có thời hạn, dùng một lần (TK07).
 */
class ResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $hoTen,
        public string $resetUrl,
        public int $expireMinutes = 30,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Đặt lại mật khẩu tài khoản CGV Cinemas',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.reset-password',
        );
    }
}
