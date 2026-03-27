{{--
    FlowOS-styled form (matches shell theme: --surface, --border, --accent, etc.).
    @include('partials.flowos-styled-form', ['formAction' => url('/your-endpoint')])
--}}
@php
    $formAction = $formAction ?? '#';
    $formMethod = strtolower($formMethod ?? 'post');
    $inputClass = 'w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]';
    $labelClass = 'text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]';
@endphp

<form method="{{ $formMethod }}" action="{{ $formAction }}" class="space-y-5">
    @csrf

    <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
        <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-500/15 text-sky-300" aria-hidden="true">
                <x-flowos-icon name="user" class="h-5 w-5" />
            </span>
            <div>
                <h2 class="text-[13px] font-bold text-[var(--text)]">Your details</h2>
                <p class="mt-0.5 text-[11px] text-[var(--muted)]">Name, company, and contact information</p>
            </div>
        </div>
        <div class="grid gap-4 px-5 py-5 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="first_name">First name <span class="text-red-500">*</span></label>
                <input
                    type="text"
                    id="first_name"
                    name="first_name"
                    value="{{ old('first_name') }}"
                    autocomplete="given-name"
                    placeholder="John"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="last_name">Last name <span class="text-red-500">*</span></label>
                <input
                    type="text"
                    id="last_name"
                    name="last_name"
                    value="{{ old('last_name') }}"
                    autocomplete="family-name"
                    placeholder="Doe"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="company">Company <span class="text-red-500">*</span></label>
                <input
                    type="text"
                    id="company"
                    name="company"
                    value="{{ old('company') }}"
                    autocomplete="organization"
                    placeholder="Your company"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="phone">Phone number <span class="text-red-500">*</span></label>
                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    value="{{ old('phone') }}"
                    autocomplete="tel"
                    placeholder="123-45-678"
                    pattern="[0-9]{3}-[0-9]{2}-[0-9]{3}"
                    title="Format: 123-45-678"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="website">Website URL <span class="text-red-500">*</span></label>
                <input
                    type="url"
                    id="website"
                    name="website"
                    value="{{ old('website') }}"
                    autocomplete="url"
                    placeholder="https://example.com"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="visitors">Unique visitors (per month) <span class="text-red-500">*</span></label>
                <input
                    type="number"
                    id="visitors"
                    name="visitors"
                    value="{{ old('visitors') }}"
                    min="0"
                    step="1"
                    placeholder="0"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
        </div>
    </section>

    <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
        <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-violet-500/15 text-lg" aria-hidden="true">🔐</span>
            <div>
                <h2 class="text-[13px] font-bold text-[var(--text)]">Account</h2>
                <p class="mt-0.5 text-[11px] text-[var(--muted)]">Email and password</p>
            </div>
        </div>
        <div class="space-y-4 px-5 py-5">
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="email">Email address <span class="text-red-500">*</span></label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="{{ old('email') }}"
                    autocomplete="email"
                    placeholder="john.doe@company.com"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="password">Password <span class="text-red-500">*</span></label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    autocomplete="new-password"
                    placeholder="••••••••"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="{{ $labelClass }}" for="confirm_password">Confirm password <span class="text-red-500">*</span></label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    autocomplete="new-password"
                    placeholder="••••••••"
                    required
                    class="{{ $inputClass }}"
                >
            </div>
        </div>
    </section>

    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex gap-3">
            <input
                id="terms"
                name="terms"
                type="checkbox"
                value="1"
                class="mt-0.5 h-4 w-4 shrink-0 rounded border border-[var(--border)] bg-[var(--surface2)] text-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                {{ old('terms') ? 'checked' : '' }}
                required
            >
            <label for="terms" class="text-[13px] text-[var(--text)]">
                I agree with the
                <a href="#" class="font-medium text-[var(--accent)] underline-offset-2 hover:underline">terms and conditions</a>.
            </label>
        </div>
        <button
            type="submit"
            class="inline-flex w-full shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-[var(--accent-secondary,#6366f1)] to-[var(--accent,#4f46e5)] px-6 py-2.5 text-[13px] font-bold text-white shadow-sm transition hover:-translate-y-px hover:opacity-95 sm:w-auto"
        >
            Submit
        </button>
    </div>
</form>
