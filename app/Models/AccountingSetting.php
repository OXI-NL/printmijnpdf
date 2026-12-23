<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Boekhoudinstellingen met ingangsdatum. Opslaan maakt een nieuwe rij; oude rijen blijven staan. */
class AccountingSetting extends Model
{
    protected $fillable = ['effective_from', 'data', 'created_by'];

    protected $casts = ['effective_from' => 'date', 'data' => 'array'];

    /** De instellingen die op deze datum gelden, aangevuld met de standaardwaarden. */
    public static function forDate(CarbonInterface $date): array
    {
        $row = static::whereDate('effective_from', '<=', $date->toDateString())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        return array_merge(config('accounting.defaults'), $row?->data ?? []);
    }
}
