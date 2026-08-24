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
    // Resolver ruta usando PATH_INFO limpio: /page/action/param1/param2...
    $parts = explode('/', trim($url, '/'));
    $page = !empty($parts[0]) ? $parts[0] : 'default';
    $action = !empty($parts[1]) ? $parts[1] : 'index';
    $parameters = array_slice($parts, 2);

    $allowed_pages = require PIN_PATH . 'config' . DS . 'routes.php';

    $config = $allowed_pages[$page] ?? throw new Exception("404 - El recurso solicitado no existe.", 404);
    $is_private = (($config['type'] ?? 'public') === 'private');

    return [$page, $action, $parameters, $config, $is_private];
}

function check_for_access($is_private, $page, $action)
{
    if ($is_private) {
        if (session_get('is_logged_in') === null) {
            session_set('flash', 'Acceso restringido. Por favor, inicie sesión.');
            redirect_to('/');
        }
        if (!has_permission($page, $action)) {
            session_set('flash', 'Acceso restringido. Sin permisos!');
            redirect_to('/');
        }
    }
}

// Enrutador principal (Evolución a POO)
function route(string $url)
{    
    [$page, $action, $parameters, $config, $is_private] = resolve_route($url);
    
    check_for_access($is_private, $page, $action);

    $file = PIN_PATH . 'pages' . DS . ($is_private ? 'private' . DS : '') . $page . '.php';
    if (!file_exists($file)) {
        throw new Exception("404 - El recurso solicitado no existe.", 404);
    }

    require_once $file;
    $class_name = ucfirst($page) . 'Page';
    if (!class_exists($class_name)) {
        throw new Exception("404 - El recurso solicitado no existe.", 404);
    }
    
    $page_object = new $class_name();
    if (!method_exists($page_object, $action)) {
        throw new Exception("404 - El recurso solicitado no existe.", 404);
    }
    
    if (method_exists($page_object, 'page_initializer')) {
        $page_object->page_initializer();
    }
    
    return $page_object->$action(...$parameters);
}
