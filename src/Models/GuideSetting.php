<?php

namespace Cheezious\Guide\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One value changed on the Settings screen: a config/guide.php key (dotted)
 * and its JSON value, encrypted for secrets.
 */
class GuideSetting extends Model
{
    protected $table = 'guide_settings';

    protected $fillable = ['key', 'value', 'encrypted', 'updated_by'];

    protected $casts = [
        'encrypted' => 'boolean',
        'updated_by' => 'integer',
    ];
}
