@extends('guide::shell', ['guideTitle' => 'Edit: '.($page->draft['title'] ?? $page->title), 'guideScripts' => ['editor.js'], 'guideEditorStyles' => true])

@section('guide-shell')
    <div class="ge" data-guide-editor>
        <header class="ge-bar">
            <a class="ge-back" href="{{ route('guide.manage') }}">
                <x-guide::icon name="arrow-left" /> <span>Guide manager</span>
            </a>
            <span class="ge-where">{{ $page->chapter?->title }}</span>
            <span class="ge-status" data-ge-status></span>
            <span class="ge-saved" data-ge-saved role="status" aria-live="polite"></span>

            <div class="ge-bar-actions">
                <details class="g-menu" data-g-menu>
                    <summary class="g-btn"><x-guide::icon name="eye" /> Preview <x-guide::icon name="chevron-down" /></summary>
                    <ul class="g-menu-list">
                        <li class="g-menu-head">See the draft as</li>
                        <li><a data-ge-preview href="{{ route('guide.pages.preview', $page) }}" target="_blank" rel="noopener">You</a></li>
                        <li><a data-ge-preview href="{{ route('guide.pages.preview', [$page, 'role' => 'visitor']) }}" target="_blank" rel="noopener">A visitor who is not logged in</a></li>
                        @if ($roles->isNotEmpty())
                            <li class="g-menu-rule" role="separator"></li>
                        @endif
                        @foreach ($roles as $role)
                            <li><a data-ge-preview href="{{ route('guide.pages.preview', [$page, 'role' => $role->id]) }}" target="_blank" rel="noopener">{{ $role->name }}</a></li>
                        @endforeach
                    </ul>
                </details>
                <button type="button" class="g-btn" data-ge-history>
                    <x-guide::icon name="clock-history" /> History
                </button>
                @guidecan('change_guide_status')
                    <button type="button" class="g-btn" data-ge-unpublish hidden>
                        <x-guide::icon name="eye-slash" /> Hide
                    </button>
                    <button type="button" class="g-btn is-primary" data-ge-publish>
                        <x-guide::icon name="send" /> Publish
                    </button>
                @endguidecan
            </div>
        </header>

        <div class="ge-canvas">
            <div class="guide-doc ge-doc">
                <label class="g-sr-only" for="geTitle">Page title</label>
                <textarea id="geTitle" class="ge-title" data-ge-title rows="1" maxlength="150" placeholder="Page title"></textarea>

                <label class="g-sr-only" for="geSummary">Summary</label>
                <textarea id="geSummary" class="ge-summary" data-ge-summary rows="1" maxlength="255" placeholder="In one sentence: what will the reader be able to do after this page?"></textarea>

                <div class="ge-page-readers">
                    <span>Who can read this page:</span>
                    <button type="button" class="ge-chip" data-ge-page-readers></button>
                </div>

                <div class="ge-blocks guide-body" data-ge-blocks></div>
            </div>
        </div>
    </div>

    <dialog class="g-dialog ge-dialog ge-add-dialog" data-ge-add-dialog aria-labelledby="geAddTitle">
        <div class="ge-dialog-head">
            <h2 id="geAddTitle">Add a block</h2>
            <button type="button" class="ge-icon-btn" data-ge-close aria-label="Close"><x-guide::icon name="x-lg" /></button>
        </div>
        <div class="ge-add-grid" data-ge-add-grid></div>
    </dialog>

    <dialog class="g-dialog ge-dialog ge-readers-dialog" data-ge-readers-dialog aria-labelledby="geReadersTitle">
        <form method="dialog" class="ge-readers-form">
            <div class="ge-dialog-head">
                <h2 id="geReadersTitle">Who can see this?</h2>
                <button type="button" class="ge-icon-btn" data-ge-close aria-label="Close"><x-guide::icon name="x-lg" /></button>
            </div>
            <div class="ge-readers-body">
                <label class="ge-radio" data-ge-who-option="public">
                    <input type="radio" name="ge-who" value="public">
                    <span><strong>Anyone, no login needed</strong><small>Visitors can read this page without logging in. Parts you limit below stay hidden from them.</small></span>
                </label>
                <label class="ge-radio" data-ge-who-option="all">
                    <input type="radio" name="ge-who" value="all">
                    <span><strong data-ge-who-all>Everyone who can open the guide</strong></span>
                </label>
                <label class="ge-radio" data-ge-who-option="members">
                    <input type="radio" name="ge-who" value="members">
                    <span><strong>Only people who are logged in</strong><small>Hidden from visitors when the page is public.</small></span>
                </label>
                <label class="ge-radio" data-ge-who-option="some">
                    <input type="radio" name="ge-who" value="some">
                    <span><strong>Only some people</strong><small>Anyone with a ticked role, or whose role can do a ticked thing.</small></span>
                </label>
                <div class="ge-perm-search">
                    <x-guide::icon name="search" />
                    <input type="search" data-ge-perm-search placeholder="Search roles or things, for example upload" aria-label="Search roles and permissions">
                </div>
                <div class="ge-perm-list" data-ge-perm-list></div>
            </div>
            <div class="ge-dialog-foot">
                <button type="button" class="g-btn" data-ge-close>Cancel</button>
                <button type="button" class="g-btn is-primary" data-ge-readers-save><x-guide::icon name="check2" /> Save</button>
            </div>
        </form>
    </dialog>

    <dialog class="g-dialog ge-dialog ge-history-dialog" data-ge-history-dialog aria-labelledby="geHistoryTitle">
        <div class="ge-dialog-head">
            <h2 id="geHistoryTitle">History</h2>
            <button type="button" class="ge-icon-btn" data-ge-close aria-label="Close"><x-guide::icon name="x-lg" /></button>
        </div>
        <p class="ge-dialog-note">A copy is kept each time the page is published; the latest {{ config('guide.revisions_kept', 20) }} are kept. Restoring a copy puts it in your draft; readers see it after you publish.</p>
        <ol class="ge-history-list" data-ge-history-list></ol>
    </dialog>

    <dialog class="g-dialog ge-dialog ge-confirm-dialog" data-ge-confirm-dialog aria-labelledby="geConfirmTitle">
        <div class="ge-dialog-head">
            <h2 id="geConfirmTitle" data-ge-confirm-title></h2>
        </div>
        <p class="ge-dialog-note" data-ge-confirm-message></p>
        <div class="ge-dialog-foot">
            <button type="button" class="g-btn" data-ge-close>Cancel</button>
            <button type="button" class="g-btn is-primary" data-ge-confirm-ok></button>
        </div>
    </dialog>

    <div class="ge-undo" data-ge-undo role="status" aria-live="polite" hidden>
        <span data-ge-undo-text></span>
        <button type="button" data-ge-undo-btn>Undo</button>
    </div>

    <script type="application/json" id="guideEditorState">@json($state)</script>
@endsection
