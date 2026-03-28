<?php

declare(strict_types=1);

namespace App\Support;

final class FlowchatEmbedPresentation
{
    public static function inputPlaceholder(string $role): string
    {
        return $role === 'employee'
            ? 'Type job update…'
            : 'Type a message to the field team…';
    }
}
