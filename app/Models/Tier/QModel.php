<?php

namespace App\Models\Tier;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QModel extends Model
{
    protected $table = 'q_models';

    public function maker(): BelongsTo
    {
        return $this->belongsTo(QMaker::class, 'q_maker_id');
    }
}
