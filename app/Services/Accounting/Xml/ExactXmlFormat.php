<?php

namespace App\Services\Accounting\Xml;

/** Eén importformaat van Exact. Een nieuw formaat is één klasse erbij, plus een regel in ExactXml::FORMATS. */
interface ExactXmlFormat
{
    public function key(): string;

    public function label(): string;

    /** Waarom deze rapportage niet in dit formaat kan, of null als het wel kan. */
    public function problem(array $report, array $settings): ?string;

    /** @return array<string, string> instelling => naam, van alles wat dit formaat nodig heeft */
    public function requiredSettings(): array;

    /** @param  array  $report  booking_reference, booking_date (Y-m-d), description, rates en net */
    public function build(array $report, array $settings): string;

    /**
     * Leest de bedragen terug uit de XML, om ze met de rapportage te vergelijken.
     *
     * @return array{excl: int, vat: int, incl: int, reference: string, date: string}
     */
    public function readBack(string $xml): array;
}
