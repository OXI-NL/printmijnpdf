<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Wat er voor een maand bij Mollie is opgehaald; null betekent niet beschikbaar */
class MolliePeriod extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'transactions_synced_at' => 'datetime',
        'opening_balance' => 'integer',
        'closing_balance' => 'integer',
        'invoices' => 'array',
        'errors' => 'array',
    ];
}
