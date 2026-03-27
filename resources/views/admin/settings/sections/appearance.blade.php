<div class="settings-lab__panel settings-lab__panel--footerwave">
    <div class="grid gap-10 lg:grid-cols-[1fr_minmax(320px,440px)] lg:items-end lg:gap-12">
        <div class="settings-lab__field max-w-2xl">
            <label class="settings-lab__label">Footer text</label>
            <input
                type="text"
                name="invoice_footer"
                value="{{ old('invoice_footer', $settings['invoice_footer']) }}"
                x-model="footerText"
                class="settings-lab__input"
                placeholder="Thank you for your business!"
            >
            <p class="settings-lab__hint">One line at the bottom of every invoice PDF.</p>
        </div>
        <aside class="settings-lab__footer-preview" aria-label="Footer preview">
            <div class="settings-lab__footer-wave" aria-hidden="true"></div>
            <div class="settings-lab__footer-paper">
                <div class="h-16 opacity-30"></div>
                <p class="settings-lab__footer-quote" x-text="footerText || '—'"></p>
                <div class="mt-4 flex justify-center gap-1 opacity-40" aria-hidden="true">
                    @for ($i = 0; $i < 24; $i++)
                        <span class="h-1 w-1 rounded-full bg-[var(--muted)]"></span>
                    @endfor
                </div>
            </div>
        </aside>
    </div>
</div>
