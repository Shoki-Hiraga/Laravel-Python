<?php

namespace App\Models\Tier;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QGrade extends Model
{
    protected $table = 'q_grades';

    public function tiers(): HasMany
    {
        return $this->hasMany(QTier::class, 'q_grade_id');
    }
}
