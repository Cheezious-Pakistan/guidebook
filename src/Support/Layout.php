<?php

namespace Cheezious\Guide\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\View;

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

        $section = (string) config('guide.layout.section', 'content');

        return match ($this->shape($view, $section)) {
            'yield', 'none' => ['view' => $view, 'section' => $section, 'title_section' => (string) config('guide.layout.title_section', 'title'), 'visitor' => false],
            // A layout that prints $slot: rendered with the guide as its slot
            'slot' => ['view' => 'guide::slot', 'host' => $view, 'section' => 'content', 'title_section' => 'title', 'visitor' => false],
            // No such layout: the guide's own, so a wrong setting never takes the guide down
            default => ['view' => 'guide::public', 'section' => 'content', 'title_section' => 'title', 'visitor' => false],
        };
    }

    /** 'yield' (yields the section), 'slot' (prints $slot), 'none' (neither: pages would be empty) or 'missing'. */
    public function shape(string $view, string $section): string
    {
        if (! View::exists($view)) {
            return 'missing';
        }

        $path = View::getFinder()->find($view);
        $key = $path.'|'.$section.'|'.@filemtime($path);

        return self::$shapes[$key] ??= (function () use ($path, $section) {
            $source = (string) @file_get_contents($path);

            $quoted = '[\'"]'.preg_quote($section, '/').'[\'"]';

            return match (true) {
                (bool) preg_match('/@yield\(\s*'.$quoted.'|@section\(\s*'.$quoted.'\s*\)[\s\S]*?@show/', $source) => 'yield',
                (bool) preg_match('/\{\{\s*\$slot\b|\{!!\s*\$slot\b/', $source) => 'slot',
                default => 'none',
            };
        })();
    }

    /** @var array<string,string> */
    private static array $shapes = [];
}
