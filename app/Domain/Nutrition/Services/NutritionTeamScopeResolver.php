<?php

namespace App\Domain\Nutrition\Services;

use App\Models\DoctorTeamMember;
use App\Models\User;

class NutritionTeamScopeResolver
{
    /**
     * Returns the list of user_ids whose nutrition resources (Food, Recipe, Plan,
     * Template) are visible to $user in $orgId. Includes:
     *  - The user himself.
     *  - Active members of teams where $user is principal.
     *  - Active principals of teams where $user is member.
     *  - Active siblings (other members of teams where $user is member).
     *
     * A user can belong to multiple teams simultaneously; the scope is the UNION.
     */
    public function resolveUserIds(User $user, int $orgId): array
    {
        $userId = (int) $user->id;

        $membersAsPrincipal = DoctorTeamMember::query()
            ->where('organization_id', $orgId)
            ->where('principal_user_id', $userId)
            ->whereNull('removed_at')
            ->where('status', 'active')
            ->pluck('member_user_id')
            ->all();

        $principalsAsMember = DoctorTeamMember::query()
            ->where('organization_id', $orgId)
            ->where('member_user_id', $userId)
            ->whereNull('removed_at')
            ->where('status', 'active')
            ->pluck('principal_user_id')
            ->all();

        $siblingsAsMember = [];
        if (! empty($principalsAsMember)) {
            $siblingsAsMember = DoctorTeamMember::query()
                ->where('organization_id', $orgId)
                ->whereIn('principal_user_id', $principalsAsMember)
                ->where('member_user_id', '!=', $userId)
                ->whereNull('removed_at')
                ->where('status', 'active')
                ->pluck('member_user_id')
                ->all();
        }

        return array_values(array_unique(array_map('intval', array_merge(
            [$userId],
            $membersAsPrincipal,
            $principalsAsMember,
            $siblingsAsMember,
        ))));
    }
}
