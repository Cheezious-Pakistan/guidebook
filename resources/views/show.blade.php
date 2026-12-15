@extends('guide::frame', ['guideTitle' => $page->title])

@inject('guideContent', 'Cheezious\Guide\Services\GuideContentRenderer')
@inject('guide', 'Cheezious\Guide\Services\GuideService')

@php
    $screenLink = collect($blocks)->first(fn ($block) => $block['type'] === 'screen_link' && $guideContent->screenUrl(data_get($block, 'data.route')));
@endphp

@section('guide')
    <div class="guide-page">
        <article class="guide-doc">
            @isset($preview)
                <div class="guide-preview {{ $preview['hidden'] ? 'is-hidden' : '' }}" role="status">
                    <x-guide::icon :name="$preview['hidden'] ? 'eye-slash' : 'eye'" />
                    <div>
                        <strong>Preview{{ $preview['role'] ? ' as '.$preview['role'] : '' }}</strong>
                        <span>
                            @if ($preview['hidden'] && $preview['visitor'])
                                Visitors who are not logged in cannot see this page. Make it public to share it without a login.
                            @elseif ($preview['hidden'])
                                This role cannot see this page, so readers with it will not find it.
                            @else
                                This is the draft. Readers do not see these changes until the page is published.
                            @endif
                        </span>
                    </div>
                    <a href="{{ $preview['editUrl'] }}">Back to editing</a>
                </div>
            @endisset

            <div class="guide-crumb-row">
                <nav class="guide-crumb" aria-label="Breadcrumb">
                    <a href="{{ route('guide.index') }}">Guide</a>
                    <span aria-hidden="true">/</span>
                    <span>{{ $place['chapter_number'] }} {{ $chapter->title }}</span>
                </nav>
                @if (! isset($preview))
                    @guidecan('update_guide')
                        <a class="guide-edit-link" href="{{ route('guide.pages.edit', $page) }}">
                            <x-guide::icon name="pencil" /> Edit this page
                        </a>
                    @endguidecan
                @endif
            </div>

            <header class="guide-head">
                <h1 class="guide-title">{{ $page->title }}</h1>
                @if ($page->summary)
                    <p class="guide-lead">{{ $page->summary }}</p>
                @endif
                @if (! empty($page->visible_to))
                    <p class="guide-can"><x-guide::icon name="check2-circle" /> Your role can do this.</p>
                @endif

                @if (count($outline) > 1 || $screenLink)
                    <nav class="guide-inline-outline" aria-label="On this page">
                        @if (count($outline) > 1)
                            <p class="guide-aside-title">On this page</p>
                            <ul class="guide-outline">
                                @foreach ($outline as $section)
                                    <li><a href="#{{ $section['id'] }}">{{ $section['text'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($screenLink)
                            <a class="guide-go" href="{{ $guideContent->screenUrl(data_get($screenLink, 'data.route')) }}">
                                <x-guide::icon name="box-arrow-up-right" />
                                Go to {{ data_get($screenLink, 'data.label') ?: 'this screen' }}
                            </a>
                        @endif
                    </nav>
                @endif
            </header>

            <div class="guide-body">
                @forelse ($blocks as $block)
                    @includeIf('guide::blocks.'.$block['type'], ['block' => $block, 'data' => (array) ($block['data'] ?? [])])
                @empty
                    <p class="guide-muted">This page has no content yet.</p>
                @endforelse
            </div>

            <nav class="guide-pager" aria-label="More pages">
                @if ($place['previous'])
                    <a class="guide-pager-link is-previous" href="{{ route('guide.show', [$place['previous']['chapter']->slug, $place['previous']['page']->slug]) }}" rel="prev">
                        <span class="guide-pager-dir"><x-guide::icon name="arrow-left" /> Previous</span>
                        <span class="guide-pager-title">{{ $place['previous']['number'] }} {{ $place['previous']['page']->title }}</span>
                    </a>
                @endif
                @if ($place['next'])
                    <a class="guide-pager-link is-next" href="{{ route('guide.show', [$place['next']['chapter']->slug, $place['next']['page']->slug]) }}" rel="next">
                        <span class="guide-pager-dir">Next <x-guide::icon name="arrow-right" /></span>
                        <span class="guide-pager-title">{{ $place['next']['number'] }} {{ $place['next']['page']->title }}</span>
                    </a>
                @endif
            </nav>
        </article>

        @if (count($outline) > 1 || $screenLink)
            <aside class="guide-aside" aria-label="On this page">
                @if (count($outline) > 1)
                    <p class="guide-aside-title">On this page</p>
                    <ul class="guide-outline">
                        @foreach ($outline as $section)
                            <li><a href="#{{ $section['id'] }}" data-guide-outline>{{ $section['text'] }}</a></li>
                        @endforeach
                    </ul>
                @endif
                @if ($screenLink)
                    <a class="guide-go" href="{{ $guideContent->screenUrl(data_get($screenLink, 'data.route')) }}">
                        <x-guide::icon name="box-arrow-up-right" />
                        Go to {{ data_get($screenLink, 'data.label') ?: 'this screen' }}
                    </a>
                @endif
            </aside>
        @endif
    </div>
@endsection
