<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportError extends Model
{
    protected $fillable = ['import_id', 'row', 'column', 'message'];

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}