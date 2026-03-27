<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Legacy alias entry (formerly redirected to add.php). Canonical UI is invoices.create.
 */
class InvoiceAddAliasController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->route('invoices.create', $request->query());
    }
}
