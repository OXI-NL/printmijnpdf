<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Door de eigenaar bevestigde proefimport in Exact, voor precies één set technische instellingen */
class ExactTrialImport extends Model
{
    /** Verandert een van deze waarden, dan is een nieuwe proefimport nodig. */
    private const TECHNICAL = [
        'exact_product', 'exact_administration', 'journal_code', 'journal_type', 'debtor_code', 'account_revenue',
        'account_debtors', 'account_mollie', 'cost_center', 'mollie_settlement', 'xml_format', 'xsd_hash', 'vat_rates', 'currency',
    ];

    protected $fillable = ['config_hash', 'vat_amount_kept', 'note', 'confirmed_by'];

    protected $casts = ['vat_amount_kept' => 'boolean'];

    public static function hashFor(array $settings): string
    {
        $values = [];
        foreach (self::TECHNICAL as $key) {
            $values[$key] = $settings[$key] ?? '';
        }

        return hash('sha256', json_encode($values));
    }

    public static function latestFor(array $settings): ?self
    {
        return static::where('config_hash', self::hashFor($settings))->latest('id')->first();
    }
}
