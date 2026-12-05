<?php

namespace App\Domain\Clinical\Events;

use App\Models\DermatomeAssessment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DermatomeAssessmentCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly DermatomeAssessment $assessment,
    ) {}
}
