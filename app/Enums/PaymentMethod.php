<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'Efectivo';
    case BankDeposit = 'Depósito bancario';
    case Transfer = 'Transferencia';
}
