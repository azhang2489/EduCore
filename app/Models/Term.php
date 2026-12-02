<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Term extends Model
{
    protected $fillable = ['name', 'starts_on', 'ends_on', 'enrollment_opens_at', 'enrollment_closes_at', 'is_current'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'enrollment_opens_at' => 'datetime',
            'enrollment_closes_at' => 'datetime',
            'is_current' => 'boolean',
        ];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function isEnrollmentOpen(): bool
    {
        return now()->between($this->enrollment_opens_at, $this->enrollment_closes_at);
    }
}
