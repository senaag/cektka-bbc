<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentScore extends Model
{
    protected $fillable = ['student_id', 'subject_id', 'score', 'source_category', 'is_required', 'source_order'];
    protected function casts(): array { return ['score' => 'decimal:2', 'is_required' => 'boolean']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function isIstimewa(): bool { return $this->score !== null && (float) $this->score >= 725.0; }
    public function convertedScore(): ?float { return app(\App\Services\TkaGradingPolicy::class)->convert($this->score); }
    public function convertedScoreLabel(): string { return app(\App\Services\TkaGradingPolicy::class)->format($this->score); }
}
