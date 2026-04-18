<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Import extends Model
{
    protected $fillable = [
        'file_path', 'status', 'total_rows', 'processed_rows', 'error_count',
    ];

    protected $casts = [
        'total_rows' => 'integer',
        'processed_rows' => 'integer',
        'error_count' => 'integer',
    ];

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }

    public function markProcessing(): void { $this->update(['status' => 'processing']); }
    public function markCompleted(): void  { $this->update(['status' => 'completed']); }
    public function markFailed(): void     { $this->update(['status' => 'failed']); }

    public function incrementProcessed(int $count): void
    {
        $this->increment('processed_rows', $count);
    }
}