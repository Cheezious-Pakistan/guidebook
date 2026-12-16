{{-- Every guide screen sits inside the app's layout (or the visitor layout) through this view. --}}
@extends($guideLayout['view'])

@section($guideLayout['title_section'], $guideTitle ?? 'Guide')

@section($guideLayout['section'])
    <link rel="stylesheet" href="{{ \Cheezious\Guide\Support\Assets::url('theme.css') }}"{!! \Cheezious\Guide\Support\Assets::nonce() !!}>
    <link rel="stylesheet" href="{{ \Cheezious\Guide\Support\Assets::url('guide.css') }}"{!! \Cheezious\Guide\Support\Assets::nonce() !!}>
    @if (! empty($guideEditorStyles))
        <link rel="stylesheet" href="{{ \Cheezious\Guide\Support\Assets::url('editor.css') }}"{!! \Cheezious\Guide\Support\Assets::nonce() !!}>
    @endif

    <div class="guide-root" data-guide-icons="{{ \Cheezious\Guide\Support\Assets::url('icons.svg') }}"
         data-guide-region="{{ config('guide.layout.region') }}" data-guide-measure="{{ config('guide.layout.measure', true) ? '1' : '0' }}">
        @yield('guide-shell')
    </div>

    @foreach ($guideScripts ?? [] as $script)
        <script src="{{ \Cheezious\Guide\Support\Assets::url($script) }}" defer{!! \Cheezious\Guide\Support\Assets::nonce() !!}></script>
    @endforeach
@endsection
