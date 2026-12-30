<?php

declare(strict_types=1);

/** The few WordPress functions Updates.php calls, answering from $GLOBALS['wp_test']. */

class WP_Error
{
    public function __construct(public string $code = '', public string $message = '') {}
}

function add_filter(string $hook, callable $callback, int $priority = 10, int $arguments = 1): true
{
    $GLOBALS['wp_test']['filters'][$hook] = $callback;

    return true;
}

function remove_filter(string $hook, callable $callback, int $priority = 10): bool
{
    unset($GLOBALS['wp_test']['filters'][$hook]);

    return true;
}

/**
 * @param array<string, mixed> $args
 * @return array{code: int, body: string}|WP_Error
 */
function wp_safe_remote_get(string $url, array $args = []): array|WP_Error
{
    $GLOBALS['wp_test']['requests'][] = [$url, $args];

    return $GLOBALS['wp_test']['response'];
}

function wp_remote_retrieve_response_code(mixed $response): int|string
{
    return is_array($response) ? $response['code'] : '';
}

function wp_remote_retrieve_body(mixed $response): string
{
    return is_array($response) ? $response['body'] : '';
}

function get_site_transient(string $name): mixed
{
    return $GLOBALS['wp_test']['transient'] ?? false;
}

function download_url(string $url, int $timeout = 300): string|WP_Error
{
    $GLOBALS['wp_test']['agent'] = ($GLOBALS['wp_test']['filters']['http_headers_useragent'] ?? static fn(): string => 'default')();

    return $GLOBALS['wp_test']['download'];
}

function wp_delete_file(string $file): bool
{
    return unlink($file);
}

function esc_url(string $url): string
{
    return htmlspecialchars($url, ENT_QUOTES);
}
