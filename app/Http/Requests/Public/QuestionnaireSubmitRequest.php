<?php

namespace App\Http\Requests\Public;

/**
 * Envío final del cuestionario por el cuidador. Mismas reglas que el borrador
 * (la completitud la revisa el médico al importar a la consulta).
 */
class QuestionnaireSubmitRequest extends QuestionnaireDraftRequest
{
}
