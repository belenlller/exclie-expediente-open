"""Cloud Speech-to-Text wrapper.

Camino rápido (`transcribe_fast`): ffmpeg decodifica el audio, se corta en tramos de menos de
60 s en los silencios y los tramos se reconocen EN PARALELO con la API síncrona. Un dictado de
2 minutos sale en ~3 s; BatchRecognize tardaba ~37 s aun con audios de menos de un minuto.

Camino anterior (`transcribe`): sync recognize (< 60 seg) o batch_recognize via GCS (hasta 8 h).
Queda como red de seguridad cuando el rápido no puede (sin ffmpeg, error de Speech, audio enorme).
"""
import asyncio
import io
import shutil
import wave

import numpy as np
from google.api_core.client_options import ClientOptions
from google.cloud import speech_v2 as speech

from app.config import get_settings
from app.utils.logging import get_logger

logger = get_logger(__name__)
settings = get_settings()

# Threshold para decidir entre sync y batch. Speech-to-Text sync API tiene
# límite duro de 60 segundos. Audio webm/opus a 64 kbps ≈ 8 KB/seg, entonces
# 60 seg ≈ 480 KB. Cortamos en 450 KB para holgura.
SYNC_AUDIO_BYTES_THRESHOLD = 450_000

# Camino rápido: PCM 16 kHz mono de 16 bits (lo que Speech usa por dentro).
PCM_SAMPLE_RATE = 16_000
PCM_BYTES_PER_SECOND = PCM_SAMPLE_RATE * 2
# La API síncrona rechaza audio de más de 60 s; los tramos nunca pasan de esto.
SYNC_MAX_SECONDS = 55
FFMPEG_TIMEOUT_SECONDS = 120


class FastTranscriptionUnavailable(Exception):
    """El camino rápido no aplica a este audio; quien llama debe usar `transcribe`."""


def split_pcm_on_silence(pcm: bytes, max_seconds: int = SYNC_MAX_SECONDS) -> list[bytes]:
    """Corta PCM s16le 16 kHz mono en tramos de a lo más `max_seconds`, en el punto más callado.

    El corte se busca en el último 40 % de cada tramo (promedio de energía en ventanas de
    ~200 ms) para caer en una pausa y no partir una palabra. Función pura, sin E/S.
    """
    max_seconds = max(5, min(int(max_seconds), SYNC_MAX_SECONDS))
    frame = PCM_SAMPLE_RATE // 50  # 20 ms
    samples = np.frombuffer(pcm[: len(pcm) - (len(pcm) % 2)], dtype=np.int16)
    max_samples = max_seconds * PCM_SAMPLE_RATE
    if len(samples) <= max_samples:
        return [samples.tobytes()] if len(samples) else []

    n_frames = len(samples) // frame
    energy = np.abs(samples[: n_frames * frame].astype(np.int32)).reshape(n_frames, frame).mean(axis=1)
    smooth = np.convolve(energy, np.ones(10) / 10, mode="same")
    max_frames = max_samples // frame

    chunks: list[bytes] = []
    start = 0  # en frames
    while n_frames - start > max_frames:
        lo = start + int(max_frames * 0.6)
        hi = start + max_frames
        cut = lo + int(np.argmin(smooth[lo:hi]))
        chunks.append(samples[start * frame : cut * frame].tobytes())
        start = cut
    chunks.append(samples[start * frame :].tobytes())
    return chunks


