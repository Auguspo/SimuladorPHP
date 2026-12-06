<?php

declare(strict_types=1);

if (!defined('PROJECT_ROOT')) {
    if (@file_exists(dirname(__DIR__) . '/private/config.php')) {
        define('PROJECT_ROOT', dirname(__DIR__));
    }
    elseif (@file_exists(__DIR__ . '/private/config.php')) {
        define('PROJECT_ROOT', __DIR__);
    }
    else {
        define('PROJECT_ROOT', dirname(__DIR__));
    }
}

// El log vive fuera de public_html para que no sea accesible por HTTP.
// Si private/ es de solo lectura (Docker), se usa el directorio temporal.
$logFile = PROJECT_ROOT . '/private/error_debug.log';
if (!is_writable(PROJECT_ROOT . '/private')) {
    $logFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'simulador_error.log';
}
ini_set('log_errors', '1');
ini_set('error_log', $logFile);

// Cargar configuración si aún no se ha cargado
if (file_exists(PROJECT_ROOT . '/private/config.php')) {
    require_once PROJECT_ROOT . '/private/config.php';
}
if (file_exists(PROJECT_ROOT . '/private/db.php')) {
    require_once PROJECT_ROOT . '/private/db.php';
}

// Autoloader PSR-4 simple para el namespace App\
spl_autoload_register(function (string $class) {
    $prefix = 'App\\';
    $base_dir = PROJECT_ROOT . '/src/';

    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }

    $relative_class = substr($class, strlen($prefix));
    
    // Las carpetas son en minúsculas pero el namespace usa mayúsculas
    $path = explode('\\', $relative_class);
    $path[0] = strtolower($path[0]); // controllers o models
    $file = $base_dir . implode('/', $path) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

/**
 * Minificador al vuelo para las respuestas HTML.
 * Los archivos fuente permanecen 100% limpios y legibles para desarrollo/depuración.
 */
if (!function_exists('minify_html_output')) {
    function minify_html_output(string $buffer): string
    {
        if (trim($buffer) === '') {
            return $buffer;
        }

        // Si la respuesta es JSON, omitir minificación HTML
        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Type:') !== false && stripos($header, 'application/json') !== false) {
                return $buffer;
            }
        }

        // Proteger bloques donde los espacios y saltos de línea importan:
        // en <script> un comentario // anularía el resto del código si se
        // colapsan las líneas, y en <textarea>/<pre> se perdería el formato.
        $protected = [];
        $buffer = preg_replace_callback(
            '#<(script|textarea|pre)\b[^>]*>.*?</\1>#is',
            static function (array $m) use (&$protected): string {
                $key = "\x00MINIFY_KEEP_" . count($protected) . "\x00";
                $protected[$key] = $m[0];
                return $key;
            },
            $buffer
        ) ?? $buffer;

        // Eliminar comentarios HTML (conservando condicionales)
        $buffer = preg_replace('/<!--(?!\[if\s)[^>]*-->/s', '', $buffer) ?? $buffer;

        // Minificar espacios redundantes y saltos de línea entre etiquetas
        $search = [
            '/\>[^\S ]+/s',     // Espacios después de etiquetas
            '/[^\S ]+\</s',     // Espacios antes de etiquetas
            '/(\s)+/s',         // Espacios múltiples
        ];

        $replace = [
            '>',
            '<',
            '\\1',
        ];

        $buffer = preg_replace($search, $replace, $buffer) ?? $buffer;

        // Restaurar los bloques protegidos tal cual estaban
        return $protected ? strtr($buffer, $protected) : $buffer;
    }
}

// Iniciar Output Buffering con minificación automática si no se han enviado encabezados
if (php_sapi_name() !== 'cli' && !headers_sent()) {
    ob_start('minify_html_output');
}
