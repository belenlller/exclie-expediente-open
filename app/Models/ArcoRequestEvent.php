<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bitácora de una solicitud ARCO (recibida, ampliada, respondida, hecha efectiva). Append-only. */
class ArcoRequestEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['arco_request_id', 'user_id', 'event', 'note', 'ip'];
}
