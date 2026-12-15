@php
    $tone = in_array($data['tone'] ?? null, ['tip', 'note', 'warning'], true) ? $data['tone'] : 'note';
    $icon = ['tip' => 'bi-lightbulb', 'note' => 'bi-info-circle', 'warning' => 'bi-exclamation-triangle'][$tone];
    $title = trim((string) ($data['title'] ?? '')) ?: ['tip' => 'Tip', 'note' => 'Good to know', 'warning' => 'Be careful'][$tone];
@endphp
<aside class="guide-callout is-{{ $tone }}">
    <x-guide::icon :name="str_replace('bi-', '', $icon)" />
    <div>
        <p class="guide-callout-title">{{ $title }}</p>
        <div class="guide-text">{{ $guideContent->richText($data['doc'] ?? null) }}</div>
    </div>
</aside>
