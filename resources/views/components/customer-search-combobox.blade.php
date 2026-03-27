@props([
    'searchUrl',
    'label' => 'Find customer',
    'description' => 'Search by name, mobile, or area (min. 2 characters).',
    'placeholder' => 'Type to search…',
])

@php
    $stub = 999_999_999;
    $crmUrlTpl = str_replace((string) $stub, '__ID__', route('crm.customers.show', ['customer' => $stub]));
    $editUrlTpl = null;
    if (auth()->check() && auth()->user()->role === 'employee') {
        $editUrlTpl = str_replace((string) $stub, '__ID__', route('employee.customers.edit', ['customer' => $stub]));
    }
@endphp

<section
    {{ $attributes->class('overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]') }}
    x-data="customerSearchCombobox({ url: @js($searchUrl), crmUrlTpl: @js($crmUrlTpl), editUrlTpl: @js($editUrlTpl) })"
>
    <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-lg" aria-hidden="true">🔎</span>
        <div>
            <h2 class="text-[13px] font-bold text-[var(--text)]">{{ $label }}</h2>
            <p class="mt-0.5 text-[11px] text-[var(--muted)]">{{ $description }}</p>
        </div>
    </div>
    <div class="relative px-5 py-4">
        <label class="sr-only" for="customer-search-q">{{ $label }}</label>
        <div class="relative">
            <input
                id="customer-search-q"
                type="search"
                x-model="query"
                autocomplete="off"
                spellcheck="false"
                :aria-expanded="open.toString()"
                aria-autocomplete="list"
                aria-controls="customer-search-listbox"
                @focus="onFocus()"
                @keydown.escape.prevent="open = false"
                placeholder="{{ $placeholder }}"
                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 pr-10 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
            >
            <span
                class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[11px] text-[var(--muted)]"
                x-show="loading"
                x-cloak
            >
                …
            </span>
        </div>
        <p class="mt-2 text-[11px] text-red-300" x-show="error" x-text="error" x-cloak></p>

        <div
            id="customer-search-listbox"
            x-show="open"
            x-cloak
            x-transition:enter="transition ease-out duration-100"
            x-transition:enter-start="opacity-0 translate-y-0.5"
            x-transition:enter-end="opacity-100 translate-y-0"
            @mousedown.prevent
            class="absolute left-5 right-5 top-full z-30 mt-1 max-h-72 overflow-auto rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-1 shadow-lg ring-1 ring-black/5"
            role="listbox"
        >
            <template x-for="row in results" :key="row.id">
                <div
                    class="border-b border-[var(--border)] last:border-b-0"
                    role="option"
                    :aria-selected="false"
                >
                    <div class="flex flex-col gap-2 px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[13px] font-semibold text-[var(--text)]" x-text="row.name"></p>
                            <p class="truncate text-[11px] text-[var(--muted)]" x-text="row.subtext"></p>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-1.5">
                            <a
                                :href="fillUrl(crmUrlTpl, row.id)"
                                class="inline-flex items-center rounded-md bg-[var(--accent)]/15 px-2.5 py-1 text-[11px] font-semibold text-[var(--accent)] no-underline ring-1 ring-[var(--accent-border)] hover:bg-[var(--accent)]/25"
                            >
                                CRM
                            </a>
                            <template x-if="editUrlTpl">
                                <a
                                    :href="fillUrl(editUrlTpl, row.id)"
                                    class="inline-flex items-center rounded-md border border-[var(--border)] bg-[var(--surface)] px-2.5 py-1 text-[11px] font-semibold text-[var(--muted)] no-underline hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                                >
                                    Edit
                                </a>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</section>
