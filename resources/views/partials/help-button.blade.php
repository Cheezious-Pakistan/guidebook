{{-- The Help button the package adds to the app's screens (settings: Placement). --}}
<a href="{{ route('guide.index') }}" class="g-help-button is-{{ $position }}" data-guide-help>
    <x-guide::icon name="question-circle" />
    <span>{{ $text }}</span>
</a>
