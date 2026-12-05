# Exclie Voice Microservice

Microservicio en Python para el **dictado inteligente** de notas y el **asistente de radiología** del expediente.
Es independiente de la aplicación Laravel: habla con ella por su API interna con un JWT firmado y no toca la base de
datos.

## Qué usa

- Python 3.11 con FastAPI y uvicorn.
- Modelos de lenguaje por API (Claude de Anthropic o Gemini de Google, directo o por Vertex AI), con las llaves de
  cada instalación.
- Google Cloud: Speech-to-Text, Text-to-Speech, Cloud Storage (audio y documentos), Secret Manager (secreto del JWT y
  llaves de los proveedores) y, opcional, Cloud Logging. Todo con el proyecto y la cuenta de servicio de cada
  instalación (`GCP_PROJECT_ID`, `GOOGLE_APPLICATION_CREDENTIALS`).

## Desarrollo local

```bash
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements-dev.txt
cp .env.example .env      # llenar proyecto, buckets, orígenes permitidos y la URL de la app
uvicorn app.main:app --reload
```

`CORS_ALLOWED_ORIGINS` lleva el origen de la aplicación Laravel; en la app, `EXCLIE_VOICE_URL` apunta a este servicio
y `EXCLIE_INTERNAL_JWT_SECRET` es el mismo secreto que lee este servicio de Secret Manager.

## Aviso

El dictado es apoyo: transcribe y propone una estructura que el médico revisa, corrige y firma. No es un dispositivo
médico ni está certificado como tal. El audio y el texto viajan a los proveedores de nube que configure cada
instalación.
