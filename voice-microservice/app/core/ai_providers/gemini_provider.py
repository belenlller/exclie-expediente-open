"""Google Gemini provider implementation."""
import io
import time
from collections.abc import AsyncIterator

import google.generativeai as genai
from PIL import Image

from app.core.ai_providers.base import AIProvider, AIResponse, Message
from app.utils.logging import get_logger

logger = get_logger(__name__)


class GeminiProvider(AIProvider):
    """Gemini 3.1 Pro provider via Google Generative AI API."""

    def __init__(self, api_key: str, model: str = "gemini-3.5-flash") -> None:
        genai.configure(api_key=api_key)
        self.client = genai.GenerativeModel(model)
        self._model = model

    @property
    def provider_name(self) -> str:
        return "gemini"

    @property
    def model_name(self) -> str:
        return self._model

    async def complete(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AIResponse:
        """Single completion with Gemini."""
        start = time.time()

        full_prompt = ""
        if system_prompt:
            full_prompt = f"{system_prompt}\n\n"

        for msg in messages:
            prefix = "User" if msg.role == "user" else "Assistant"
            full_prompt += f"{prefix}: {msg.content}\n\n"

        response = await self.client.generate_content_async(
            full_prompt,
            generation_config={
                "max_output_tokens": max_tokens,
                "temperature": temperature,
            },
        )

        latency = int((time.time() - start) * 1000)
        content = response.text or ""
        usage = getattr(response, "usage_metadata", None)
        input_tokens = int(getattr(usage, "prompt_token_count", 0) or 0) if usage else 0
        output_tokens = int(getattr(usage, "candidates_token_count", 0) or 0) if usage else 0
        tokens = int(getattr(usage, "total_token_count", input_tokens + output_tokens) or 0) if usage else 0

        return AIResponse(
            content=content,
            model=self._model,
            provider=self.provider_name,
            tokens_used=tokens,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency,
        )

    async def stream(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AsyncIterator[str]:
        """Streaming completion."""
        full_prompt = ""
        if system_prompt:
            full_prompt = f"{system_prompt}\n\n"

        for msg in messages:
            prefix = "User" if msg.role == "user" else "Assistant"
            full_prompt += f"{prefix}: {msg.content}\n\n"

        response = await self.client.generate_content_async(
            full_prompt,
            generation_config={"max_output_tokens": max_tokens, "temperature": temperature},
            stream=True,
        )

        async for chunk in response:
            if chunk.text:
                yield chunk.text

    async def analyze_image(
        self,
        image_data: bytes,
        image_mime: str,
        prompt: str,
        system_prompt: str | None = None,
    ) -> AIResponse:
        """Image analysis with Gemini Vision."""
        start = time.time()

        image = Image.open(io.BytesIO(image_data))
        full_prompt = f"{system_prompt}\n\n{prompt}" if system_prompt else prompt

        response = await self.client.generate_content_async(
            [full_prompt, image],
            generation_config={"max_output_tokens": 4096, "temperature": 0.1},
        )

        latency = int((time.time() - start) * 1000)
        content = response.text or ""
        usage = getattr(response, "usage_metadata", None)
        input_tokens = int(getattr(usage, "prompt_token_count", 0) or 0) if usage else 0
        output_tokens = int(getattr(usage, "candidates_token_count", 0) or 0) if usage else 0
        tokens = int(getattr(usage, "total_token_count", input_tokens + output_tokens) or 0) if usage else 0

        return AIResponse(
            content=content,
            model=self._model,
            provider=self.provider_name,
            tokens_used=tokens,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency,
        )
