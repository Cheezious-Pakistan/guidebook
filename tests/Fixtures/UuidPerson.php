<?php

namespace Cheezious\Guide\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** A user keyed by UUID. */
class UuidPerson extends Authenticatable
{
    use HasUuids;

    protected $table = 'uuid_people';

    protected $guarded = [];

    public $timestamps = false;
}
