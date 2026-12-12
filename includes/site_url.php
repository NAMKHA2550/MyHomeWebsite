<?php

function myhome_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $root = str_replace('\\', '/', dirname(__DIR__));
        $scriptFile = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
        $scriptUrl = $_SERVER['SCRIPT_NAME'] ?? '/';
        $prefix = $root . '/';
        $base = '';
        if (strncasecmp($scriptFile, $prefix, strlen($prefix)) === 0) {
            $relative = substr($scriptFile, strlen($prefix));
            $base = rtrim(dirname($scriptUrl, substr_count($relative, '/') + 1), '/');
        }
    }
    return $base . '/' . ltrim($path, '/');
}
