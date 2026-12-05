"""
Exclie Biosignal Engine — Microservicio FastAPI.
Procesa archivos binarios de bioseñales médicas (EEG, ECG, EMG, etc.)

Ejecutar con:
    uvicorn app.main:app --host 0.0.0.0 --port 8001 --reload
"""

import logging
from contextlib import asynccontextmanager

from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware

from app.schemas.biosignal import BiosignalResult, ProcessRequest, FilterRequest
from app.parsers.edf_parser import parse_edf
from app.parsers.eeg_parser import parse_eeg
from app.parsers.generic_parser import parse_generic
from app.filters.frequency import lowpass, highpass, notch, bandpass

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

# Formatos soportados: extensión → función parser
SUPPORTED_PARSERS = {
    # Formatos base
    "edf": parse_edf,
    "bdf": parse_edf,
    "eeg": parse_eeg,
    "ecg": parse_generic,
    # Formatos adicionales (MNE genérico)
    "gdf": parse_generic,
    "vhdr": parse_generic,
    "data": parse_generic,
    "lay": parse_generic,
    "cnt": parse_generic,
    "set": parse_generic,
    "snirf": parse_generic,
}


@asynccontextmanager
async def lifespan(app: FastAPI):
    """Startup/shutdown hooks."""
    logger.info("Biosignal Engine iniciado — formatos soportados: %s", list(SUPPORTED_PARSERS.keys()))
    yield
    logger.info("Biosignal Engine detenido")


app = FastAPI(
    title="Exclie Biosignal Engine",
    description="Microservicio de procesamiento de bioseñales médicas para Exclie EMR",
    version="1.0.0",
    lifespan=lifespan,
)

# CORS — permitir requests desde Laravel (mismo host, diferente puerto)
app.add_middleware(
    CORSMiddleware,
    allow_origins=["http://localhost:8000", "http://127.0.0.1:8000"],
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.get("/health")
async def health_check():
    """Endpoint de salud para monitoreo y circuit breaker."""
    return {"status": "ok", "service": "biosignal-engine", "formats": list(SUPPORTED_PARSERS.keys())}


@app.post("/api/v1/process", response_model=BiosignalResult)
async def process_biosignal(request: ProcessRequest):
    """
    Procesa un archivo de bioseñal.

    Recibe la ruta del archivo en GCS, lo descarga, procesa con MNE-Python,
    y retorna un BiosignalResult estandarizado.
    """
    file_type = request.file_type.lower().strip(".")

    parser = SUPPORTED_PARSERS.get(file_type)
    if not parser:
        raise HTTPException(
            status_code=400,
            detail=f"Formato '{file_type}' no soportado. Formatos disponibles: {list(SUPPORTED_PARSERS.keys())}",
        )

    try:
        logger.info(
            "Procesando archivo: type=%s, patient=%d, path=%s",
            file_type, request.patient_id, request.gcs_path,
        )
        result = parser(
            gcs_path=request.gcs_path,
            patient_id=request.patient_id,
            file_type=file_type,
        )
        logger.info(
            "Procesamiento exitoso: %d canales, %.1fs duración",
            len(result.channels), result.duration_seconds,
        )
        return result

    except FileNotFoundError as e:
        raise HTTPException(status_code=404, detail=str(e))
    except Exception as e:
        logger.exception("Error procesando archivo: %s", e)
        raise HTTPException(status_code=500, detail=f"Error de procesamiento: {str(e)}")


@app.post("/api/v1/filter")
async def apply_filter(request: FilterRequest):
    """
    Aplica un filtro digital a datos de un canal.

    Filtros disponibles: lowpass, highpass, notch, bandpass.
    """
    filter_type = request.filter_type.lower()

    try:
        if filter_type == "lowpass":
            if request.cutoff is None:
                raise HTTPException(status_code=400, detail="cutoff requerido para filtro lowpass")
            filtered = lowpass(request.data, request.sampling_rate, request.cutoff, request.order)

        elif filter_type == "highpass":
            if request.cutoff is None:
                raise HTTPException(status_code=400, detail="cutoff requerido para filtro highpass")
            filtered = highpass(request.data, request.sampling_rate, request.cutoff, request.order)

        elif filter_type == "notch":
            freq = request.notch_freq or 60.0
            filtered = notch(request.data, request.sampling_rate, freq)

        elif filter_type == "bandpass":
            if request.cutoff is None or request.notch_freq is None:
                raise HTTPException(
                    status_code=400,
                    detail="cutoff (low) y notch_freq (high) requeridos para bandpass",
                )
            filtered = bandpass(request.data, request.sampling_rate, request.cutoff, request.notch_freq)

        else:
            raise HTTPException(
                status_code=400,
                detail=f"Filtro '{filter_type}' no soportado. Disponibles: lowpass, highpass, notch, bandpass",
            )

        return {"filtered_data": filtered, "filter_type": filter_type, "samples": len(filtered)}

    except HTTPException:
        raise
    except Exception as e:
        logger.exception("Error aplicando filtro: %s", e)
        raise HTTPException(status_code=500, detail=f"Error en filtro: {str(e)}")


@app.get("/api/v1/formats")
async def list_formats():
    """Retorna la lista de formatos soportados actualmente."""
    return {
        "formats": [
            {"extension": ext, "description": _format_description(ext)}
            for ext in SUPPORTED_PARSERS
        ]
    }


def _format_description(ext: str) -> str:
    """Descripción legible de cada formato."""
    descriptions = {
        "edf": "European Data Format — EEG, ECG, EMG, EOG, PSG",
        "bdf": "BioSemi Data Format — EEG de alta resolución (24-bit)",
        "eeg": "Nihon Kohden EEG / Raw Binary EEG",
        "ecg": "ECG genérico (formato EDF)",
        "gdf": "General Data Format — sucesor de EDF",
        "vhdr": "BrainVision — EEG, EMG, ECG, EOG",
        "data": "Nicolet (Natus) — EEG, ICU-EEG",
        "lay": "Persyst — EEG, Video-EEG",
        "cnt": "Neuroscan / ANT Neuro — EEG, potenciales evocados",
        "set": "EEGLAB — EEG preprocesado",
        "snirf": "SNIRF — fNIRS",
    }
    return descriptions.get(ext, ext.upper())
