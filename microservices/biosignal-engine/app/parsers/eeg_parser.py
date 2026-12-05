"""
Parser EEG — Archivos .eeg (Nihon Kohden y raw binary).

Estrategia:
1. Intenta leer con MNE read_raw_nihon (formato Nihon Kohden con headers)
2. Si falla, parsea como binario crudo con parámetros EEG estándar
"""

import os
import logging

import numpy as np
import mne
from scipy.signal import decimate as scipy_decimate

from app.schemas.biosignal import BiosignalResult, ChannelData
from app.parsers.edf_parser import download_file

logger = logging.getLogger(__name__)

# Límite de muestras por canal.
# EEG típico: 19 canales × 50K × ~8 bytes ≈ 7.6 MB JSON
MAX_SAMPLES_PER_CHANNEL = 50_000

# Montaje estándar 10-20 (19 canales)
STANDARD_10_20 = [
    "Fp1", "Fp2", "F3", "F4", "C3", "C4", "P3", "P4",
    "O1", "O2", "F7", "F8", "T3", "T4", "T5", "T6",
    "Fz", "Cz", "Pz",
]

# Parámetros por defecto para archivos raw sin header
DEFAULT_SFREQ = 256.0  # Hz — frecuencia de muestreo más común en EEG clínico
DEFAULT_SCALE = 0.15    # µV por bit — resolución típica Nihon Kohden
DC_OFFSET = 2048        # Offset para datos unsigned 12-bit


def _downsample(data: np.ndarray, original_sfreq: float) -> tuple[np.ndarray, float]:
    """
    Reduce muestras si excede MAX_SAMPLES_PER_CHANNEL.
    Usa decimación con filtro anti-aliasing para preservar la forma de la señal.
    Retorna (datos_decimados, nueva_sfreq).
    """
    if len(data) <= MAX_SAMPLES_PER_CHANNEL:
        return data, original_sfreq

    factor = int(np.ceil(len(data) / MAX_SAMPLES_PER_CHANNEL))

    # scipy.signal.decimate aplica filtro anti-aliasing automáticamente
    if factor <= 13:
        # Decimación directa (scipy soporta factores hasta ~13)
        downsampled = scipy_decimate(data, factor)
    else:
        # Para factores grandes, decimar en pasos
        remaining = factor
        result = data
        while remaining > 1:
            step = min(remaining, 10)
            result = scipy_decimate(result, step)
            remaining = remaining // step
            if remaining <= 1:
                break
        downsampled = result

    # Muestreo efectivo real: por etapas, el factor aplicado puede ser menor que el pedido (ver edf_parser).
    new_sfreq = original_sfreq * len(downsampled) / len(data)
    logger.info(
        "Downsampled: %d → %d muestras (factor %dx, %.1f Hz → %.1f Hz)",
        len(data), len(downsampled), factor, original_sfreq, new_sfreq,
    )
    return downsampled, new_sfreq


def parse_eeg(gcs_path: str, patient_id: int, file_type: str = "eeg") -> BiosignalResult:
    """
    Lee un archivo .eeg y retorna BiosignalResult estandarizado.

    Intenta primero con MNE (formato Nihon Kohden completo),
    si falla usa lectura binaria directa.
    """
    local_path = download_file(gcs_path, ".eeg")
    is_temp = local_path != gcs_path

    try:
        # Intento 1: MNE read_raw_nihon
        try:
            result = _parse_with_mne(local_path, patient_id)
            logger.info("Archivo .eeg parseado exitosamente con MNE (Nihon Kohden)")
            return result
        except Exception as mne_err:
            logger.warning("MNE read_raw_nihon falló (%s), usando parser binario", mne_err)

        # Intento 2: Lectura binaria cruda
        result = _parse_raw_binary(local_path, patient_id)
        logger.info("Archivo .eeg parseado exitosamente con parser binario")
        return result

    finally:
        if is_temp and os.path.exists(local_path):
            os.unlink(local_path)
            logger.info("Archivo temporal eliminado: %s", local_path)


