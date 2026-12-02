<?php

namespace App\Enums;

enum ProposalDecision: string
{
    case Enroll = 'Matricular';
    case DoesNotContinue = 'No continúa';
}
