"""
Parser EDF/BDF — Primer formato soportado.
Usa MNE-Python para leer archivos European Data Format (.edf) y BioSemi (.bdf).
"""

import os
import tempfile
import logging

import numpy as np
import mne
from scipy.signal import decimate as scipy_decimate
from google.cloud import storage

from app.schemas.biosignal import BiosignalResult, ChannelData

logger = logging.getLogger(__name__)

# Máximo de muestras por canal según tipo de estudio.
# EDF/BDF suelen tener 32 canales → 50K × 32 × ~8 bytes ≈ 12.8 MB JSON
MAX_SAMPLES = 50_000


def _downsample_channel(data: np.ndarray, sfreq: float) -> tuple[np.ndarray, float]:
    """Reduce muestras si excede MAX_SAMPLES, con filtro anti-aliasing."""
    if len(data) <= MAX_SAMPLES:
        return data, sfreq

    factor = int(np.ceil(len(data) / MAX_SAMPLES))

    if factor <= 13:
        downsampled = scipy_decimate(data, factor)
    else:
        remaining = factor
        result = data
        while remaining > 1:
            step = min(remaining, 10)
            result = scipy_decimate(result, step)
            remaining = remaining // step
            if remaining <= 1:
                break
        downsampled = result

    # El muestreo efectivo sale de lo que realmente quedó: con factor > 13 la reducción va por etapas y el factor
    # aplicado puede ser menor que el pedido (p. ej. 14 → 10), lo que desfasaba el eje de tiempo en registros largos.
    new_sfreq = sfreq * len(downsampled) / len(data)
    return downsampled, new_sfreq

# Mapeo extensión → tipo de estudio por default
EXTENSION_STUDY_MAP = {
    ".edf": "eeg",
    ".bdf": "eeg",
}


def _download_from_gcs(gcs_path: str, suffix: str) -> str:
    """Descarga archivo de GCS a un directorio temporal. Retorna path local."""
    bucket_name = os.environ.get("GCS_BUCKET", "")
    key_file = os.environ.get("GCS_KEY_FILE")

    if key_file:
        client = storage.Client.from_service_account_json(key_file)
    else:
        client = storage.Client()

    bucket = client.bucket(bucket_name)
    blob = bucket.blob(gcs_path)

    tmp = tempfile.NamedTemporaryFile(delete=False, suffix=suffix)
    blob.download_to_filename(tmp.name)
    logger.info("Descargado %s → %s (%d bytes)", gcs_path, tmp.name, os.path.getsize(tmp.name))
    return tmp.name


def _download_local_fallback(gcs_path: str, suffix: str) -> str:
    """Fallback: si el archivo ya existe localmente (dev), retorna la ruta."""
    if os.path.isfile(gcs_path):
        return gcs_path
    raise FileNotFoundError(f"Archivo no encontrado local ni en GCS: {gcs_path}")


def download_file(gcs_path: str, suffix: str) -> str:
    """Intenta descargar de GCS; si falla, busca localmente (desarrollo)."""
    try:
        return _download_from_gcs(gcs_path, suffix)
    except Exception as e:
        logger.warning("GCS download falló (%s), intentando local: %s", e, gcs_path)
        return _download_local_fallback(gcs_path, suffix)


def parse_edf(gcs_path: str, patient_id: int, file_type: str = "edf") -> BiosignalResult:
    """
    Lee un archivo EDF/BDF y retorna BiosignalResult estandarizado.

    Args:
        gcs_path: Ruta del archivo en GCS (o local en dev).
        patient_id: ID del paciente.
        file_type: Extensión del archivo (edf o bdf).
    """
    suffix = f".{file_type}"
    local_path = download_file(gcs_path, suffix)
    is_temp = local_path != gcs_path

    try:
        # Leer con MNE — preload=True carga todo en memoria
        if file_type == "bdf":
            raw = mne.io.read_raw_bdf(local_path, preload=True, verbose=False)
        else:
            raw = mne.io.read_raw_edf(local_path, preload=True, verbose=False)

        info = raw.info
        sfreq = info["sfreq"]
        duration = raw.n_times / sfreq

        channels: list[ChannelData] = []
        data = raw.get_data()  # shape: (n_channels, n_samples)

        effective_sfreq = sfreq
        for idx, ch_name in enumerate(info["ch_names"]):
            ch_data = data[idx]

            # Determinar unidad desde el tipo de canal
            ch_type = mne.channel_type(info, idx)
            unit = _get_unit_for_type(ch_type)

            # MNE entrega en Volts; convertir a µV para EEG/EMG, mV para ECG
            scale = _get_scale_for_unit(unit)
            ch_scaled = ch_data * scale

            # Downsample si excede el máximo
            ch_down, effective_sfreq = _downsample_channel(ch_scaled, sfreq)

            channels.append(
                ChannelData(
                    name=ch_name,
                    unit=unit,
                    sampling_rate=round(effective_sfreq, 2),
                    data=np.round(ch_down, 2).tolist(),
                )
            )

        # Extraer anotaciones/eventos si existen
        events = None
        annotations = raw.annotations
        if len(annotations) > 0:
            events = [
                {
                    "onset": float(ann["onset"]),
                    "duration": float(ann["duration"]),
                    "description": str(ann["description"]),
                }
                for ann in annotations
            ]

        # Metadata del archivo
        metadata = {
            "format": file_type.upper(),
            "n_channels": len(info["ch_names"]),
            "sampling_rate_hz": sfreq,
            "duration_seconds": duration,
            "channel_types": {
                ch_name: mne.channel_type(info, idx)
                for idx, ch_name in enumerate(info["ch_names"])
            },
            "meas_date": str(info["meas_date"]) if info["meas_date"] else None,
            "subject_info": info.get("subject_info"),
        }

        study_type = EXTENSION_STUDY_MAP.get(suffix, "eeg")

        return BiosignalResult(
            study_type=study_type,
            patient_id=patient_id,
            duration_seconds=round(duration, 2),
            channels=channels,
            events=events,
            metadata=metadata,
        )

    finally:
        # Limpiar archivo temporal
        if is_temp and os.path.exists(local_path):
            os.unlink(local_path)
            logger.info("Archivo temporal eliminado: %s", local_path)


def _get_unit_for_type(ch_type: str) -> str:
    """Retorna la unidad apropiada según el tipo de canal MNE."""
    unit_map = {
        "eeg": "µV",
        "ecg": "mV",
        "eog": "µV",
        "emg": "µV",
        "bio": "µV",
        "stim": "n/a",
        "misc": "µV",
        "resp": "µV",
    }
    return unit_map.get(ch_type, "µV")


def _get_scale_for_unit(unit: str) -> float:
    """Retorna el factor de escala para convertir de Volts a la unidad deseada."""
    if unit == "µV":
        return 1e6  # V → µV
    elif unit == "mV":
        return 1e3  # V → mV
    return 1.0
