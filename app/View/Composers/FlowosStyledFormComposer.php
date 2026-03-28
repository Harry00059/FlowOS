<?php

declare(strict_types=1);

namespace App\View\Composers;

use Illuminate\View\View;

final class FlowosStyledFormComposer
{
    public function compose(View $view): void
    {
        $data = $view->getData();

        $view->with([
            'flowosFormAction' => is_string($data['formAction'] ?? null) ? $data['formAction'] : '#',
            'flowosFormMethod' => strtolower(is_string($data['formMethod'] ?? null) ? $data['formMethod'] : 'post'),
            'flowosFormInputClass' => 'w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]',
            'flowosFormLabelClass' => 'text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]',
        ]);
    }
}
