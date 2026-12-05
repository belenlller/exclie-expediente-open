<?php

namespace App\Domain\Signing\Services;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Partes comunes del snapshot de cualquier documento firmado: encabezado, emisor (RAM arts. 64-65) y paciente. */
final class SnapshotParts
{
    /** @param array{uuid:string,series:string,folio:int,issued_at:Carbon,certificate_serial:string} $ids */
    public static function header(string $type, array $ids): array
    {
        return [
            'v' => 1,
            'type' => $type,
            'uuid' => $ids['uuid'],
            'series' => $ids['series'],
            'folio' => $ids['folio'],
            'issued_at_utc' => $ids['issued_at']->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    public static function issuer(User $doctor, ?Organization $org, string $certificateSerial): array
    {
        return array_filter([
            'nombre' => (string) $doctor->name,
            'rfc' => strtoupper((string) $doctor->rfc),
            'cedula' => (string) $doctor->professional_license,
            'especialidad' => (string) $doctor->specialty,
            'cedula_especialidad' => (string) $doctor->specialty_license,
            'institucion' => (string) $doctor->institution,
            'domicilio' => (string) $doctor->consultory_address,
            'telefono' => (string) $doctor->consultory_phone,
            'clues' => (string) ($org?->clues ?? ''),
            'certificado' => $certificateSerial,
        ], fn ($v) => $v !== '');
    }

    public static function patient(Patient $patient): array
    {
        return array_filter([
            'nombre' => trim("{$patient->first_name} {$patient->paternal_last_name} {$patient->maternal_last_name}"),
            'fecha_nacimiento' => $patient->birth_date?->format('Y-m-d'),
            'edad' => $patient->birth_date?->age,
            'sexo' => $patient->sex,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Texto plano firmable a partir de HTML del editor (las órdenes se capturan con formato). */
    public static function plain(?string $html): string
    {
        $text = preg_replace('/<(br|\/p|\/li|\/div|\/h[1-6])\s*\/?>/i', "\n", (string) $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text))));
    }

    /** Quita llaves vacías (null / ''), pero conserva listas y ceros. */
    public static function compact(array $data): array
    {
        return array_filter($data, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
