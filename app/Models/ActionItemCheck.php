<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ActionItemCheck extends Model
{
    public const VERDICTS = [
        'improved' => 'Verbeterd',
        'neutral'  => 'Geen duidelijk effect',
        'worse'    => 'Verslechterd',
    ];

    protected $fillable = [
        'action_item_id', 'check_day', 'due_date', 'metrics', 'measured_at',
        'auto_verdict', 'verdict', 'notes', 'next_steps', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'due_date'    => 'date',
        'metrics'     => 'array',
        'measured_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function actionItem()
    {
        return $this->belongsTo(ActionItem::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Checks waarvan de datum verstreken is maar die nog niet beoordeeld zijn. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereNull('reviewed_at')->whereDate('due_date', '<=', now()->toDateString());
    }

    public function isDue(): bool
    {
        return !$this->reviewed_at && $this->due_date->lte(now()->startOfDay());
    }

    public function getVerdictLabelAttribute(): ?string
    {
        return $this->verdict ? (self::VERDICTS[$this->verdict] ?? $this->verdict) : null;
    }
}
