<?php

use App\Support\SstUrl;

if (! function_exists('sst_env')) {
    function sst_env(string $key, string $default = ''): string
    {
        return SstUrl::env($key, $default);
    }
}

if (! function_exists('sst_public_base_url')) {
    function sst_public_base_url(): string
    {
        return SstUrl::publicBaseUrl();
    }
}

if (! function_exists('sst_web_path_prefix')) {
    function sst_web_path_prefix(): string
    {
        return SstUrl::webPathPrefix();
    }
}

if (! function_exists('sst_asset_href')) {
    function sst_asset_href(string $rel): string
    {
        return SstUrl::assetHref($rel);
    }
}
