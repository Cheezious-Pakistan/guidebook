@extends('guide::shell', ['guideScripts' => ['reader.js']])

@php
    $currentPageId = isset($page) ? $page->id : null;
    $firstEntry = $contents->first();
    $startPage = $firstEntry ? $firstEntry['pages'][0]['page'] : null;
@endphp

@section('guide-shell')
    <div class="guide">
        <aside id="guideContents" class="guide-rail" aria-label="Guide contents">
            <div class="guide-rail-head">
                <span class="guide-rail-title">Contents</span>
                <button type="button" class="guide-rail-close" data-guide-close aria-label="Close contents">
                    <x-guide::icon name="x-lg" />
                </button>
            </div>

            <form class="guide-search" role="search" action="{{ route('guide.search') }}" method="GET">
                <label class="g-sr-only" for="guideSearch">Search the guide</label>
                <x-guide::icon name="search" />
                <input id="guideSearch" type="search" name="q" value="{{ $query ?? '' }}" placeholder="Search the guide" autocomplete="off" maxlength="100">
            </form>

            @if ($startPage)
                <a class="guide-start" href="{{ route('guide.show', [$firstEntry['chapter']->slug, $startPage->slug]) }}">
                    <strong>New to {{ config('guide.brand.name') }}?</strong>
                    <span>Read chapter 1 first: {{ $firstEntry['chapter']->title }}.</span>
                </a>
            @endif

            <nav class="guide-toc" aria-label="Chapters">
                <a href="{{ route('guide.index') }}" class="guide-toc-home {{ request()->routeIs('guide.index') ? 'is-current' : '' }}" @if (request()->routeIs('guide.index')) aria-current="page" @endif>
                    <x-guide::icon name="book" /> Guide home
                </a>

                @foreach ($contents as $entry)
                    @php $hasCurrent = collect($entry['pages'])->contains(fn ($item) => $item['page']->id === $currentPageId); @endphp
                    <details class="guide-toc-chapter" @if ($hasCurrent || $contents->count() === 1) open @endif>
                        <summary>
                            <span class="guide-toc-num">{{ $entry['number'] }}</span>
                            <span class="guide-toc-label">{{ $entry['chapter']->title }}</span>
                            <x-guide::icon name="chevron-down" class="guide-toc-caret" />
                        </summary>
                        <ul>
                            @foreach ($entry['pages'] as $item)
                                @php $isCurrent = $item['page']->id === $currentPageId; @endphp
                                <li>
                                    <a href="{{ route('guide.show', [$entry['chapter']->slug, $item['page']->slug]) }}"
                                       class="guide-toc-page {{ $isCurrent ? 'is-current' : '' }}"
                                       @if ($isCurrent) aria-current="page" @endif>
                                        <span class="guide-toc-num">{{ $item['number'] }}</span>
                                        <span class="guide-toc-label">{{ $item['page']->title }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </nav>

            @guidecan('create_guide', 'update_guide', 'delete_guide', 'change_guide_status')
                <a class="guide-manage-link" href="{{ route('guide.manage') }}">
                    <x-guide::icon name="pencil-square" /> Manage guide
                </a>
            @endguidecan
        </aside>
        <div class="guide-backdrop" data-guide-close aria-hidden="true"></div>

        <div class="guide-main">
            <button type="button" class="guide-contents-toggle" data-guide-open aria-controls="guideContents" aria-expanded="false">
                <x-guide::icon name="list-ul" /> Contents
            </button>

            @yield('guide')
        </div>
    </div>

    <dialog id="guideLightbox" class="guide-lightbox" aria-label="Picture">
        <div class="guide-lightbox-bar">
            <span class="guide-lightbox-title" data-guide-lightbox-title></span>
            <button type="button" class="guide-lightbox-close" data-guide-lightbox-close aria-label="Close picture">
                <x-guide::icon name="x-lg" />
            </button>
        </div>
    </dialog>
@endsection

