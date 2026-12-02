<?php

namespace App\Http\Requests;

use App\Models\EnrollmentProposal;

/**
 * Corrección de una propuesta en estado «Propuesta».
 */
class UpdateEnrollmentProposalRequest extends EnrollmentProposalRequest
{
    protected function currentProposal(): ?EnrollmentProposal
    {
        /** @var EnrollmentProposal */
        return $this->route('proposal');
    }
}