def pcm_to_wav(pcm: bytes) -> bytes:
    """Envuelve PCM s16le 16 kHz mono en un WAV (Speech lo detecta solo)."""
    buf = io.BytesIO()
    with wave.open(buf, "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(PCM_SAMPLE_RATE)
        w.writeframes(pcm)
    return buf.getvalue()


async def decode_to_pcm(audio_content: bytes) -> bytes:
    """Decodifica cualquier audio (webm/opus del navegador) a PCM s16le 16 kHz mono con ffmpeg."""
    ffmpeg = shutil.which("ffmpeg")
    if not ffmpeg:
        raise FastTranscriptionUnavailable("ffmpeg no está instalado en el PATH del servicio")
    proc = await asyncio.create_subprocess_exec(
        ffmpeg, "-nostdin", "-loglevel", "error", "-i", "pipe:0",
        "-vn", "-ac", "1", "-ar", str(PCM_SAMPLE_RATE), "-f", "s16le", "pipe:1",
        stdin=asyncio.subprocess.PIPE,
        stdout=asyncio.subprocess.PIPE,
        stderr=asyncio.subprocess.PIPE,
    )
    try:
        out, err = await asyncio.wait_for(
            proc.communicate(audio_content), timeout=FFMPEG_TIMEOUT_SECONDS
        )
    except TimeoutError as e:
        proc.kill()
        raise FastTranscriptionUnavailable("ffmpeg tardó demasiado en decodificar el audio") from e
    if proc.returncode != 0 or not out:
        raise FastTranscriptionUnavailable(
            f"ffmpeg no pudo decodificar el audio: {err.decode(errors='replace')[:200]}"
        )
    return out


class SpeechToTextService:
    """Wrapper for Cloud Speech-to-Text v2."""

    def __init__(self) -> None:
        self.client = speech.SpeechAsyncClient()
        self.recognizer = (
            f"projects/{settings.gcp_project_id}/locations/global/recognizers/_"
        )

    def _fast_client_and_recognizer(self) -> tuple[speech.SpeechAsyncClient, str]:
        """Cliente del endpoint regional del modelo rápido (chirp_3 no vive en `global`)."""
        location = settings.stt_fast_location or "global"
        recognizer = f"projects/{settings.gcp_project_id}/locations/{location}/recognizers/_"
        if location == "global":
            return self.client, recognizer
        if getattr(self, "_fast_client", None) is None:
            self._fast_client = speech.SpeechAsyncClient(
                client_options=ClientOptions(api_endpoint=f"{location}-speech.googleapis.com")
            )
        return self._fast_client, recognizer

    async def transcribe_fast(self, audio_content: bytes, language_code: str = "es-MX") -> str:
        """Transcribe en segundos: tramos < 60 s reconocidos en paralelo con la API síncrona.

        Lanza FastTranscriptionUnavailable (o el error de Speech) si no puede; quien llama
        debe caer entonces a `transcribe`, que conserva el comportamiento anterior.
        """
        if not settings.stt_fast_enabled:
            raise FastTranscriptionUnavailable("STT_FAST_ENABLED=false")
        if len(audio_content) > settings.stt_fast_max_bytes:
            raise FastTranscriptionUnavailable("audio demasiado grande para el camino rápido")

        pcm = await decode_to_pcm(audio_content)
        chunks = split_pcm_on_silence(pcm, settings.stt_fast_chunk_seconds)
        client, recognizer = self._fast_client_and_recognizer()
        config = speech.RecognitionConfig(
            auto_decoding_config=speech.AutoDetectDecodingConfig(),
            language_codes=[language_code],
            model=settings.stt_fast_model,
            features=speech.RecognitionFeatures(enable_automatic_punctuation=True),
        )
        gate = asyncio.Semaphore(max(1, settings.stt_fast_concurrency))

        async def recognize(chunk: bytes) -> str:
            async with gate:
                response = await client.recognize(
                    request=speech.RecognizeRequest(
                        recognizer=recognizer, config=config, content=pcm_to_wav(chunk)
                    )
                )
            return " ".join(
                r.alternatives[0].transcript.strip() for r in response.results if r.alternatives
            )

        # gather conserva el orden de los tramos; si uno falla, falla todo (y se usa `transcribe`).
        parts = await asyncio.gather(*(recognize(c) for c in chunks))
        transcript = " ".join(p for p in parts if p)
        logger.info(
            "transcription_fast_completed",
            length=len(transcript),
            chunks=len(chunks),
            audio_seconds=round(len(pcm) / PCM_BYTES_PER_SECOND, 1),
            model=settings.stt_fast_model,
        )
        return transcript

    def _build_config(self, language_code: str) -> speech.RecognitionConfig:
        return speech.RecognitionConfig(
            auto_decoding_config=speech.AutoDetectDecodingConfig(),
            language_codes=[language_code],
            model="latest_long",
            features=speech.RecognitionFeatures(
                enable_automatic_punctuation=True,
                enable_word_time_offsets=True,
            ),
        )

    async def transcribe(
        self,
        audio_content: bytes,
        language_code: str = "es-MX",
        audio_gcs_uri: str | None = None,
    ) -> str:
        """Transcribe audio.

        Si audio > 450 KB (~60 seg) y se proporciona audio_gcs_uri, usa
        batch_recognize (sin límite práctico). Si no, sync recognize.
        """
        is_long = len(audio_content) > SYNC_AUDIO_BYTES_THRESHOLD

        if is_long and audio_gcs_uri:
            return await self._transcribe_long(audio_gcs_uri, language_code)

        config = self._build_config(language_code)
        request = speech.RecognizeRequest(
            recognizer=self.recognizer,
            config=config,
            content=audio_content,
        )
        response = await self.client.recognize(request=request)
        parts = [r.alternatives[0].transcript for r in response.results if r.alternatives]
        transcript = " ".join(parts)
        logger.info("transcription_sync_completed", length=len(transcript))
        return transcript

    async def _transcribe_long(self, gcs_uri: str, language_code: str) -> str:
        """Transcripción larga via Speech v2 BatchRecognize (lee desde GCS)."""
        config = self._build_config(language_code)
        request = speech.BatchRecognizeRequest(
            recognizer=self.recognizer,
            config=config,
            files=[speech.BatchRecognizeFileMetadata(uri=gcs_uri)],
            recognition_output_config=speech.RecognitionOutputConfig(
                inline_response_config=speech.InlineOutputConfig(),
            ),
        )

        logger.info("transcription_batch_started", gcs_uri=gcs_uri)
        operation = await self.client.batch_recognize(request=request)
        response = await operation.result(timeout=900)  # 15 min max wait

        parts: list[str] = []
        for file_uri, file_result in response.results.items():
            # Un error por archivo (permisos de GCS, audio ilegible) NO levanta excepción en la
            # operación: llega aquí. Antes se ignoraba y el dictado seguía con texto vacío.
            if file_result.error and file_result.error.code:
                logger.error(
                    "transcription_batch_file_error",
                    gcs_uri=file_uri,
                    code=file_result.error.code,
                    message=file_result.error.message,
                )
                raise RuntimeError(
                    f"Speech-to-Text no pudo leer el audio ({file_result.error.code}): "
                    f"{file_result.error.message}"
                )
            if not file_result.transcript:
                continue
            for r in file_result.transcript.results:
                if r.alternatives:
                    parts.append(r.alternatives[0].transcript)

        transcript = " ".join(parts)
        logger.info("transcription_batch_completed", length=len(transcript))
        return transcript
