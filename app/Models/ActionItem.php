<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class ActionItem extends Model
{
    public const TYPES = [
        'optimization'   => 'Optimalisatie',
        'new_assortment' => 'Nieuw assortiment',
    ];

    public const STATUSES = [
        'open'        => 'Open',
        'in_progress' => 'Bezig',
        'done'        => 'Live / uitgevoerd',
        'cancelled'   => 'Geannuleerd',
    ];

    public const SOURCES = [
        'priorities' => 'Prioriteiten',
        'seo'        => 'SEO & Search Console',
        'cwv'        => 'Core Web Vitals',
        'geo'        => 'GEO / AI-zichtbaarheid',
        'ads'        => 'Advertenties',
        'manual'     => 'Eigen inzicht',
    ];

    /** Dagen na livegang waarop een check plaatsvindt. */
    public const CHECK_DAYS = [30, 90];

    protected $fillable = [
        'site_id', 'page_id', 'product_group_id', 'type', 'title', 'insight', 'description',
        'source', 'primary_kpi', 'status', 'owner_id', 'created_by', 'due_date',
        'implemented_at', 'baseline', 'baseline_measured_at',
    ];

    protected $casts = [
        'due_date'             => 'date',
        'implemented_at'       => 'date',
        'baseline'             => 'array',
        'baseline_measured_at' => 'datetime',
    ];

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function page()
    {
        return $this->belongsTo(Page::class);
    }

    public function productGroup()
    {
        return $this->belongsTo(ProductGroup::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checks()
    {
        return $this->hasMany(ActionItemCheck::class)->orderBy('check_day');
    }

    /** Alleen admins zien alles; anderen zien hun eigen actiepunten. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('owner_id', $user->id)->orWhere('created_by', $user->id));
    }

    public function canBeEditedBy(User $user): bool
    {
        return $user->hasRole('admin') || (int) $this->owner_id === (int) $user->id || (int) $this->created_by === (int) $user->id;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    public function getScopeLabelAttribute(): string
    {
        if ($this->page) {
            return $this->page->title ?? $this->page->path;
        }

        return $this->productGroup ? 'Productgroep: ' . $this->productGroup->name : 'Hele website';
    }

    /**
     * Markeer als live: legt de nulmeting vast en plant de checks na 30 en 90 dagen.
     * Opnieuw aanroepen met een andere datum verschuift de nog niet beoordeelde checks.
     */
    public function markImplemented(Carbon $date, \App\Services\ActionMetrics $metrics): void
    {
        $this->implemented_at = $date->copy()->startOfDay();
        $this->status         = 'done';

        $this->baseline             = $metrics->snapshot($this, $this->implemented_at);
        $this->baseline_measured_at = now();
        $this->save();

        foreach (self::CHECK_DAYS as $day) {
            $check = $this->checks()->firstOrNew(['check_day' => $day]);
            if ($check->reviewed_at) {
                continue;
            }
            $check->due_date    = $this->implemented_at->copy()->addDays($day);
            $check->metrics     = null;
            $check->measured_at = null;
            $check->auto_verdict = null;
            $check->save();
        }
    }
}
