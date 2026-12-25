<?php

namespace App\Models\Tier;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QMaker extends Model
{
    protected $table = 'q_makers';

    public function country(): BelongsTo
    {
        return $this->belongsTo(QCountry::class, 'q_country_id');
    }
}
