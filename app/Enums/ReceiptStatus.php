<?php

namespace App\Enums;

enum ReceiptStatus: string
{
    case Issued = 'Emitido';
    case Voided = 'Anulado';
}
