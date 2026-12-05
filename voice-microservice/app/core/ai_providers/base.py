"""Base class for AI providers."""
from abc import ABC, abstractmethod
from collections.abc import AsyncIterator

from pydantic import BaseModel


class Message(BaseModel):
    role: str  # "user" | "assistant" | "system"
    content: str


class AIResponse(BaseModel):
    content: str
    model: str
    provider: str
    tokens_used: int
    latency_ms: int
    # Desglose para tracking de créditos en Laravel.
    # Si el provider no los reporta, quedan en 0 (no se cobra).
    input_tokens: int = 0
    output_tokens: int = 0


class AIProvider(ABC):
    """Abstract base class for AI providers."""

    @abstractmethod
    async def complete(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AIResponse:
        """Single completion request."""
        raise NotImplementedError

    @abstractmethod
    def stream(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AsyncIterator[str]:
        """Streaming completion."""
        raise NotImplementedError

    @abstractmethod
    async def analyze_image(
        self,
        image_data: bytes,
        image_mime: str,
        prompt: str,
        system_prompt: str | None = None,
    ) -> AIResponse:
        """Vision/image analysis."""
        raise NotImplementedError

    @property
    @abstractmethod
    def provider_name(self) -> str:
        """Provider identifier."""
        raise NotImplementedError

    @property
    @abstractmethod
    def model_name(self) -> str:
        """Model identifier."""
        raise NotImplementedError
