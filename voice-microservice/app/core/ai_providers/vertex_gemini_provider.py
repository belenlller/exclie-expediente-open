"""Gemini servido por Vertex AI (cuenta de servicio, sin llave directa).

Mismo canal que usa el EMR para datos de pacientes (`App\\Ai\\Vertex\\VertexGemini`): billing y
contrato de Google Cloud. A diferencia de `GeminiProvider` (SDK viejo con llave de AI Studio),
aquí se controla el razonamiento previo (`thinkingLevel`) y se pide JSON nativo, que es lo que
baja el estructurado del dictado de 24-40 s a 6-11 s.
"""
import asyncio
import base64
import time
from collections.abc import AsyncIterator
from typing import Any

import google.auth
import google.auth.transport.requests
import httpx

from app.core.ai_providers.base import AIProvider, AIResponse, Message
from app.utils.logging import get_logger

logger = get_logger(__name__)

_SCOPES = ["https://www.googleapis.com/auth/cloud-platform"]


class VertexGeminiProvider(AIProvider):
    """Gemini vía Vertex AI `generateContent` (REST)."""

    def __init__(
        self,
        project_id: str,
        model: str,
        location: str = "global",
        thinking_level: str | None = None,
        json_output: bool = False,
        timeout_seconds: float = 90.0,
    ) -> None:
        self._project_id = project_id
        self._model = model
        self._location = location or "global"
        self._thinking_level = (thinking_level or "").strip() or None
        self._json_output = json_output
        self._timeout = timeout_seconds
        self._credentials: Any = None

    @property
    def provider_name(self) -> str:
        return "vertex-gemini"

    @property
    def model_name(self) -> str:
        return self._model

    def _url(self) -> str:
        host = (
            "aiplatform.googleapis.com"
            if self._location == "global"
            else f"{self._location}-aiplatform.googleapis.com"
        )
        return (
            f"https://{host}/v1/projects/{self._project_id}/locations/{self._location}"
            f"/publishers/google/models/{self._model}:generateContent"
        )

    def _refresh_token(self) -> str:
        if self._credentials is None:
            self._credentials, _ = google.auth.default(scopes=_SCOPES)
        if not self._credentials.valid:
            self._credentials.refresh(google.auth.transport.requests.Request())
        return str(self._credentials.token)

    async def _access_token(self) -> str:
        # El refresco es E/S bloqueante (una vez por hora): fuera del event loop.
        return await asyncio.to_thread(self._refresh_token)

    def _body(
        self,
        contents: list[dict[str, Any]],
        system_prompt: str | None,
        max_tokens: int,
        temperature: float,
    ) -> dict[str, Any]:
        generation: dict[str, Any] = {"maxOutputTokens": max_tokens, "temperature": temperature}
        if self._json_output:
            generation["responseMimeType"] = "application/json"
        if self._thinking_level:
            generation["thinkingConfig"] = {"thinkingLevel": self._thinking_level}
        body: dict[str, Any] = {"contents": contents, "generationConfig": generation}
        if system_prompt:
            body["systemInstruction"] = {"parts": [{"text": system_prompt}]}
        return body

    async def _generate(self, body: dict[str, Any]) -> AIResponse:
        start = time.time()
        token = await self._access_token()
        async with httpx.AsyncClient(timeout=self._timeout) as client:
            response = await client.post(
                self._url(), headers={"Authorization": f"Bearer {token}"}, json=body
            )
        if response.status_code != 200:
            # El cuerpo del error de Vertex no lleva datos del paciente (solo el motivo).
            raise RuntimeError(
                f"Vertex Gemini {self._model} respondió HTTP {response.status_code}: "
                f"{response.text[:300]}"
            )
        data = response.json()
        candidates = data.get("candidates") or []
        if not candidates:
            raise RuntimeError(f"Vertex Gemini {self._model} no devolvió candidatos")
        candidate = candidates[0]
        parts = (candidate.get("content") or {}).get("parts") or []
        content = "".join(p.get("text", "") for p in parts if not p.get("thought"))
        finish = candidate.get("finishReason")
        if not content.strip() or finish == "MAX_TOKENS":
            raise RuntimeError(
                f"Vertex Gemini {self._model} devolvió una respuesta vacía o cortada ({finish})"
            )

        usage = data.get("usageMetadata") or {}
        input_tokens = int(usage.get("promptTokenCount") or 0)
        # Google cobra el razonamiento como salida: se suma para que el cobro de créditos cuadre.
        output_tokens = int(usage.get("candidatesTokenCount") or 0) + int(
            usage.get("thoughtsTokenCount") or 0
        )
        return AIResponse(
            content=content,
            model=self._model,
            provider=self.provider_name,
            tokens_used=int(usage.get("totalTokenCount") or (input_tokens + output_tokens)),
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=int((time.time() - start) * 1000),
        )

    async def complete(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AIResponse:
        """Single completion with Gemini on Vertex."""
        contents = [
            {
                "role": "user" if msg.role == "user" else "model",
                "parts": [{"text": msg.content}],
            }
            for msg in messages
        ]
        return await self._generate(self._body(contents, system_prompt, max_tokens, temperature))

    async def stream(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AsyncIterator[str]:
        """El dictado no usa streaming todavía: entrega la respuesta completa en un solo trozo."""
        response = await self.complete(messages, system_prompt, max_tokens, temperature)
        yield response.content

    async def analyze_image(
        self,
        image_data: bytes,
        image_mime: str,
        prompt: str,
        system_prompt: str | None = None,
    ) -> AIResponse:
        """Image analysis with Gemini on Vertex."""
        contents = [
            {
                "role": "user",
                "parts": [
                    {
                        "inlineData": {
                            "mimeType": image_mime,
                            "data": base64.standard_b64encode(image_data).decode("ascii"),
                        }
                    },
                    {"text": prompt},
                ],
            }
        ]
        return await self._generate(self._body(contents, system_prompt, 4096, 0.1))
