"""Main orchestrator for voice dictation."""
import asyncio
import json
import re
import time
from typing import Any
from uuid import uuid4

from app.core.ai_providers.base import Message
from app.core.ai_providers.factory import get_dictation_llm
from app.core.speech.stt import SpeechToTextService
from app.core.storage.gcs_storage import GCSStorageService
from app.prompts.dictation_system import (
    build_dictation_system_prompt,
    build_dictation_user_message,
)
from app.services.exclie_api_client import ExclieAPIClient
from app.utils.logging import get_logger

logger = get_logger(__name__)

# Tope para el texto que transcribe el navegador (Web Speech API) y que llega como respaldo.
CLIENT_TRANSCRIPT_MAX_CHARS = 50_000


class NoSpeechDetectedError(Exception):
    """La grabación no trae voz reconocible: no se llama al modelo ni se cobran créditos."""


def choose_transcription(server_text: str | None, client_text: str | None) -> tuple[str, str]:
    """Elige el texto a estructurar: Speech-to-Text manda; el del navegador solo es respaldo.

    Devuelve (texto, fuente) con fuente 'server' o 'client'. Lanza NoSpeechDetectedError si
    ninguno trae texto, para no mandar una transcripción vacía al modelo (que cobra créditos)
    ni a Laravel (que la rechaza con 422 «El campo transcription es obligatorio»).
    """
    server = (server_text or "").strip()
    if server:
        return server, "server"
    client = (client_text or "").strip()[:CLIENT_TRANSCRIPT_MAX_CHARS]
    if client:
        return client, "client"
    raise NoSpeechDetectedError(
        "No se detectó voz en la grabación. Revisa que el micrófono correcto esté activo "
        "y vuelve a dictar."
    )


def parse_structured_documents(content: str) -> dict[str, Any]:
    """JSON de la nota que devolvió el modelo; tolera que venga envuelto en ```json … ```."""
    try:
        data = json.loads(content)
    except json.JSONDecodeError as e:
        logger.error("ai_response_parse_error", error=str(e), raw_length=len(content))
        match = re.search(r"```(?:json)?\s*(\{.+\})\s*```", content, re.DOTALL)
        if not match:
            raise
        data = json.loads(match.group(1))
    if not isinstance(data, dict):
        raise ValueError("El modelo no devolvió un objeto JSON para la nota clínica")
    return data


def _ms(since: float) -> int:
    return int((time.perf_counter() - since) * 1000)


