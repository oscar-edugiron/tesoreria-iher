<?php

namespace App\Enums;

enum DocumentRequestStatus: string
{
    case PendingVerification = 'Pendiente de verificación';
    case Verified = 'Verificada';
    case Rejected = 'Rechazada';
    case Delivered = 'Entregada';

    /**
     * Clase de insignia del CSS para mostrar el estado.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::PendingVerification => 'insignia-amarilla',
            self::Verified => 'insignia-verde',
            self::Rejected => 'insignia-roja',
            self::Delivered => 'insignia-gris',
        };
    }
}
