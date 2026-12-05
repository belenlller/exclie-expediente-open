<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\CreateArcoRequestDTO;
use App\Domain\Privacy\Services\BusinessDays;
use App\Models\ArcoRequest;
use App\Models\ArcoRequestEvent;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\ArcoRequestReceivedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Recibe una solicitud ARCO: folio, plazo de respuesta (20 días hábiles) y aviso al médico titular (responsable del
 * tratamiento) y a Super Admin (Exclie, encargado), que vigila los plazos.
 */
final class CreateArcoRequestAction
{
    public function execute(User $requester, Patient $patient, CreateArcoRequestDTO $dto): ArcoRequest
    {
        $responsibleId = $patient->ownerDoctors()->orderBy('doctor_patient.id')->value('users.id');

        $request = DB::transaction(function () use ($requester, $patient, $dto, $responsibleId) {
            $now = now();
            $arco = ArcoRequest::create([
                'organization_id' => $patient->organization_id,
                'patient_id' => $patient->id,
                'requester_user_id' => $requester->id,
                'responsible_user_id' => $responsibleId,
                'right' => $dto->right,
                'description' => $dto->description,
                'meta' => $dto->targetDoctorUserId ? ['revoke_access_user_id' => $dto->targetDoctorUserId] : null,
                'status' => ArcoRequest::STATUS_RECEIVED,
                'received_at' => $now,
                'response_due_on' => BusinessDays::add($now, (int) config('privacy.arco.response_days'))->toDateString(),
            ]);
            $arco->update(['folio' => sprintf('ARCO-%s-%06d', $now->format('Y'), $arco->id)]);
            ArcoRequestEvent::create(['arco_request_id' => $arco->id, 'user_id' => $requester->id, 'event' => 'received', 'ip' => $dto->ip]);

            DB::afterCommit(function () use ($arco) {
                $recipients = User::whereHas('roles', fn ($q) => $q->where('name', 'Super Admin'))->get();
                if ($arco->responsible) {
                    $recipients->push($arco->responsible);
                }
                Notification::send($recipients->unique('id'), new ArcoRequestReceivedNotification($arco));
            });

            return $arco;
        }, attempts: 3);

        return $request->fresh();
    }
}
