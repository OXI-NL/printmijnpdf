<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\OrderShipment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderShipped extends Mailable
{
    use Queueable, SerializesModels;

    public Order $order;

    /** Herdruk, vervanging of nalevering; null bij de eerste levering */
    public ?OrderShipment $shipment;

    /**
     * Create a new message instance.
     */
    public function __construct(Order $order, ?OrderShipment $shipment = null)
    {
        $this->order = $order;
        $this->shipment = $shipment;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->shipment?->isReship()
                ? '🚚 ' . $this->shipment->ordinal . ' zending onderweg - '
                : '🚚 Je bestelling is onderweg! - ') . $this->order->order_number,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.order-shipped',
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
