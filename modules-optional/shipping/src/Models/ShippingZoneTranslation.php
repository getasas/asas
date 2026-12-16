<?php

namespace Modules\Shipping\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingZoneTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'shipping_zone_translations';

    protected $fillable = ['name', 'slug'];
}
