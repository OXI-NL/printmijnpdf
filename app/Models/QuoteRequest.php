<?php

namespace App\Models;

use App\Services\PdfFormatValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Aanvraag voor een afwijkend formaat: de klant stuurt een PDF in, de admin zet
 * er een prijs op en de klant betaalt via een persoonlijke link (route quote.show).
 */
class QuoteRequest extends Model
{
    public const STATUS_NEW = 'new';
    /** Telefonische aanvraag: het voorstel is verstuurd, de klant moet de PDF nog uploaden */
    public const STATUS_AWAITING_PDF = 'awaiting_pdf';
    /** De klant heeft de PDF geüpload; betalen kan pas als de admin hem heeft vrijgegeven */
    public const STATUS_CHECKING = 'checking';
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_PAID = 'paid';

    /** Zo lang is een prijsvoorstel geldig */
    public const VALID_DAYS = 14;

    protected $fillable = [
        'reference',
        'token',
        'status',
        'archived_at',
        'customer_name',
        'customer_email',
        'customer_phone',
        'requested_quantity',
        'customer_note',
        'pdf_original_name',
        'pdf_path',
        'page_count',
        'detected_width_mm',
        'detected_height_mm',
        'rejection_reason',
        'description',
        'quoted_pages',
        'quantity',
        'binding_type',
        'print_side',
        'price_print',
        'price_shipping',
        'admin_message',
        'quoted_at',
        'expires_at',
        'order_id',
        'paid_at',
    ];

    protected $casts = [
        'detected_width_mm' => 'float',
        'detected_height_mm' => 'float',
        'page_count' => 'integer',
        'quoted_pages' => 'integer',
        'quantity' => 'integer',
        'requested_quantity' => 'integer',
        'price_print' => 'integer',
        'price_shipping' => 'integer',
        'archived_at' => 'datetime',
        'quoted_at' => 'datetime',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (QuoteRequest $quote) {
            $quote->reference ??= 'MW-' . now()->format('ymd') . '-' . strtoupper(Str::random(4));
            $quote->token ??= Str::random(48);
        });
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /** Alle orders die uit dit voorstel zijn gestart, ook niet-betaalde pogingen */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function isNew(): bool
    {
        return $this->status === self::STATUS_NEW;
    }

    public function isAwaitingPdf(): bool
    {
        return $this->status === self::STATUS_AWAITING_PDF;
    }

    public function isChecking(): bool
    {
        return $this->status === self::STATUS_CHECKING;
    }

    /** De klant kan nu een PDF uploaden */
    public function canUpload(): bool
    {
        return $this->isAwaitingPdf() && ! $this->isExpired() && ! $this->isArchived();
    }

    /** Een telefonische aanvraag begint zonder PDF; pdf_path is dan leeg */
    public function hasPdf(): bool
    {
        return filled($this->pdf_path) && Storage::disk('local')->exists($this->pdf_path);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isExpired(): bool
    {
        // Wie op tijd een PDF uploadde, hoeft niet te vrezen dat onze controle te lang duurt
        return ! $this->isChecking() && $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** De klant kan nu betalen: er is een voorstel, het is nog geldig en nog niet betaald */
    public function isPayable(): bool
    {
        return $this->status === self::STATUS_QUOTED && ! $this->isExpired() && ! $this->isArchived();
    }

    /** Alleen de aanvragen die nog in de werklijst horen */
    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }

    /** Aanvragen waar de admin iets mee moet: een prijs invullen of een PDF controleren */
    public function scopeToDo($query)
    {
        return $query->notArchived()->whereIn('status', [self::STATUS_NEW, self::STATUS_CHECKING]);
    }

    public function url(): string
    {
        return route('quote.show', $this->token);
    }

    /** Totaal in centen incl. btw, met of zonder verzendkosten */
    public function total(string $deliveryType = 'shipping'): int
    {
        return (int) $this->price_print + ($deliveryType === 'pickup' ? 0 : (int) $this->price_shipping);
    }

    /** "21 december 2026": de app draait niet in het Nederlands, dus zelf vertalen */
    public static function dutchDate(?\DateTimeInterface $date): string
    {
        if ($date === null) {
            return '';
        }

        $months = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

        return $date->format('j') . ' ' . $months[(int) $date->format('n') - 1] . ' ' . $date->format('Y');
    }

    public static function euro(?int $cents): string
    {
        return '€ ' . number_format(($cents ?? 0) / 100, 2, ',', '.');
    }

    public function getDetectedSizeLabelAttribute(): ?string
    {
        if ($this->detected_width_mm === null || $this->detected_height_mm === null) {
            return null;
        }

        $mm = fn (float $v) => str_replace('.', ',', (string) round($v, 1));

        return "{$mm($this->detected_width_mm)} × {$mm($this->detected_height_mm)} mm";
    }

    public function getFinishingLabelAttribute(): ?string
    {
        return match ($this->binding_type) {
            'booklet' => 'Geniet boekje',
            'loose' => 'Losse pagina\'s, ' . ($this->print_side === 'single' ? 'enkelzijdig' : 'dubbelzijdig'),
            default => null,
        };
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->isArchived()) {
            return 'Gearchiveerd';
        }

        if (in_array($this->status, [self::STATUS_QUOTED, self::STATUS_AWAITING_PDF], true) && $this->isExpired()) {
            return 'Voorstel verlopen';
        }

        return match ($this->status) {
            self::STATUS_NEW => 'Nieuw',
            self::STATUS_AWAITING_PDF => 'Wacht op PDF',
            self::STATUS_CHECKING => 'PDF controleren',
            self::STATUS_QUOTED => 'Voorstel verstuurd',
            self::STATUS_PAID => 'Betaald',
            default => $this->status,
        };
    }

    /**
     * Prijsklasse voor de orderregel (A5, A4 of A3), bepaald op de gemeten
     * pagina. Groter dan A3 telt als A3; onbekend als A4. Op de order zelf
     * toont het label de echte snijmaat, dus dit veld is alleen administratief.
     */
    public function priceClass(): string
    {
        if ($this->detected_width_mm === null || $this->detected_height_mm === null) {
            return 'A4';
        }

        $toPt = fn (float $mm) => $mm / 25.4 * 72;
        $short = $toPt(min($this->detected_width_mm, $this->detected_height_mm));
        $long = $toPt(max($this->detected_width_mm, $this->detected_height_mm));

        foreach (PdfFormatValidator::FORMATS as $name => $dims) {
            if ($short <= $dims['width'] + 5 && $long <= $dims['height'] + 5) {
                return $name;
            }
        }

        return 'A3';
    }
}
