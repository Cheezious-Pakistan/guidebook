@extends('guide::shell', ['guideTitle' => 'Guide manager', 'guideScripts' => ['manager.js'], 'guideEditorStyles' => true])

@section('guide-shell')
    <div class="gm" data-gm data-status="{{ session('guide_status') }}" data-error="{{ session('guide_error') ?? $errors->getBag('guide')->first() }}">
        <header class="gm-head">
            <div>
                <h1 class="gm-title">Guide manager</h1>
                <p class="gm-lead">Write and arrange the guide. Readers only see published pages in visible chapters. Drag chapters and pages to change their order.</p>
            </div>
            <div class="gm-head-actions">
                <a href="{{ route('guide.index') }}" class="g-btn"><x-guide::icon name="book" /> Open the guide</a>
                @if ($guideAccess->isAdmin(auth()->user()))
                    <a href="{{ route('guide.settings') }}" class="g-btn"><x-guide::icon name="gear" /> Settings</a>
                @endif
                @guidecan('create_guide')
                    <button type="button" class="g-btn is-primary" data-g-open="addChapter">
                        <x-guide::icon name="plus-lg" /> Add chapter
                    </button>
                @endguidecan
            </div>
        </header>

        @if ($chapters->isEmpty())
            <div class="gm-card gm-empty">
                <x-guide::icon name="journal-plus" />
                <h2>No chapters yet</h2>
                <p>Add the first chapter, for example "Getting started", then add pages to it.</p>
            </div>
        @endif

        <div class="gm-chapters" data-gm-chapters data-order-url="{{ route('guide.order') }}">
            @foreach ($chapters as $chapter)
                <section class="gm-card gm-chapter {{ $chapter->is_active ? '' : 'is-hidden' }}" data-gm-chapter="{{ $chapter->id }}">
                    <div class="gm-chapter-bar">
                        <div class="gm-chapter-head">
                            @guidecan('update_guide')
                                <button type="button" class="gm-handle" data-gm-handle aria-label="Drag to move chapter {{ $chapter->title }}">
                                    <x-guide::icon name="grip-vertical" />
                                </button>
                            @endguidecan
                            <div>
                                <h2 class="gm-chapter-title">
                                    <span class="gm-chapter-num">{{ $loop->iteration }}</span> {{ $chapter->title }}
                                    @unless ($chapter->is_active)
                                        <span class="g-badge is-muted"><x-guide::icon name="eye-slash" /> Hidden</span>
                                    @endunless
                                </h2>
                                @if ($chapter->description)
                                    <p class="gm-chapter-desc">{{ $chapter->description }}</p>
                                @endif
                            </div>
                        </div>
                        <div class="gm-actions">
                            @guidecan('create_guide')
                                <button type="button" class="g-btn is-small" data-g-open="addPage" data-chapter="{{ $chapter->id }}">
                                    <x-guide::icon name="file-earmark-plus" /> Add page
                                </button>
                            @endguidecan
                            @guidecan('update_guide')
                                <button type="button" class="g-icon-btn" data-g-open="editChapter"
                                        data-url="{{ route('guide.chapters.update', $chapter) }}" data-title="{{ $chapter->title }}" data-description="{{ $chapter->description }}"
                                        title="Edit chapter" aria-label="Edit chapter {{ $chapter->title }}">
                                    <x-guide::icon name="pencil" />
                                </button>
                            @endguidecan
                            @guidecan('change_guide_status')
                                <form action="{{ route('guide.chapters.toggle-status', $chapter) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="g-icon-btn"
                                            title="{{ $chapter->is_active ? 'Hide from readers' : 'Show to readers' }}"
                                            aria-label="{{ $chapter->is_active ? 'Hide' : 'Show' }} chapter {{ $chapter->title }}">
                                        <x-guide::icon :name="$chapter->is_active ? 'eye-slash' : 'eye'" />
                                    </button>
                                </form>
                            @endguidecan
                            @guidecan('delete_guide')
                                <button type="button" class="g-icon-btn is-danger" data-g-open="deleteItem"
                                        data-heading="Delete chapter?" data-message="Only empty chapters can be deleted. Move or delete its pages first."
                                        data-url="{{ route('guide.chapters.destroy', $chapter) }}"
                                        title="Delete chapter" aria-label="Delete chapter {{ $chapter->title }}">
                                    <x-guide::icon name="trash" />
                                </button>
                            @endguidecan
                        </div>
                    </div>

                    <ol class="gm-pages" data-gm-pages>
                        @foreach ($chapter->pages as $page)
                            @php
                                $published = $page->status === \Cheezious\Guide\Models\GuidePage::STATUS_PUBLISHED;
                                $changed = $published && $page->has_draft;
                            @endphp
                            <li class="gm-page" data-gm-page="{{ $page->id }}">
                                @guidecan('update_guide')
                                    <button type="button" class="gm-handle" data-gm-handle aria-label="Drag to move page {{ $page->title }}">
                                        <x-guide::icon name="grip-vertical" />
                                    </button>
                                @endguidecan
                                <div class="gm-page-main">
                                    <div class="gm-page-title">
                                        @guidecan('update_guide')
                                            <a href="{{ route('guide.pages.edit', $page) }}">{{ $page->title }}</a>
                                        @else
                                            {{ $page->title }}
                                        @endguidecan
                                    </div>
                                    <div class="gm-page-meta">
                                        @if ($changed)
                                            <span class="g-badge is-warning"><x-guide::icon name="circle-fill" /> Unpublished changes</span>
                                        @elseif ($published)
                                            <span class="g-badge is-success"><x-guide::icon name="circle-fill" /> Published</span>
                                        @else
                                            <span class="g-badge is-muted"><x-guide::icon name="circle-fill" /> Draft</span>
                                        @endif
                                        @if ($page->is_public)
                                            <span class="gm-page-for"><x-guide::icon name="globe2" /> Public, no login needed</span>
                                        @elseif (! empty($page->visible_to))
                                            <span class="gm-page-for"><x-guide::icon name="person-lock" /> Only some people</span>
                                        @endif
                                        <span>Edited {{ ($page->draft_updated_at ?? $page->updated_at)?->diffForHumans() }}</span>
                                    </div>
                                </div>
                                <div class="gm-actions">
                                    @if ($published && $chapter->is_active)
                                        <a class="g-icon-btn" href="{{ route('guide.show', [$chapter->slug, $page->slug]) }}" title="Open as a reader" aria-label="Open {{ $page->title }} as a reader">
                                            <x-guide::icon name="box-arrow-up-right" />
                                        </a>
                                    @endif
                                    @guidecan('update_guide')
                                        <a class="g-icon-btn" href="{{ route('guide.pages.edit', $page) }}" title="Edit page" aria-label="Edit page {{ $page->title }}">
                                            <x-guide::icon name="pencil" />
                                        </a>
                                    @endguidecan
                                    @guidecan('delete_guide')
                                        <button type="button" class="g-icon-btn is-danger" data-g-open="deleteItem"
                                                data-heading="Delete page?" data-message="Readers will no longer find this page."
                                                data-url="{{ route('guide.pages.destroy', $page) }}"
                                                title="Delete page" aria-label="Delete page {{ $page->title }}">
                                            <x-guide::icon name="trash" />
                                        </button>
                                    @endguidecan
                                </div>
                            </li>
                        @endforeach
                    </ol>
                    <p class="gm-pages-empty" @if ($chapter->pages->isNotEmpty()) hidden @endif>No pages yet. Use Add page, or drag a page here.</p>
                </section>
            @endforeach
        </div>
    </div>

    @guidecan('create_guide')
        <dialog class="g-dialog" data-g-dialog="addChapter" aria-labelledby="gmAddChapterTitle">
            <form action="{{ route('guide.chapters.store') }}" method="POST">
                @csrf
                <div class="g-dialog-head"><h2 id="gmAddChapterTitle">Add chapter</h2><button type="button" class="g-icon-btn" data-g-close aria-label="Close"><x-guide::icon name="x-lg" /></button></div>
                <div class="g-dialog-body">
                    <div class="g-field">
                        <label class="g-label" for="gmAddChapterName">Chapter name</label>
                        <input type="text" id="gmAddChapterName" name="title" class="g-input" maxlength="150" placeholder="For example: Sharing folders" required>
                    </div>
                    <div class="g-field">
                        <label class="g-label" for="gmAddChapterDescription">What readers will find here</label>
                        <input type="text" id="gmAddChapterDescription" name="description" class="g-input" maxlength="255" placeholder="One short sentence (optional)">
                    </div>
                </div>
                <div class="g-dialog-foot"><button type="button" class="g-btn" data-g-close>Cancel</button><button type="submit" class="g-btn is-primary"><x-guide::icon name="check2" /> Add chapter</button></div>
            </form>
        </dialog>

        <dialog class="g-dialog" data-g-dialog="addPage" aria-labelledby="gmAddPageTitle">
            <form action="{{ route('guide.pages.store') }}" method="POST">
                @csrf
                <div class="g-dialog-head"><h2 id="gmAddPageTitle">Add page</h2><button type="button" class="g-icon-btn" data-g-close aria-label="Close"><x-guide::icon name="x-lg" /></button></div>
                <div class="g-dialog-body">
                    <div class="g-field">
                        <label class="g-label" for="gmAddPageChapter">Chapter</label>
                        <select data-no-select2 data-select2-ignore id="gmAddPageChapter" name="guide_chapter_id" class="g-select" required>
                            @foreach ($chapters as $chapter)
                                <option value="{{ $chapter->id }}">{{ $loop->iteration }}. {{ $chapter->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="g-field">
                        <label class="g-label" for="gmAddPageName">Page title</label>
                        <input type="text" id="gmAddPageName" name="title" class="g-input" maxlength="150" placeholder="For example: Upload a file" required>
                        <span class="g-help">Name the task the reader wants to do. The page starts as a draft.</span>
                    </div>
                </div>
                <div class="g-dialog-foot"><button type="button" class="g-btn" data-g-close>Cancel</button><button type="submit" class="g-btn is-primary"><x-guide::icon name="check2" /> Add and start writing</button></div>
            </form>
        </dialog>
    @endguidecan

    @guidecan('update_guide')
        <dialog class="g-dialog" data-g-dialog="editChapter" aria-labelledby="gmEditChapterTitle">
            <form method="POST">
                @csrf @method('PUT')
                <div class="g-dialog-head"><h2 id="gmEditChapterTitle">Edit chapter</h2><button type="button" class="g-icon-btn" data-g-close aria-label="Close"><x-guide::icon name="x-lg" /></button></div>
                <div class="g-dialog-body">
                    <div class="g-field">
                        <label class="g-label" for="gmEditChapterName">Chapter name</label>
                        <input type="text" id="gmEditChapterName" name="title" class="g-input" maxlength="150" required>
                    </div>
                    <div class="g-field">
                        <label class="g-label" for="gmEditChapterDescription">What readers will find here</label>
                        <input type="text" id="gmEditChapterDescription" name="description" class="g-input" maxlength="255">
                    </div>
                </div>
                <div class="g-dialog-foot"><button type="button" class="g-btn" data-g-close>Cancel</button><button type="submit" class="g-btn is-primary"><x-guide::icon name="check2" /> Save changes</button></div>
            </form>
        </dialog>
    @endguidecan

    @guidecan('delete_guide')
        <dialog class="g-dialog" data-g-dialog="deleteItem" aria-labelledby="gmDeleteTitle">
            <form method="POST">
                @csrf @method('DELETE')
                <div class="g-dialog-head"><h2 id="gmDeleteTitle" data-g-heading>Delete?</h2><button type="button" class="g-icon-btn" data-g-close aria-label="Close"><x-guide::icon name="x-lg" /></button></div>
                <div class="g-dialog-body"><p data-g-message></p></div>
                <div class="g-dialog-foot"><button type="button" class="g-btn" data-g-close>Cancel</button><button type="submit" class="g-btn is-danger"><x-guide::icon name="trash" /> Delete</button></div>
            </form>
        </dialog>
    @endguidecan
@endsection
