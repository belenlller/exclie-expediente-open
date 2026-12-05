<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Actions\CreateInvitationAction;
use App\Domain\Identity\DTOs\InvitationDTO;
use App\Http\Requests\StoreInvitationRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class InvitationController extends Controller
{
    /**
     * Display the invitations management page.
     */
    public function index()
    {
        $user = Auth::user();

        if (! $user->hasRole(['Médico', 'Super Admin'])) {
            abort(403, 'No tienes permiso para enviar invitaciones.');
        }

        $invitations = Invitation::with(['invitedUser', 'inviter'])
            ->byInviter($user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $invitations->setCollection(
            $invitations->getCollection()->map(fn (Invitation $invitation) => $this->serializeInvitation($invitation))
        );

        $stats = [
            'total' => Invitation::byInviter($user->id)->count(),
            'pending' => Invitation::byInviter($user->id)->pending()->count(),
            'accepted' => Invitation::byInviter($user->id)->where('status', 'accepted')->count(),
            'expired' => Invitation::byInviter($user->id)->expired()->count(),
        ];

        return Inertia::render('Invitations/Index', [
            'invitations' => $invitations,
            'stats' => $stats,
            'defaultMessageTemplate' => Invitation::defaultInvitationMessageTemplate($user->name),
        ]);
    }

    /**
     * Create a new invitation.
     */
    public function store(StoreInvitationRequest $request): RedirectResponse
    {
        $dto = InvitationDTO::fromRequest($request);
        $invitation = app(CreateInvitationAction::class)->execute($dto);

        return back()->with('success', 'Invitación creada exitosamente. Usuario y contraseña temporal generados.')
            ->with('invitation', $this->serializeInvitation($invitation));
    }

    /**
     * Display the registration page for invited users.
     */
    public function showRegistration(string $token)
    {
        $invitation = Invitation::where('token', $token)->first();

        if (! $invitation) {
            return Inertia::render('Invitations/Invalid', [
                'message' => 'El enlace de invitación no es válido.',
            ]);
        }

        if ($invitation->isExpired()) {
            $invitation->markAsExpired();

            return Inertia::render('Invitations/Invalid', [
                'message' => 'Esta invitación ha expirado. Por favor, solicita una nueva invitación.',
            ]);
        }

        if ($invitation->isAccepted()) {
            return Inertia::render('Invitations/Invalid', [
                'message' => 'Esta invitación ya fue utilizada. Puedes iniciar sesión con tus credenciales.',
            ]);
        }

        return Inertia::render('Invitations/Register', [
            'invitation' => $invitation->load('inviter'),
            'token' => $token,
            'prefilled_email' => $invitation->email,
            'prefilled_phone' => $invitation->phone,
        ]);
    }

    /**
     * Process the registration of an invited user.
     */
    public function processRegistration(Request $request, string $token)
    {
        $invitation = Invitation::with('invitedUser', 'inviter')->where('token', $token)->first();

        if (! $invitation || ! $invitation->isPending()) {
            return back()->with('error', 'La invitación no es válida o ha expirado.');
        }

        $isPrecreatedUser = (bool) $invitation->invitedUser;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => $isPrecreatedUser
                ? 'required|email'
                : 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'professional_license' => 'nullable|string|max:50',
            'specialty' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:20',
        ]);

        if ($invitation->email && strtolower($invitation->email) !== strtolower($validated['email'])) {
            return back()->with('error', 'El correo electrónico debe coincidir con el de la invitación.');
        }

        if ($isPrecreatedUser) {
            $user = $invitation->invitedUser;

            if (strtolower((string) $user->email) !== strtolower($validated['email'])) {
                return back()->with('error', 'El usuario asociado a esta invitación no coincide con el correo proporcionado.');
            }

            $user->forceFill([
                'name' => $validated['name'],
                'password' => Hash::make($validated['password']),
                'professional_license' => $validated['professional_license'] ?? $user->professional_license,
                'specialty' => $validated['specialty'] ?? $user->specialty,
                'mobile_phone' => $validated['phone'] ?? $invitation->phone,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'is_active' => true,
                'current_organization_id' => $user->current_organization_id ?? $invitation->inviter?->current_organization_id,
                'is_onboarding_complete' => false,
            ])->save();
        } else {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'professional_license' => $validated['professional_license'] ?? null,
                'specialty' => $validated['specialty'] ?? null,
                'mobile_phone' => $validated['phone'] ?? $invitation->phone,
                'email_verified_at' => now(),
                'is_active' => true,
                'current_organization_id' => $invitation->inviter?->current_organization_id,
            ]);

            $user->forceFill([
                'is_onboarding_complete' => false,
            ])->save();

            if ($invitation->inviter?->current_organization_id) {
                $user->organizations()->syncWithoutDetaching([
                    $invitation->inviter->current_organization_id => ['role' => 'member'],
                ]);
            }
        }

        if (! $user->hasRole($invitation->role_assigned)) {
            $user->assignRole($invitation->role_assigned);
        }

        $invitation->markAsAccepted($user->id);

        Auth::login($user);

        return redirect()->route('onboarding.index')
            ->with('success', '¡Bienvenido a Exclie! Completa tu perfil para comenzar.');
    }

    /**
     * Cancel an invitation.
     */
    public function cancel(Invitation $invitation)
    {
        $user = Auth::user();

        if ($invitation->inviter_id !== $user->id && ! $user->hasRole('Super Admin')) {
            abort(403, 'No puedes cancelar esta invitación.');
        }

        if ($invitation->isAccepted()) {
            return back()->with('error', 'No puedes cancelar una invitación que ya fue aceptada.');
        }

        $invitation->update(['status' => 'cancelled']);

        if ($invitation->invitedUser) {
            $invitation->invitedUser->forceFill([
                'is_active' => false,
            ])->save();
        }

        return back()->with('success', 'Invitación cancelada exitosamente.');
    }

    /**
     * Resend an invitation.
     */
    public function resend(Invitation $invitation)
    {
        $user = Auth::user();

        if ($invitation->inviter_id !== $user->id && ! $user->hasRole('Super Admin')) {
            abort(403, 'No puedes reenviar esta invitación.');
        }

        if ($invitation->isAccepted()) {
            return back()->with('error', 'No puedes reenviar una invitación que ya fue aceptada.');
        }

        $temporaryPassword = Invitation::generateTemporaryPassword();

        $invitedUser = $invitation->invitedUser;
        if (! $invitedUser && $invitation->email) {
            $invitedUser = app(CreateInvitationAction::class)->createInvitedUser(
                inviterId: $user->id,
                inviterOrganizationId: (int) $user->current_organization_id,
                email: $invitation->email,
                phone: $invitation->phone,
                roleAssigned: 'Médico',
                temporaryPassword: $temporaryPassword,
            );
        } elseif ($invitedUser) {
            $this->refreshInvitedUserCredentials($invitedUser, $invitation, $temporaryPassword);
        }

        $invitation->update([
            'token' => Invitation::generateToken(),
            'expires_at' => now()->addDays(7),
            'status' => 'pending',
            'temporary_password' => $temporaryPassword,
            'role_assigned' => 'Médico',
            'invited_user_id' => $invitedUser?->id,
        ]);

        return back()->with('success', 'Invitación renovada exitosamente. Se regeneró contraseña temporal.')
            ->with('invitation', $this->serializeInvitation($invitation->fresh(['invitedUser', 'inviter'])));
    }

    /**
     * Get WhatsApp share URL for an invitation.
     */
    public function getWhatsAppUrl(Invitation $invitation)
    {
        $user = Auth::user();

        if ($invitation->inviter_id !== $user->id && ! $user->hasRole('Super Admin')) {
            abort(403);
        }

        return response()->json($this->serializeInvitation($invitation->load(['invitedUser', 'inviter'])));
    }

    /**
     * Clean up expired invitations (can be called via scheduled task).
     */
    public static function cleanupExpired(): int
    {
        $count = Invitation::where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        return $count;
    }

    private function refreshInvitedUserCredentials(User $invitedUser, Invitation $invitation, string $temporaryPassword): void
    {
        $invitedUser->forceFill([
            'password' => $temporaryPassword,
            'is_active' => true,
            'email_verified_at' => $invitedUser->email_verified_at ?? now(),
            'mobile_phone' => $invitation->phone ?: $invitedUser->mobile_phone,
            'is_onboarding_complete' => false,
        ])->save();

        if (! $invitedUser->hasRole('Médico')) {
            $invitedUser->assignRole('Médico');
        }

        $orgId = $invitation->inviter?->current_organization_id;
        if ($orgId) {
            if (! $invitedUser->current_organization_id) {
                $invitedUser->current_organization_id = $orgId;
                $invitedUser->save();
            }

            $invitedUser->organizations()->syncWithoutDetaching([
                $orgId => ['role' => 'member'],
            ]);
        }
    }

    private function serializeInvitation(Invitation $invitation): array
    {
        return [
            'id' => $invitation->id,
            'token' => $invitation->token,
            'email' => $invitation->email,
            'phone' => $invitation->phone,
            'status' => $invitation->status,
            'accepted_at' => $invitation->accepted_at,
            'expires_at' => $invitation->expires_at,
            'role_assigned' => $invitation->role_assigned,
            'message' => $invitation->message,
            'share_message' => $invitation->getShareMessage(),
            'temporary_password' => $invitation->safeTemporaryPassword(),
            'registration_url' => $invitation->getRegistrationUrl(),
            'login_url' => $invitation->getLoginUrl(),
            'whatsapp_url' => $invitation->getWhatsAppUrl(),
            'whatsapp_url_with_phone' => $invitation->phone ? $invitation->getWhatsAppUrlForPhone($invitation->phone) : null,
        ];
    }
}
