<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Badge extends Component
{
    public string $classes;

    public function __construct(
        public string $variant = 'default',
    ) {
        $base = 'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide';
        $variantClass = match ($variant) {
            'success' => 'border-emerald-500/35 bg-emerald-500/15 text-emerald-300',
            'warning' => 'border-amber-500/35 bg-amber-500/15 text-amber-300',
            'danger' => 'border-red-500/35 bg-red-500/15 text-red-300',
            'info' => 'border-sky-500/35 bg-sky-500/15 text-sky-300',
            'accent' => 'border-indigo-500/35 bg-indigo-500/15 text-indigo-200',
            'muted' => 'border-gray-600 bg-gray-800 text-gray-400',
            default => 'border-gray-600/80 bg-gray-800/80 text-gray-300',
        };
        $this->classes = $base.' '.$variantClass;
    }

    public function render(): View
    {
        return view('components.badge');
    }
}
