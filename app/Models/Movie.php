<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Movie extends Model
{
    protected $fillable = [
        'title',
        'description',
        'duration',
        'genre',
        'age_rating',
        'release_date',
        'status',
        'poster',
        'trailer_url',
        'director'
    ];

    protected $casts = [
        'release_date' => 'date',
        'duration' => 'integer'
    ];

    // Relationships
    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }
}
