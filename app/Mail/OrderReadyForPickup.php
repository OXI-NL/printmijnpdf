<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\OrderShipment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderReadyForPickup extends Mailable
{
    use Queueable, SerializesModels;

    public Order $order;

    /** Herdruk, vervanging of nalevering; null bij de eerste levering */
    public ?OrderShipment $shipment;

    public function __construct(Order $order, ?OrderShipment $shipment = null)
    {
        $this->order = $order;
        $this->shipment = $shipment;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->shipment?->isReship()
                ? '🏪 ' . $this->shipment->ordinal . ' levering ligt klaar! - '
                : '🏪 Je bestelling ligt klaar! - ') . $this->order->order_number,
            cc: [config('mail.pickup_cc')],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-ready-pickup',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
