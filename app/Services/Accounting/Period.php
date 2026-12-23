<?php

namespace App\Services\Accounting;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Eén kalendermaand in Nederlandse tijd */
final class Period
{
    private const MONTHS = [1 => 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

    public function __construct(public readonly int $year, public readonly int $month)
    {
        if ($month < 1 || $month > 12 || $year < 2024 || $year > 2100) {
            throw new InvalidArgumentException('Ongeldige maand of jaar.');
        }
    }

    /** "2026-10" */
    public static function parse(string $key): self
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $key, $m)) {
            throw new InvalidArgumentException('Ongeldige maand of jaar.');
        }

        return new self((int) $m[1], (int) $m[2]);
    }

    public static function previous(): self
    {
        $date = CarbonImmutable::now('Europe/Amsterdam')->startOfMonth()->subMonth();

        return new self($date->year, $date->month);
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->month, 1, 0, 0, 0, config('app.timezone'));
    }

    public function end(): CarbonImmutable
    {
        return $this->start()->endOfMonth();
    }

    public function key(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    public function label(): string
    {
        return self::MONTHS[$this->month].' '.$this->year;
    }

    public function hasEnded(): bool
    {
        return CarbonImmutable::now()->gt($this->end());
    }

    public static function monthNames(): array
    {
        return self::MONTHS;
    }
}
