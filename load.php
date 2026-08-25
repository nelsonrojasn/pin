<?php

// Load database functions
require PIN_PATH . 'libs' . DS . 'db.php';

// Load session functions
require PIN_PATH . 'libs' . DS . 'session.php';



// Load request functions
require PIN_PATH . 'libs' . DS . 'request.php';

// Load acl functions
require PIN_PATH . 'libs' . DS . 'acl.php';

// Cargar helpers globals
require_once PIN_PATH . 'helpers' . DS . 'html_tags.php';
require_once PIN_PATH . 'helpers' . DS . 'form_tags.php';

// Cargar vistas con parámetros locales
function load_view(string $view, array|null $params = null)
{
    $file = PIN_PATH . 'views' . DS . $view . '.phtml';
    if (!file_exists($file)) {
        throw new Exception("Vista no encontrada: $view", 500);
    }

    if ($params) extract($params);
    require $file;
}

// Cargar partials con parámetros locales
function load_partial(string $partial, array|null $params = null)
{
    $file = PIN_PATH . 'partials' . DS . $partial . '.phtml';
    if (!file_exists($file)) {
        return "<!-- Error: Partial $partial no encontrado -->";
    }

    if ($params) extract($params);
    require $file;
}

// Cargar helpers
function load_helper(string $helper)
{
    require_once PIN_PATH . 'helpers' . DS . $helper . '.php';
}

// Redirigir al navegador
function redirect_to(string $url)
{
    $base = defined('PUBLIC_PATH') ? PUBLIC_PATH : '/';
    header('Location: ' . $base . ltrim($url, '/'), true, 302);
    exit;
}

// Cargar librerías
function load_lib(string $lib)
{
    require_once PIN_PATH . 'libs' . DS . $lib . '.php';
}

// Manejadores de error y excepción
set_error_handler(fn($level, $msg, $file, $line) => 
    throw new ErrorException($msg, 0, $level, $file, $line)
);

set_exception_handler(function(\Throwable $e) {
    $code = $e->getCode();
    // Si el código no es un error de cliente (4xx), asumimos error de servidor (500)
    if ($code < 400 || $code > 499) {
        $code = 500;
    }

    if (!headers_sent()) {
        http_response_code($code);
    }
    
    if (error_reporting()) {
        echo "<div style='padding: 40px; font-family: monospace;'>";
        echo "<h1 style='color: #d32f2f;'>Error " . $code . "</h1>";
        echo "<p><strong>" . get_class($e) . ":</strong> " . $e->getMessage() . "</p>";
        echo "<pre style='background: #eee; padding: 15px; overflow-x: auto;'>" . $e->getTraceAsString() . "</pre>";
        echo "<a href='".PUBLIC_PATH . "'>Volver</a>";
        echo "</div>";
    } else {
        try {
            error_log("Pin Zero Error [" . $code . "]: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            load_view("errors/default", ['code' => $code, 'exception' => $e]);
        } catch (Exception $fallback) {
            error_log("Pin Zero Critical Fallback: " . $fallback->getMessage());
            echo "<h1>Error {$code}</h1>";
            echo "<p>Lo sentimos, ha ocurrido un error inesperado.</p>";
        }
    }
});

function resolve_route($url) 
{
    static $allowed_pages = null;
    
    if ($allowed_pages === null) {
        $allowed_pages = require PIN_PATH . 'config' . DS . 'routes.php';
    }

    // Resolver ruta usando PATH_INFO limpio: /page/action/param1/param2...
    $parts = explode('/', trim($url, '/'));
    $page = !empty($parts[0]) ? $parts[0] : 'default';
    $action = !empty($parts[1]) ? $parts[1] : 'index';
    $parameters = array_slice($parts, 2);

    $route = $allowed_pages[$page] ?? throw new Exception("404 - El recurso solicitado no existe.", 404);
    $is_private = (($route['type'] ?? 'public') === 'private');

    $route['page'] = $page;
    $route['action'] = $action;
    $route['parameters'] = $parameters;
    $route['is_private'] = $is_private;

    return $route;
}

function get_filter(string $name): callable
{
    static $loaded_filters = [];

    if (!isset($loaded_filters[$name])) {
        $filter_file = PIN_PATH . 'libs' . DS . 'filters' . DS . $name . '.php';

        if (!file_exists($filter_file)) {
            throw new Exception("Filter '{$name}' not found at {$filter_file}", 500);
        }

        require_once $filter_file;

        if (!function_exists($name)) {
            throw new Exception("Filter function '{$name}()' is not defined", 500);
        }

        $loaded_filters[$name] = $name; // Guarda la referencia de la función
    }

    return $loaded_filters[$name];
}

// Enrutador principal (Evolución a POO)
function route(string $url)
{    
    $route = resolve_route($url);
    
    // Aplicar filtros con cache estático de callables
    foreach ($route['filters'] as $filter_name) {
        $filter = get_filter($filter_name);
        $filter($route);
    }

    
    $file = PIN_PATH . 'pages' . DS . ($route['is_private'] ? 'private' . DS : '') . $route['page'] . '.php';
    if (!file_exists($file)) {
        throw new Exception("404 - El recurso solicitado no existe.", 404);
    }

    require_once $file;
    $class_name = ucfirst($route['page']) . 'Page';
    if (!class_exists($class_name)) {
        throw new Exception("404 - El recurso solicitado no existe.", 404);
    }
    
    $page_object = new $class_name();
    if (!method_exists($page_object, $route['action'])) {
        throw new Exception("404 - El recurso solicitado no existe.", 404);
    }
    $action = $route['action'];
    $parameters = $route['parameters'];


    if (method_exists($page_object, 'page_initializer')) {
        $page_object->page_initializer();
    }
    
    return $page_object->$action(...$parameters);
}
