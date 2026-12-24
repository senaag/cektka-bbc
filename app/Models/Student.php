<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $fillable = ['tka_year', 'nisn', 'participant_number', 'name', 'birth_place', 'birth_date'];
    protected function casts(): array { return ['birth_date' => 'date', 'tka_year' => 'integer']; }
    public function scores(): HasMany { return $this->hasMany(StudentScore::class); }
    public function specialScores(): HasMany { return $this->hasMany(StudentScore::class)->where('score', '>=', 725)->orderByDesc('score'); }
}
