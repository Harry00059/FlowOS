<div class="settings-lab__panel settings-lab__panel--tilt">
    <div class="grid gap-10 lg:grid-cols-[1fr_minmax(300px,420px)] lg:items-start lg:gap-12">
        <div class="settings-lab__fields flex flex-col gap-6">
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="settings-lab__field">
                    <label class="settings-lab__label">
                        Company name <span class="text-red-400">*</span>
                    </label>
                    <input
                        type="text"
                        name="company_name"
                        value="{{ old('company_name', $settings['company_name']) }}"
                        required
                        x-model="companyName"
                        class="settings-lab__input"
                    >
                </div>
                <div class="settings-lab__field">
                    <label class="settings-lab__label">Tagline</label>
                    <input
                        type="text"
                        name="company_tagline"
                        value="{{ old('company_tagline', $settings['company_tagline']) }}"
                        x-model="companyTagline"
                        class="settings-lab__input"
                        placeholder="Your business. One system."
                    >
                </div>
            </div>
            <div class="settings-lab__field">
                <label class="settings-lab__label">
                    Address <span class="text-red-400">*</span>
                </label>
                <input
                    type="text"
                    name="address"
                    value="{{ old('address', $settings['address']) }}"
                    required
                    x-model="address"
                    class="settings-lab__input"
                >
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="settings-lab__field">
                    <label class="settings-lab__label">
                        Phone <span class="text-red-400">*</span>
                    </label>
                    <input
                        type="text"
                        name="phone"
                        value="{{ old('phone', $settings['phone']) }}"
                        required
                        x-model="phone"
                        class="settings-lab__input"
                    >
                </div>
                <div class="settings-lab__field">
                    <label class="settings-lab__label">Phone 2</label>
                    <input
                        type="text"
                        name="phone2"
                        value="{{ old('phone2', $settings['phone2']) }}"
                        class="settings-lab__input"
                        placeholder="Alternate number"
                    >
                </div>
            </div>
            <div class="settings-lab__field">
                <label class="settings-lab__label">Email</label>
                <input
                    type="email"
                    name="email"
                    value="{{ old('email', $settings['email']) }}"
                    class="settings-lab__input"
                    placeholder="contact@sstventures.in"
                >
            </div>
        </div>
        <aside class="settings-lab__preview settings-lab__preview--paper" aria-label="Invoice header preview">
            <div class="settings-lab__preview-tag">Live preview</div>
            <div class="settings-lab__preview-inner">
                <div class="flex flex-col gap-2 border-b-2 border-[var(--accent)] pb-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="text-base font-extrabold tracking-tight text-[var(--text)]" x-text="companyName || '—'"></div>
                        <div class="mt-0.5 text-[10px] font-bold uppercase tracking-[0.2em] text-[var(--accent)]" x-text="companyTagline || '—'"></div>
                        <div class="mt-1.5 text-[11px] leading-relaxed text-[var(--muted)]">
                            <span x-text="address || '—'"></span><br>
                            <span x-text="phone || '—'"></span>
                        </div>
                    </div>
                    <div class="text-right text-[11px] text-[var(--muted)] sm:pt-0">
                        <div class="font-mono text-[10px] uppercase tracking-wider opacity-80">Invoice</div>
                        <div class="text-lg font-black tracking-tight text-[var(--text)]" x-text="(invoicePrefix || 'SST') + '-GC-INV-001'"></div>
                        <div class="mt-1 font-mono text-[10px]">{{ now()->format('d M Y') }}</div>
                    </div>
                </div>
                <p class="settings-lab__hint mt-4 max-w-none">
                    Invoice prefix is edited under
                    <a href="{{ route('admin.settings.show', 'tax') }}" class="font-semibold text-[var(--accent)] underline-offset-2 hover:underline">GST &amp; invoicing</a>.
                </p>
            </div>
        </aside>
    </div>
</div>
