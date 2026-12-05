"""Configuration management for Exclie Voice microservice."""
from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Application settings loaded from environment variables."""

    # Application
    app_name: str = "exclie-voice"
    app_env: str = "production"
    log_level: str = "INFO"
    port: int = 8000
    # Logs a Google Cloud Logging además de stdout. Apagado: producción vive en el servidor.
    cloud_logging_enabled: bool = False

    # Google Cloud
    gcp_project_id: str = ""
    gcp_location: str = "us-central1"

    # Buckets
    gcs_dictation_audio_bucket: str = ""
    gcs_voice_archive_bucket: str = ""
    gcs_generated_docs_bucket: str = ""

    # AI Providers
    ai_provider_primary: str = "anthropic"
    ai_provider_fallback: str = "gemini"
    anthropic_model: str = "claude-opus-4-7"
    # Debe coincidir con el `model_string` o `slug` registrado en la tabla
    # `ai_models` de Laravel para que AiUsageTracker pueda cobrar créditos.
    gemini_model: str = "gemini-3.5-flash"

    # Dictado: modelo que estructura la nota (Gemini en Vertex AI, con la cuenta de servicio).
    # DICTATION_LLM_PROVIDER="router" (o vacío) vuelve al camino anterior (primary/fallback de arriba).
    # Si Vertex falla, el dictado cae solo a ese camino anterior: nunca se queda sin modelo.
    dictation_llm_provider: str = "vertex-gemini"
    # Debe existir en `ai_models` de Laravel (model_string) para que se cobren los créditos.
    dictation_model: str = "gemini-3.8-flash"
    # Razonamiento previo de Gemini 3.x: "low" basta para estructurar un dictado (medido 2026-11-09:
    # 6 s contra 12 s con el nivel por defecto y 24-40 s con gemini-3.1-pro-preview). "" = por defecto.
    dictation_thinking_level: str = "low"
    dictation_vertex_location: str = "global"
    dictation_llm_timeout_seconds: float = 90.0

    # Exclie API
    exclie_api_url: str = "http://localhost:8000"
    # Orígenes permitidos (CORS), separados por coma: el dominio de la app Laravel.
    cors_allowed_origins: str = "http://localhost:8000"
    exclie_api_internal_path: str = "/api/internal/voice"
    exclie_jwt_secret_name: str = "exclie-internal-jwt-secret"

    # STT/TTS
    stt_language_code: str = "es-MX"
    stt_model: str = "medical_conversation"
    # Dictado: reconocimiento síncrono por tramos en paralelo (segundos) en vez de BatchRecognize
    # (que tardó 37 s con un audio de 50 s). STT_FAST_ENABLED=false vuelve al camino anterior;
    # si el rápido falla (sin ffmpeg, error de Speech) también se cae solo al anterior.
    stt_fast_enabled: bool = True
    stt_fast_model: str = "chirp_3"
    stt_fast_location: str = "us"
    stt_fast_chunk_seconds: int = 55
    stt_fast_concurrency: int = 6
    # Arriba de este tamaño (~40 min de webm/opus) el audio se va por BatchRecognize.
    stt_fast_max_bytes: int = 40_000_000
    tts_language_code: str = "es-MX"
    tts_voice_name: str = "es-MX-Wavenet-A"

    # Audio
    max_audio_duration_seconds: int = 600
    extended_audio_duration_seconds: int = 900
    audio_sample_rate: int = 16000

    # Auth
    jwt_algorithm: str = "HS256"
    jwt_expiration_minutes: int = 15

    model_config = SettingsConfigDict(env_file=".env", case_sensitive=False)


@lru_cache
def get_settings() -> Settings:
    """Cached settings instance."""
    return Settings()
