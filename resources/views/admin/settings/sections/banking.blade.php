<div class="settings-lab__panel settings-lab__panel--cheque">
    <div class="grid gap-10 lg:grid-cols-[1fr_minmax(300px,380px)] lg:items-start lg:gap-12">
        <div class="settings-lab__fields flex flex-col gap-6">
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="settings-lab__field">
                    <label class="settings-lab__label">Bank name</label>
                    <input
                        type="text"
                        name="bank_name"
                        value="{{ old('bank_name', $settings['bank_name']) }}"
                        x-model="bankName"
                        class="settings-lab__input"
                        placeholder="e.g. HDFC Bank"
                    >
                </div>
                <div class="settings-lab__field">
                    <label class="settings-lab__label">Account number</label>
                    <input
                        type="text"
                        name="bank_account"
                        value="{{ old('bank_account', $settings['bank_account']) }}"
                        x-model="bankAccount"
                        class="settings-lab__input settings-lab__input--mono"
                        placeholder="XXXXXXXXXXXX"
                        autocomplete="off"
                    >
                </div>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="settings-lab__field">
                    <label class="settings-lab__label">IFSC</label>
                    <input
                        type="text"
                        name="bank_ifsc"
                        value="{{ old('bank_ifsc', $settings['bank_ifsc']) }}"
                        x-model="bankIfsc"
                        @input="bankIfsc = $event.target.value.toUpperCase()"
                        class="settings-lab__input settings-lab__input--mono"
                        placeholder="HDFC0001234"
                    >
                </div>
                <div class="settings-lab__field">
                    <label class="settings-lab__label">Branch</label>
                    <input
                        type="text"
                        name="bank_branch"
                        value="{{ old('bank_branch', $settings['bank_branch']) }}"
                        x-model="bankBranch"
                        class="settings-lab__input"
                        placeholder="e.g. Sholinganallur"
                    >
                </div>
            </div>
            <div class="settings-lab__field settings-lab__field--upi">
                <label class="settings-lab__label">UPI ID</label>
                <input
                    type="text"
                    name="upi_id"
                    value="{{ old('upi_id', $settings['upi_id']) }}"
                    x-model="upiId"
                    class="settings-lab__input"
                    placeholder="yourname@upi"
                >
                <p class="settings-lab__hint">Shown on invoices for UPI / QR payments</p>
            </div>
        </div>
        <aside class="settings-lab__cheque" aria-label="Payment block preview">
            <div class="settings-lab__cheque-holo"></div>
            <div class="settings-lab__cheque-head">Payment instructions</div>
            <dl class="settings-lab__cheque-dl">
                <div>
                    <dt>Bank</dt>
                    <dd x-text="bankName || '—'"></dd>
                </div>
                <div>
                    <dt>A/C</dt>
                    <dd class="font-mono tracking-tight" x-text="bankAccount || '—'"></dd>
                </div>
                <div>
                    <dt>IFSC</dt>
                    <dd class="font-mono" x-text="bankIfsc || '—'"></dd>
                </div>
                <div>
                    <dt>Branch</dt>
                    <dd x-text="bankBranch || '—'"></dd>
                </div>
                <div class="sm:col-span-2">
                    <dt>UPI</dt>
                    <dd class="text-[var(--accent)]" x-text="upiId || '—'"></dd>
                </div>
            </dl>
        </aside>
    </div>
</div>
