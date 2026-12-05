<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreMessageRequest;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Inertia\Inertia;

class MessageController extends Controller
{
    private const ROLE_MEDICO = ['Médico', 'Medico'];

    private const ROLE_ASISTENTE = ['Asistente', 'Recepción', 'Recepcion'];

    private const ROLE_ENFERMERIA = ['Enfermería', 'Enfermeria'];

    private const ROLE_SUPER_ADMIN = ['Super Admin'];

    /**
     * Display a listing of the authenticated user's messages (inbox).
     */
    public function index(Request $request)
    {
        return Inertia::render('Messages/Index');
    }

    /**
     * Return the authenticated user's inbox as JSON for async fetches.
     */
    public function inbox(Request $request)
    {
        $user = Auth::user();
        $tab = $request->input('tab', 'inbox');

        if ($tab === 'sent') {
            $messages = Message::with('receiver:id,name,email')
                ->where('sender_id', $user->id)
                ->latest()
                ->paginate(20);
        } else {
            $messages = Message::with('sender:id,name,email')
                ->where('receiver_id', $user->id)
                ->latest()
                ->paginate(20);
        }

        return response()->json($messages);
    }

    /**
     * Get allowed recipients for the current user.
     */
    public function recipients(Request $request)
    {
        $user = $request->user();

        $recipients = $this->allowedRecipientsQuery($user)
            ->select('id', 'name', 'email', 'current_organization_id', 'assigned_doctor_user_id')
            ->get()
            ->map(function (User $recipient) {
                $roleName = $recipient->roles->pluck('name')->first() ?? 'Usuario';
                $isSupport = $recipient->roles->contains('name', 'Super Admin');

                return [
                    'id' => $recipient->id,
                    'name' => $recipient->name,
                    'email' => $recipient->email,
                    'role' => $isSupport ? 'Soporte' : $roleName,
                    'is_support' => $isSupport,
                    'display_name' => $isSupport
                        ? "Soporte ({$recipient->name})"
                        : "{$recipient->name} ({$roleName})",
                ];
            })
            ->values();

        return response()->json(['data' => $recipients]);
    }

    /**
     * Store a newly created message in storage.
     */
    public function store(StoreMessageRequest $request)
    {
        $user = Auth::user();

        $isAllowedRecipient = $this->allowedRecipientsQuery($user)
            ->whereKey($request->receiver_id)
            ->exists();

        abort_unless($isAllowedRecipient, 403, 'No puedes enviar mensajes a este usuario.');

        $message = Message::create([
            'sender_id' => $user->id,
            'receiver_id' => $request->receiver_id,
            'subject' => $request->subject,
            'body' => $request->body,
        ]);

        if ($request->header('X-Inertia')) {
            return Redirect::back()->with('success', 'Mensaje enviado.');
        }

        return response()->json($message, 201);
    }

    /**
     * Display the specified message.
     */
    public function show(Message $message)
    {
        abort_unless(
            (int) $message->sender_id === (int) Auth::id() || (int) $message->receiver_id === (int) Auth::id(),
            403,
            'No tienes acceso a este mensaje.'
        );

        if ($message->receiver_id == Auth::id() && ! $message->read_at) {
            $message->update(['read_at' => now()]);
        }

        return response()->json($message->load(['sender', 'receiver']));
    }

    /**
     * Get unread count for the notification bell.
     */
    public function unreadCount()
    {
        $count = Message::where('receiver_id', Auth::id())
            ->unread()
            ->count();

        return response()->json(['count' => $count]);
    }

    /**
     * Notification feed for topbar bell.
     */
    public function notifications(Request $request)
    {
        $user = $request->user();

        $messages = Message::query()
            ->with('sender:id,name,email')
            ->where('receiver_id', $user->id)
            ->latest()
            ->limit(10)
            ->get();

        $items = $messages->map(function (Message $message) {
            $senderName = $message->sender?->name ?: 'Sistema';

            return [
                'id' => $message->id,
                'type' => 'message',
                'title' => $message->subject ?: "Nuevo mensaje de {$senderName}",
                'body' => Str::limit($message->body ?? '', 90),
                'created_at' => optional($message->created_at)->toIso8601String(),
                'is_read' => ! is_null($message->read_at),
                'url' => route('v2.messages.index'),
            ];
        })->values();

        $unreadCount = Message::query()
            ->where('receiver_id', $user->id)
            ->unread()
            ->count();

        return response()->json([
            'items' => $items,
            'unread_count' => $unreadCount,
        ]);
    }

