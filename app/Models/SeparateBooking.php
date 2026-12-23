<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Een bestelling waarvan de factuur al los in Exact is geboekt */
class SeparateBooking extends Model
{
    protected $fillable = ['order_number', 'exact_reference', 'registered_by'];
}
