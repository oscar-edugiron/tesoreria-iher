<?php

namespace App\Enums;

enum ProposalStatus: string
{
    case Proposed = 'Propuesta';
    case Confirmed = 'Confirmada';
    case Discarded = 'Descartada';
}
