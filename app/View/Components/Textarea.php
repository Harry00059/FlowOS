<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Textarea extends Component
{
    public function __construct(
        public string $name,
        public ?string $label = null,
        public ?string $error = null,
        public ?string $hint = null,
        public string $hintClass = 'text-[11px] text-[var(--muted)]',
    ) {}

    public function render(): View
    {
        $fieldId = $this->attributes?->get('id') ?? ($this->name.'_'.uniqid());

        return view('components.textarea', [
            'fieldId' => $fieldId,
            'errorId' => $fieldId.'_error',
        ]);
    }
}
