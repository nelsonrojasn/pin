<?php


/**
 * asset
 * @param string $path
 * @return string
 */
function asset(string $path)
{
    return PUBLIC_PATH . h($path);
}

/**
 * Genera una URL limpia para Pin Zero
 * 
 * @param string $page Nombre de la página
 * @param string $action Acción (default: index)
 * @param array|null $parameters Parámetros adicionales
 * @return string
 */
function url(string $page, string $action = 'index', ?array $parameters = null): string
{
    $slug = '';
    $query_parts = [];
    if ($parameters) {
        if (isset($parameters['slug'])) {
            $slug = '/' . urlencode($parameters['slug']);
            unset($parameters['slug']);
        }
        if (!empty($parameters)) {
            $query_parts = $parameters;
        }
    }
    $query = !empty($query_parts) ? '?' . http_build_query($query_parts) : '';
    return PUBLIC_PATH . "index.php/{$page}/{$action}{$slug}{$query}";
}
