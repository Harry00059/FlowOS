<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class JobChecklistTemplatesController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Checklists/Index', $this->checklistsIndexProps($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function checklistsIndexProps(Request $request): array
    {
        $hasTable = Schema::hasTable('job_checklist_templates');

        $divisions = $this->activeDivisions();
        $templatesAll = $hasTable ? $this->decorateTemplateCounts($this->loadTemplates()) : collect();

        $tplCount = $templatesAll->count();
        $activeTpl = $templatesAll->filter(fn ($t) => (bool) ($t->is_active ?? false))->count();

        $editId = max(0, (int) $request->query('edit', 0));
        $edit = null;
        if ($editId > 0 && $hasTable) {
            $edit = $templatesAll->firstWhere('id', $editId);
        }

        $filtered = $this->filterTemplates($request, $templatesAll);
        if ($edit !== null && ! $filtered->contains('id', $edit->id)) {
            $filtered = $filtered->push($edit)->sortBy(fn ($t) => ($t->div_code ?? '').' '.($t->service_type ?? ''))->values();
        }

        $filterActive = $this->filterIsActive($request);

        $editPayload = null;
        if ($edit !== null) {
            $raw = $edit->items ?? '[]';
            if (is_string($raw)) {
                $arr = json_decode($raw, true);
            } else {
                $arr = is_array($raw) ? $raw : [];
            }
            $itemsTextForEdit = is_array($arr) ? implode("\n", $arr) : '';
            $editPayload = [
                'id' => (int) $edit->id,
                'division_id' => (int) $edit->division_id,
                'service_type' => (string) ($edit->service_type ?? ''),
                'title' => (string) ($edit->title ?? ''),
                'items_text' => $itemsTextForEdit,
                'is_active' => ! empty($edit->is_active),
            ];
        }

        $divisionsArr = $divisions->map(static fn ($d): array => [
            'id' => (int) $d->id,
            'short_code' => (string) ($d->short_code ?? ''),
            'name' => (string) ($d->name ?? ''),
        ])->values()->all();

        $templatesArr = $filtered->map(static function ($t): array {
            return json_decode(json_encode($t), true, 512, JSON_THROW_ON_ERROR);
        })->values()->all();

        return [
            'hasTable' => $hasTable,
            'divisions' => $divisionsArr,
            'templates' => $templatesArr,
            'templatesTotal' => $tplCount,
            'tplCount' => $tplCount,
            'activeTpl' => $activeTpl,
            'inactiveTpl' => max(0, $tplCount - $activeTpl),
            'edit' => $editPayload,
            'isEditing' => $edit !== null,
            'filterQ' => trim((string) $request->query('q', '')),
            'filterDivision' => (string) $request->query('division', ''),
            'filterStatus' => (string) $request->query('status', 'all'),
            'filterActive' => $filterActive,
            'filteredCount' => $filtered->count(),
            'checklistsIndexPath' => route('admin.checklists.index', [], false),
            'storeUrl' => route('admin.checklists.store'),
            'duplicateUrl' => route('admin.checklists.duplicate'),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('job_checklist_templates')) {
            return redirect()
                ->route('admin.checklists.index')
                ->with('error', 'Table job_checklist_templates is missing. Run migrations.');
        }

        $validated = $request->validate([
            'form_action' => ['required', 'in:save'],
            'id' => ['nullable', 'integer', 'min:0'],
            'division_id' => ['required', 'integer', Rule::exists('divisions', 'id')],
            'service_type' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'items_text' => ['required', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $lines = array_values(array_filter(array_map(
            'trim',
            preg_split('/\r\n|\r|\n/', (string) $validated['items_text']) ?: []
        )));

        if ($lines === []) {
            return back()
                ->withErrors(['items_text' => 'At least one checklist line is required.'])
                ->withInput();
        }

        $itemsJson = json_encode($lines, JSON_UNESCAPED_UNICODE);
        $isActive = $request->boolean('is_active');
        $userId = (int) $request->user()->getAuthIdentifier();
        $id = (int) ($validated['id'] ?? 0);
        $divisionId = (int) $validated['division_id'];

        if ($id > 0) {
            $row = DB::table('job_checklist_templates')->where('id', $id)->first();
            if ($row === null) {
                return redirect()->route('admin.checklists.index')->with('error', 'Template not found.');
            }

            $update = [
                'division_id' => $divisionId,
                'service_type' => trim($validated['service_type']),
                'title' => trim($validated['title']),
                'items' => $itemsJson,
                'is_active' => $isActive,
                'created_by' => $userId,
                'updated_at' => now(),
            ];
            DB::table('job_checklist_templates')->where('id', $id)->update(
                $this->onlyExistingJobChecklistColumns($update)
            );
        } else {
            $insert = [
                'division_id' => $divisionId,
                'service_type' => trim($validated['service_type']),
                'title' => trim($validated['title']),
                'items' => $itemsJson,
                'is_active' => $isActive,
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            DB::table('job_checklist_templates')->insert(
                $this->onlyExistingJobChecklistColumns($insert)
            );
        }

        return redirect()
            ->route('admin.checklists.index', $this->filterQueryForRedirect($request))
            ->with('success', 'Template saved.');
    }

    public function duplicate(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('job_checklist_templates')) {
            return redirect()
                ->route('admin.checklists.index')
                ->with('error', 'Table job_checklist_templates is missing. Run migrations.');
        }

        $validated = $request->validate([
            'id' => ['required', 'integer', Rule::exists('job_checklist_templates', 'id')],
        ]);

        $row = DB::table('job_checklist_templates')->where('id', $validated['id'])->first();
        if ($row === null) {
            return redirect()
                ->route('admin.checklists.index', $this->filterQueryForRedirect($request))
                ->with('error', 'Template not found.');
        }

        $userId = (int) $request->user()->getAuthIdentifier();
        $title = trim((string) $row->title);
        if ($title !== '' && ! str_ends_with(strtolower($title), '(copy)')) {
            $title .= ' (copy)';
        }

        $insert = [
            'division_id' => (int) $row->division_id,
            'service_type' => trim((string) $row->service_type),
            'title' => $title !== '' ? $title : 'Copy',
            'items' => $row->items,
            'is_active' => false,
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('job_checklist_templates')->insert(
            $this->onlyExistingJobChecklistColumns($insert)
        );

        return redirect()
            ->route('admin.checklists.index', $this->filterQueryForRedirect($request))
            ->with('success', 'Template duplicated. It is inactive until you enable it.');
    }

    /**
     * @return array<string, mixed>
     */
    private function filterQueryForRedirect(Request $request): array
    {
        $out = [];

        $q = trim((string) $request->input('ret_q', $request->query('q', '')));
        if ($q !== '') {
            $out['q'] = $q;
        }

        $division = (string) $request->input('ret_division', $request->query('division', ''));
        if ($division !== '') {
            $out['division'] = $division;
        }

        $status = (string) $request->input('ret_status', $request->query('status', 'all'));
        if ($status !== '' && $status !== 'all') {
            $out['status'] = $status;
        }

        return $out;
    }

    private function filterIsActive(Request $request): bool
    {
        $q = trim((string) $request->query('q', ''));
        $division = (string) $request->query('division', '');
        $status = (string) $request->query('status', 'all');

        return $q !== '' || $division !== '' || ($status !== '' && $status !== 'all');
    }

    /**
     * @param  Collection<int, object>  $templates
     * @return Collection<int, object>
     */
    private function filterTemplates(Request $request, Collection $templates): Collection
    {
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $division = (string) $request->query('division', '');
        $status = (string) $request->query('status', 'all');

        return $templates->filter(function ($t) use ($q, $division, $status) {
            if ($division !== '' && (string) (int) $t->division_id !== $division) {
                return false;
            }

            if ($status === 'active' && empty($t->is_active)) {
                return false;
            }

            if ($status === 'inactive' && ! empty($t->is_active)) {
                return false;
            }

            if ($q !== '') {
                $hay = mb_strtolower(
                    ($t->title ?? '').' '.($t->service_type ?? '').' '.($t->div_code ?? '')
                );

                return str_contains($hay, $q);
            }

            return true;
        })->values();
    }

    /**
     * @param  Collection<int, object>  $templates
     * @return Collection<int, object>
     */
    private function decorateTemplateCounts(Collection $templates): Collection
    {
        return $templates->map(function ($t) {
            $t->item_count = $this->countItems($t->items ?? null);

            return $t;
        });
    }

    private function countItems(mixed $raw): int
    {
        if (is_string($raw)) {
            $arr = json_decode($raw, true);

            return is_array($arr) ? count($arr) : 0;
        }

        return is_array($raw) ? count($raw) : 0;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function onlyExistingJobChecklistColumns(array $row): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            if (Schema::hasColumn('job_checklist_templates', $key)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @return Collection<int, object>
     */
    private function activeDivisions(): Collection
    {
        if (! Schema::hasTable('divisions')) {
            return collect();
        }

        $q = DB::table('divisions')
            ->orderBy('id')
            ->select('id', 'short_code', 'name');

        if (Schema::hasColumn('divisions', 'status')) {
            $q->where('status', 'active');
        }

        return $q->get();
    }

    /**
     * @return Collection<int, object>
     */
    private function loadTemplates(): Collection
    {
        try {
            return DB::table('job_checklist_templates as t')
                ->join('divisions as d', 'd.id', '=', 't.division_id')
                ->orderBy('d.short_code')
                ->orderBy('t.service_type')
                ->select('t.*', 'd.short_code as div_code')
                ->get();
        } catch (\Throwable) {
            return collect();
        }
    }
}
