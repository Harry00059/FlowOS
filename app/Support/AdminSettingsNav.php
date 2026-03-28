<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Settings lab sidebar section definitions (labels + FlowOS icon names).
 */
final class AdminSettingsNav
{
    /**
     * @return array<string, array{label: string, icon: string}>
     */
    public static function sectionItems(): array
    {
        return [
            'company' => ['label' => 'Company', 'icon' => 'building'],
            'tax' => ['label' => 'GST & invoices', 'icon' => 'file-text'],
            'banking' => ['label' => 'Bank & UPI', 'icon' => 'landmark'],
            'appearance' => ['label' => 'Footer', 'icon' => 'pen-line'],
        ];
    }
}