    /**
     * Mark all unread messages as read for current user.
     */
    public function markAllRead(Request $request)
    {
        $user = $request->user();

        $updated = Message::query()
            ->where('receiver_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'updated' => $updated,
            'count' => 0,
        ]);
    }

    private function canContactSupport(User $user): bool
    {
        return $user->hasRole(array_merge(self::ROLE_SUPER_ADMIN, ['Administrador', 'admin']))
            || $user->hasPermissionTo('contactar super admin')
            || $user->hasPermissionTo('enviar mensajes');
    }

    private function allowedRecipientsQuery(User $user): Builder
    {
        $orgId = (int) ($user->current_organization_id ?? 0);
        $teamRoles = array_values(array_unique(array_merge(
            self::ROLE_MEDICO,
            self::ROLE_ASISTENTE,
            self::ROLE_ENFERMERIA
        )));
        $conversationPartnerIds = Message::query()
            ->where(function (Builder $conversationScope) use ($user) {
                $conversationScope
                    ->where('sender_id', $user->id)
                    ->orWhere('receiver_id', $user->id);
            })
            ->get(['sender_id', 'receiver_id'])
            ->flatMap(fn (Message $message) => [(int) $message->sender_id, (int) $message->receiver_id])
            ->filter(fn (int $id) => $id > 0 && $id !== (int) $user->id)
            ->unique()
            ->values();

        $query = User::query()
            ->with('roles:id,name')
            ->whereKeyNot($user->id)
            ->where('is_active', true);

        $query->where(function (Builder $allowed) use ($user, $orgId, $teamRoles, $conversationPartnerIds) {
            if ($user->hasRole(array_merge(self::ROLE_SUPER_ADMIN, ['Administrador', 'admin']))) {
                if ($orgId > 0) {
                    $allowed->where('current_organization_id', $orgId);
                } else {
                    $allowed->whereRaw('1 = 0');
                }
            } elseif ($user->hasRole(self::ROLE_MEDICO)) {
                $allowed->where(function (Builder $doctorScope) use ($orgId, $user, $teamRoles) {
                    if ($orgId <= 0) {
                        $doctorScope->whereRaw('1 = 0');

                        return;
                    }

                    $doctorScope
                        ->where(function (Builder $sameOrgDoctors) use ($orgId) {
                            $sameOrgDoctors
                                ->where('current_organization_id', $orgId)
                                ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', self::ROLE_MEDICO));
                        })
                        ->orWhere(function (Builder $sameDoctorTeam) use ($orgId, $user, $teamRoles) {
                            $sameDoctorTeam
                                ->where('current_organization_id', $orgId)
                                ->where('assigned_doctor_user_id', $user->id)
                                ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', $teamRoles));
                        });
                });
            } elseif ($user->hasRole(array_merge(self::ROLE_ASISTENTE, self::ROLE_ENFERMERIA))) {
                $doctorId = (int) ($user->assigned_doctor_user_id ?? 0);

                if ($orgId > 0 && $doctorId > 0) {
                    $allowed
                        ->where('current_organization_id', $orgId)
                        ->where(function (Builder $teamScope) use ($doctorId) {
                            $teamScope
                                ->whereKey($doctorId)
                                ->orWhere('assigned_doctor_user_id', $doctorId);
                        })
                        ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', $teamRoles));
                } else {
                    $allowed->whereRaw('1 = 0');
                }
            } elseif ($orgId > 0) {
                $allowed->where('current_organization_id', $orgId);
            } else {
                $allowed->whereRaw('1 = 0');
            }

            if ($this->canContactSupport($user)) {
                $allowed->orWhereHas('roles', fn (Builder $roles) => $roles->whereIn('name', self::ROLE_SUPER_ADMIN));
            }

            if ($conversationPartnerIds->isNotEmpty()) {
                $allowed->orWhereIn('id', $conversationPartnerIds->all());
            }
        });

        return $query->orderBy('name');
    }
}
