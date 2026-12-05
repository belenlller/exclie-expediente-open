<?php

namespace App\Domain\Clinical\Actions\Dermatomes;

use App\Domain\Clinical\Events\DermatomeAssessmentSigned;
use App\Models\ConsultationImage;
use App\Models\DermatomeAssessment;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class SignDermatomeAssessmentAction
{
    /**
     * Firma el assessment, opcionalmente subiendo un PNG aplanado a GCS y
     * creando una entrada en `consultation_images` cross-linked.
     *
     * @param  DermatomeAssessment  $assessment
     * @param  User                 $signingUser
     * @param  string|null          $snapshotPng      PNG binario ya compuesto
     * @param  array<string,mixed>  $meta             ['width','height','pencil_layers']
     */
    public function execute(
        DermatomeAssessment $assessment,
        User $signingUser,
        ?string $snapshotPng = null,
        array $meta = []
    ): DermatomeAssessment {
        if ($assessment->immutable) {
            throw new DomainException('Assessment ya está firmado.');
        }

        return DB::transaction(function () use ($assessment, $signingUser, $snapshotPng, $meta) {
            $snapshotPath = null;
            $consultationImageId = null;

            if ($snapshotPng) {
                [$snapshotPath, $consultationImageId] = $this->persistSnapshot($assessment, $snapshotPng);
            }

            $assessment->update([
                'snapshot_url' => $snapshotPath ?? $assessment->snapshot_url,
                'snapshot_width' => $meta['width'] ?? $assessment->snapshot_width,
                'snapshot_height' => $meta['height'] ?? $assessment->snapshot_height,
                'consultation_image_id' => $consultationImageId ?? $assessment->consultation_image_id,
                'immutable' => true,
                'signed_at' => now(),
                'signed_by' => $signingUser->id,
            ]);

            DB::afterCommit(fn () => DermatomeAssessmentSigned::dispatch($assessment));

            return $assessment->refresh();
        }, attempts: 3);
    }

    /**
     * Decodifica el data URL, guarda el PNG y —solo si la evaluación está
     * anclada a una consulta— crea la entrada en su multimedia.
     *
     * @return array{0:string,1:int|null}  [snapshotPath, consultationImageId]
     */
    private function persistSnapshot(DermatomeAssessment $assessment, string $binary): array
    {
        // Llega el PNG ya en binario desde DermatomeSnapshotRenderer; antes venía
        // como data-URL desde el navegador.
        if (strlen($binary) < 100) {
            throw new DomainException('Snapshot PNG vacío o inválido.');
        }

        $disk = $this->resolveDisk();

        // La evaluación vive en el PACIENTE; la consulta es opcional. Antes la
        // ruta usaba consultation_id y quedaba como "dermatomes//…" cuando no
        // había consulta. Ahora se agrupa por paciente, que siempre existe.
        $filename = sprintf(
            'dermatomes/patients/%d/%s_%s.png',
            $assessment->patient_id,
            now()->format('Ymd_His'),
            Str::random(8),
        );

        // El snapshot se muestra en el expediente vía /storage/…: guardarlo como
        // "private" hacía que la imagen saliera rota tras firmar.
        Storage::disk($disk)->put($filename, $binary, ['visibility' => 'public']);

        // Solo se refleja en la multimedia de la consulta si la evaluación
        // efectivamente está anclada a una; si no, vive colgada del paciente.
        $imageId = null;
        if ($assessment->consultation_id) {
            $imageId = ConsultationImage::create([
                'consultation_id' => $assessment->consultation_id,
                'path' => $filename,
                'notes' => sprintf('Dermatoma — %s (%s)', $assessment->event_label, $assessment->figure ?? 'unknown'),
            ])->id;
        }

        return [$filename, $imageId];
    }

    /**
     * GCS si está realmente configurado, si no el disco público local.
     *
     * Se comprueba el BUCKET, no solo que exista la clave de config: la entrada
     * `disks.gcs` está siempre presente, así que mirar solo eso elegía gcs en
     * local y en tests, donde no hay credenciales. Mismo criterio que
     * StoreBiosignalAction y UploadDicomAction.
     */
    private function resolveDisk(): string
    {
        try {
            return config('filesystems.disks.gcs.bucket') ? 'gcs' : 'public';
        } catch (\Throwable) {
            return 'public';
        }
    }
}
