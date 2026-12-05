<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\DTOs\InvitationDTO;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateInvitationAction
{
    public function execute(InvitationDTO $dto): Invitation
    {
        return DB::transaction(function () use ($dto) {
            $temporaryPassword = Invitation::generateTemporaryPassword();

            $invitedUser = $this->createInvitedUser(
                inviterId: $dto->inviterId,
                inviterOrganizationId: $dto->inviterOrganizationId,
                email: $dto->email,
                phone: $dto->phone,
                roleAssigned: $dto->roleAssigned,
                temporaryPassword: $temporaryPassword,
            );

            return Invitation::create([
                'inviter_id' => $dto->inviterId,
                'invited_user_id' => $invitedUser->id,
                'email' => $dto->email,
                'phone' => $dto->phone,
                'message' => $dto->message,
                'role_assigned' => $dto->roleAssigned,
                'temporary_password' => $temporaryPassword,
                'status' => 'pending',
            ])->load(['invitedUser', 'inviter']);
        }, attempts: 3);
    }

    public function createInvitedUser(
        int $inviterId,
        int $inviterOrganizationId,
        string $email,
        ?string $phone,
        string $roleAssigned,
        string $temporaryPassword,
    ): User {
        $user = User::create([
            'name' => $this->deriveNameFromEmail($email),
            'email' => $email,
            'password' => $temporaryPassword,
            'mobile_phone' => $phone,
            'email_verified_at' => now(),
            'is_active' => true,
            'current_organization_id' => $inviterOrganizationId,
        ]);

        $user->forceFill(['is_onboarding_complete' => false])->save();

        if ($inviterOrganizationId) {
            $user->organizations()->syncWithoutDetaching([
                $inviterOrganizationId => ['role' => 'member'],
            ]);
        }

        if (! $user->hasRole($roleAssigned)) {
            $user->assignRole($roleAssigned);
        }

        return $user;
    }

    private function deriveNameFromEmail(string $email): string
    {
        $base = Str::of($email)->before('@')->replace(['.', '_', '-'], ' ')->trim()->title();

        return (string) ($base !== '' ? $base : 'Médico Invitado');
    }
}
