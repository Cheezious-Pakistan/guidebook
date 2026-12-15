@extends('guide::frame', ['guideTitle' => 'Search the guide'])

@section('guide')
    <article class="guide-doc">
        <header class="guide-head">
            <h1 class="guide-title">Search the guide</h1>
            @if (mb_strlen($query) >= 2)
                <p class="guide-lead">
                    @if ($results->isEmpty())
                        Nothing in the guide matches "{{ $query }}". Try a shorter word, or a word you see on the screen.
                    @else
                        {{ $results->count() === 1 ? '1 page matches' : $results->count().' pages match' }} "{{ $query }}".
                    @endif
                </p>
            @else
                <p class="guide-lead">Type at least 2 letters in the search box, for example "upload" or "password".</p>
            @endif
        </header>

        @if ($results->isNotEmpty())
            <ol class="guide-results">
                @foreach ($results as $result)
                    <li>
                        <a class="guide-result" href="{{ route('guide.show', [$result['chapter']->slug, $result['page']->slug]) }}">
                            <span class="guide-result-chapter">{{ $result['chapter']->title }}</span>
                            <span class="guide-result-title">{{ $result['page']->title }}</span>
                            @if ($result['snippet'])
                                <span class="guide-result-snippet">{{ $result['snippet']['before'] }}<mark>{{ $result['snippet']['match'] }}</mark>{{ $result['snippet']['after'] }}</span>
                            @elseif ($result['page']->summary)
                                <span class="guide-result-snippet">{{ $result['page']->summary }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ol>
        @endif
    </article>
@endsection
