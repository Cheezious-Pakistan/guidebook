@php $items = array_values(array_filter(is_array($data['items'] ?? null) ? $data['items'] : [], 'is_array')); @endphp
@if ($items)
    <ol class="guide-steps">
        @foreach ($items as $item)
            <li class="guide-step">
                <span class="guide-step-num" aria-hidden="true">{{ $loop->iteration }}</span>
                <div class="guide-step-body">
                    @if (trim((string) ($item['title'] ?? '')) !== '')
                        <p class="guide-step-title">{{ $item['title'] }}</p>
                    @endif
                    <div class="guide-text">{{ $guideContent->richText($item['doc'] ?? null) }}</div>
                    @include('guide::partials.figure', ['pic' => $media[$item['media'] ?? ''] ?? null, 'alt' => $item['title'] ?? '', 'caption' => '', 'markers' => $item['markers'] ?? []])
                </div>
            </li>
        @endforeach
    </ol>
@endif
