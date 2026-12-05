<?php

namespace App\Console\Commands;

use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Console\Command;

class UpdatePatientDatesCommand extends Command
{
    protected $signature = 'patients:update-dates';

    protected $description = 'Update patient registration dates to be distributed over the last 3 months';

    public function handle()
    {
        $patients = Patient::all();
        $count = $patients->count();

        if ($count === 0) {
            $this->info('No patients found in database.');

            return 0;
        }

        $now = Carbon::now();

        foreach ($patients as $patient) {
            // Random date within last 90 days (3 months)
            $daysToSubtract = rand(0, 90);
            $randomDate = $now->copy()->subDays($daysToSubtract);

            $patient->created_at = $randomDate;
            $patient->updated_at = $randomDate;
            $patient->save();
        }

        $this->info("Successfully updated {$count} patients with dates ranging from 3 months ago to today.");

        return 0;
    }
}
