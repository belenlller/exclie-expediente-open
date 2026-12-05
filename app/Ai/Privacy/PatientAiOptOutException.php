<?php

declare(strict_types=1);

namespace App\Ai\Privacy;

use RuntimeException;

/**
 * El paciente se opuso al uso de IA: el mensaje es apto para mostrarse tal cual.
 */
class PatientAiOptOutException extends RuntimeException {}
