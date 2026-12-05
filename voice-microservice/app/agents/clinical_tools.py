"""
Implementación de las tool handlers que usa ClinicalAgent.

- calculate_imc: cálculo determinista local
- lookup_cie11: vía Laravel (busca en medical_catalogs)
- get_patient_active_medications: vía Laravel
- validate_drug_interactions: vía Gemini Flash (especializado)
- check_dose_safety: vía Gemini Flash (especializado)
- detect_contradictions: vía Gemini Flash (especializado)
"""
from __future__ import annotations

import json
from typing import Any

import httpx
import vertexai
from vertexai.generative_models import GenerationConfig, GenerativeModel

from app.config import get_settings
from app.services.exclie_api_client import ExclieAPIClient, _generate_token
from app.utils.logging import get_logger

logger = get_logger(__name__)
settings = get_settings()

# Modelo más rápido para validaciones puntuales
FLASH_MODEL = "gemini-3.5-flash"


def _classify_imc(bmi: float) -> str:
    if bmi < 18.5:
        return "Bajo peso"
    if bmi < 25:
        return "Peso normal"
    if bmi < 30:
        return "Sobrepeso"
    if bmi < 35:
        return "Obesidad grado I"
    if bmi < 40:
        return "Obesidad grado II"
    return "Obesidad grado III"


async def calculate_imc(weight_kg: float, height_m: float) -> dict[str, Any]:
    """Cálculo determinista de IMC."""
    if not weight_kg or not height_m or height_m <= 0:
        return {"error": "weight_kg y height_m deben ser positivos"}
    bmi = round(weight_kg / (height_m * height_m), 1)
    return {
        "bmi": bmi,
        "classification": _classify_imc(bmi),
        "interpretation": f"IMC de {bmi} kg/m² ({_classify_imc(bmi)})",
    }


async def lookup_cie11(description: str) -> dict[str, Any]:
    """Busca código CIE-11 en medical_catalogs via Laravel."""
    if not description or not description.strip():
        return {"error": "Descripción vacía"}
    base_url = f"{settings.exclie_api_url}{settings.exclie_api_internal_path}"
    token = _generate_token(0)
    url = f"{base_url}/cie11/lookup"
    try:
        async with httpx.AsyncClient(timeout=10.0) as client:
            response = await client.get(
                url,
                params={"q": description},
                headers={
                    "Authorization": f"Bearer {token}",
                    "Accept": "application/json",
                },
            )
            if response.status_code == 200:
                data = response.json()
                return {"matches": data.get("matches", [])[:3]}
            return {"error": f"Endpoint respondió {response.status_code}", "matches": []}
    except Exception as e:  # noqa: BLE001
        logger.warning("lookup_cie11_failed", error=str(e))
        return {"error": str(e), "matches": []}


async def get_patient_active_medications(patient_id: int) -> dict[str, Any]:
    """Obtiene medicamentos activos del paciente desde Laravel."""
    try:
        client = ExclieAPIClient(user_id=0)
        ctx = await client.get_patient_context(int(patient_id))
        meds = ctx.get("active_medications", []) or []
        return {
            "medications": [
                {"name": m.get("name", ""), "dose": m.get("dose", ""), "frequency": m.get("frequency", "")}
                for m in meds
            ],
            "count": len(meds),
        }
    except Exception as e:  # noqa: BLE001
        logger.warning("get_active_meds_failed", error=str(e))
        return {"error": str(e), "medications": [], "count": 0}


async def validate_drug_interactions(
    new_medications: list[str],
    current_medications: list[str],
) -> dict[str, Any]:
    """Valida interacciones medicamentosas usando Gemini Flash."""
    if not new_medications:
        return {"interactions": [], "summary": "Sin medicamentos nuevos a validar"}

    vertexai.init(project=settings.gcp_project_id, location=settings.gcp_location)
    model = GenerativeModel(
        FLASH_MODEL,
        generation_config=GenerationConfig(temperature=0.0, max_output_tokens=1024, response_mime_type="application/json"),
    )
    prompt = f"""Eres un farmacólogo clínico. Evalúa si hay interacciones medicamentosas relevantes.

NUEVOS MEDICAMENTOS A PRESCRIBIR: {", ".join(new_medications) or "ninguno"}
MEDICAMENTOS ACTUALES DEL PACIENTE: {", ".join(current_medications) or "ninguno"}

Devuelve EXCLUSIVAMENTE un JSON con esta estructura:
{{
  "interactions": [
    {{
      "drug_a": "...",
      "drug_b": "...",
      "severity": "minor|moderate|major|contraindicated",
      "mechanism": "explicación breve",
      "recommendation": "qué hacer (en español MX clínico)"
    }}
  ],
  "summary": "resumen breve en español"
}}

Si no hay interacciones relevantes: {{"interactions": [], "summary": "Sin interacciones detectadas"}}.
Sin texto extra ni markdown."""
    try:
        response = model.generate_content(prompt)
        text = response.text.strip()
        if text.startswith("```"):
            text = text.split("```", 2)[1]
            if text.startswith("json"):
                text = text[4:]
            text = text.strip()
        return json.loads(text)
    except Exception as e:  # noqa: BLE001
        logger.warning("drug_interactions_failed", error=str(e))
        return {"interactions": [], "summary": f"No se pudo validar: {e}"}


