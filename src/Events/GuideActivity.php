<?php

namespace Cheezious\Guide\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * Something a writer did in the guide, such as publishing or deleting a page.
 */
class GuideActivity
{
    public function __construct(
        public readonly string $action,
        public readonly Model $subject,
        public readonly string $message,
        public readonly array $newData = [],
        public readonly array $oldData = [],
    ) {}
}
