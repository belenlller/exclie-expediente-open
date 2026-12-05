<?php

namespace App\Http\Requests\Clinical;

/**
 * Hereda reglas, mensajes y el chequeo de CURP duplicado (after) de
 * PatientStoreRequest; el after() ignora al propio paciente vía route('patient').
 */
class PatientUpdateRequest extends PatientStoreRequest
{
}
