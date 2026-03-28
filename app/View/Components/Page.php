<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Page extends Component
{
    public string $max;

    public function __construct(
        public bool $narrow = false,
        public bool $fullWidth = false,
    ) {
        $this->max = $fullWidth
            ? 'max-w-none'
            : ($narrow ? 'max-w-4xl' : 'max-w-7xl');
    }

    public function render(): View
    {
        return view('components.page');
    }
}
