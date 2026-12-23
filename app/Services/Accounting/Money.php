<?php

namespace App\Services\Accounting;

/** Rekenen in hele eurocenten; nergens zwevendekommagetallen. */
final class Money
{
    /**
     * Splitst een bedrag inclusief btw in [exclusief, btw]. Zelfde uitkomst als op de facturen: exclusief wordt
     * afgerond op hele centen, de btw is het verschil.
     *
     * @param  string  $rate  het tarief als "21.00"
     * @return array{0: int, 1: int}
     */
    public static function splitInclusive(int $incl, string $rate): array
    {
        $divisor = 10000 + self::fromDecimal($rate);
        $excl = self::divideRounded($incl * 10000, $divisor);

        return [$excl, $incl - $excl];
    }

    /** Btw over een bedrag exclusief btw. Alleen om te vergelijken; het geregistreerde bedrag blijft leidend. */
    public static function vatOver(int $excl, string $rate): int
    {
        return self::divideRounded($excl * self::fromDecimal($rate), 10000);
    }

    /** "-0.29" wordt -29 */
    public static function fromDecimal(string $value): int
    {
        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-+')), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $negative ? -$cents : $cents;
    }

    /** -29 wordt "-0.29" (voor XML) */
    public static function toDecimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** "− € 15,33" */
    public static function euro(?int $cents): string
    {
        if ($cents === null) {
            return 'niet beschikbaar';
        }

        return ($cents < 0 ? '− ' : '').'€ '.self::plain(abs($cents));
    }

    /** "1.234,56", zonder teken voor de valuta */
    public static function plain(int $cents): string
    {
        $whole = strrev(implode('.', str_split(strrev((string) intdiv(abs($cents), 100)), 3)));

        return ($cents < 0 ? '-' : '').$whole.','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** "21.00" wordt "21%", "5.50" wordt "5,5%" */
    public static function rateLabel(string $rate): string
    {
        return str_replace('.', ',', rtrim(rtrim(self::toDecimal(self::fromDecimal($rate)), '0'), '.')).'%';
    }

    private static function divideRounded(int $value, int $divisor): int
    {
        $rounded = intdiv(2 * abs($value) + $divisor, 2 * $divisor);

        return $value < 0 ? -$rounded : $rounded;
    }
}
