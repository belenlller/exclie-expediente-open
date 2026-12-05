"""Radiology AI Assistant service."""
import json
import re
from typing import Any

from app.core.ai_providers.factory import get_ai_router
from app.core.storage.gcs_storage import GCSStorageService
from app.prompts.radiology_system import build_radiology_system_prompt
from app.services.exclie_api_client import ExclieAPIClient
from app.utils.logging import get_logger

logger = get_logger(__name__)


class RadiologyAssistantService:
    """AI Radiology Assistant - works for all medical specialties."""

    def __init__(self, user_id: int) -> None:
        self.user_id = user_id
        self.storage = GCSStorageService()
        self.ai_router = get_ai_router()
        self.api_client = ExclieAPIClient(user_id=user_id)

    async def analyze_study(
        self,
        study_id: int,
        image_data: bytes,
        image_mime: str,
        patient_id: int,
        modality: str,
        body_part: str,
        doctor_specialty: str,
        clinical_context: str | None = None,
        previous_studies: list[dict] | None = None,
    ) -> dict[str, Any]:
        """Analyze a radiology study and produce a preliminary report."""
        logger.info(
            "radiology_analysis_started", study_id=study_id, modality=modality
        )

        patient_context = await self.api_client.get_patient_context(patient_id)

        system_prompt = build_radiology_system_prompt(
            patient_context=patient_context,
            doctor_specialty=doctor_specialty,
            modality=modality,
            body_part=body_part,
            previous_studies=previous_studies or [],
        )

        user_prompt = f"""Analiza este estudio de {modality} de {body_part}.

CONTEXTO CLÍNICO: {clinical_context or "No proporcionado"}

Genera un reporte radiológico preliminar profesional en formato JSON:
{{
  "technique": "Descripción técnica del estudio",
  "comparison": "Comparación con estudios previos si aplica, o 'No disponible'",
  "findings": {{
    "main_findings": ["..."],
    "by_system": {{
      "system_name": "hallazgos..."
    }}
  }},
  "impression": [
    {{"diagnosis": "...", "confidence": "high|medium|low", "rationale": "..."}}
  ],
  "differential_diagnoses": ["..."],
  "recommendations": [
    {{"action": "...", "priority": "urgent|routine"}}
  ],
  "triage": {{
    "level": "urgent|review|normal",
    "reason": "..."
  }},
  "longitudinal_changes": "Cambios respecto a previos, o null",
  "specialty_focus": "Lo que es relevante para {doctor_specialty}",
  "disclaimer": "Reporte preliminar generado por IA. No sustituye la interpretación del médico radiólogo. El médico tratante mantiene la responsabilidad clínica."
}}
"""

        ai_response = await self.ai_router.analyze_image(
            image_data=image_data,
            image_mime=image_mime,
            prompt=user_prompt,
            system_prompt=system_prompt,
        )

        try:
            report = json.loads(ai_response.content)
        except json.JSONDecodeError:
            match = re.search(
                r"```json\s*(\{.+?\})\s*```", ai_response.content, re.DOTALL
            )
            if match:
                report = json.loads(match.group(1))
            else:
                logger.error(
                    "radiology_parse_error", raw=ai_response.content[:500]
                )
                raise

        save_payload = {
            "study_id": study_id,
            "report": report,
            "ai_metadata": {
                "provider": ai_response.provider,
                "model": ai_response.model,
                "tokens_used": ai_response.tokens_used,
                "latency_ms": ai_response.latency_ms,
            },
        }

        save_result = await self.api_client.save_radiology_report(
            study_id=study_id,
            report_data=save_payload,
        )

        logger.info("radiology_analysis_completed", study_id=study_id)
        return {
            "study_id": study_id,
            "report": report,
            "save_result": save_result,
        }

    async def answer_question(
        self,
        study_id: int,
        question: str,
        image_data: bytes,
        image_mime: str,
        patient_id: int,
        modality: str,
    ) -> dict[str, Any]:
        """Q&A conversational about an image."""
        patient_context = await self.api_client.get_patient_context(patient_id)

        system_prompt = (
            "Eres un radiólogo asistente especializado. Responde preguntas específicas "
            "sobre estudios de imagen médica.\n\n"
            f"Contexto del paciente: {patient_context.get('summary', 'No disponible')}\n"
            f"Modalidad: {modality}\n\n"
            "Responde de manera profesional, breve y específica. Si no puedes determinar "
            "algo con certeza, dilo claramente."
        )

        ai_response = await self.ai_router.analyze_image(
            image_data=image_data,
            image_mime=image_mime,
            prompt=f"Pregunta del médico: {question}",
            system_prompt=system_prompt,
        )

        return {
            "question": question,
            "answer": ai_response.content,
            "metadata": {
                "provider": ai_response.provider,
                "tokens": ai_response.tokens_used,
                "latency_ms": ai_response.latency_ms,
            },
        }
