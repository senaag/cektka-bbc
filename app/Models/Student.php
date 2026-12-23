<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $fillable = ['nisn', 'participant_number', 'name', 'birth_place', 'birth_date'];
    protected function casts(): array { return ['birth_date' => 'date']; }
    public function scores(): HasMany { return $this->hasMany(StudentScore::class); }
    public function specialScores(): HasMany { return $this->hasMany(StudentScore::class)->where('score', '>=', 725)->orderByDesc('score'); }
}
