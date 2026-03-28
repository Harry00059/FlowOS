<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Card extends Component
{
    public string $pad;

    public function __construct(
        public bool $flush = false,
    ) {
        $this->pad = $flush ? '' : 'p-6';
    }

    public function render(): View
    {
        return view('components.card');
    }
}
