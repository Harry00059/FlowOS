@extends('layouts.shell', ['mobileNavActive' => 'settings'])

@section('title', 'Settings — SST Ventures OS')

@section('body_class', 'settings-lab-body')

@section('content')
    <div class="settings-lab settings-lab--hub [&_input]:font-[inherit] [&_select]:font-[inherit]">
        <div class="settings-lab__bg settings-lab__bg--hub" aria-hidden="true"></div>

        <div class="admin-page-standard admin-page-stack settings-lab__shell">
            @include('admin.partials.breadcrumb', [
                'segments' => [['label' => 'Settings']],
            ])

            <header class="settings-lab__hubhead">
                <p class="settings-lab__eyebrow">Admin · Settings</p>
                <h1 class="settings-lab__hubtitle">Company settings</h1>
                <p class="settings-lab__hublede">
                    Configure invoices, tax, and payment details. Each area saves separately so you always know what changed.
                </p>
            </header>

            @include('admin.settings.partials._flash')

            @if (! $hasSettingsTable)
                <div class="rounded-2xl border border-amber-500/40 bg-amber-500/10 px-4 py-3.5 text-[0.9375rem] leading-relaxed text-amber-100">
                    <strong class="font-semibold">Database:</strong> <code class="rounded bg-black/20 px-1">company_settings</code> is missing. Run migrations before editing.
                </div>
            @endif

            <div class="settings-lab__split settings-lab__split--hub">
                @include('admin.settings.partials._nav', ['current' => null])

                <div class="settings-lab__main settings-lab__main--hub">
                    <div class="settings-lab__main-frame">
                    <div class="settings-lab__bento">
                        <a
                            href="{{ route('admin.settings.show', 'company') }}"
                            class="settings-lab__tile settings-lab__tile--span2 settings-lab__tile--cyan"
                        >
                            <span class="settings-lab__tile-kicker">01 · Identity</span>
                            <span class="settings-lab__tile-title">Company &amp; contact</span>
                            <span class="settings-lab__tile-desc">Legal name, address, phones — drives the invoice header.</span>
                            <span class="settings-lab__tile-go">Open →</span>
                        </a>
                        <a
                            href="{{ route('admin.settings.show', 'tax') }}"
                            class="settings-lab__tile settings-lab__tile--amber"
                        >
                            <span class="settings-lab__tile-kicker">02 · Compliance</span>
                            <span class="settings-lab__tile-title">GST &amp; invoicing</span>
                            <span class="settings-lab__tile-desc">GSTIN, rates, currency, prefixes.</span>
                            <span class="settings-lab__tile-go">Open →</span>
                        </a>
                        <a
                            href="{{ route('admin.settings.show', 'banking') }}"
                            class="settings-lab__tile settings-lab__tile--violet"
                        >
                            <span class="settings-lab__tile-kicker">03 · Money</span>
                            <span class="settings-lab__tile-title">Bank &amp; UPI</span>
                            <span class="settings-lab__tile-desc">Transfer lines + UPI on PDFs.</span>
                            <span class="settings-lab__tile-go">Open →</span>
                        </a>
                        <a
                            href="{{ route('admin.settings.show', 'appearance') }}"
                            class="settings-lab__tile settings-lab__tile--rose"
                        >
                            <span class="settings-lab__tile-kicker">04 · Voice</span>
                            <span class="settings-lab__tile-title">Invoice footer</span>
                            <span class="settings-lab__tile-desc">Closing line on every document.</span>
                            <span class="settings-lab__tile-go">Open →</span>
                        </a>
                        <a
                            href="{{ route('admin.settings.invoice-numbers.edit') }}"
                            class="settings-lab__tile settings-lab__tile--tool settings-lab__tile--span2"
                        >
                            <span class="settings-lab__tile-kicker">Sequence</span>
                            <span class="settings-lab__tile-title">Invoice numbering</span>
                            <span class="settings-lab__tile-desc">Next number per division · separate form.</span>
                            <span class="settings-lab__tile-go">Configure →</span>
                        </a>
                        <a
                            href="{{ route('admin.cp-rates.edit') }}"
                            class="settings-lab__tile settings-lab__tile--tool settings-lab__tile--span2"
                        >
                            <span class="settings-lab__tile-kicker">Quotations</span>
                            <span class="settings-lab__tile-title">CP rate card</span>
                            <span class="settings-lab__tile-desc">Category pricing for future quotes.</span>
                            <span class="settings-lab__tile-go">Edit rates →</span>
                        </a>
                    </div>

                    <div class="settings-lab__snapshot">
                        <h2 class="settings-lab__snapshot-title">At a glance</h2>
                        <dl class="settings-lab__snapshot-dl">
                            <div>
                                <dt>Company</dt>
                                <dd>{{ \Illuminate\Support\Str::limit($settings['company_name'], 42) }}</dd>
                            </div>
                            <div>
                                <dt>GSTIN</dt>
                                <dd class="font-mono text-[12px]">{{ $settings['gstin'] }}</dd>
                            </div>
                            <div>
                                <dt>Prefix</dt>
                                <dd class="font-mono">{{ $settings['invoice_prefix'] ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt>Currency</dt>
                                <dd>{{ $settings['currency'] }}</dd>
                            </div>
                        </dl>
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
