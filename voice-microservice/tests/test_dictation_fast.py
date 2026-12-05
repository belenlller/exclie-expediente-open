"""Dictado rápido (2026-11-09): STT por tramos en paralelo, modelo en Vertex con respaldo y
etapas independientes a la vez. Sin Google ni Exclie: todo con dobles.

Medido en el servidor antes del cambio: BatchRecognize 37 s + gemini-3.1-pro-preview 22-40 s.
"""
import asyncio
import io
import json
import time
import wave
from types import SimpleNamespace

import httpx
import numpy as np

from app.core.ai_providers import factory, vertex_gemini_provider
from app.core.ai_providers.base import AIResponse, Message
from app.core.ai_providers.vertex_gemini_provider import VertexGeminiProvider
from app.core.speech import stt as stt_module
from app.core.speech.stt import (
    PCM_SAMPLE_RATE,
    FastTranscriptionUnavailable,
    SpeechToTextService,
    pcm_to_wav,
    split_pcm_on_silence,
)
from app.prompts.dictation_system import (
    build_dictation_system_prompt,
    build_dictation_user_message,
)
from app.services.voice_dictation_service import (
    NoSpeechDetectedError,
    VoiceDictationService,
    parse_structured_documents,
)

# ---------------------------------------------------------------- cortes de audio


def _pcm_with_silences(total_seconds: int, silences: list[tuple[float, float]]) -> bytes:
    """Ruido fuerte con huecos de silencio en los rangos (inicio, fin) dados, en segundos."""
    rng = np.random.default_rng(7)
    samples = rng.integers(-9000, 9000, size=total_seconds * PCM_SAMPLE_RATE, dtype=np.int16)
    for start, end in silences:
        samples[int(start * PCM_SAMPLE_RATE) : int(end * PCM_SAMPLE_RATE)] = 0
    return samples.tobytes()


def test_split_keeps_short_audio_in_one_chunk() -> None:
    pcm = _pcm_with_silences(30, [])
    assert split_pcm_on_silence(pcm, 50) == [pcm]
    assert split_pcm_on_silence(b"", 50) == []


def test_split_cuts_long_audio_in_the_silences() -> None:
    pcm = _pcm_with_silences(130, [(41.0, 42.0), (85.0, 86.0)])
    chunks = split_pcm_on_silence(pcm, 50)

    assert b"".join(chunks) == pcm, "los tramos unidos deben ser el audio completo, sin perder muestras"
    assert len(chunks) == 3
    seconds = [len(c) / 2 / PCM_SAMPLE_RATE for c in chunks]
    assert all(s <= 50 for s in seconds), seconds
    assert 41.0 <= seconds[0] <= 42.0, f"el primer corte debió caer en el silencio: {seconds}"
    assert 85.0 <= seconds[0] + seconds[1] <= 86.0, f"el segundo corte debió caer en el silencio: {seconds}"


def test_split_never_exceeds_sync_limit_even_if_misconfigured() -> None:
    pcm = _pcm_with_silences(200, [])
    chunks = split_pcm_on_silence(pcm, 500)
    assert b"".join(chunks) == pcm
    assert max(len(c) for c in chunks) / 2 / PCM_SAMPLE_RATE <= 55


def test_pcm_to_wav_is_a_valid_16k_mono_wav() -> None:
    pcm = _pcm_with_silences(2, [])
    with wave.open(io.BytesIO(pcm_to_wav(pcm)), "rb") as w:
        assert (w.getnchannels(), w.getsampwidth(), w.getframerate()) == (1, 2, PCM_SAMPLE_RATE)
        assert w.readframes(w.getnframes()) == pcm


# ---------------------------------------------------------------- transcribe_fast


class _FakeSpeechClient:
    """Responde «tramo N» según el orden de llegada y registra cuántas llamadas van a la vez."""

    def __init__(self, fail_on: int | None = None) -> None:
        self.requests: list = []
        self.in_flight = 0
        self.max_in_flight = 0
        self.fail_on = fail_on

    async def recognize(self, request):
        index = len(self.requests)
        self.requests.append(request)
        self.in_flight += 1
        self.max_in_flight = max(self.max_in_flight, self.in_flight)
        # El primer tramo es el que más tarda: el resultado debe salir en orden de todos modos.
        await asyncio.sleep(0.05 if index == 0 else 0.01)
        self.in_flight -= 1
        if self.fail_on == index:
            raise RuntimeError("Speech falló en un tramo")
        alt = SimpleNamespace(transcript=f" tramo {index} ")
        return SimpleNamespace(results=[SimpleNamespace(alternatives=[alt])])


