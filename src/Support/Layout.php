<?php

namespace Cheezious\Guide\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Which app layout the guide is shown inside, for this reader.
 * Visitors who are not logged in get the guide's own simple layout.
 */
class Layout
{
    /** @return array{view:string,section:string,title_section:string,visitor:bool} */
    public function for(?Authenticatable $user): array
    {
        if ($user === null) {
            return ['view' => 'guide::public', 'section' => 'content', 'title_section' => 'title', 'visitor' => true];
        }

        $view = (string) config('guide.layout.view', 'layouts.admin');

        foreach ((array) config('guide.layout.rules', []) as $rule) {
            $matches = (isset($rule['role']) && method_exists($user, 'hasRole') && $user->hasRole($rule['role']))
                || (isset($rule['permission']) && $user->can($rule['permission']));

            if ($matches && ! empty($rule['view'])) {
                $view = (string) $rule['view'];
                break;
            }
        }

        return [
            'view' => $view,
            'section' => (string) config('guide.layout.section', 'content'),
            'title_section' => (string) config('guide.layout.title_section', 'title'),
            'visitor' => false,
        ];
    }
}
