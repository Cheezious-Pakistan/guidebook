{{-- Every guide screen sits inside the app's layout (or the visitor layout) through this view. --}}
@extends($guideLayout['view'])

@section($guideLayout['title_section'], $guideTitle ?? 'Guide')

@section($guideLayout['section'])
    <link rel="stylesheet" href="{{ \Cheezious\Guide\Support\Assets::url('theme.css') }}">
    <link rel="stylesheet" href="{{ \Cheezious\Guide\Support\Assets::url('guide.css') }}">
    @if (! empty($guideEditorStyles))
        <link rel="stylesheet" href="{{ \Cheezious\Guide\Support\Assets::url('editor.css') }}">
    @endif

    <div class="guide-root" data-guide-icons="{{ \Cheezious\Guide\Support\Assets::url('icons.svg') }}">
        @yield('guide-shell')
    </div>

    @foreach ($guideScripts ?? [] as $script)
        <script src="{{ \Cheezious\Guide\Support\Assets::url($script) }}" defer></script>
    @endforeach
@endsection
