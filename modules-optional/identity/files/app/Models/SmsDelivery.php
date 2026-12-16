<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One SMS attempt. The phone is stored masked and the message text is never stored. */
class SmsDelivery extends Model
{
    protected $guarded = [];
}
