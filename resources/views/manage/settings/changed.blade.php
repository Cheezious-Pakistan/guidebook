{{-- "Changed here" note with a way back to config/guide.php. Needs $key, $settings. --}}
@if ($settings->has($key))
    @php
        $default = $settings->default($key);
        $shown = match (true) {
            is_bool($default) => $default ? 'on' : 'off',
            $default === null || $default === '' => 'nothing',
            is_array($default) => count($default).' '.\Illuminate\Support\Str::plural('item', count($default)),
            default => '"'.\Illuminate\Support\Str::limit((string) $default, 60).'"',
        };
    @endphp
    <p class="gs-changed">
        Changed here. config/guide.php has {{ $shown }}.
        <button type="submit" name="reset" value="{{ $key }}" class="gs-link">Use that</button>
    </p>
@endif
