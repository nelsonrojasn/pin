<?php

/**
 * Obtiene un valor de la petición o del entorno global usando notación de puntos.
 * 
 * @param string $field Nombre del campo (ej: "usuario.nombre")
 * @param mixed $default Valor por defecto si no se encuentra
 * @return mixed
 */
function get_value(string $field, mixed $default = ''): mixed
{
    $parts = explode('.', $field);
    $key = $parts[0];
    
    // 1. Buscamos en el input de la petición (POST/GET)
    // 2. Si no existe, buscamos en las variables globales (extraídas por load_view)
    $data = request_input($key) ?? ($GLOBALS[$key] ?? null);

    if ($data === null) return $default;
    if (count($parts) === 1) return $data;

    // Navegamos por el array usando las partes restantes
    foreach (array_slice($parts, 1) as $part) {
        if (is_array($data) && array_key_exists($part, $data)) {
            $data = $data[$part];
        } else {
            return $default;
        }
    }

    return $data;
}



