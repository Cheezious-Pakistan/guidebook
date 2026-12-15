<?php

namespace Cheezious\Guide\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuidePageRevision extends Model
{
    protected $fillable = [
        'guide_page_id',
        'title',
        'summary',
        'visible_to',
        'is_public',
        'blocks',
        'published_by',
    ];

    protected $casts = [
        'guide_page_id' => 'integer',
        'visible_to' => 'array',
        'is_public' => 'boolean',
        'blocks' => 'array',
        'published_by' => 'integer',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(GuidePage::class, 'guide_page_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'published_by');
    }
}
