"""FastAPI application entry point."""
from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware

from app.api import health_routes, voice_routes
from app.config import get_settings
from app.utils.logging import configure_logging, get_logger


settings = get_settings()
configure_logging(
    level=settings.log_level,
    env=settings.app_env,
    cloud_logging_enabled=settings.cloud_logging_enabled,
)
logger = get_logger(__name__)


@asynccontextmanager
async def lifespan(app: FastAPI) -> AsyncIterator[None]:
    """Application lifecycle management."""
    logger.info("starting_application", app=settings.app_name, env=settings.app_env)
    yield
    logger.info("shutting_down_application")


app = FastAPI(
    title="Exclie Voice Microservice",
    description="AI-powered medical dictation and radiology assistance",
    version="1.0.0",
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=[o.strip() for o in settings.cors_allowed_origins.split(",") if o.strip()],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

app.include_router(health_routes.router, tags=["health"])
app.include_router(voice_routes.router, prefix="/api/voice", tags=["voice"])


if __name__ == "__main__":
    import uvicorn
    uvicorn.run("app.main:app", host="0.0.0.0", port=settings.port, reload=False)
