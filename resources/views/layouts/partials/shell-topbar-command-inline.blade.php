{{--
  Inline command search (admin, accountant). Global sidebar mode: read body[data-sidebar] only — never set it here.
  Step 6: ⌘K palette may attach alongside or replace this region (data-shell-command-root).
--}}
@php
    $searchPlaceholder = $searchPlaceholder ?? 'Search…';
@endphp
<div class="shell-topbar__command admin-topbar-center" data-shell-command-root>
    <div
        class="command-center-wrap"
        data-api-url="{{ route('command.search') }}"
        role="search"
    >
        <div class="command-center-bar">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input
                type="search"
                class="command-input"
                id="commandCenterInput"
                name="q"
                placeholder="{{ $searchPlaceholder }}"
                autocomplete="off"
                data-api-url="{{ route('command.search') }}"
                data-role="{{ $shellRole }}"
                aria-label="Command search"
                aria-controls="commandResults"
            />
            <span class="command-kbd" aria-hidden="true">⌘K</span>
        </div>
        <div id="commandResults" class="command-results" role="listbox" aria-label="Search results"></div>
    </div>
</div>
