<?php

namespace App\Domain\Clinical\Events;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PatientAccessGranted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Patient $patient,
        public readonly User $doctor,
        public readonly string $role,
        public readonly ?int $grantedByUserId = null,
        public readonly ?string $notes = null,
    ) {}
}
