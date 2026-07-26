<?php
define('PIN_START_TIME', microtime(true));
define('PIN_START_MEM', memory_get_usage());

define('ROOT', dirname(__FILE__));
define('DS', DIRECTORY_SEPARATOR);
const PIN_PATH = __DIR__ . '/../pin' . DS;
require PIN_PATH . 'config' . DS . 'settings.php';


//cargar la sesion de php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// 1. Capturamos la URL limpia por PATH_INFO
$url = $_SERVER['PATH_INFO'] ?? '/';

/**
 * Activar en producción
 */
//ini_set("error_reporting", 0);
//ini_set("display_errors", 0);

require __DIR__ . '/../load.php';
route($url);
