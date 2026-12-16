@error($key, 'guide')
    <p class="gs-error" id="{{ \Illuminate\Support\Str::slug($key) }}-error"><x-guide::icon name="exclamation-circle" /> {{ $message }}</p>
@enderror
