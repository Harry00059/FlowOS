<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminSettingsNav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CompanySettingsController extends Controller
{
    /** @var list<string> */
    public const SECTIONS = ['company', 'tax', 'banking', 'appearance'];

    /** @var array<string, string> */
    private const DEFAULTS = [
        'company_name' => 'SST Ventures',
        'company_tagline' => 'Your Business. One System. Zero Paperwork.',
        'address' => 'Sholinganallur, Chennai - 600119',
        'phone' => '+91 99999 99999',
        'phone2' => '',
        'email' => 'contact@sstventures.in',
        'gstin' => '33XXXXX1234X1ZX',
        'state' => 'Tamil Nadu',
        'state_code' => '33',
        'gst_rate' => '18',
        'currency' => 'INR',
        'invoice_prefix' => 'SST',
        'invoice_footer' => 'Thank you for your business! 🙏',
        'bank_name' => '',
        'bank_account' => '',
        'bank_ifsc' => '',
        'bank_branch' => '',
        'upi_id' => '',
        'invoice_approval_threshold' => '10000',
    ];

    public function index(): Response
    {
        $settings = $this->mergedSettings();

        return Inertia::render('Admin/Settings/Hub', [
            'settings' => $settings,
            'hasSettingsTable' => Schema::hasTable('company_settings'),
            'navSections' => $this->settingsNavLinks(),
            'toolsLinks' => $this->settingsToolsLinks(),
            'settingsHubUrl' => route('admin.settings.index'),
            'tiles' => [
                [
                    'kicker' => '01 · Identity',
                    'title' => 'Company & contact',
                    'description' => 'Legal name, address, phones — drives the invoice header.',
                    'href' => route('admin.settings.show', 'company'),
                    'mod' => 'cyan',
                    'span' => 2,
                ],
                [
                    'kicker' => '02 · Compliance',
                    'title' => 'GST & invoicing',
                    'description' => 'GSTIN, rates, currency, prefixes.',
                    'href' => route('admin.settings.show', 'tax'),
                    'mod' => 'amber',
                    'span' => 1,
                ],
                [
                    'kicker' => '03 · Money',
                    'title' => 'Bank & UPI',
                    'description' => 'Transfer lines + UPI on PDFs.',
                    'href' => route('admin.settings.show', 'banking'),
                    'mod' => 'violet',
                    'span' => 1,
                ],
                [
                    'kicker' => '04 · Voice',
                    'title' => 'Invoice footer',
                    'description' => 'Closing line on every document.',
                    'href' => route('admin.settings.show', 'appearance'),
                    'mod' => 'rose',
                    'span' => 1,
                ],
                [
                    'kicker' => 'Sequence',
                    'title' => 'Invoice numbering',
                    'description' => 'Next number per division · separate form.',
                    'href' => route('admin.settings.invoice-numbers.edit'),
                    'mod' => 'tool',
                    'span' => 2,
                ],
                [
                    'kicker' => 'Quotations',
                    'title' => 'CP rate card',
                    'description' => 'Category pricing for future quotes.',
                    'href' => route('admin.cp-rates.edit'),
                    'mod' => 'tool',
                    'span' => 2,
                ],
            ],
        ]);
    }

    public function show(string $section): Response
    {
        if (! in_array($section, self::SECTIONS, true)) {
            throw new NotFoundHttpException;
        }

        $settings = $this->mergedSettings();

        return Inertia::render('Admin/Settings/Section', [
            'section' => $section,
            'sectionMeta' => self::sectionMeta($section),
            'settings' => $settings,
            'hasSettingsTable' => Schema::hasTable('company_settings'),
            'navSections' => $this->settingsNavLinks(),
            'toolsLinks' => $this->settingsToolsLinks(),
            'settingsHubUrl' => route('admin.settings.index'),
            'updateUrl' => route('admin.settings.update'),
            'taxSettingsUrl' => route('admin.settings.show', 'tax'),
        ]);
    }

    /**
     * @return list<array{key: string, label: string, href: string}>
     */
    private function settingsNavLinks(): array
    {
        $out = [];
        foreach (AdminSettingsNav::sectionItems() as $key => $meta) {
            $out[] = [
                'key' => $key,
                'label' => $meta['label'],
                'href' => route('admin.settings.show', $key),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{label: string, href: string}>
     */
    private function settingsToolsLinks(): array
    {
        return [
            ['label' => 'Invoice numbers', 'href' => route('admin.settings.invoice-numbers.edit')],
            ['label' => 'CP rate card', 'href' => route('admin.cp-rates.edit')],
        ];
    }

    /**
     * @return array{title: string, subtitle: string, eyebrow: string}
     */
    public static function sectionMeta(string $section): array
    {
        return match ($section) {
            'company' => [
                'eyebrow' => 'Identity',
                'title' => 'Company & contact',
                'subtitle' => 'What customers see at the top of invoices and PDFs.',
            ],
            'tax' => [
                'eyebrow' => 'Compliance',
                'title' => 'GST & invoicing',
                'subtitle' => 'Tax IDs, currency, prefixes, and approval rules.',
            ],
            'banking' => [
                'eyebrow' => 'Settlement',
                'title' => 'Bank & UPI',
                'subtitle' => 'Transfer details and UPI for payments on documents.',
            ],
            'appearance' => [
                'eyebrow' => 'Voice',
                'title' => 'Invoice footer',
                'subtitle' => 'Closing line on every invoice.',
            ],
            default => [
                'eyebrow' => '',
                'title' => 'Settings',
                'subtitle' => '',
            ],
        };
    }

    public function update(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('company_settings')) {
            return back()->with('error', 'Database table company_settings is missing. Run migrations.');
        }

        $section = $request->validate([
            'section' => 'required|string|in:'.implode(',', self::SECTIONS),
        ])['section'];

        $rules = match ($section) {
            'company' => [
                'company_name' => 'required|string|max:255',
                'company_tagline' => 'nullable|string|max:500',
                'address' => 'required|string|max:500',
                'phone' => 'required|string|max:64',
                'phone2' => 'nullable|string|max:64',
                'email' => 'nullable|email|max:255',
            ],
            'tax' => [
                'gstin' => 'required|string|max:15',
                'state' => 'nullable|string|max:120',
                'state_code' => 'nullable|string|max:2',
                'gst_rate' => 'required|in:0,5,12,18,28',
                'currency' => 'required|in:INR,USD',
                'invoice_prefix' => 'nullable|string|max:10',
                'invoice_approval_threshold' => 'required|numeric|min:0',
            ],
            'banking' => [
                'bank_name' => 'nullable|string|max:120',
                'bank_account' => 'nullable|string|max:64',
                'bank_ifsc' => 'nullable|string|max:20',
                'bank_branch' => 'nullable|string|max:120',
                'upi_id' => 'nullable|string|max:120',
            ],
            'appearance' => [
                'invoice_footer' => 'nullable|string|max:500',
            ],
            default => [],
        };

        $validated = $request->validate($rules);

        $merged = $this->mergedSettings();
        foreach ($validated as $key => $val) {
            if ($key === 'invoice_approval_threshold') {
                $merged[$key] = (string) max(0, (int) round((float) $val));

                continue;
            }
            $merged[$key] = is_string($val) ? trim($val) : (string) $val;
        }

        if (isset($merged['gstin'])) {
            $merged['gstin'] = strtoupper($merged['gstin']);
        }
        if (isset($merged['bank_ifsc'])) {
            $merged['bank_ifsc'] = strtoupper($merged['bank_ifsc']);
        }

        $empId = (int) $request->user()->id;

        try {
            DB::transaction(function () use ($merged, $empId) {
                $rows = [];
                $now = now();
                foreach ($merged as $key => $value) {
                    $rows[] = [
                        'setting_key' => $key,
                        'setting_value' => $value,
                        'updated_by' => $empId,
                        'updated_at' => $now,
                    ];
                }

                DB::table('company_settings')->upsert(
                    $rows,
                    ['setting_key'],
                    ['setting_value', 'updated_by', 'updated_at'],
                );
            });
        } catch (\Throwable) {
            return back()->withInput()->with('error', 'Could not save settings. Please try again.');
        }

        $this->logActivity($request, $empId);

        return redirect()
            ->route('admin.settings.show', ['section' => $section])
            ->with('success', 'Saved · '.$this->successMessageForSection($section));
    }

    private function successMessageForSection(string $section): string
    {
        return match ($section) {
            'company' => 'Company and contact details updated.',
            'tax' => 'GST and invoicing rules updated.',
            'banking' => 'Bank and UPI details updated.',
            'appearance' => 'Invoice footer updated.',
            default => 'Settings saved.',
        };
    }

    /**
     * @return array<string, string>
     */
    private function mergedSettings(): array
    {
        $settings = self::DEFAULTS;

        if (! Schema::hasTable('company_settings')) {
            return $settings;
        }

        $rows = DB::table('company_settings')
            ->select('setting_key', 'setting_value')
            ->get();

        foreach ($rows as $row) {
            $k = (string) $row->setting_key;
            if (array_key_exists($k, $settings)) {
                $settings[$k] = (string) ($row->setting_value ?? '');
            }
        }

        return $settings;
    }

    private function logActivity(Request $request, int $employeeId): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $payload = [
            'employee_id' => $employeeId,
            'action' => 'update_settings',
            'module' => 'settings',
            'record_id' => null,
            'details' => 'Company settings updated',
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ];

        try {
            DB::table('activity_log')->insert($payload);
        } catch (\Throwable) {
            //
        }
    }
}
