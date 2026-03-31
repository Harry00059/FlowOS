<?php

declare(strict_types=1);

namespace App\Services\Flow;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Promotes stable unknown→action hints into config/flow_action_aliases.php (append-only, never overwrites keys).
 */
final class LearningAutoMapper
{
    private const CONFIG_REL = 'flow_action_aliases.php';

    /**
     * @return list<array{key: string, canonical: string, auto_learned: true}>
     */
    public function promoteEligibleAliases(): array
    {
        if (! Schema::hasTable('flow_unknown_phrases')) {
            return [];
        }

        if (! Schema::hasColumn('flow_unknown_phrases', 'same_action_streak')) {
            return [];
        }

        $rows = DB::table('flow_unknown_phrases')
            ->where('count', '>=', 3)
            ->where('same_action_streak', '>=', 3)
            ->whereNotNull('suggested_action')
            ->where('suggested_action', '!=', '')
            ->whereNotNull('alias_key')
            ->where('alias_key', '!=', '')
            ->whereNotNull('confidence')
            ->where('confidence', '>=', 0.7)
            ->get(['alias_key', 'suggested_action']);

        $out = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(trim((string) ($row->alias_key ?? '')));
            $canonical = trim((string) ($row->suggested_action ?? ''));
            if ($key === '' || $canonical === '') {
                continue;
            }
            $out[] = ['key' => $key, 'canonical' => $canonical, 'auto_learned' => true];
        }

        return $this->mergeIntoConfigFile($out);
    }

    /**
     * @param  list<array{key: string, canonical: string, auto_learned: true}>  $candidates
     * @return list<array{key: string, canonical: string, auto_learned: true}>
     */
    public function mergeIntoConfigFile(array $candidates): array
    {
        if ($candidates === []) {
            return [];
        }

        $path = config_path(self::CONFIG_REL);
        $applied = [];

        $current = $this->loadConfigArray($path);
        $merged = $current;

        foreach ($candidates as $c) {
            $key = mb_strtolower(trim($c['key']));
            $canonical = trim($c['canonical']);
            if ($key === '' || $canonical === '') {
                continue;
            }
            if (array_key_exists($key, $merged)) {
                continue;
            }

            $merged[$key] = [
                'canonical' => $canonical,
                'auto_learned' => true,
            ];
            $applied[] = ['key' => $key, 'canonical' => $canonical, 'auto_learned' => true];
        }

        if ($applied === []) {
            return [];
        }

        $this->writeConfigFile($path, $merged);
        $this->refreshRuntimeConfig($merged);

        return $applied;
    }

    /**
     * @return array<string, string|array<string, mixed>>
     */
    private function loadConfigArray(string $path): array
    {
        if (! File::exists($path)) {
            return [];
        }

        try {
            $loaded = require $path;
        } catch (Throwable) {
            return [];
        }

        return is_array($loaded) ? $loaded : [];
    }

    /**
     * @param  array<string, string|array<string, mixed>>  $data
     */
    private function writeConfigFile(string $path, array $data): void
    {
        $dir = dirname($path);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $backup = $path.'.learning_bak';
        if (File::exists($path)) {
            File::put($backup, (string) File::get($path));
        }

        ksort($data, SORT_STRING);

        $export = var_export($data, true);
        $php = "<?php\n\ndeclare(strict_types=1);\n\nreturn ".$export.";\n";
        File::put($path, $php);

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    /**
     * @param  array<string, string|array<string, mixed>>  $data
     */
    private function refreshRuntimeConfig(array $data): void
    {
        config(['flow_action_aliases' => $data]);
    }

    /**
     * Restore config file from the most recent .learning_bak next to the config file.
     */
    public function rollbackFromBackup(): bool
    {
        $path = config_path(self::CONFIG_REL);
        $backup = $path.'.learning_bak';
        if (! File::exists($backup)) {
            return false;
        }
        File::put($path, (string) File::get($backup));
        $this->refreshRuntimeConfig($this->loadConfigArray($path));
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }

        return true;
    }

    /**
     * @return array{new_mappings: list<array<string, mixed>>, log: array<string, mixed>|null}
     */
    public function runPromotionCycle(): array
    {
        try {
            $new = $this->promoteEligibleAliases();
        } catch (Throwable $e) {
            return [
                'new_mappings' => [],
                'log' => ['error' => $e->getMessage()],
            ];
        }

        return ['new_mappings' => $new, 'log' => null];
    }
}