def _stt_with(client: _FakeSpeechClient) -> SpeechToTextService:
    svc = SpeechToTextService.__new__(SpeechToTextService)
    svc.client = client
    svc.recognizer = "projects/x/locations/global/recognizers/_"
    svc._fast_client = client  # evita crear el cliente regional real
    return svc


def _with_fake_decoder(pcm: bytes, coro):
    async def fake_decode(_audio: bytes) -> bytes:
        return pcm

    original = stt_module.decode_to_pcm
    stt_module.decode_to_pcm = fake_decode
    try:
        return asyncio.run(coro)
    finally:
        stt_module.decode_to_pcm = original


def test_transcribe_fast_recognizes_chunks_in_parallel_and_in_order() -> None:
    client = _FakeSpeechClient()
    svc = _stt_with(client)
    pcm = _pcm_with_silences(130, [(41.0, 42.0), (85.0, 86.0)])

    text = _with_fake_decoder(pcm, svc.transcribe_fast(b"webm", "es-MX"))

    assert text == "tramo 0 tramo 1 tramo 2"
    assert client.max_in_flight == 3, "los tramos deben reconocerse a la vez, no en serie"
    request = client.requests[0]
    assert request.config.model == stt_module.settings.stt_fast_model
    assert list(request.config.language_codes) == ["es-MX"]
    assert request.recognizer.endswith(f"/locations/{stt_module.settings.stt_fast_location}/recognizers/_")
    assert request.content[:4] == b"RIFF"


def test_transcribe_fast_fails_whole_when_a_chunk_fails() -> None:
    svc = _stt_with(_FakeSpeechClient(fail_on=1))
    pcm = _pcm_with_silences(130, [(41.0, 42.0), (85.0, 86.0)])
    try:
        _with_fake_decoder(pcm, svc.transcribe_fast(b"webm", "es-MX"))
    except RuntimeError as e:
        assert "tramo" in str(e)
        return
    raise AssertionError("un tramo fallido no puede volverse una transcripción incompleta")


def test_transcribe_fast_refuses_huge_audio() -> None:
    svc = _stt_with(_FakeSpeechClient())
    huge = b"x" * (stt_module.settings.stt_fast_max_bytes + 1)
    try:
        asyncio.run(svc.transcribe_fast(huge, "es-MX"))
    except FastTranscriptionUnavailable:
        return
    raise AssertionError("el audio enorme debe irse por BatchRecognize")


def test_decode_to_pcm_without_ffmpeg_is_unavailable_not_a_crash() -> None:
    original = stt_module.shutil.which
    stt_module.shutil.which = lambda _name: None
    try:
        asyncio.run(stt_module.decode_to_pcm(b"webm"))
    except FastTranscriptionUnavailable as e:
        assert "ffmpeg" in str(e)
        return
    finally:
        stt_module.shutil.which = original
    raise AssertionError("sin ffmpeg debe avisar para caer al camino anterior")


# ---------------------------------------------------------------- orquestador

_NOTE = {"reason": "cefalea", "soap_note": {"subjective": "s"}, "diagnoses": []}


class _Storage:
    def __init__(self, delay: float = 0.0, fail: bool = False) -> None:
        self.delay, self.fail = delay, fail

    def upload_audio(self, **_kwargs) -> str:
        time.sleep(self.delay)
        if self.fail:
            raise RuntimeError("GCS no disponible")
        return "gs://bucket-de-prueba/consultations/1/prueba.webm"


class _STT:
    def __init__(self, fast: str | Exception = "texto rápido", legacy: str = "texto anterior", delay: float = 0.0):
        self.fast, self.legacy, self.delay = fast, legacy, delay
        self.legacy_calls: list[dict] = []

    async def transcribe_fast(self, _audio: bytes, language_code: str = "es-MX") -> str:
        await asyncio.sleep(self.delay)
        if isinstance(self.fast, Exception):
            raise self.fast
        return self.fast

    async def transcribe(self, _audio: bytes, **kwargs) -> str:
        self.legacy_calls.append(kwargs)
        return self.legacy


