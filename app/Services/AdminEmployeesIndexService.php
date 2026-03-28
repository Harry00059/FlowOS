<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class AdminEmployeesIndexService
{
    /**
     * @return list<array{code: string, slug: string}>
     */
    public static function divisionCheckboxFields(): array
    {
        return [
            ['code' => 'GC', 'slug' => 'gc'],
            ['code' => 'CP', 'slug' => 'cp'],
            ['code' => 'DC', 'slug' => 'dc'],
            ['code' => 'AU', 'slug' => 'au'],
        ];
    }

    public static function employeesPageIntroSubtitle(int $count): string
    {
        return number_format($count).' '.Str::plural('team member', $count);
    }

    public static function resetBannerSubtitle(int $pendingCount): string
    {
        return $pendingCount.' pending password '.Str::plural('reset', $pendingCount);
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentResetRequestRow(object $rr): array
    {
        $username = (string) ($rr->username ?? '');
        $used = (string) ($rr->identifier_used ?? '—');
        $created = Carbon::parse($rr->created_at)->format('d M Y, H:i');

        return [
            'employee_id' => (int) ($rr->employee_id ?? 0),
            'name' => $rr->name ?? '',
            'alert_text' => ($rr->name ?? '').' ('.($username !== '' ? '@'.$username : '—').')',
            'alert_sub' => 'Used: '.$used.' · '.$created,
        ];
    }

    /**
     * @param  array<string, array<string, string>>  $roleCfg
     * @return array<string, mixed>
     */
    public static function presentEmployeeCard(object $e, array $roleCfg, int $currentUserId): array
    {
        $roleKey = (string) ($e->role ?? 'employee');
        $rc = $roleCfg[$roleKey] ?? $roleCfg['employee'];
        $twAv = $rc['twAvatar'] ?? 'bg-gradient-to-br from-gray-600 to-gray-700';
        $twRb = $rc['twBadge'] ?? 'border-gray-600 bg-gray-800 text-gray-300';
        $isMe = (int) ($e->id ?? 0) === $currentUserId;
        $phoneLine = (string) ($e->mobile ?? $e->phone ?? '');
        $divisionsForEdit = (string) ($e->divisions ?? 'GC,CP,DC,AU');
        $searchBlob = Str::lower(trim(
            ($e->name ?? '').' '.($e->username ?? '').' '.($e->email ?? '').' '.$phoneLine
        ));
        $status = (string) ($e->status ?? '');
        $cardInactiveClass = $status === 'inactive' ? 'inactive-overlay' : '';
        $nameStr = (string) ($e->name ?? '');
        $initials = strtoupper(substr($nameStr, 0, 2));
        $username = (string) ($e->username ?? '');
        $usernameDisplay = $username !== '' ? '@'.$username : '—';
        $phoneMeta = $phoneLine !== '' ? $phoneLine : 'No mobile';
        $metaLinePrimary = $usernameDisplay.' · '.$phoneMeta;
        $activeStatus = $status === 'active';
        $statusBadgeClasses = $activeStatus
            ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'
            : 'border-gray-600 bg-gray-800 text-gray-500';
        $statusLabel = $status !== '' ? ucfirst($status) : '';

        $divisionChips = [];
        if (! empty($e->divisions)) {
            foreach (array_filter(array_map('trim', explode(',', (string) $e->divisions))) as $div) {
                $divKey = strtolower($div);
                $divMod = in_array($divKey, ['gc', 'cp', 'dc', 'au'], true) ? $divKey : 'unknown';
                $divisionChips[] = ['label' => $div, 'mod' => $divMod];
            }
        }

        $jobsStatsLine = sprintf(
            '%d jobs · %d active · %d done',
            (int) ($e->total_jobs ?? 0),
            (int) ($e->active_jobs ?? 0),
            (int) ($e->done_jobs ?? 0)
        );

        return [
            'employee' => $e,
            'tw_avatar' => $twAv,
            'tw_badge' => $twRb,
            'role_label' => $rc['label'],
            'is_current_user' => $isMe,
            'phone_line' => $phoneLine,
            'divisions_for_edit' => $divisionsForEdit,
            'search_blob' => $searchBlob,
            'card_inactive_class' => $cardInactiveClass,
            'initials' => $initials,
            'meta_line_primary' => $metaLinePrimary,
            'has_email' => ! empty($e->email),
            'email' => (string) ($e->email ?? ''),
            'status_badge_classes' => $statusBadgeClasses,
            'status_label' => $statusLabel,
            'division_chips' => $divisionChips,
            'show_division_chips' => $divisionChips !== [],
            'jobs_stats_line' => $jobsStatsLine,
            'show_deactivate_form' => $activeStatus,
            'voice_access_override' => (bool) ($e->voice_access_override ?? false),
        ];
    }
}
