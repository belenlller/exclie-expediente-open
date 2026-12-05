<?php

namespace App\Domain\Identity\DTOs;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final readonly class InvitationDTO
{
    public function __construct(
        public int $inviterId,
        public int $inviterOrganizationId,
        public string $inviterName,
        public string $email,
        public ?string $phone,
        public string $message,
        public string $roleAssigned,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $v = $request->validated();
        /** @var User $user */
        $user = $request->user();

        $roleAssigned = 'Médico';

        $customMessage = trim((string) ($v['message'] ?? ''));
        $message = $customMessage !== ''
            ? $customMessage
            : Invitation::defaultInvitationMessageTemplate($user->name);

        return new self(
            inviterId: $user->id,
            inviterOrganizationId: (int) $user->current_organization_id,
            inviterName: $user->name,
            email: $v['email'],
            phone: $v['phone'] ?? null,
            message: $message,
            roleAssigned: $roleAssigned,
        );
    }
}
