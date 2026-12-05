"""Voice dictation and radiology API routes."""
from typing import Annotated

import httpx
from fastapi import APIRouter, Depends, File, Form, HTTPException, UploadFile

from app.dependencies import get_current_user_id
from app.services.radiology_assistant_service import RadiologyAssistantService
from app.services.voice_dictation_service import NoSpeechDetectedError, VoiceDictationService
from app.utils.logging import get_logger

logger = get_logger(__name__)

router = APIRouter()


@router.post("/dictation/process")
async def process_dictation(
    audio: UploadFile = File(...),
    patient_id: int = Form(...),
    consultation_id: int = Form(0),
    doctor_specialty: str = Form("general"),
    # Lo que transcribe Chrome en vivo (Session.vue ya lo manda): respaldo si Speech no oye nada.
    client_transcript: str | None = Form(None),
    user_id: Annotated[int, Depends(get_current_user_id)] = 0,
) -> dict:
    """Process voice dictation and generate clinical documents."""
    if not audio.content_type or not audio.content_type.startswith("audio/"):
        raise HTTPException(status_code=400, detail="File must be audio")

    audio_bytes = await audio.read()
    if len(audio_bytes) == 0:
        raise HTTPException(status_code=400, detail="Empty audio file")

    # Hasta 200 MB (~3 horas de audio webm/opus 128 kbps)
    if len(audio_bytes) > 200 * 1024 * 1024:
        raise HTTPException(status_code=413, detail="Audio file too large (max 200 MB)")

    try:
        service = VoiceDictationService(user_id=user_id)
        result = await service.process_dictation(
            audio_bytes=audio_bytes,
            patient_id=patient_id,
            consultation_id=consultation_id,
            doctor_specialty=doctor_specialty,
            client_transcript=client_transcript,
        )
        return result
    except NoSpeechDetectedError as e:
        logger.warning("dictation_no_speech", audio_bytes=len(audio_bytes))
        raise HTTPException(status_code=422, detail=str(e)) from e
    except httpx.HTTPStatusError as e:
        # Exclie (Laravel) rechazó una llamada interna: el mensaje de validación no lleva PHI y
        # dice qué campo falló, en vez del «Client error '422…'» genérico de httpx.
        status = e.response.status_code
        try:
            body = e.response.json()
        except ValueError:
            body = {}
        laravel_msg = (
            str(body.get("message") or body.get("error") or "") if isinstance(body, dict) else ""
        )
        logger.exception(
            "dictation_exclie_api_error",
            status=status,
            path=e.request.url.path,
            laravel_message=laravel_msg[:300],
        )
        raise HTTPException(
            status_code=502,
            detail=f"Exclie rechazó el dictado (HTTP {status}). {laravel_msg[:300]}".strip(),
        ) from e
    except Exception as e:
        logger.exception("dictation_processing_error", error=str(e))
        raise HTTPException(status_code=500, detail=f"Processing error: {e}") from e


@router.post("/radiology/analyze")
async def analyze_radiology(
    image: UploadFile = File(...),
    study_id: int = Form(...),
    patient_id: int = Form(...),
    modality: str = Form(...),
    body_part: str = Form(...),
    doctor_specialty: str = Form("general"),
    clinical_context: str | None = Form(None),
    user_id: Annotated[int, Depends(get_current_user_id)] = 0,
) -> dict:
    """Analyze radiology study and generate preliminary report."""
    image_bytes = await image.read()
    image_mime = image.content_type or "image/jpeg"

    try:
        service = RadiologyAssistantService(user_id=user_id)
        result = await service.analyze_study(
            study_id=study_id,
            image_data=image_bytes,
            image_mime=image_mime,
            patient_id=patient_id,
            modality=modality,
            body_part=body_part,
            doctor_specialty=doctor_specialty,
            clinical_context=clinical_context,
        )
        return result
    except Exception as e:
        logger.exception("radiology_analysis_error", error=str(e))
        raise HTTPException(status_code=500, detail=f"Analysis error: {e}") from e


@router.post("/radiology/question")
async def radiology_question(
    image: UploadFile = File(...),
    study_id: int = Form(...),
    patient_id: int = Form(...),
    question: str = Form(...),
    modality: str = Form(...),
    user_id: Annotated[int, Depends(get_current_user_id)] = 0,
) -> dict:
    """Q&A about a radiology image."""
    image_bytes = await image.read()
    image_mime = image.content_type or "image/jpeg"

    try:
        service = RadiologyAssistantService(user_id=user_id)
        result = await service.answer_question(
            study_id=study_id,
            question=question,
            image_data=image_bytes,
            image_mime=image_mime,
            patient_id=patient_id,
            modality=modality,
        )
        return result
    except Exception as e:
        logger.exception("radiology_qa_error", error=str(e))
        raise HTTPException(status_code=500, detail=f"Q&A error: {e}") from e
