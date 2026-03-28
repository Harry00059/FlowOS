<div class="settings-lab__panel">
    <div class="grid gap-10 xl:grid-cols-[1fr_minmax(280px,340px)] xl:items-start xl:gap-12">
        <div class="settings-lab__fields flex flex-col gap-6">
            <div class="grid gap-5 lg:grid-cols-2">
                <div class="settings-lab__field">
                    <label class="settings-lab__label">
                        GSTIN <span class="text-red-400">*</span>
                    </label>
                    <input
                        type="text"
                        name="gstin"
                        value="{{ old('gstin', $settings['gstin']) }}"
                        maxlength="15"
                        x-model="gstin"
                        @input="gstin = $event.target.value.toUpperCase()"
                        class="settings-lab__input settings-lab__input--mono"
                        placeholder="33XXXXX1234X1ZX"
                    >
                    <div
                        class="settings-lab__gst-chip"
                        x-text="(gstin && gstin.length) ? gstin : '—'"
                    ></div>
                </div>
                <div class="space-y-4">
                    <div class="settings-lab__field">
                        <label class="settings-lab__label">State</label>
                        <input
                            type="text"
                            name="state"
                            value="{{ old('state', $settings['state']) }}"
                            class="settings-lab__input"
                            placeholder="Tamil Nadu"
                        >
                    </div>
                    <div class="settings-lab__field">
                        <label class="settings-lab__label">State code</label>
                        <input
                            type="text"
                            name="state_code"
                            value="{{ old('state_code', $settings['state_code']) }}"
                            maxlength="2"
                            class="settings-lab__input settings-lab__input--mono max-w-[120px]"
                            placeholder="33"
                        >
                    </div>
                </div>
            </div>
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <div class="settings-lab__field">
                    <label class="settings-lab__label">GST rate %</label>
                    <select name="gst_rate" class="settings-lab__input settings-lab__select">
                        <option value="0" @selected((string) old('gst_rate', $settings['gst_rate']) === '0')>0% (exempt)</option>
                        <option value="5" @selected((string) old('gst_rate', $settings['gst_rate']) === '5')>5%</option>
                        <option value="12" @selected((string) old('gst_rate', $settings['gst_rate']) === '12')>12%</option>
                        <option value="18" @selected((string) old('gst_rate', $settings['gst_rate']) === '18')>18% (standard)</option>
                        <option value="28" @selected((string) old('gst_rate', $settings['gst_rate']) === '28')>28%</option>
                    </select>
                </div>
                <div class="settings-lab__field">
                    <label class="settings-lab__label">Currency</label>
                    <select name="currency" class="settings-lab__input settings-lab__select">
                        <option value="INR" @selected(old('currency', $settings['currency']) === 'INR')>₹ INR</option>
                        <option value="USD" @selected(old('currency', $settings['currency']) === 'USD')>$ USD</option>
                    </select>
                </div>
                <div class="settings-lab__field sm:col-span-2 lg:col-span-1">
                    <label class="settings-lab__label">Invoice prefix</label>
                    <input
                        type="text"
                        name="invoice_prefix"
                        value="{{ old('invoice_prefix', $settings['invoice_prefix']) }}"
                        maxlength="10"
                        x-model="invoicePrefix"
                        class="settings-lab__input settings-lab__input--mono"
                        placeholder="SST"
                    >
                    <p class="settings-lab__hint">e.g. SST → SST-GC-INV-001</p>
                </div>
                <div class="settings-lab__field sm:col-span-2 lg:col-span-1">
                    <label class="settings-lab__label">Quick bill approval threshold (₹)</label>
                    <input
                        type="number"
                        name="invoice_approval_threshold"
                        value="{{ old('invoice_approval_threshold', $settings['invoice_approval_threshold']) }}"
                        min="0"
                        step="1"
                        class="settings-lab__input settings-lab__input--mono"
                        placeholder="10000"
                    >
                    <p class="settings-lab__hint">Above this amount → pending approval</p>
                </div>
            </div>
        </div>
        <aside class="settings-lab__stamp" aria-hidden="true">
            <div class="settings-lab__stamp-ring"></div>
            <div class="settings-lab__stamp-inner">
                <span class="settings-lab__stamp-kicker">Registered</span>
                <span class="settings-lab__stamp-gst" x-text="(gstin && gstin.length) ? gstin : 'GSTIN'"></span>
                <span class="settings-lab__stamp-sub">Appears on tax invoices</span>
            </div>
        </aside>
    </div>
</div>
