# Pin Zero

[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/nelsonrojasn/pin/badges/quality-score.png?b=main)](https://scrutinizer-ci.com/g/nelsonrojasn/pin/?branch=main)
[![Build Status](https://scrutinizer-ci.com/g/nelsonrojasn/pin/badges/build.png?b=main)](https://scrutinizer-ci.com/g/nelsonrojasn/pin/build-status/main)


Si te gusta PHP pero no quieres la complejidad de un marco pesado, te presento a **Pin Zero**. **Pin Zero** es una herramienta pequeña pensada para proyectos sencillos que no necesitan muchas funciones.

## Filosofía

**Pin Zero** es un micro-framework de "Cero Dependencias" diseñado para aplicaciones donde el minimalismo y el alto rendimiento son prioridades.

### Características Principales

- **Controlador Frontal Centralizado**: Todas las peticiones pasan por `index.php` y son gestionadas por `load.php`.
- **Arquitectura Orientada a Objetos**: Las páginas ahora son clases (ej. `LoginPage`, `SetupPage`) donde cada método público es una acción ejecutable.
- **Enrutamiento por PATH_INFO Limpio**: Las rutas y parámetros se gestionan directamente a través de URLs legibles en texto plano (`/page/action/slug`), ofreciendo una velocidad de ejecución máxima y simplicidad total.
- **ACL Empresarial**: Sistema de permisos multi-perfil, multi-recurso y soporte nativo para Multi-tenancy (Empresas/Inquilinos).
- **Zero Dependencies**: Funciona exclusivamente con PHP moderno y SQLite, sin necesidad de Composer.

## Requisitos

- PHP 8.0 o superior
- Extensión `pdo_sqlite` habilitada.

## Ubicación de sus componentes

- Las páginas están ubicadas en `pin/pages`.
- Las vistas están en `pin/views` (formato `.phtml`).
- Puedes incluir ayudantes en la carpeta `pin/helpers`.
- Las utilidades y funciones planas están en `pin/libs`.
- Los parciales deben crearse en la carpeta `pin/partials`.
- Las páginas que requieran autenticación basta con crearlas en `pin/pages/private`.

## Utilidades principales

Pin Zero evita clases innecesarias en el núcleo. Las funciones principales son:

- `route()` - enrutador ligero de Front Controller a página/acción.
- `load_view()` - carga vistas con parámetros.
- `redirect_to()` - redirección HTTP simple.
- `db_*()` - acceso a base de datos SQLite con funciones planas.
- `session_*()` - manejo simple de sesión.
- `request_*()` - entrada segura desde `$_POST` y `$_GET`.
- `h()` - escape seguro para output HTML.

La función `route()` busca primero la página en la sección pública, y si no la encuentra la busca en la sección privada automáticamente, aplicando entonces el filtro de autenticación. Con esto tampoco es necesario cambiar las url para que apunten a la carpeta privada.

El login de demostración está en `/login`. Usa estas credenciales de prueba:

- Usuario: `admin`
- Clave: `pin`

No necesitas entender clases estáticas para usar el núcleo.

Puedes dirigirte a la documentación en la carpeta `pin/docs` para ejemplos específicos.

### Documentación recomendada

- `pin/docs/DB_USAGE.md`
- `pin/docs/SESSION.md`
- `pin/docs/REQUEST.md`
- `pin/docs/DEVELOPER_EXPERIENCE.md`

Ver ejemplos detallados, en `pin/docs/DB_USAGE.md`.

## Code Guardian (Análisis Estático)

Para garantizar la adherencia a buenas prácticas de MVC y prevenir vulnerabilidades de seguridad clásicas (OWASP Top 10), **Pin Zero** incluye una herramienta nativa de análisis estático sin dependencias externas llamada **Code Guardian**.

### Cómo Ejecutar
Corre el siguiente comando desde la raíz del proyecto:
```bash
php guardian.php
```

El script retornará un código de salida `0` si el código cumple con los estándares, o `1` si detecta errores de arquitectura (como base de datos en vistas) o fallos de seguridad (como SQL/Command Injection, XSS o deserialización insegura).

### Ignorar Reglas
Puedes suprimir advertencias específicas en archivos o líneas puntuales mediante anotaciones en comentarios de PHP:

- **Desactivar una regla para todo el archivo**:
  ```php
  // @guardian-disable-file sql-injection, no-html-in-controller
  ```
- **Desactivar una regla para la siguiente línea**:
  ```php
  // @guardian-disable-next-line xss-escaping
  echo $variable;
  ```

---

Por cierto, **Pin Zero** funciona sin dependencias externas y está pensado para PHP moderno.

¡Saludos!