class _AI:
    def __init__(self, content: str | None = None) -> None:
        self.content = json.dumps(_NOTE) if content is None else content
        self.calls: list[dict] = []

    async def complete(self, **kwargs) -> AIResponse:
        self.calls.append(kwargs)
        return AIResponse(
            content=self.content, model="gemini-3.8-flash", provider="vertex-gemini",
            tokens_used=30, latency_ms=5, input_tokens=10, output_tokens=20,
        )


class _API:
    def __init__(self, delay: float = 0.0) -> None:
        self.delay = delay
        self.tracked: list[dict] = []
        self.saved: list[dict] = []

    async def get_patient_context(self, _patient_id: int) -> dict:
        await asyncio.sleep(self.delay)
        return {"demographics": {"name": "Paciente De Prueba", "age": 40, "sex": "F"}}

    async def track_ai_usage(self, **kwargs) -> None:
        self.tracked.append(kwargs)

    async def save_dictation_session(self, consultation_id: int, session_data: dict) -> dict:
        self.saved.append(session_data)
        return {"ok": True, "consultation_id": consultation_id}


def _service(stt: _STT, storage: _Storage | None = None, ai: _AI | None = None, api: _API | None = None):
    svc = VoiceDictationService.__new__(VoiceDictationService)
    svc.user_id = 2
    svc.stt = stt
    svc.storage = storage or _Storage()
    svc.ai_router = ai or _AI()
    svc.api_client = api or _API()
    return svc


def _run(svc: VoiceDictationService, consultation_id: int = 1) -> dict:
    return asyncio.run(
        svc.process_dictation(audio_bytes=b"x" * 2000, patient_id=1, consultation_id=consultation_id)
    )


def test_pipeline_uses_fast_stt_and_saves_the_note() -> None:
    stt, ai, api = _STT(), _AI(), _API()
    result = _run(_service(stt, ai=ai, api=api))

    assert result["transcription"] == "texto rápido"
    assert result["documents"] == _NOTE
    assert result["audio_uri"].startswith("gs://")
    assert stt.legacy_calls == [], "con el camino rápido no debe llamarse BatchRecognize"
    assert len(ai.calls) == 1
    assert "texto rápido" in ai.calls[0]["messages"][0].content
    assert api.saved[0]["audio_gcs_uri"].startswith("gs://")
    assert api.saved[0]["ai_metadata"]["model"] == "gemini-3.8-flash"
    assert api.tracked[0]["model_string"] == "gemini-3.8-flash"
    assert api.tracked[0]["output_tokens"] == 20


def test_pipeline_falls_back_to_previous_stt_when_fast_fails() -> None:
    stt = _STT(fast=FastTranscriptionUnavailable("sin ffmpeg"))
    result = _run(_service(stt))

    assert result["transcription"] == "texto anterior"
    assert stt.legacy_calls[0]["audio_gcs_uri"].startswith("gs://"), "el camino anterior necesita el audio en GCS"


def test_pipeline_runs_upload_stt_and_context_at_the_same_time() -> None:
    svc = _service(_STT(delay=0.3), storage=_Storage(delay=0.3), api=_API(delay=0.3))
    started = time.perf_counter()
    _run(svc)
    elapsed = time.perf_counter() - started
    assert elapsed < 0.6, f"subida, STT y contexto deben ir en paralelo (0.3 s), tardó {elapsed:.2f} s"


def test_pipeline_does_not_call_the_model_if_upload_failed() -> None:
    ai, api = _AI(), _API()
    try:
        _run(_service(_STT(), storage=_Storage(fail=True), ai=ai, api=api))
    except RuntimeError as e:
        assert "GCS" in str(e)
    else:
        raise AssertionError("sin audio en GCS Laravel rechaza el guardado: debe fallar antes")
    assert ai.calls == [], "no se gastan créditos si el dictado no se va a poder guardar"
    assert api.tracked == []
    assert api.saved == []


def test_pipeline_without_speech_does_not_charge_or_save() -> None:
    ai, api = _AI(), _API()
    try:
        _run(_service(_STT(fast=""), ai=ai, api=api))
    except NoSpeechDetectedError:
        pass
    else:
        raise AssertionError("debió lanzar NoSpeechDetectedError")
    assert ai.calls == []
    assert api.tracked == []
    assert api.saved == []


