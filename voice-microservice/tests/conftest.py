"""Pytest fixtures shared across test modules."""
import pytest
from fastapi.testclient import TestClient

from app.main import app


@pytest.fixture
def client() -> TestClient:
    """Synchronous test client for FastAPI endpoints."""
    return TestClient(app)
