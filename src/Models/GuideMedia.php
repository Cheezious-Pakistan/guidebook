<?php

namespace Cheezious\Guide\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuideMedia extends Model
{
    protected $table = 'guide_media';

    protected $fillable = [
        'key',
        'path',
        'disk',
        'original_name',
        'mime_type',
        'size',
        'width',
        'height',
        'uploaded_by',
    ];

    protected $casts = [
        'size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'uploaded_by' => 'integer',
    ];

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'uploaded_by');
    }
}
