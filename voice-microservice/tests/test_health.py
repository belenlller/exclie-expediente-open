"""Tests for health and readiness endpoints."""


def test_health_endpoint(client) -> None:
    response = client.get("/health")
    assert response.status_code == 200
    data = response.json()
    assert data["status"] == "healthy"


def test_ready_endpoint(client) -> None:
    response = client.get("/ready")
    assert response.status_code == 200
