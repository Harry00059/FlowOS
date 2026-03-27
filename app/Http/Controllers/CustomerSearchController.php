<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerSearchController extends Controller
{
    private const LIMIT = 20;

    /**
     * Autocomplete active customers (name, mobile, area). Mirrors legacy JSON API.
     */
    public function __invoke(Request $request): JsonResponse
    {
        if (! Schema::hasTable('customers')) {
            return ApiResponse::success([]);
        }

        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return ApiResponse::success([]);
        }

        $like = '%'.$q.'%';

        $searchable = array_values(array_filter(
            ['name', 'mobile', 'mobile2', 'area'],
            static fn (string $column): bool => Schema::hasColumn('customers', $column)
        ));

        if ($searchable === []) {
            return ApiResponse::success([]);
        }

        $base = DB::table('customers');

        if (Schema::hasColumn('customers', 'status')) {
            $base->where('status', 'active');
        }

        $base->where(function ($w) use ($like, $searchable) {
            foreach ($searchable as $i => $column) {
                if ($i === 0) {
                    $w->where($column, 'like', $like);
                } else {
                    $w->orWhere($column, 'like', $like);
                }
            }
        });

        $select = ['id'];
        foreach (['name', 'mobile', 'mobile2', 'area', 'division_id'] as $column) {
            if (Schema::hasColumn('customers', $column)) {
                $select[] = $column;
            }
        }

        $rows = $base
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get($select);

        $out = [];
        foreach ($rows as $r) {
            $mobile = (string) ($r->mobile ?? '');
            $area = (string) ($r->area ?? '');
            $out[] = [
                'id' => (int) $r->id,
                'name' => (string) ($r->name ?? ''),
                'mobile' => $mobile,
                'area' => $area,
                'subtext' => ($area !== '' ? $area.' | ' : '').$mobile,
                'div_id' => isset($r->division_id) ? (int) $r->division_id : null,
            ];
        }

        return ApiResponse::success($out);
    }
}
