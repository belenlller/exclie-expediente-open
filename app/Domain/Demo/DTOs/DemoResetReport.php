<?php

declare(strict_types=1);

namespace App\Domain\Demo\DTOs;

final readonly class DemoResetReport
{
    public function __construct(
        public bool $dryRun,
        public int $wipedAppointments,
        public int $wipedConsultations,
        public int $wipedPatients,
        public int $seededHistoricPatients,
        public int $seededNewPatients,
        public int $seededConsultations,
        public int $seededAppointments,
        public float $walletBalance,
        public string $finishedAt,
    ) {}

    /** @return array<string, int|float|string|bool> */
    public function toArray(): array
    {
        return [
            'dry_run' => $this->dryRun,
            'wiped_appointments' => $this->wipedAppointments,
            'wiped_consultations' => $this->wipedConsultations,
            'wiped_patients' => $this->wipedPatients,
            'seeded_historic_patients' => $this->seededHistoricPatients,
            'seeded_new_patients' => $this->seededNewPatients,
            'seeded_consultations' => $this->seededConsultations,
            'seeded_appointments' => $this->seededAppointments,
            'wallet_balance' => $this->walletBalance,
            'finished_at' => $this->finishedAt,
        ];
    }
}
