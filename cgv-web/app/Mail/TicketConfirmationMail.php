<?php

namespace App\Mail;

use App\Models\DonHang;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email xác nhận mua vé thành công kèm mã đơn, lịch chiếu, ghế, số tiền và liên kết mở vé (VE02).
 */
class TicketConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public DonHang $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Xác nhận vé CGV #{$this->order->ma_don} — ".($this->order->suatChieu?->phim?->ten_phim ?? 'CGV Cinemas'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.ticket-confirmation',
            with: [
                'order' => $this->order,
                'ticketsUrl' => route('tickets.index', ['ticket' => $this->order->ma_don]),
            ],
        );
    }
}
