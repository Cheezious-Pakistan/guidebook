{{-- Hosts the guide in an app layout that prints $slot (a Blade component layout, as Breeze makes) instead of @yield. The title is already escaped by its section, so it goes in as HTML and is not escaped twice. --}}
{!! view($guideLayout['host'], [
    'slot' => new \Illuminate\Support\HtmlString($__env->yieldContent('content')),
    'title' => new \Illuminate\Support\HtmlString($__env->yieldContent('title')),
])->render() !!}
