@extends('guide::frame', ['guideTitle' => 'Guide'])

@section('guide')
    <article class="guide-doc guide-home">
        <header class="guide-head">
            <h1 class="guide-title">{{ config('guide.home.title') ?: config('guide.brand.name').' guide' }}</h1>
            <p class="guide-lead">{{ config('guide.home.intro') ?: 'How to use '.config('guide.brand.name').', in plain words and pictures. You only see the parts your role lets you use.' }}</p>
        </header>

        @if ($contents->isEmpty())
            <div class="guide-empty">
                <x-guide::icon name="book" />
                <h2>The guide is being written</h2>
                <p>Pages will appear here as soon as they are ready. If you need help now, ask your manager or IT support.</p>
            </div>
        @else
            <ol class="guide-chapters">
                @foreach ($contents as $entry)
                    <li class="guide-chapter">
                        <span class="guide-chapter-num" aria-hidden="true">{{ $entry['number'] }}</span>
                        <div class="guide-chapter-body">
                            <h2 class="guide-chapter-title">
                                <a href="{{ route('guide.show', [$entry['chapter']->slug, $entry['pages'][0]['page']->slug]) }}">{{ $entry['chapter']->title }}</a>
                            </h2>
                            @if ($entry['chapter']->description)
                                <p class="guide-chapter-desc">{{ $entry['chapter']->description }}</p>
                            @endif
                            <ul class="guide-chapter-pages">
                                @foreach ($entry['pages'] as $item)
                                    <li>
                                        <a href="{{ route('guide.show', [$entry['chapter']->slug, $item['page']->slug]) }}">
                                            <span class="guide-toc-num">{{ $item['number'] }}</span>
                                            <span>{{ $item['page']->title }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </article>
@endsection
