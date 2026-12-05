"""
ClinicalAgent — Gemini 2.5 Pro vía Vertex AI con function calling.

Recibe el JSON estructurado por Gemini (extracción) y lo enriquece llamando
herramientas clínicas (IMC, CIE-11, interacciones medicamentosas, etc.).
HIPAA-compliant: usa Vertex AI con BAA Google.
"""
from __future__ import annotations

import json
import time
from typing import Any, Awaitable, Callable

import vertexai
from vertexai.generative_models import (
    Content,
    FunctionDeclaration,
    GenerativeModel,
    GenerationConfig,
    Part,
    Tool,
)

from app.config import get_settings
from app.utils.logging import get_logger

logger = get_logger(__name__)
settings = get_settings()

# Initialize Vertex AI once at module load
vertexai.init(project=settings.gcp_project_id, location=settings.gcp_location)

CLINICAL_MODEL = "gemini-3.5-flash"


def _build_tools() -> list[Tool]:
    """Function declarations for clinical reasoning."""
    return [
        Tool(
            function_declarations=[
                FunctionDeclaration(
                    name="calculate_imc",
                    description=(
                        "Calcula el Índice de Masa Corporal (IMC) y devuelve su clasificación clínica. "
                        "Úsalo SIEMPRE que el dictado mencione peso y altura."
                    ),
                    parameters={
                        "type": "object",
                        "properties": {
                            "weight_kg": {"type": "number", "description": "Peso en kilogramos"},
                            "height_m": {"type": "number", "description": "Altura en metros (ej: 1.62)"},
                        },
                        "required": ["weight_kg", "height_m"],
                    },
                ),
                FunctionDeclaration(
                    name="lookup_cie11",
                    description=(
                        "Busca el código CIE-11 más probable para una descripción de diagnóstico en español. "
                        "Úsalo cuando un diagnóstico no tenga código asignado."
                    ),
                    parameters={
                        "type": "object",
                        "properties": {
                            "description": {"type": "string", "description": "Descripción textual del diagnóstico"},
                        },
                        "required": ["description"],
                    },
                ),
                FunctionDeclaration(
                    name="get_patient_active_medications",
                    description=(
                        "Lista los medicamentos activos del paciente (extraídos del expediente). "
                        "Úsalo ANTES de validar interacciones."
                    ),
                    parameters={
                        "type": "object",
                        "properties": {
                            "patient_id": {"type": "integer", "description": "ID del paciente"},
                        },
                        "required": ["patient_id"],
                    },
                ),
                FunctionDeclaration(
                    name="validate_drug_interactions",
                    description=(
                        "Valida interacciones medicamentosas entre nuevas prescripciones y medicación activa. "
                        "Devuelve alertas con severidad."
                    ),
                    parameters={
                        "type": "object",
                        "properties": {
                            "new_medications": {
                                "type": "array",
                                "items": {"type": "string"},
                                "description": "Nombres de medicamentos nuevos a prescribir",
                            },
                            "current_medications": {
                                "type": "array",
                                "items": {"type": "string"},
                                "description": "Medicamentos activos actuales del paciente",
                            },
                        },
                        "required": ["new_medications", "current_medications"],
                    },
                ),
                FunctionDeclaration(
                    name="check_dose_safety",
                    description=(
                        "Verifica si una dosis de medicamento es segura para edad y peso. "
                        "Devuelve OK o alerta con dosis sugerida."
                    ),
                    parameters={
                        "type": "object",
                        "properties": {
                            "medication": {"type": "string"},
                            "dose": {"type": "string", "description": "Dosis con unidad (ej: 500mg)"},
                            "frequency": {"type": "string", "description": "Frecuencia (ej: cada 8 horas)"},
                            "patient_age": {"type": "integer"},
                            "patient_weight_kg": {"type": "number"},
                        },
                        "required": ["medication", "dose", "frequency", "patient_age"],
                    },
                ),
                FunctionDeclaration(
                    name="detect_contradictions",
                    description=(
                        "Detecta contradicciones entre lo que dice el paciente (subjective) y los hallazgos "
                        "objetivos (objective). Útil para identificar errores de transcripción o inconsistencias."
                    ),
                    parameters={
                        "type": "object",
                        "properties": {
                            "subjective": {"type": "string"},
                            "objective": {"type": "string"},
                            "assessment": {"type": "string"},
                        },
                        "required": ["subjective", "objective"],
                    },
                ),
            ]
        )
    ]


# Tool registry: nombre → handler async
ToolHandler = Callable[..., Awaitable[dict[str, Any]]]


