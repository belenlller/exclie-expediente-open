"""HTTP client for Exclie Laravel API."""
from datetime import UTC, datetime, timedelta
from functools import lru_cache
from typing import Any

import httpx
from google.cloud import secretmanager
from jose import jwt

from app.config import get_settings
from app.utils.logging import get_logger

logger = get_logger(__name__)
settings = get_settings()


@lru_cache(maxsize=1)
def _get_jwt_secret() -> str:
    """Fetch JWT signing secret from Secret Manager (cached: ahorra ~0.4 s por dictado)."""
    client = secretmanager.SecretManagerServiceClient()
    name = (
        f"projects/{settings.gcp_project_id}/secrets/"
        f"{settings.exclie_jwt_secret_name}/versions/latest"
    )
    response = client.access_secret_version(request={"name": name})
    return response.payload.data.decode("UTF-8")


def _generate_token(user_id: int) -> str:
    """Generate JWT for inter-service auth."""
    secret = _get_jwt_secret()
    now = datetime.now(UTC)
    payload = {
        "iss": "exclie-voice-microservice",
        "sub": str(user_id),
        "exp": now + timedelta(minutes=settings.jwt_expiration_minutes),
        "iat": now,
    }
    return jwt.encode(payload, secret, algorithm=settings.jwt_algorithm)


class ExclieAPIClient:
    """Client for Exclie Laravel API internal endpoints."""

    def __init__(self, user_id: int) -> None:
        self.base_url = f"{settings.exclie_api_url}{settings.exclie_api_internal_path}"
        self.user_id = user_id
        self._token: str | None = None

    def _headers(self) -> dict[str, str]:
        if not self._token:
            self._token = _generate_token(self.user_id)
        return {
            "Authorization": f"Bearer {self._token}",
            "Content-Type": "application/json",
            "Accept": "application/json",
        }

    async def get_patient_context(self, patient_id: int) -> dict[str, Any]:
        """Fetch full patient context for AI consumption."""
        async with httpx.AsyncClient(timeout=30.0) as client:
            response = await client.get(
                f"{self.base_url}/patients/{patient_id}/context",
                headers=self._headers(),
            )
            response.raise_for_status()
            return response.json()

    async def save_dictation_session(
        self,
        consultation_id: int,
        session_data: dict[str, Any],
    ) -> dict[str, Any]:
        """Save voice dictation session results back to Exclie."""
        async with httpx.AsyncClient(timeout=30.0) as client:
            response = await client.post(
                f"{self.base_url}/consultations/{consultation_id}/voice-dictation",
                headers=self._headers(),
                json=session_data,
            )
            response.raise_for_status()
            return response.json()

    async def save_radiology_report(
        self,
        study_id: int,
        report_data: dict[str, Any],
    ) -> dict[str, Any]:
        """Save radiology AI report back to Exclie."""
        async with httpx.AsyncClient(timeout=30.0) as client:
            response = await client.post(
                f"{self.base_url}/radiology-studies/{study_id}/ai-report",
                headers=self._headers(),
                json=report_data,
            )
            response.raise_for_status()
            return response.json()

    async def track_ai_usage(
        self,
        feature: str,
        model_string: str,
        input_tokens: int,
        output_tokens: int,
        response_ms: int = 0,
        context: str | None = None,
    ) -> None:
        """Reportar consumo de IA al sistema de créditos de Laravel.

        Fail-safe: si Laravel no responde no se interrumpe el flujo clínico,
        solo registramos warning para auditoría.
        """
        try:
            async with httpx.AsyncClient(timeout=10.0) as client:
                response = await client.post(
                    f"{self.base_url}/usage/track",
                    headers=self._headers(),
                    json={
                        "feature": feature,
                        "model_string": model_string,
                        "input_tokens": int(input_tokens),
                        "output_tokens": int(output_tokens),
                        "response_ms": int(response_ms),
                        "context": context,
                    },
                )
                response.raise_for_status()
        except Exception as e:  # noqa: BLE001
            logger.warning(
                "ai_usage_tracking_failed",
                error=str(e),
                feature=feature,
                model=model_string,
            )
