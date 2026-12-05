"""Structured logging configuration."""
import logging
import sys
from typing import Any

import structlog
from google.cloud import logging as cloud_logging


def configure_logging(
    level: str = "INFO",
    env: str = "production",
    cloud_logging_enabled: bool = False,
) -> None:
    """Configure structured logging for the application.

    Siempre a stdout (el gestor de servicios del servidor lo guarda).
    Antes, en producción, setup_logging() de Cloud Logging dejaba al root logger con su handler
    y el basicConfig de abajo ya no hacía nada: los errores de la app solo iban a Google y en el
    servidor no quedaba ni el traceback. Cloud Logging queda opcional (CLOUD_LOGGING_ENABLED).
    """
    logging.basicConfig(
        level=level,
        format="%(message)s",
        stream=sys.stdout,
    )

    if env == "production" and cloud_logging_enabled:
        try:
            client = cloud_logging.Client()
            client.setup_logging()
        except Exception:  # noqa: BLE001
            pass

    structlog.configure(
        processors=[
            structlog.stdlib.add_log_level,
            structlog.stdlib.add_logger_name,
            structlog.processors.TimeStamper(fmt="iso"),
            structlog.processors.StackInfoRenderer(),
            structlog.processors.format_exc_info,
            structlog.processors.JSONRenderer(),
        ],
        context_class=dict,
        logger_factory=structlog.stdlib.LoggerFactory(),
        cache_logger_on_first_use=True,
    )


def get_logger(name: str) -> Any:
    """Get a structured logger instance."""
    return structlog.get_logger(name)
