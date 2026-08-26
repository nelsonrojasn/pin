<?php

/**
 * Safe request handling for $_POST and $_GET
 * All values are sanitized by default
 */

/**
 * Get POST value with sanitization
 * @param string $key - Variable name
 * @param string $type - Filter type: 'string', 'int', 'email', 'bool', 'url'
 * @return mixed|null
 */
function request_post(string $key, string $type = 'string')
{
    if (!isset($_POST[$key])) {
        return null;
    }

    return _sanitize($_POST[$key], $type);
}

/**
 * Check if POST key exists
 */
function request_has_post(string $key): bool
{
    return isset($_POST[$key]);
}

/**
 * Get GET value with sanitization
 * @param string $key - Variable name
 * @param string $type - Filter type: 'string', 'int', 'email', 'bool', 'url'
 * @return mixed|null
 */
function request_get(string $key, string $type = 'string')
{
    if (!isset($_GET[$key])) {
        return null;
    }

    return _sanitize($_GET[$key], $type);
}

/**
 * Check if GET key exists
 */
function request_has_get(string $key): bool
{
    return isset($_GET[$key]);
}

/**
 * Get REQUEST value (POST > GET) with sanitization
 */
function request_input(string $key, string $type = 'string'): mixed
{
    return request_post($key, $type) ?? request_get($key, $type);
}

/**
 * Sanitize value based on type
 */
function _sanitize($value, string $type = 'string')
{
    if (is_array($value)) {
        return array_map(fn($v) => _sanitize($v, $type), $value);
    }

    static $sanitizers;
    $sanitizers ??= [
        'int'     => fn($v) => (int)$v,
        'integer' => fn($v) => (int)$v,
        'float'   => fn($v) => (float)$v,
        'decimal' => fn($v) => (float)$v,
        'bool'    => fn($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN),
        'boolean' => fn($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN),
        'email'   => fn($v) => filter_var($v, FILTER_VALIDATE_EMAIL) ?: null,
        'url'     => fn($v) => filter_var($v, FILTER_VALIDATE_URL) ?: null,
        'string'  => fn($v) => str_replace("\0", '', trim((string)$v)),
    ];

    $handler = $sanitizers[$type] ?? $sanitizers['string'];

    return $handler($value);
}

/**
 * Escape HTML output (use in templates)
 */
function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
