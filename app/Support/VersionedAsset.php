<?php

namespace App\Support;

class VersionedAsset
{
    public static function url(?string $path): string
    {
        $path = $path ?? '';
        $url = asset($path);

        if ($path === '' || str_starts_with($path, '//') || parse_url($path, PHP_URL_SCHEME)) {
            return $url;
        }

        $relativePath = parse_url($path, PHP_URL_PATH);
        if (!$relativePath || in_array('..', explode('/', str_replace('\\', '/', $relativePath)), true)) {
            return $url;
        }

        $file = public_path(ltrim($relativePath, '/\\'));
        if (!is_file($file) || ($version = @filemtime($file)) === false) {
            return $url;
        }

        $fragment = '';
        if (str_contains($url, '#')) {
            [$url, $fragment] = explode('#', $url, 2);
            $fragment = '#'.$fragment;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'v='.$version.$fragment;
    }
}