def test_pipeline_tracks_usage_even_if_the_note_is_unreadable() -> None:
    api = _API()
    try:
        _run(_service(_STT(), ai=_AI(content="esto no es JSON"), api=api))
    except json.JSONDecodeError:
        pass
    else:
        raise AssertionError("una respuesta ilegible debe fallar, no guardarse")
    assert len(api.tracked) == 1, "el modelo ya se cobró: el consumo se reporta"
    assert api.saved == []


def test_pipeline_inline_mode_tracks_but_does_not_save() -> None:
    api = _API()
    result = _run(_service(_STT(), api=api), consultation_id=0)
    assert result["save_result"] is None
    assert len(api.tracked) == 1
    assert api.saved == []


def test_parse_structured_documents_accepts_code_fences() -> None:
    assert parse_structured_documents('{"a": 1}') == {"a": 1}
    assert parse_structured_documents('```json\n{"a": {"b": 2}}\n```') == {"a": {"b": 2}}
    assert parse_structured_documents('Aquí va:\n```\n{"a": 1}\n```') == {"a": 1}
    try:
        parse_structured_documents("[1, 2]")
    except ValueError:
        return
    raise AssertionError("una lista no es una nota clínica")


# ---------------------------------------------------------------- prompt


def test_prompt_has_a_single_schema_with_the_fields_laravel_applies() -> None:
    system = build_dictation_system_prompt({"demographics": {"name": "X", "age": 1, "sex": "F"}})
    user = build_dictation_user_message("dolor de cabeza de tres días")

    for field in ('"reason"', '"cie10_code"', '"cie11_code"', '"is_primary"', '"vital_signs"', '"study_requests"'):
        assert field in system, f"falta {field} en el esquema del system prompt"
    assert '"cie_code"' not in system, "el esquema viejo de un solo código contradecía al del mensaje"
    assert "dolor de cabeza de tres días" in user
    assert "soap_note" not in user, "el esquema va una sola vez, en el system prompt"


# ---------------------------------------------------------------- modelo del dictado


class _Provider:
    provider_name = "vertex-gemini"
    model_name = "gemini-3.8-flash"

    def __init__(self, error: Exception | None = None) -> None:
        self.error = error
        self.calls = 0

    async def complete(self, **_kwargs) -> AIResponse:
        self.calls += 1
        if self.error:
            raise self.error
        return AIResponse(content="{}", model=self.model_name, provider=self.provider_name, tokens_used=1, latency_ms=1)


def _complete_with(llm: factory.DictationLLM, router) -> AIResponse:
    original = factory.get_ai_router
    factory.get_ai_router = router
    try:
        return asyncio.run(llm.complete(messages=[Message(role="user", content="hola")], system_prompt="s"))
    finally:
        factory.get_ai_router = original


def test_dictation_llm_uses_fast_provider_without_building_the_old_router() -> None:
    def router():
        raise AssertionError("el router anterior no debe construirse si el modelo rápido respondió")

    fast = _Provider()
    response = _complete_with(factory.DictationLLM(fast), router)
    assert response.provider == "vertex-gemini"
    assert fast.calls == 1


def test_dictation_llm_falls_back_to_old_router_when_fast_fails() -> None:
    class _Router:
        async def complete(self, **_kwargs) -> AIResponse:
            return AIResponse(content="{}", model="gemini-3.1-pro-preview", provider="gemini", tokens_used=1, latency_ms=1)

    response = _complete_with(factory.DictationLLM(_Provider(RuntimeError("Vertex 503"))), lambda: _Router())
    assert response.provider == "gemini"


def test_dictation_llm_without_fast_provider_is_the_old_behaviour() -> None:
    class _Router:
        async def complete(self, **_kwargs) -> AIResponse:
            return AIResponse(content="{}", model="m", provider="gemini", tokens_used=1, latency_ms=1)

    assert _complete_with(factory.DictationLLM(None), lambda: _Router()).provider == "gemini"