class VoiceDictationService:
    """Orchestrates voice dictation from audio to structured documents."""

    def __init__(self, user_id: int) -> None:
        self.user_id = user_id
        self.stt = SpeechToTextService()
        self.storage = GCSStorageService()
        # Modelo rápido del dictado con respaldo al router anterior (ver factory.DictationLLM).
        self.ai_router = get_dictation_llm()
        self.api_client = ExclieAPIClient(user_id=user_id)

    async def _transcribe(self, audio_bytes: bytes, upload_task: "asyncio.Task[str]") -> tuple[str, str]:
        """Devuelve (texto, camino). Primero el camino rápido; si no puede, el anterior."""
        fast = getattr(self.stt, "transcribe_fast", None)
        if fast is not None:
            try:
                return await fast(audio_bytes, language_code="es-MX"), "fast"
            except Exception as e:  # noqa: BLE001
                logger.warning("stt_fast_failed", error=str(e)[:300], audio_bytes=len(audio_bytes))
        # Camino anterior: necesita el audio ya en GCS para BatchRecognize si pasa de ~60 s.
        audio_gcs_uri = await upload_task
        text = await self.stt.transcribe(
            audio_bytes,
            language_code="es-MX",
            audio_gcs_uri=audio_gcs_uri,
        )
        return text, "legacy"

    async def process_dictation(
        self,
        audio_bytes: bytes,
        patient_id: int,
        consultation_id: int,
        doctor_specialty: str = "general",
        client_transcript: str | None = None,
    ) -> dict[str, Any]:
        """
        Full pipeline (lo independiente corre en paralelo):
        1. A la vez: subir el audio a GCS, transcribirlo y pedir el contexto del paciente a Exclie
        2. Generate structured documents with AI
        3. A la vez: reportar el consumo y guardar el resultado en Exclie
        """
        session_id = str(uuid4())
        started = time.perf_counter()
        logger.info("dictation_started", session_id=session_id, patient_id=patient_id)

        upload_task = asyncio.create_task(
            asyncio.to_thread(
                self.storage.upload_audio,
                audio_bytes=audio_bytes,
                session_id=session_id,
                consultation_id=consultation_id,
            )
        )
        context_task = asyncio.create_task(self.api_client.get_patient_context(patient_id))

        try:
            server_transcription, stt_path = await self._transcribe(audio_bytes, upload_task)
            # Antes de gastar créditos: sin voz no hay dictado (caso real 2026-11-09: 9 KB de
            # audio, Speech devolvió "", Gemini cobró y Laravel respondió 422 → el médico vio 500).
            transcription, source = choose_transcription(server_transcription, client_transcript)
            stt_ms = _ms(started)
            logger.info(
                "dictation_transcribed",
                length=len(transcription),
                source=source,
                stt_path=stt_path,
                audio_bytes=len(audio_bytes),
            )
            # También antes de gastar créditos: si el audio no quedó en GCS o Exclie no entrega
            # el contexto, el dictado falla aquí. Normalmente ambos terminaron durante el STT.
            audio_gcs_uri = await upload_task
            patient_context = await context_task
        except BaseException:
            context_task.cancel()
            await asyncio.gather(upload_task, context_task, return_exceptions=True)
            raise
        prepared_ms = _ms(started)

        system_prompt = build_dictation_system_prompt(
            patient_context=patient_context,
            doctor_specialty=doctor_specialty,
        )
        user_message = Message(role="user", content=build_dictation_user_message(transcription))

        ai_response = await self.ai_router.complete(
            messages=[user_message],
            system_prompt=system_prompt,
            max_tokens=8192,
            temperature=0.1,
        )
        llm_done = time.perf_counter()

        # Reportar consumo a Laravel para que el wallet del médico se descuente
        # y aparezca en /v2/ai-credits → "Dictado por Voz". Fail-safe (nunca lanza).
        # Se reporta aunque la respuesta no se pueda leer: el modelo ya se cobró.
        track = self.api_client.track_ai_usage(
            feature="dictado_voz",
            model_string=ai_response.model,
            input_tokens=ai_response.input_tokens,
            output_tokens=ai_response.output_tokens,
            response_ms=ai_response.latency_ms,
            context=f"paciente:{patient_id}|consulta:{consultation_id}",
        )
        try:
            structured_data = parse_structured_documents(ai_response.content)
        except Exception:
            await track
            raise

        save_payload = {
            "session_id": session_id,
            "audio_gcs_uri": audio_gcs_uri,
            "transcription": transcription,
            "structured_documents": structured_data,
            "ai_metadata": {
                "provider": ai_response.provider,
                "model": ai_response.model,
                "tokens_used": ai_response.tokens_used,
                "latency_ms": ai_response.latency_ms,
            },
        }

        save_result = None
        if consultation_id and consultation_id > 0:
            _, save_result = await asyncio.gather(
                track,
                self.api_client.save_dictation_session(
                    consultation_id=consultation_id,
                    session_data=save_payload,
                ),
            )
        else:
            await track

        # Tiempos por etapa (ms), sin datos del paciente: para medir el dictado desde los logs.
        logger.info(
            "dictation_completed",
            session_id=session_id,
            inline=(save_result is None),
            stt_path=stt_path,
            model=ai_response.model,
            stt_ms=stt_ms,
            prepared_ms=prepared_ms,
            llm_ms=ai_response.latency_ms,
            save_ms=_ms(llm_done),
            total_ms=_ms(started),
        )
        return {
            "session_id": session_id,
            "transcription": transcription,
            "documents": structured_data,
            "audio_uri": audio_gcs_uri,
            "save_result": save_result,
        }
