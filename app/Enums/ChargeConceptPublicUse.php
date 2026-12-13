<?php

namespace App\Enums;

/**
 * Dónde se cobra un concepto con precio de venta al público.
 */
enum ChargeConceptPublicUse: string
{
    case Sale = 'Venta al público';
    case DocumentRequest = 'Certificaciones';
}