def test_build_dictation_provider_follows_settings() -> None:
    original = (factory.settings.dictation_llm_provider, factory.settings.dictation_model)
    try:
        factory.settings.dictation_llm_provider = "vertex-gemini"
        factory.settings.dictation_model = "gemini-3.8-flash"
        provider = factory.build_dictation_provider()
        assert isinstance(provider, VertexGeminiProvider)
        assert provider.model_name == "gemini-3.8-flash"

        factory.settings.dictation_llm_provider = "router"
        assert factory.build_dictation_provider() is None
        factory.settings.dictation_llm_provider = "vertex-gemini"
        factory.settings.dictation_model = " "
        assert factory.build_dictation_provider() is None
    finally:
        factory.settings.dictation_llm_provider, factory.settings.dictation_model = original


# ---------------------------------------------------------------- Vertex Gemini


def _vertex_call(handler, **provider_kwargs) -> AIResponse:
    """Llama a VertexGeminiProvider.complete con el HTTP y el token sustituidos."""
    real_client = httpx.AsyncClient

    def fake_client(**kwargs):
        kwargs.pop("transport", None)
        return real_client(transport=httpx.MockTransport(handler), **kwargs)

    provider = VertexGeminiProvider(project_id="proyecto", model="gemini-3.8-flash", **provider_kwargs)
    provider._refresh_token = lambda: "token-de-prueba"
    vertex_gemini_provider.httpx.AsyncClient = fake_client
    try:
        return asyncio.run(
            provider.complete(
                messages=[Message(role="user", content="transcripción")],
                system_prompt="sistema",
                max_tokens=8192,
                temperature=0.1,
            )
        )
    finally:
        vertex_gemini_provider.httpx.AsyncClient = real_client


def test_vertex_gemini_sends_thinking_level_and_json_and_counts_thoughts() -> None:
    seen: dict = {}

    def handler(request: httpx.Request) -> httpx.Response:
        seen["url"] = str(request.url)
        seen["auth"] = request.headers["authorization"]
        seen["body"] = json.loads(request.content)
        return httpx.Response(
            200,
            json={
                "candidates": [
                    {
                        "finishReason": "STOP",
                        "content": {"parts": [{"text": "pensando", "thought": True}, {"text": '{"a": 1}'}]},
                    }
                ],
                "usageMetadata": {
                    "promptTokenCount": 100, "candidatesTokenCount": 40,
                    "thoughtsTokenCount": 10, "totalTokenCount": 150,
                },
            },
        )

    response = _vertex_call(handler, thinking_level="low", json_output=True)

    assert seen["url"] == (
        "https://aiplatform.googleapis.com/v1/projects/proyecto/locations/global"
        "/publishers/google/models/gemini-3.8-flash:generateContent"
    )
    assert seen["auth"] == "Bearer token-de-prueba"
    generation = seen["body"]["generationConfig"]
    assert generation["thinkingConfig"] == {"thinkingLevel": "low"}
    assert generation["responseMimeType"] == "application/json"
    assert generation["maxOutputTokens"] == 8192
    assert seen["body"]["systemInstruction"]["parts"][0]["text"] == "sistema"
    assert seen["body"]["contents"] == [{"role": "user", "parts": [{"text": "transcripción"}]}]
    assert response.content == '{"a": 1}', "el razonamiento no forma parte de la nota"
    assert (response.input_tokens, response.output_tokens, response.tokens_used) == (100, 50, 150)
    assert (response.provider, response.model) == ("vertex-gemini", "gemini-3.8-flash")


def test_vertex_gemini_omits_thinking_config_when_level_is_empty() -> None:
    seen: dict = {}

    def handler(request: httpx.Request) -> httpx.Response:
        seen["body"] = json.loads(request.content)
        return httpx.Response(200, json={"candidates": [{"content": {"parts": [{"text": "{}"}]}}]})

    _vertex_call(handler, thinking_level="")
    assert "thinkingConfig" not in seen["body"]["generationConfig"]
    assert "responseMimeType" not in seen["body"]["generationConfig"]


def test_vertex_gemini_raises_on_http_error_and_on_truncated_answer() -> None:
    cases = [
        lambda _r: httpx.Response(400, json={"error": {"message": "Thinking level is unsupported"}}),
        lambda _r: httpx.Response(200, json={"candidates": []}),
        lambda _r: httpx.Response(
            200, json={"candidates": [{"finishReason": "MAX_TOKENS", "content": {"parts": [{"text": '{"a":'}]}}]}
        ),
    ]
    for handler in cases:
        try:
            _vertex_call(handler)
        except RuntimeError:
            continue
        raise AssertionError("debió lanzar para que el dictado caiga al modelo de respaldo")
