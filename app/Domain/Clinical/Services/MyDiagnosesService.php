<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\MedicalCatalog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Mis diagnósticos": los del catálogo (CIE o personales) que el médico ya usó en sus consultas,
 * del más usado al menos usado. El buscador general pone los personales al final (auditoría
 * 2026-10-02); una médica usuaria pedía elegir el secundario "de mis diagnósticos, no de los del
 * CIE-10" (2026-10-20). Estos ya traen su código, así que no reabren el hueco de la auditoría.
 */
final class MyDiagnosesService
{
    public function for(User $user, ?string $query = null, int $limit = 12): Collection
    {
        $used = DB::table('consultation_diagnoses as d')
            ->join('consultations as c', 'c.id', '=', 'd.consultation_id')
            ->where('c.created_by_user_id', $user->id)
            ->whereNull('c.deleted_at')
            ->whereNull('d.deleted_at')
            ->whereNotNull('d.medical_catalog_id')
            ->groupBy('d.medical_catalog_id')
            ->selectRaw('d.medical_catalog_id, COUNT(*) AS uses');

        $q = trim((string) $query);

        return MedicalCatalog::query()
            ->joinSub($used, 'u', 'u.medical_catalog_id', '=', 'medical_catalogs.id')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('medical_catalogs.description', 'like', '%'.$q.'%')
                ->orWhere('medical_catalogs.code', 'like', $q.'%')))
            ->orderByDesc('u.uses')
            ->orderBy('medical_catalogs.description')
            ->limit($limit)
            ->get(['medical_catalogs.id', 'medical_catalogs.code', 'medical_catalogs.description', 'medical_catalogs.type',
                'medical_catalogs.mapped_cie10_code', 'medical_catalogs.mapped_cie11_code', 'u.uses']);
    }
}
