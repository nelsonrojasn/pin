# Manejo de Peticiones y Seguridad

El archivo `pin/libs/request.php` centraliza la captura de datos de entrada (`$_GET`, `$_POST`), aplicando limpieza y tipado básico para prevenir inyecciones.

## Captura de Datos

Se recomienda no usar las superglobales directamente. Usa las siguientes funciones:

- `request_post(key, type)`: Captura desde POST.
- `request_get(key, type)`: Captura desde GET.
- `request_input(key, type)`: Busca en POST, y si no existe, en GET.

### Tipos de Sanitización

El segundo parámetro `type` puede ser:
- `string` (por defecto): Limpia espacios y elimina bytes nulos.
- `int` / `integer`: Cast a entero.
- `bool` / `boolean`: Valida booleanos (filtros de PHP).
- `email`: Valida formato de correo o retorna `null`.
- `url`: Valida formato de URL o retorna `null`.

```php
$email = request_post('email', 'email');
$id = request_get('id', 'int');
```

## Salida Segura (XSS)

Para mostrar datos en las vistas (`.phtml`), usa siempre la función `h()` para escapar caracteres especiales:

```php
<!-- En tu vista -->
<h1>Hola, <?php echo h($user_name); ?></h1>
```