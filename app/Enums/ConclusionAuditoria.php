<?php

namespace App\Enums;

/**
 * Conclusión que quien revisa registra sobre un registro de Survey123. Las etiquetas son las mismas de la lista
 * desplegable de la columna «Conclusión» del Excel.
 */
enum ConclusionAuditoria: string
{
    case Aprobada = 'aprobada';
    case AprobadaConCorrecciones = 'aprobada_con_correcciones';
    case AprobadaTrasCorreccion = 'aprobada_tras_correccion';
    case NoAprobada = 'no_aprobada';

    public function label(): string
    {
        return match ($this) {
            self::Aprobada => 'Se aprueba',
            self::AprobadaConCorrecciones => 'Se aprueba solicitando correcciones',
            self::AprobadaTrasCorreccion => 'Se aprueba tras la corrección',
            self::NoAprobada => 'No se aprueba',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Aprobada, self::AprobadaTrasCorreccion => 'success',
            self::AprobadaConCorrecciones => 'warning',
            self::NoAprobada => 'danger',
        };
    }

    /** @return array<string, string> valor => etiqueta */
    public static function opciones(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c): array => [$c->value => $c->label()])->all();
    }
}
