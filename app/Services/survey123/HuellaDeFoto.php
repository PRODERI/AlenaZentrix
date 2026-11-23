<?php

namespace App\Services\survey123;

use Carbon\CarbonImmutable;

/**
 * Huella visual de una foto (dHash de 64 bits, en 16 caracteres hexadecimales). Dos fotos casi idénticas, aunque sean
 * archivos distintos (otra compresión, unos segundos de diferencia, un pequeño movimiento de la cámara), tienen huellas
 * con muy pocos bits distintos. Dos escenas diferentes, o la misma vista desde otro ángulo, quedan lejos.
 */
class HuellaDeFoto
{
    /** Más de esta cantidad de píxeles no se decodifica: ocuparía demasiada memoria en la cola. */
    private const PIXELES_MAXIMOS = 20_000_000;

    /** Bits en 1 de cada valor hexadecimal (0 a f). */
    private const BITS = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];

    /** Devuelve null si no se puede calcular (sin GD, no es una imagen o es demasiado grande). */
    public static function calcular(string $contenido): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagecopyresampled')) {
            return null;
        }

        $medidas = @getimagesizefromstring($contenido);

        if ($medidas === false || $medidas[0] * $medidas[1] > self::PIXELES_MAXIMOS) {
            return null;
        }

        $origen = @imagecreatefromstring($contenido);

        if ($origen === false) {
            return null;
        }

        $chica = imagecreatetruecolor(9, 8);
        imagecopyresampled($chica, $origen, 0, 0, 0, 0, 9, 8, imagesx($origen), imagesy($origen));

        $bits = '';

        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= self::gris($chica, $x, $y) > self::gris($chica, $x + 1, $y) ? '1' : '0';
            }
        }

        return implode('', array_map(fn (string $grupo): string => dechex(bindec($grupo)), str_split($bits, 4)));
    }

    /** Cantidad de bits distintos entre dos huellas (0 = iguales, 64 = opuestas). */
    public static function distancia(string $a, string $b): int
    {
        $distinta = 0;

        for ($i = 0; $i < 16; $i++) {
            $distinta += self::BITS[hexdec($a[$i]) ^ hexdec($b[$i])];
        }

        return $distinta;
    }

    /**
     * ¿Son casi la misma foto? Sí si las huellas casi coinciden; o si se parecen bastante y además se tomaron con pocos
     * segundos de diferencia (la hora sale del nombre del archivo).
     */
    public static function parecidas(?string $huellaA, ?string $nombreA, ?string $huellaB, ?string $nombreB): bool
    {
        if (! self::esValida($huellaA) || ! self::esValida($huellaB)) {
            return false;
        }

        $distancia = self::distancia($huellaA, $huellaB);

        if ($distancia <= (int) config('survey_auditoria.parametros.huella.distancia_maxima')) {
            return true;
        }

        if ($distancia > (int) config('survey_auditoria.parametros.huella.distancia_maxima_cercanas')) {
            return false;
        }

        $momentoA = self::momentoDelArchivo($nombreA);
        $momentoB = self::momentoDelArchivo($nombreB);

        return $momentoA !== null && $momentoB !== null
            && abs($momentoA->getTimestamp() - $momentoB->getTimestamp()) <= (int) config('survey_auditoria.parametros.huella.segundos_cercanas');
    }

    /** Fecha y hora que lleva el nombre del archivo (por ejemplo, TimePhoto_20261121_100323.jpg), o null si no trae. */
    public static function momentoDelArchivo(?string $nombre): ?CarbonImmutable
    {
        if (! preg_match('/(20\d{2})(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])[-_ ]?([01]\d|2[0-3])([0-5]\d)([0-5]\d)/', (string) $nombre, $m)) {
            return null;
        }

        return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6], config('app.timezone'));
    }

    public static function esValida(?string $huella): bool
    {
        return $huella !== null && preg_match('/^[0-9a-f]{16}$/', $huella) === 1;
    }

    private static function gris(\GdImage $imagen, int $x, int $y): float
    {
        $rgb = imagecolorat($imagen, $x, $y);

        return 0.299 * (($rgb >> 16) & 255) + 0.587 * (($rgb >> 8) & 255) + 0.114 * ($rgb & 255);
    }
}