class ClinicalAgent:
    """
    Agente clínico que enriquece el JSON estructurado por Gemini.

    Uso:
        agent = ClinicalAgent(tools=tool_handlers)
        enriched = await agent.enrich(structured_data, patient_context)
    """

    SYSTEM_PROMPT = """Eres un agente clínico experto en medicina mexicana.

Tu trabajo es REVISAR un JSON clínico ya estructurado y ENRIQUECERLO usando las herramientas disponibles.

REGLAS:
1. Si vital_signs tiene weight_kg Y height_m → llama calculate_imc y agrega bmi al objeto vital_signs.
2. Si hay diagnoses sin cie_code → llama lookup_cie11 para cada uno.
3. Si hay prescriptions con medicamentos → llama get_patient_active_medications, luego validate_drug_interactions.
4. Si hay alguna prescription → llama check_dose_safety para validar.
5. Llama detect_contradictions con soap_note.subjective, .objective, .assessment.
6. Para cada alerta detectada (interacción, contradicción, dosis insegura), agrégala al array "alerts" del JSON con severidad apropiada.

CRÍTICO:
- NO inventes datos. Solo enriquece lo que ya está en el JSON.
- Las alertas son en español MX clínico, breves y claras.
- Mantén TODO el contenido original del JSON. Solo AGREGA: bmi en vital_signs, cie_code en diagnoses, items en alerts.
- Cuando termines de llamar herramientas, devuelve el JSON COMPLETO actualizado en una sola respuesta de texto, SIN markdown ni explicaciones adicionales."""

    def __init__(self, tool_handlers: dict[str, ToolHandler]) -> None:
        self.tool_handlers = tool_handlers
        self.tools = _build_tools()
        self.model = GenerativeModel(
            CLINICAL_MODEL,
            tools=self.tools,
            system_instruction=self.SYSTEM_PROMPT,
            generation_config=GenerationConfig(temperature=0.1, max_output_tokens=8192),
        )

    async def enrich(
        self,
        structured_data: dict[str, Any],
        patient_context: dict[str, Any],
        max_iterations: int = 10,
    ) -> dict[str, Any]:
        """Run agentic loop to enrich the structured data."""
        start = time.time()
        patient_id = patient_context.get("demographics", {}).get("id")
        patient_age = patient_context.get("demographics", {}).get("age")
        patient_weight = (structured_data.get("vital_signs") or {}).get("weight_kg")

        initial_prompt = (
            f"PACIENTE_ID: {patient_id}\n"
            f"PACIENTE_EDAD: {patient_age} años\n"
            f"PACIENTE_PESO_KG: {patient_weight}\n\n"
            f"JSON CLÍNICO A ENRIQUECER:\n```json\n{json.dumps(structured_data, ensure_ascii=False, indent=2)}\n```\n\n"
            "Ejecuta las herramientas necesarias según las reglas. Cuando termines, devuelve el JSON enriquecido completo."
        )

        history: list[Content] = [Content(role="user", parts=[Part.from_text(initial_prompt)])]

        for iteration in range(max_iterations):
            response = self.model.generate_content(history)
            candidate = response.candidates[0] if response.candidates else None
            if not candidate:
                logger.warning("clinical_agent_no_candidate", iteration=iteration)
                break

            history.append(candidate.content)

            function_calls = list(candidate.function_calls) if hasattr(candidate, "function_calls") else []

            if not function_calls:
                # Agente devolvió texto final
                try:
                    final_text = candidate.content.parts[0].text
                except (AttributeError, IndexError):
                    final_text = ""
                logger.info(
                    "clinical_agent_done",
                    iterations=iteration,
                    latency_ms=int((time.time() - start) * 1000),
                )
                return self._parse_enriched_json(final_text, fallback=structured_data)

            # Ejecutar tool calls en paralelo (FastAPI loop) — pero secuencial es más seguro aquí
            tool_responses: list[Part] = []
            for fc in function_calls:
                tool_name = fc.name
                tool_args = dict(fc.args)
                logger.info("clinical_agent_tool_call", tool=tool_name, args=tool_args)
                try:
                    handler = self.tool_handlers.get(tool_name)
                    if not handler:
                        result = {"error": f"Tool '{tool_name}' no implementado"}
                    else:
                        result = await handler(**tool_args)
                except Exception as e:  # noqa: BLE001
                    logger.exception("clinical_agent_tool_error", tool=tool_name)
                    result = {"error": str(e)}
                tool_responses.append(
                    Part.from_function_response(name=tool_name, response={"content": result})
                )

            history.append(Content(role="user", parts=tool_responses))

        # Si llegamos al límite de iteraciones, devolvemos sin cambios
        logger.warning("clinical_agent_max_iterations", max=max_iterations)
        return structured_data

    def _parse_enriched_json(self, text: str, fallback: dict[str, Any]) -> dict[str, Any]:
        """Parse the agent's final JSON response, fall back to original on failure."""
        if not text:
            return fallback
        # Strip code fences if present
        cleaned = text.strip()
        if cleaned.startswith("```"):
            cleaned = cleaned.split("```", 2)[1]
            if cleaned.startswith("json"):
                cleaned = cleaned[4:]
            cleaned = cleaned.strip()
        try:
            return json.loads(cleaned)
        except json.JSONDecodeError as e:
            logger.warning("clinical_agent_parse_failed", error=str(e), raw=text[:300])
            return fallback
