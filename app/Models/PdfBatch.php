<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PdfBatch extends Model
{
    protected $fillable = [
        'dir_path',
        'xlsx_path',
        'status',
    ];
}
