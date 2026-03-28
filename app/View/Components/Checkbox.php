<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Checkbox extends Component
{
    public function __construct(
        public string $name,
        public ?string $label = null,
        public string $value = '1',
        public bool $checked = false,
    ) {}

    public function render(): View
    {
        $fieldId = $this->attributes?->get('id') ?? ($this->name.'_'.uniqid());

        return view('components.checkbox', ['fieldId' => $fieldId]);
    }
}
