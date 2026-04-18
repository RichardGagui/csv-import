<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends Model
{
    protected $fillable = [
        'import_id', 'patient_id', 'full_name',
        'email', 'appointment_date', 'visit_type',
    ];

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}