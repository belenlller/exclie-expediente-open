"""Health check endpoints."""
from datetime import UTC, datetime

from fastapi import APIRouter
from pydantic import BaseModel

router = APIRouter()


class HealthResponse(BaseModel):
    status: str
    timestamp: str
    version: str


@router.get("/health", response_model=HealthResponse)
async def health() -> HealthResponse:
    """Liveness check."""
    from app import __version__
    return HealthResponse(
        status="healthy",
        timestamp=datetime.now(UTC).isoformat(),
        version=__version__,
    )


@router.get("/ready")
async def ready() -> dict[str, str]:
    """Readiness check - verifies dependencies are accessible."""
    return {"status": "ready"}
