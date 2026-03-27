<?php

namespace App\Support;

/**
 * Laravel equivalents of legacy helpers: sst_env, sst_public_base_url, sst_web_path_prefix, sst_asset_href.
 *
 * Prefer config() and Laravel url()/asset() in new code; this class supports subdirectory deploys and drop-in parity.
 */
final class SstUrl
{
    /**
     * Env read: $_ENV first, then getenv() (shared hosts may disable putenv).
     */
    public static function env(string $key, string $default = ''): string
    {
        if (array_key_exists($key, $_ENV)) {
            $v = $_ENV[$key];

            return $v === null ? $default : (string) $v;
        }
        $g = getenv($key);

        return $g !== false ? (string) $g : $default;
    }

    /**
     * Public site base URL for the current request (scheme + host + app base path), or APP_URL when CLI / no request.
     */
    public static function publicBaseUrl(): string
    {
        if (app()->runningInConsole()) {
            return rtrim((string) config('app.url'), '/');
        }

        try {
            $request = request();
        } catch (\Throwable) {
            return rtrim((string) config('app.url'), '/');
        }

        if ($request->getHttpHost() === '') {
            return rtrim((string) config('app.url'), '/');
        }

        return rtrim($request->getSchemeAndHttpHost().$request->getBasePath(), '/');
    }

    /**
     * URL path prefix for this app (e.g. '' or '/sstos'). Order matches legacy:
     * SST_ASSET_PATH_PREFIX, path from APP_URL, request base path, then SCRIPT_NAME heuristic.
     */
    public static function webPathPrefix(): string
    {
        $explicit = trim((string) config('flow.asset_path_prefix', ''), " \t\n\r\0\x0B\"'");
        if ($explicit !== '') {
            return self::normalizePathPrefix($explicit);
        }

        $appUrl = (string) config('app.url', '');
        if ($appUrl !== '') {
            $pathFromSite = parse_url(rtrim($appUrl, '/'), PHP_URL_PATH);
            if (is_string($pathFromSite) && $pathFromSite !== '' && $pathFromSite !== '/') {
                return self::normalizePathPrefix($pathFromSite);
            }
        }

        if (! app()->runningInConsole()) {
            try {
                $bp = request()->getBasePath();
                if (is_string($bp) && $bp !== '' && $bp !== '/') {
                    return self::normalizePathPrefix($bp);
                }
            } catch (\Throwable) {
                //
            }
        }

        return self::webPathPrefixFromScriptName();
    }

    /**
     * Root-relative path to a file under /public/assets (e.g. /assets/css/app.css or /myapp/assets/...).
     */
    public static function assetHref(string $rel): string
    {
        $prefix = self::webPathPrefix();
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return ($prefix !== '' ? $prefix : '').'/assets/'.$rel;
    }

    /**
     * Absolute URL to an asset under public/assets (uses current public base + /assets/).
     */
    public static function assetAbsoluteUrl(string $rel): string
    {
        return rtrim(self::publicBaseUrl(), '/').'/assets/'.ltrim(str_replace('\\', '/', $rel), '/');
    }

    private static function normalizePathPrefix(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '') {
            return '';
        }
        $path = '/'.trim($path, '/');

        return $path === '/' ? '' : $path;
    }

    /**
     * Legacy fallback when APP_URL / request base path are unset (index.php in a subfolder).
     */
    private static function webPathPrefixFromScriptName(): string
    {
        if (PHP_SAPI === 'cli' || empty($_SERVER['SCRIPT_NAME'])) {
            return '';
        }

        $sn = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
        if ($sn === '') {
            return '';
        }
        if (($sn[0] ?? '') !== '/') {
            $sn = '/'.ltrim($sn, '/');
        }

        $dir = dirname($sn);
        $parent = dirname($dir);

        if ($parent === '/' || $parent === '.' || $parent === '\\') {
            $bn = basename($sn);
            if (($bn === 'index.php' || $bn === 'router.php') && $dir !== '/' && $dir !== '.' && $dir !== '\\') {
                return self::normalizePathPrefix($dir);
            }

            return '';
        }

        return self::normalizePathPrefix($parent);
    }
}
