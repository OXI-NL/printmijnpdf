<?php

namespace App\Services\Accounting\Xml;

use DOMDocument;
use Illuminate\Support\Facades\Storage;

/** Kiest het importformaat en toetst XML aan het schema dat de eigenaar uit Exact heeft gehaald */
class ExactXml
{
    private const FORMATS = [ExactOnlineGlTransactions::class, ExactGlobeGlEntries::class];

    /** @return array<string, ExactXmlFormat> */
    public static function formats(): array
    {
        $formats = [];
        foreach (self::FORMATS as $class) {
            $format = new $class;
            $formats[$format->key()] = $format;
        }

        return $formats;
    }

    public static function format(array $settings): ?ExactXmlFormat
    {
        return self::formats()[$settings['xml_format'] ?? ''] ?? null;
    }

    /** @return string[] fouten; een lege lijst betekent geldig */
    public static function validate(string $xml, array $settings): array
    {
        $path = (string) ($settings['xsd_path'] ?? '');
        $disk = Storage::disk('local');
        if ($path === '' || ! $disk->exists($path)) {
            return ['Er is geen XML-schema (XSD) van Exact geüpload.'];
        }
        $xsd = $disk->get($path);
        if (hash('sha256', $xsd) !== $settings['xsd_hash']) {
            return ['Het opgeslagen XML-schema is niet meer het bestand dat is geüpload.'];
        }

        return self::withLibxmlErrors(function () use ($xml, $xsd) {
            $doc = new DOMDocument;

            return $doc->loadXML($xml, LIBXML_NONET) && $doc->schemaValidateSource($xsd);
        });
    }

    /**
     * Mag dit bestand als schema dienen? Verwijzingen naar andere bestanden en een DOCTYPE worden geweigerd, zodat een
     * schema nooit bestanden van de server of het internet kan inlezen.
     *
     * @return string[] fouten
     */
    public static function inspectSchema(string $xsd): array
    {
        if (stripos($xsd, '<!DOCTYPE') !== false || stripos($xsd, '<!ENTITY') !== false) {
            return ['Een schema met een DOCTYPE wordt niet geaccepteerd.'];
        }

        $isSchema = false;
        $errors = self::withLibxmlErrors(function () use ($xsd, &$isSchema) {
            $doc = new DOMDocument;
            if (! $doc->loadXML($xsd, LIBXML_NONET)) {
                return false;
            }
            $ns = 'http://www.w3.org/2001/XMLSchema';
            $isSchema = $doc->documentElement->namespaceURI === $ns && $doc->documentElement->localName === 'schema';
            foreach (['include', 'import', 'redefine', 'override'] as $name) {
                if ($doc->getElementsByTagNameNS($ns, $name)->length > 0) {
                    $isSchema = false;
                }
            }

            return true;
        });

        return $errors !== [] ? $errors : ($isSchema ? [] : ['Dit is geen losstaand XML-schema (XSD).']);
    }

    /** @return string[] */
    private static function withLibxmlErrors(callable $callback): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $ok = $callback();
            $errors = array_map(fn ($error) => trim($error->message).' (regel '.$error->line.')', array_slice(libxml_get_errors(), 0, 5));

            return $ok ? [] : ($errors ?: ['Het XML-bestand is ongeldig.']);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
