"""Dictado sin voz: no se cobra el modelo, el médico ve un 422 claro y no un 500.

Caso real 2026-11-09 (servidor): grabación de 9 KB → Speech-to-Text devolvió "" → Gemini cobró
8.275 créditos → Laravel rechazó con 422 «El campo transcription es obligatorio» → el navegador
recibió 500 «Processing error: Client error '422 …'».
"""
import asyncio

import httpx
from fastapi.testclient import TestClient

from app.api import voice_routes
from app.dependencies import get_current_user_id
from app.main import app
from app.services.voice_dictation_service import (
    NoSpeechDetectedError,
    VoiceDictationService,
    choose_transcription,
)


def test_choose_transcription_prefers_server_text() -> None:
    assert choose_transcription("  hola servidor ", "hola navegador") == ("hola servidor", "server")


def test_choose_transcription_falls_back_to_browser_text() -> None:
    assert choose_transcription("", " hola navegador ") == ("hola navegador", "client")
    assert choose_transcription(None, "hola") == ("hola", "client")


def test_choose_transcription_raises_without_speech() -> None:
    for server, client in [("", None), ("   ", ""), (None, "  ")]:
        try:
            choose_transcription(server, client)
        except NoSpeechDetectedError:
            continue
        raise AssertionError(f"debió lanzar NoSpeechDetectedError con {server!r}/{client!r}")


class _FakeSTT:
    async def transcribe(self, *_args, **_kwargs) -> str:
        return ""


class _FakeStorage:
    def upload_audio(self, **_kwargs) -> str:
        return "gs://bucket-de-prueba/consultations/1/prueba.webm"


class _ExplodingAI:
    async def complete(self, **_kwargs):
        raise AssertionError("no debe llamarse al modelo si no hay voz")


class _ExplodingAPI:
    """El contexto se pide en paralelo con el STT (solo lectura); cobrar o guardar sin voz, nunca."""

    def __init__(self) -> None:
        self.context_calls = 0

    async def get_patient_context(self, _patient_id):
        self.context_calls += 1
        return {}

    async def track_ai_usage(self, **_kwargs):
        raise AssertionError("no debe cobrarse nada si no hay voz")

    async def save_dictation_session(self, **_kwargs):
        raise AssertionError("no debe guardarse nada en Exclie si no hay voz")


def _service_without_google() -> VoiceDictationService:
    svc = VoiceDictationService.__new__(VoiceDictationService)
    svc.user_id = 2
    svc.stt = _FakeSTT()
    svc.storage = _FakeStorage()
    svc.ai_router = _ExplodingAI()
    svc.api_client = _ExplodingAPI()
    return svc


def test_process_dictation_without_speech_skips_ai_and_exclie() -> None:
    svc = _service_without_google()
    try:
        asyncio.run(svc.process_dictation(audio_bytes=b"x" * 9483, patient_id=1, consultation_id=1))
    except NoSpeechDetectedError:
        return
    raise AssertionError("debió lanzar NoSpeechDetectedError")


def _post_dictation(fake_service_cls) -> httpx.Response:
    original = voice_routes.VoiceDictationService
    voice_routes.VoiceDictationService = fake_service_cls
    app.dependency_overrides[get_current_user_id] = lambda: 2
    try:
        return TestClient(app).post(
            "/api/voice/dictation/process",
            files={"audio": ("dictation.webm", b"x" * 100, "audio/webm")},
            data={"patient_id": "1", "consultation_id": "1"},
        )
    finally:
        voice_routes.VoiceDictationService = original
        app.dependency_overrides.clear()


def test_route_returns_422_when_no_speech() -> None:
    class _NoSpeech:
        def __init__(self, user_id: int) -> None: ...

        async def process_dictation(self, **_kwargs):
            raise NoSpeechDetectedError("No se detectó voz en la grabación.")

    r = _post_dictation(_NoSpeech)
    assert r.status_code == 422, r.text
    assert "No se detectó voz" in r.json()["detail"]


def test_route_returns_502_with_laravel_message() -> None:
    class _LaravelRejects:
        def __init__(self, user_id: int) -> None: ...

        async def process_dictation(self, **_kwargs):
            req = httpx.Request("POST", "https://emr.ejemplo.test/api/internal/voice/consultations/1/voice-dictation")
            resp = httpx.Response(422, json={"message": "El campo transcription es obligatorio."}, request=req)
            raise httpx.HTTPStatusError("422", request=req, response=resp)

    r = _post_dictation(_LaravelRejects)
    assert r.status_code == 502, r.text
    assert "El campo transcription es obligatorio." in r.json()["detail"]


def test_client_transcript_reaches_service() -> None:
    seen: dict = {}

    class _Capture:
        def __init__(self, user_id: int) -> None: ...

        async def process_dictation(self, **kwargs):
            seen.update(kwargs)
            return {"ok": True}

    original = voice_routes.VoiceDictationService
    voice_routes.VoiceDictationService = _Capture
    app.dependency_overrides[get_current_user_id] = lambda: 2
    try:
        r = TestClient(app).post(
            "/api/voice/dictation/process",
            files={"audio": ("dictation.webm", b"x" * 100, "audio/webm")},
            data={"patient_id": "1", "consultation_id": "1", "client_transcript": "texto del navegador"},
        )
    finally:
        voice_routes.VoiceDictationService = original
        app.dependency_overrides.clear()
    assert r.status_code == 200, r.text
    assert seen["client_transcript"] == "texto del navegador"


def test_batch_file_error_is_raised_not_swallowed() -> None:
    """Un error por archivo de BatchRecognize (p. ej. permiso de GCS) ya no se vuelve texto vacío."""
    from types import SimpleNamespace

    from app.core.speech.stt import SpeechToTextService

    class _Op:
        async def result(self, timeout=None):
            err = SimpleNamespace(code=7, message="permission denied on gs://bucket/obj")
            return SimpleNamespace(results={"gs://bucket/obj": SimpleNamespace(error=err, transcript=None)})

    class _Client:
        async def batch_recognize(self, request):
            return _Op()

    svc = SpeechToTextService.__new__(SpeechToTextService)
    svc.client = _Client()
    svc.recognizer = "projects/x/locations/global/recognizers/_"
    try:
        asyncio.run(svc._transcribe_long("gs://bucket/obj", "es-MX"))
    except RuntimeError as e:
        assert "permission denied" in str(e)
        return
    raise AssertionError("debió lanzar RuntimeError")
