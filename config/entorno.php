<?php
/**
 * config/entorno.php · variables de entorno (TP12)
 *
 * Las credenciales NO van escritas en el código: se leen del entorno.
 *   - En tu computadora: archivo .env en la carpeta principal (copiá .env.example y completalo).
 *     El .env está en .gitignore, así que nunca se sube a GitHub.
 *   - En Render: se cargan en el panel del servicio (Environment) y este archivo no hace falta.
 * Las variables reales del sistema tienen prioridad sobre lo que diga el .env.
 */

/** Lee una variable de entorno; si no existe devuelve $defecto. */
function env(string $clave, ?string $defecto = null): ?string
{
    $valor = getenv($clave);
    return ($valor === false || $valor === '') ? $defecto : $valor;
}

(function () {
    $archivo = dirname(__DIR__) . '/.env';
    if (!is_readable($archivo)) return;

    foreach (file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#' || !str_contains($linea, '=')) continue;
        [$clave, $valor] = array_map('trim', explode('=', $linea, 2));
        $valor = trim($valor, "\"'");
        if (getenv($clave) === false) {          // no pisa variables que ya vengan del sistema
            putenv("$clave=$valor");
            $_ENV[$clave] = $valor;
        }
    }
})();
