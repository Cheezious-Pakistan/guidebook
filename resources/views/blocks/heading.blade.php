@php $level = (int) ($data['level'] ?? 2) === 3 ? 3 : 2; @endphp
@if (trim((string) ($data['text'] ?? '')) !== '')
    <h{{ $level }} id="{{ $guide->anchor($block) }}" class="guide-h{{ $level }}">{{ $data['text'] }}</h{{ $level }}>
@endif
