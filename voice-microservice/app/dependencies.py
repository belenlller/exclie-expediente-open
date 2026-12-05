"""FastAPI dependencies for auth and shared resources."""
from functools import lru_cache
from typing import Annotated

from fastapi import Header, HTTPException
from google.cloud import secretmanager
from jose import JWTError, jwt

from app.config import get_settings

settings = get_settings()


@lru_cache(maxsize=1)
def _get_jwt_secret() -> str:
    """Fetch JWT signing secret from Secret Manager (cached)."""
    client = secretmanager.SecretManagerServiceClient()
    name = (
        f"projects/{settings.gcp_project_id}"
        f"/secrets/{settings.exclie_jwt_secret_name}/versions/latest"
    )
    response = client.access_secret_version(request={"name": name})
    return response.payload.data.decode("UTF-8")


async def get_current_user_id(
    authorization: Annotated[str | None, Header()] = None,
) -> int:
    """Extract user_id from JWT in Authorization header."""
    if not authorization or not authorization.startswith("Bearer "):
        raise HTTPException(status_code=401, detail="Missing or invalid auth header")

    token = authorization.replace("Bearer ", "")
    try:
        secret = _get_jwt_secret()
        payload = jwt.decode(token, secret, algorithms=[settings.jwt_algorithm])
        user_id = payload.get("sub")
        if not user_id:
            raise HTTPException(status_code=401, detail="Invalid token claims")
        return int(user_id)
    except JWTError as e:
        raise HTTPException(status_code=401, detail=f"Invalid token: {e}") from e
