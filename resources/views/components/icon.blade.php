@props(['name'])
<svg {{ $attributes->merge(['class' => 'g-icon', 'aria-hidden' => 'true', 'focusable' => 'false']) }}><use href="{{ \Cheezious\Guide\Support\Assets::url('icons.svg') }}#{{ $name }}"></use></svg>
