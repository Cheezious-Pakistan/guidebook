@if ($pic)
    @php
        $markers = array_values(array_filter(is_array($markers ?? null) ? $markers : [], 'is_array'));
        $total = count($markers);
    @endphp
    <figure class="guide-figure {{ $total ? 'guide-shot' : '' }}" @if ($total) data-guide-shot @endif>
        <div class="guide-shot-frame">
            <div class="guide-shot-stage">
                <button type="button" class="guide-zoom" data-guide-zoom="{{ $pic['url'] }}" data-guide-zoom-alt="{{ $alt }}" aria-label="Open the picture larger">
                    <img src="{{ $pic['url'] }}" width="{{ $pic['width'] }}" height="{{ $pic['height'] }}" alt="{{ $alt }}" loading="lazy" decoding="async">
                </button>
                @foreach ($markers as $marker)
                    @if (($marker['w'] ?? 0) > 0)
                        <span class="guide-shot-box" data-marker="{{ $loop->index }}" data-x="{{ $marker['x'] ?? 0 }}" data-y="{{ $marker['y'] ?? 0 }}" data-w="{{ $marker['w'] }}" data-h="{{ $marker['h'] ?? 0 }}" aria-hidden="true"></span>
                    @endif
                @endforeach
                @foreach ($markers as $marker)
                    <button type="button" class="guide-shot-pin" data-marker="{{ $loop->index }}" data-x="{{ $marker['x'] ?? 0 }}" data-y="{{ $marker['y'] ?? 0 }}" data-w="{{ $marker['w'] ?? 0 }}" data-h="{{ $marker['h'] ?? 0 }}" data-title="{{ $marker['title'] ?? '' }}" data-text="{{ $marker['text'] ?? '' }}" aria-label="{{ $loop->iteration }} of {{ $total }}: {{ ($marker['title'] ?? '') ?: 'point '.$loop->iteration }}">{{ $loop->iteration }}</button>
                @endforeach
            </div>
        </div>
        @if (trim((string) $caption) !== '')
            <figcaption>{{ $caption }}</figcaption>
        @endif
        @if ($total)
            <div class="guide-shot-bar">
                <button type="button" class="guide-shot-tour" data-guide-tour>
                    <x-guide::icon name="play-circle" /> Walk me through
                </button>
                <span class="guide-shot-hint">or choose a number on the picture</span>
            </div>
            <ol class="guide-shot-legend">
                @foreach ($markers as $marker)
                    <li data-marker="{{ $loop->index }}">
                        <button type="button" class="guide-shot-num" data-marker="{{ $loop->index }}" aria-label="Show {{ $loop->iteration }} on the picture">{{ $loop->iteration }}</button>
                        <div>
                            @if (($marker['title'] ?? '') !== '')
                                <strong>{{ $marker['title'] }}</strong>
                            @endif
                            @if (($marker['text'] ?? '') !== '')
                                <span>{{ $marker['text'] }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </figure>
@endif