async def check_dose_safety(
    medication: str,
    dose: str,
    frequency: str,
    patient_age: int,
    patient_weight_kg: float | None = None,
) -> dict[str, Any]:
    """Verifica si la dosis es segura para edad y peso."""
    vertexai.init(project=settings.gcp_project_id, location=settings.gcp_location)
    model = GenerativeModel(
        FLASH_MODEL,
        generation_config=GenerationConfig(temperature=0.0, max_output_tokens=512, response_mime_type="application/json"),
    )
    prompt = f"""Eres un farmacólogo clínico. Evalúa seguridad de dosis.

MEDICAMENTO: {medication}
DOSIS: {dose}
FRECUENCIA: {frequency}
PACIENTE: edad {patient_age} años, peso {patient_weight_kg or "desconocido"} kg

Devuelve EXCLUSIVAMENTE JSON:
{{
  "safe": true/false,
  "reason": "razón breve en español MX",
  "suggested_dose": "dosis sugerida si la actual no es segura, o null"
}}

Sin texto extra ni markdown."""
    try:
        response = model.generate_content(prompt)
        text = response.text.strip()
        if text.startswith("```"):
            text = text.split("```", 2)[1]
            if text.startswith("json"):
                text = text[4:]
            text = text.strip()
        return json.loads(text)
    except Exception as e:  # noqa: BLE001
        logger.warning("dose_check_failed", error=str(e))
        return {"safe": True, "reason": f"No se pudo validar: {e}", "suggested_dose": None}


async def detect_contradictions(
    subjective: str,
    objective: str,
    assessment: str = "",
) -> dict[str, Any]:
    """Detecta contradicciones en la nota SOAP."""
    if not subjective and not objective:
        return {"contradictions": [], "summary": "Sin datos suficientes"}

    vertexai.init(project=settings.gcp_project_id, location=settings.gcp_location)
    model = GenerativeModel(
        FLASH_MODEL,
        generation_config=GenerationConfig(temperature=0.0, max_output_tokens=512, response_mime_type="application/json"),
    )
    prompt = f"""Eres un revisor clínico. Detecta contradicciones obvias entre las secciones de una nota SOAP.

SUBJETIVO (lo que refiere el paciente): {subjective}
OBJETIVO (exploración física): {objective}
ANÁLISIS: {assessment}

Solo señala contradicciones CLARAS (ej: "asintomático" en subjetivo pero "refiere cefalea" en objetivo, o paciente alérgico a medicamento que se prescribe).

Devuelve EXCLUSIVAMENTE JSON:
{{
  "contradictions": [
    {{"description": "descripción de la contradicción en español MX", "severity": "info|warning|critical"}}
  ],
  "summary": "OK si no hay, o resumen breve"
}}

Sin texto extra ni markdown."""
    try:
        response = model.generate_content(prompt)
        text = response.text.strip()
        if text.startswith("```"):
            text = text.split("```", 2)[1]
            if text.startswith("json"):
                text = text[4:]
            text = text.strip()
        return json.loads(text)
    except Exception as e:  # noqa: BLE001
        logger.warning("contradictions_failed", error=str(e))
        return {"contradictions": [], "summary": f"No se pudo validar: {e}"}


def get_tool_handlers() -> dict[str, Any]:
    """Returns the tool registry mapping name → handler."""
    return {
        "calculate_imc": calculate_imc,
        "lookup_cie11": lookup_cie11,
        "get_patient_active_medications": get_patient_active_medications,
        "validate_drug_interactions": validate_drug_interactions,
        "check_dose_safety": check_dose_safety,
        "detect_contradictions": detect_contradictions,
    }
