<details class="guide-more">
    <summary>
        <span>{{ trim((string) ($data['title'] ?? '')) ?: 'More' }}</span>
        <x-guide::icon name="chevron-down" />
    </summary>
    <div class="guide-more-body guide-text">{{ $guideContent->richText($data['doc'] ?? null) }}</div>
</details>
