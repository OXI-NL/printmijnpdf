<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Eén mutatie op de Mollie-balance, in centen: initial_amount + deductions = result_amount */
class MollieBalanceTransaction extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'occurred_at' => 'datetime',
        'initial_amount' => 'integer',
        'deductions' => 'integer',
        'result_amount' => 'integer',
    ];
}
