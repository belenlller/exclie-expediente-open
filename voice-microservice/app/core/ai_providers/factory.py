"""Factory for AI provider selection with fallback."""
from collections.abc import AsyncIterator

from google.cloud import secretmanager
from tenacity import retry, stop_after_attempt, wait_exponential

from app.config import get_settings
from app.core.ai_providers.anthropic_provider import AnthropicProvider
from app.core.ai_providers.base import AIProvider, AIResponse, Message
from app.core.ai_providers.gemini_provider import GeminiProvider
from app.core.ai_providers.vertex_gemini_provider import VertexGeminiProvider
from app.utils.logging import get_logger

logger = get_logger(__name__)
settings = get_settings()


def _get_secret(secret_name: str) -> str:
    """Fetch secret from Secret Manager."""
    client = secretmanager.SecretManagerServiceClient()
    name = f"projects/{settings.gcp_project_id}/secrets/{secret_name}/versions/latest"
    response = client.access_secret_version(request={"name": name})
    return response.payload.data.decode("UTF-8")


def get_provider(name: str) -> AIProvider:
    """Get provider by name."""
    if name == "anthropic":
        api_key = _get_secret("anthropic-api-key")
        return AnthropicProvider(api_key=api_key, model=settings.anthropic_model)
    if name == "gemini":
        api_key = _get_secret("gemini-api-key")
        return GeminiProvider(api_key=api_key, model=settings.gemini_model)
    raise ValueError(f"Unknown provider: {name}")


class AIProviderRouter:
    """Routes requests to primary provider with fallback."""

    def __init__(self) -> None:
        self.primary = get_provider(settings.ai_provider_primary)
        self.fallback = get_provider(settings.ai_provider_fallback)

    @retry(stop=stop_after_attempt(3), wait=wait_exponential(min=1, max=10))
    async def complete(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AIResponse:
        """Try primary, fallback on failure."""
        try:
            response = await self.primary.complete(
                messages=messages,
                system_prompt=system_prompt,
                max_tokens=max_tokens,
                temperature=temperature,
            )
            logger.info(
                "ai_completion_success",
                provider=self.primary.provider_name,
                latency_ms=response.latency_ms,
                tokens=response.tokens_used,
            )
            return response
        except Exception as e:  # noqa: BLE001
            logger.warning(
                "primary_provider_failed",
                provider=self.primary.provider_name,
                error=str(e),
            )
            response = await self.fallback.complete(
                messages=messages,
                system_prompt=system_prompt,
                max_tokens=max_tokens,
                temperature=temperature,
            )
            logger.info(
                "ai_completion_fallback_success",
                provider=self.fallback.provider_name,
                latency_ms=response.latency_ms,
            )
            return response

    async def stream(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AsyncIterator[str]:
        """Streaming with fallback."""
        try:
            async for chunk in self.primary.stream(
                messages, system_prompt, max_tokens, temperature
            ):
                yield chunk
        except Exception as e:  # noqa: BLE001
            logger.warning("stream_primary_failed", error=str(e))
            async for chunk in self.fallback.stream(
                messages, system_prompt, max_tokens, temperature
            ):
                yield chunk

    async def analyze_image(
        self,
        image_data: bytes,
        image_mime: str,
        prompt: str,
        system_prompt: str | None = None,
    ) -> AIResponse:
        """Image analysis with fallback."""
        try:
            return await self.primary.analyze_image(
                image_data, image_mime, prompt, system_prompt
            )
        except Exception as e:  # noqa: BLE001
            logger.warning("vision_primary_failed", error=str(e))
            return await self.fallback.analyze_image(
                image_data, image_mime, prompt, system_prompt
            )


_router: AIProviderRouter | None = None


def get_ai_router() -> AIProviderRouter:
    """Get singleton AI router."""
    global _router
    if _router is None:
        _router = AIProviderRouter()
    return _router


class DictationLLM:
    """Modelo que estructura el dictado: el rápido primero y, si falla, el camino anterior.

    El router anterior (y sus llaves de Secret Manager) solo se construye si hace falta.
    """

    def __init__(self, fast: AIProvider | None) -> None:
        self.fast = fast

    async def complete(
        self,
        messages: list[Message],
        system_prompt: str | None = None,
        max_tokens: int = 4096,
        temperature: float = 0.1,
    ) -> AIResponse:
        if self.fast is not None:
            try:
                response = await self.fast.complete(
                    messages=messages,
                    system_prompt=system_prompt,
                    max_tokens=max_tokens,
                    temperature=temperature,
                )
                logger.info(
                    "ai_completion_success",
                    provider=self.fast.provider_name,
                    model=self.fast.model_name,
                    latency_ms=response.latency_ms,
                    tokens=response.tokens_used,
                )
                return response
            except Exception as e:  # noqa: BLE001
                logger.warning(
                    "dictation_fast_llm_failed",
                    provider=self.fast.provider_name,
                    model=self.fast.model_name,
                    error=str(e)[:300],
                )
        return await get_ai_router().complete(
            messages=messages,
            system_prompt=system_prompt,
            max_tokens=max_tokens,
            temperature=temperature,
        )


def build_dictation_provider() -> AIProvider | None:
    """Proveedor rápido del dictado según la configuración; None = usar solo el router anterior."""
    if settings.dictation_llm_provider.strip().lower() != "vertex-gemini":
        return None
    if not settings.dictation_model.strip():
        return None
    return VertexGeminiProvider(
        project_id=settings.gcp_project_id,
        model=settings.dictation_model.strip(),
        location=settings.dictation_vertex_location,
        thinking_level=settings.dictation_thinking_level,
        json_output=True,
        timeout_seconds=settings.dictation_llm_timeout_seconds,
    )


_dictation_llm: DictationLLM | None = None


def get_dictation_llm() -> DictationLLM:
    """Get singleton dictation LLM (rápido + respaldo)."""
    global _dictation_llm
    if _dictation_llm is None:
        _dictation_llm = DictationLLM(build_dictation_provider())
    return _dictation_llm
