<?php

declare(strict_types=1);

namespace App\View\Composers;

use Illuminate\View\View;

final class BreadcrumbComposer
{
    public function compose(View $view): void
    {
        $data = $view->getData();

        $view->with([
            'segments' => is_array($data['segments'] ?? null) ? $data['segments'] : [],
            'breadcrumbRootUrl' => is_string($data['breadcrumbRootUrl'] ?? null) && $data['breadcrumbRootUrl'] !== ''
                ? $data['breadcrumbRootUrl']
                : route('admin.dashboard'),
            'breadcrumbRootLabel' => is_string($data['breadcrumbRootLabel'] ?? null) && $data['breadcrumbRootLabel'] !== ''
                ? $data['breadcrumbRootLabel']
                : 'Dashboard',
        ]);
    }
}
