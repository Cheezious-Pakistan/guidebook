<?php

namespace Cheezious\Guide\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GuidePage extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'guide_chapter_id',
        'title',
        'slug',
        'summary',
        'blocks',
        'visible_to',
        'is_public',
        'search_text',
        'draft',
        'draft_updated_at',
        'draft_updated_by',
        'status',
        'sort_order',
        'published_at',
        'created_by',
        'updated_by',
    ];

    // Page content stays out of serialised output (activity logs, API dumps).
    protected $hidden = [
        'blocks',
        'search_text',
        'draft',
    ];

    protected $casts = [
        'guide_chapter_id' => 'integer',
        'blocks' => 'array',
        'visible_to' => 'array',
        'is_public' => 'boolean',
        'sort_order' => 'integer',
        'draft' => 'array',
        'draft_updated_at' => 'datetime',
        'draft_updated_by' => 'integer',
        'published_at' => 'datetime',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(GuideChapter::class, 'guide_chapter_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(GuidePageRevision::class)->latest('id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }
}
