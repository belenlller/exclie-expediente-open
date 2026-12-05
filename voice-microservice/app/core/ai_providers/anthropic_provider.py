"""Anthropic Claude provider implementation."""
import base64
import time
from collections.abc import AsyncIterator

from anthropic import AsyncAnthropic

from app.core.ai_providers.base import AIProvider, AIResponse, Message
from app.utils.logging import get_logger

logger = get_logger(__name__)


class AnthropicProvider(AIProvider):
    """Claude Opus 4.7 provider via Anthropic API."""

    def __init__(self, api_key: str, model: str = "claude-opus-4-7") -> None:
        self.client = AsyncAnthropic(api_key=api_key)
        self._model = model

    @property
    def provider_name(self) -> str:
        return "anthropic"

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
        """Single completion with Claude."""
        start = time.time()

        anthropic_messages = [
            {"role": msg.role, "content": msg.content} for msg in messages
        ]

        response = await self.client.messages.create(
            model=self._model,
            max_tokens=max_tokens,
            temperature=temperature,
            system=system_prompt or "",
            messages=anthropic_messages,
        )

        latency = int((time.time() - start) * 1000)
        content = response.content[0].text if response.content else ""

        input_tokens = int(response.usage.input_tokens or 0)
        output_tokens = int(response.usage.output_tokens or 0)

        return AIResponse(
            content=content,
            model=self._model,
            provider=self.provider_name,
            tokens_used=input_tokens + output_tokens,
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
        anthropic_messages = [
            {"role": msg.role, "content": msg.content} for msg in messages
        ]

        async with self.client.messages.stream(
            model=self._model,
            max_tokens=max_tokens,
            temperature=temperature,
            system=system_prompt or "",
            messages=anthropic_messages,
        ) as stream:
            async for text in stream.text_stream:
                yield text

    async def analyze_image(
        self,
        image_data: bytes,
        image_mime: str,
        prompt: str,
        system_prompt: str | None = None,
    ) -> AIResponse:
        """Image analysis with Claude vision."""
        start = time.time()

        encoded = base64.standard_b64encode(image_data).decode("utf-8")

        response = await self.client.messages.create(
            model=self._model,
            max_tokens=4096,
            temperature=0.1,
            system=system_prompt or "",
            messages=[
                {
                    "role": "user",
                    "content": [
                        {
                            "type": "image",
                            "source": {
                                "type": "base64",
                                "media_type": image_mime,
                                "data": encoded,
                            },
                        },
                        {"type": "text", "text": prompt},
                    ],
                }
            ],
        )

        latency = int((time.time() - start) * 1000)
        content = response.content[0].text if response.content else ""

        input_tokens = int(response.usage.input_tokens or 0)
        output_tokens = int(response.usage.output_tokens or 0)

        return AIResponse(
            content=content,
            model=self._model,
            provider=self.provider_name,
            tokens_used=input_tokens + output_tokens,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency,
        )
