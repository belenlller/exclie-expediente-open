"""Cloud Text-to-Speech wrapper."""
from google.cloud import texttospeech

from app.config import get_settings
from app.utils.logging import get_logger

logger = get_logger(__name__)
settings = get_settings()


class TextToSpeechService:
    """Wrapper for Cloud Text-to-Speech."""

    def __init__(self) -> None:
        self.client = texttospeech.TextToSpeechAsyncClient()

    async def synthesize(
        self,
        text: str,
        language_code: str = "es-MX",
        voice_name: str = "es-MX-Wavenet-A",
    ) -> bytes:
        """Synthesize text to audio bytes."""
        synthesis_input = texttospeech.SynthesisInput(text=text)

        voice = texttospeech.VoiceSelectionParams(
            language_code=language_code,
            name=voice_name,
        )

        audio_config = texttospeech.AudioConfig(
            audio_encoding=texttospeech.AudioEncoding.MP3,
            speaking_rate=1.0,
            pitch=0.0,
        )

        response = await self.client.synthesize_speech(
            input=synthesis_input,
            voice=voice,
            audio_config=audio_config,
        )

        logger.info(
            "tts_synthesized",
            text_length=len(text),
            audio_size=len(response.audio_content),
        )
        return response.audio_content
