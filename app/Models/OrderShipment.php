<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Eén levering van een order: de eerste zending, of een herdruk, vervanging of
 * nalevering. Zonder shipped_at is het een opnieuw-verzenden met alleen een label.
 */
class OrderShipment extends Model
{
    /** Redenen voor opnieuw verzenden, met de standaardtekst voor de klant */
    public const REASONS = [
        'herdruk' => [
            'label' => 'Herdruk (klacht)',
            'pakbon' => 'herdruk',
            'message' => 'Het spijt ons dat je eerste levering niet was zoals je mocht verwachten. We hebben je bestelling opnieuw gedrukt.',
        ],
        'vervanging' => [
            'label' => 'Vervanging (zoek of beschadigd)',
            'pakbon' => 'vervanging',
            'message' => 'Je eerste pakket is helaas zoekgeraakt of beschadigd aangekomen. Je krijgt kosteloos een nieuw exemplaar.',
        ],
        'nalevering' => [
            'label' => 'Nalevering (ontbrekend deel)',
            'pakbon' => 'nalevering',
            'message' => 'In je eerste levering ontbrak een deel van je bestelling. Hierbij het ontbrekende deel.',
        ],
        'onderlevering' => [
            'label' => 'Vanwege onderlevering',
            'pakbon' => 'nalevering vanwege onderlevering',
            'message' => 'Je hebt minder exemplaren ontvangen dan je had besteld. Hierbij de exemplaren die nog ontbraken.',
        ],
        'anders' => [
            'label' => 'Anders',
            'pakbon' => 'extra zending',
            'message' => '',
        ],
    ];

    private const ORDINALS = [2 => 'Tweede', 3 => 'Derde', 4 => 'Vierde', 5 => 'Vijfde'];

    protected $fillable = [
        'order_id',
        'sequence',
        'delivery_type',
        'reason',
        'customer_message',
        'track_trace',
        'postnl_product',
        'postnl_label_path',
        'postnl_label_created_at',
        'shipped_at',
    ];

    protected $casts = [
        'sequence' => 'integer',
        'shipped_at' => 'datetime',
        'postnl_label_created_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function isReship(): bool
    {
        return $this->sequence > 1;
    }

    public function isPickup(): bool
    {
        return $this->delivery_type === 'pickup';
    }

    public function getReasonLabelAttribute(): ?string
    {
        return self::REASONS[$this->reason]['label'] ?? null;
    }

    /** "Tweede", "Derde", … voor onderwerp en kop van de mail */
    public function getOrdinalAttribute(): string
    {
        return self::ORDINALS[$this->sequence] ?? "{$this->sequence}e";
    }

    /** "Zending 2 – herdruk" op de pakbon en in de historie */
    public function getTitleAttribute(): string
    {
        $reason = self::REASONS[$this->reason]['pakbon'] ?? null;

        return "Zending {$this->sequence}" . ($this->isReship() && $reason ? " – {$reason}" : '');
    }

    public function labelPath(): string
    {
        return 'labels/' . $this->order->order_number . '-zending-' . $this->sequence . '.pdf';
    }

    public function hasLabel(): bool
    {
        return $this->postnl_label_path && Storage::disk('local')->exists($this->postnl_label_path);
    }

    public function deleteLabel(): void
    {
        if ($this->hasLabel()) {
            Storage::disk('local')->delete($this->postnl_label_path);
        }
    }
}
