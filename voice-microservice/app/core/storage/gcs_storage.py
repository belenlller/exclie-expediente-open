"""Google Cloud Storage operations."""
from datetime import UTC, datetime, timedelta

import google.auth
from google.cloud import storage

from app.config import get_settings
from app.utils.logging import get_logger

logger = get_logger(__name__)
settings = get_settings()


class GCSStorageService:
    """Wrapper for GCS operations."""

    def __init__(self) -> None:
        _creds, _proj = google.auth.default()
        self.client = storage.Client(project=settings.gcp_project_id, credentials=_creds)

    def upload_audio(
        self,
        audio_bytes: bytes,
        session_id: str,
        consultation_id: int | None = None,
    ) -> str:
        """Upload audio to dictation bucket. Returns GCS URI."""
        bucket = self.client.bucket(settings.gcs_dictation_audio_bucket)
        timestamp = datetime.now(UTC).strftime("%Y%m%d-%H%M%S")
        blob_name = (
            f"consultations/{consultation_id or 'no-id'}/{session_id}-{timestamp}.webm"
        )
        blob = bucket.blob(blob_name)

        blob.upload_from_string(audio_bytes, content_type="audio/webm")

        gcs_uri = f"gs://{settings.gcs_dictation_audio_bucket}/{blob_name}"
        logger.info("audio_uploaded", uri=gcs_uri, size=len(audio_bytes))
        return gcs_uri

    def upload_document(
        self,
        document_bytes: bytes,
        document_type: str,
        consultation_id: int,
        content_type: str = "application/pdf",
    ) -> str:
        """Upload generated document to docs bucket."""
        bucket = self.client.bucket(settings.gcs_generated_docs_bucket)
        timestamp = datetime.now(UTC).strftime("%Y%m%d-%H%M%S")
        blob_name = f"consultations/{consultation_id}/{document_type}-{timestamp}.pdf"
        blob = bucket.blob(blob_name)

        blob.upload_from_string(document_bytes, content_type=content_type)

        gcs_uri = f"gs://{settings.gcs_generated_docs_bucket}/{blob_name}"
        logger.info("document_uploaded", uri=gcs_uri, type=document_type)
        return gcs_uri

    def generate_signed_url(self, gcs_uri: str, expiration_minutes: int = 60) -> str:
        """Generate signed URL for temporary access."""
        path = gcs_uri.replace("gs://", "")
        bucket_name, blob_name = path.split("/", 1)
        blob = self.client.bucket(bucket_name).blob(blob_name)

        return blob.generate_signed_url(
            expiration=timedelta(minutes=expiration_minutes),
            method="GET",
        )
