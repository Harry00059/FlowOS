<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Button extends Component
{
    public string $classes;

    public function __construct(
        public string $type = 'button',
        public string $variant = 'primary',
        public ?string $href = null,
    ) {
        $base =
            'inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 disabled:pointer-events-none disabled:opacity-50';
        $variantClass = match ($variant) {
            'secondary' => 'border border-gray-600 bg-gray-800 text-gray-100 shadow-sm hover:bg-gray-700/90 hover:border-gray-500',
            'ghost' => 'border border-transparent bg-transparent text-gray-400 hover:bg-gray-800 hover:text-gray-200',
            'danger' => 'border border-transparent bg-red-600 text-white hover:bg-red-500',
            'outline' => 'border border-gray-600 bg-transparent text-gray-200 hover:bg-gray-800 hover:border-gray-500',
            default => 'border border-transparent bg-indigo-600 text-white shadow-sm hover:bg-indigo-500',
        };
        $this->classes = $base.' '.$variantClass;
    }

    public function render(): View
    {
        return view('components.button');
    }
}
