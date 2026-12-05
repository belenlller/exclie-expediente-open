<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => 'admin@local.test'],
            [
                'name' => 'Admin',
                'password' => Hash::make('password'),
                'is_active' => true,
                'is_admin' => true,
            ]
        );

        $org = Organization::firstOrCreate(
            ['slug' => 'default'],
            ['name' => 'Default Organization', 'status' => 'active']
        );

        $org->users()->syncWithoutDetaching([
            $user->id => ['role' => 'owner'],
        ]);

        if (! $user->current_organization_id) {
            $user->forceFill(['current_organization_id' => $org->id])->save();
        }
    }
}