def _parse_with_mne(local_path: str, patient_id: int) -> BiosignalResult:
    """Intenta leer con MNE read_raw_nihon."""
    raw = mne.io.read_raw_nihon(local_path, preload=True, verbose=False)
    info = raw.info
    sfreq = info["sfreq"]
    duration = raw.n_times / sfreq
    data = raw.get_data()

    channels = []
    for idx, ch_name in enumerate(info["ch_names"]):
        ch_data = data[idx]

        ch_type = mne.channel_type(info, idx)
        unit = "µV" if ch_type in ("eeg", "eog", "emg", "misc") else "mV"
        scale = 1e6 if unit == "µV" else 1e3

        ch_scaled = ch_data * scale
        ch_down, effective_sfreq = _downsample(ch_scaled, sfreq)

        channels.append(ChannelData(
            name=ch_name,
            unit=unit,
            sampling_rate=effective_sfreq,
            data=ch_down.tolist(),
        ))

    return BiosignalResult(
        study_type="eeg",
        patient_id=patient_id,
        duration_seconds=round(duration, 2),
        channels=channels,
        metadata={
            "format": "Nihon Kohden EEG",
            "parser": "mne",
            "n_channels": len(channels),
            "original_sampling_rate_hz": sfreq,
            "effective_sampling_rate_hz": channels[0].sampling_rate if channels else sfreq,
            "duration_seconds": duration,
            "downsampled": sfreq != (channels[0].sampling_rate if channels else sfreq),
        },
    )


def _parse_raw_binary(local_path: str, patient_id: int) -> BiosignalResult:
    """
    Lee archivo .eeg como binario crudo (int16 little-endian, intercalado).
    Aplica downsampling si los datos exceden MAX_SAMPLES_PER_CHANNEL.
    """
    raw_data = np.fromfile(local_path, dtype="<i2")
    total_samples = len(raw_data)
    file_size = os.path.getsize(local_path)

    # Determinar número de canales
    n_channels = _detect_channel_count(total_samples)
    n_samples_per_ch = total_samples // n_channels

    logger.info(
        "Raw binary: %d bytes, %d int16 samples, %d canales detectados, %d muestras/canal",
        file_size, total_samples, n_channels, n_samples_per_ch,
    )

    # Reshape: datos intercalados → (n_channels, n_samples)
    usable = n_channels * n_samples_per_ch
    reshaped = raw_data[:usable].reshape(-1, n_channels).T

    # Asignar nombres de canales
    if n_channels == 19:
        ch_names = STANDARD_10_20
    else:
        ch_names = [f"Ch{i+1}" for i in range(n_channels)]

    duration = n_samples_per_ch / DEFAULT_SFREQ

    channels = []
    effective_sfreq = DEFAULT_SFREQ
    for idx in range(n_channels):
        ch_data = reshaped[idx].astype(np.float64)

        # Convertir a µV: remover offset DC y escalar
        ch_data = (ch_data - DC_OFFSET) * DEFAULT_SCALE

        # Downsample si es necesario
        ch_down, effective_sfreq = _downsample(ch_data, DEFAULT_SFREQ)

        channels.append(ChannelData(
            name=ch_names[idx],
            unit="µV",
            sampling_rate=round(effective_sfreq, 2),
            data=np.round(ch_down, 2).tolist(),
        ))

    return BiosignalResult(
        study_type="eeg",
        patient_id=patient_id,
        duration_seconds=round(duration, 2),
        channels=channels,
        metadata={
            "format": "Raw Binary EEG",
            "parser": "raw_binary",
            "n_channels": n_channels,
            "original_sampling_rate_hz": DEFAULT_SFREQ,
            "effective_sampling_rate_hz": round(effective_sfreq, 2),
            "duration_seconds": duration,
            "adc_resolution_bits": 12,
            "scale_uv_per_bit": DEFAULT_SCALE,
            "dc_offset": DC_OFFSET,
            "file_size_bytes": file_size,
            "channel_names": ch_names,
            "downsampled": DEFAULT_SFREQ != effective_sfreq,
            "max_samples_per_channel": MAX_SAMPLES_PER_CHANNEL,
        },
    )


def _detect_channel_count(total_samples: int) -> int:
    """Detecta el número de canales probando divisores comunes de EEG."""
    candidates = [19, 21, 32, 64, 128, 256, 16, 20, 24, 8]
    for n in candidates:
        if total_samples % n == 0:
            samples_per_ch = total_samples // n
            duration = samples_per_ch / DEFAULT_SFREQ
            if 1.0 <= duration <= 86400:
                return n

    logger.warning("No se pudo detectar conteo de canales, usando 1 canal")
    return 1
