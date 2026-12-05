<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ítem del esquema oficial de vacunación por país (catálogo, solo lectura). */
class VaccineScheduleItem extends Model
{
    protected $guarded = [];

    protected $casts = ['is_covid' => 'boolean'];
}
