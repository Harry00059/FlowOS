<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class LogoutButton extends Component
{
    public string $base;

    public string $formClass;

    public function __construct(
        public string $variant = 'sidebar',
    ) {
        $this->base = match ($variant) {
            'topbar' => 'admin-tb-btn',
            'mobile' => 'mob-nav-item',
            'hr' => 'hr-sb-logout',
            default => 'admin-nav-link no-transition',
        };
        $this->formClass = $variant === 'topbar'
            ? 'logout-form-inline logout-form-inline--inline'
            : 'logout-form-inline';
    }

    public function render(): View
    {
        return view('components.logout-button');
    }
}
