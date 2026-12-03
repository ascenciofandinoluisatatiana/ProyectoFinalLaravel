<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Códigos de 6 dígitos que se mandan por correo para confirmar un cambio de correo.
 *
 *  - Cada código vence a los 15 minutos y se usa una sola vez.
 *  - Se guarda cifrado (no el número) en la caché del servidor, junto con los datos del cambio.
 *  - Con 5 intentos fallidos el código se anula y hay que pedir otro.
 */
class CodigosCorreo
{
    public const MINUTOS = 15;

    private const MAX_INTENTOS = 5;

    /** Crea un código nuevo para esa clave (reemplaza el anterior) y lo devuelve para enviarlo. */
    public static function crear(string $clave, array $datos = []): string
    {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Cache::put(self::llave($clave), [
            'h' => self::cifrar($codigo),
            'intentos' => 0,
            'datos' => $datos,
        ], now()->addMinutes(self::MINUTOS));

        return $codigo;
    }

    /** Si el código es correcto devuelve los datos guardados (y lo gasta); si no, null. */
    public static function verificar(string $clave, string $codigo): ?array
    {
        $llave = self::llave($clave);
        $guardado = Cache::get($llave);
        $codigo = preg_replace('/\D+/', '', $codigo) ?? '';

        if (! is_array($guardado)) {
            return null;
        }

        if (strlen($codigo) === 6 && hash_equals($guardado['h'], self::cifrar($codigo))) {
            Cache::forget($llave);

            return $guardado['datos'];
        }

        $guardado['intentos']++;
        if ($guardado['intentos'] >= self::MAX_INTENTOS) {
            Cache::forget($llave);
        } else {
            Cache::put($llave, $guardado, now()->addMinutes(self::MINUTOS));
        }

        return null;
    }

    /** Anula un código (por ejemplo, cuando ya no hace falta). */
    public static function olvidar(string $clave): void
    {
        Cache::forget(self::llave($clave));
    }

    private static function llave(string $clave): string
    {
        return 'codigo-correo:' . $clave;
    }

    private static function cifrar(string $codigo): string
    {
        return hash_hmac('sha256', $codigo, (string) config('app.key'));
    }
}
