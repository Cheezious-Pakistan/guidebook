@php $url = $guideContent->screenUrl($data['route'] ?? null); @endphp
@if ($url)
    <p class="guide-screen-link">
        <a class="guide-go" href="{{ $url }}">
            <x-guide::icon name="box-arrow-up-right" />
            Go to {{ trim((string) ($data['label'] ?? '')) ?: 'this screen' }}
        </a>
    </p>
@endif
