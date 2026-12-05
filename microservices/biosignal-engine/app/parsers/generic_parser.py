"""
Parser genérico MNE — Soporta formatos que MNE lee con read_raw_*.

Formatos: GDF, BrainVision (.vhdr), Nicolet (.data), Persyst (.lay),
Neuroscan CNT (.cnt), EEGLAB (.set), SNIRF (.snirf), ECG genérico.
"""

import os
import logging

import numpy as np
import mne
from scipy.signal import decimate as scipy_decimate

from app.schemas.biosignal import BiosignalResult, ChannelData
from app.parsers.edf_parser import download_file, _downsample_channel, _get_unit_for_type, _get_scale_for_unit, MAX_SAMPLES

logger = logging.getLogger(__name__)

# Mapeo extensión → función MNE de lectura
MNE_READERS = {
    "gdf": lambda p: mne.io.read_raw_gdf(p, preload=True, verbose=False),
    "vhdr": lambda p: mne.io.read_raw_brainvision(p, preload=True, verbose=False),
    "data": lambda p: mne.io.read_raw_nicolet(p, preload=True, verbose=False),
    "lay": lambda p: mne.io.read_raw_persyst(p, preload=True, verbose=False),
    "cnt": lambda p: mne.io.read_raw_cnt(p, preload=True, verbose=False),
    "set": lambda p: mne.io.read_raw_eeglab(p, preload=True, verbose=False),
    "snirf": lambda p: mne.io.read_raw_snirf(p, preload=True, verbose=False),
    "ecg": lambda p: mne.io.read_raw_edf(p, preload=True, verbose=False),
}

# Mapeo extensión → study_type
STUDY_TYPE_MAP = {
    "gdf": "eeg",
    "vhdr": "eeg",
    "data": "eeg",
    "lay": "eeg",
    "cnt": "eeg",
    "set": "eeg",
    "snirf": "fnirs",
    "ecg": "ecg",
}

# Sufijos para download temporal
SUFFIX_MAP = {
    "gdf": ".gdf",
    "vhdr": ".vhdr",
    "data": ".data",
    "lay": ".lay",
    "cnt": ".cnt",
    "set": ".set",
    "snirf": ".snirf",
    "ecg": ".ecg",
}


def parse_generic(gcs_path: str, patient_id: int, file_type: str) -> BiosignalResult:
    """
    Lee cualquier formato soportado por MNE y retorna BiosignalResult.
    """
    suffix = SUFFIX_MAP.get(file_type, f".{file_type}")
    local_path = download_file(gcs_path, suffix)
    is_temp = local_path != gcs_path

    reader = MNE_READERS.get(file_type)
    if not reader:
        raise ValueError(f"No hay reader MNE para formato '{file_type}'")

    try:
        # BrainVision requiere los 3 archivos (.vhdr, .vmrk, .eeg) en el mismo directorio
        # Persyst requiere .lay + .dat en el mismo directorio
        # MNE los busca automáticamente relativo al archivo principal
        raw = reader(local_path)

        info = raw.info
        sfreq = info["sfreq"]
        duration = raw.n_times / sfreq
        data = raw.get_data()

        channels = []
        effective_sfreq = sfreq

        for idx, ch_name in enumerate(info["ch_names"]):
            ch_data = data[idx]

            ch_type = mne.channel_type(info, idx)
            unit = _get_unit_for_type(ch_type)
            scale = _get_scale_for_unit(unit)
            ch_scaled = ch_data * scale

            ch_down, effective_sfreq = _downsample_channel(ch_scaled, sfreq)

            channels.append(
                ChannelData(
                    name=ch_name,
                    unit=unit,
                    sampling_rate=round(effective_sfreq, 2),
                    data=np.round(ch_down, 2).tolist(),
                )
            )

        # Extraer anotaciones si existen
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

        study_type = STUDY_TYPE_MAP.get(file_type, "eeg")

        metadata = {
            "format": file_type.upper(),
            "parser": "mne_generic",
            "n_channels": len(channels),
            "sampling_rate_hz": sfreq,
            "effective_sampling_rate_hz": effective_sfreq,
            "duration_seconds": duration,
            "channel_types": {
                ch_name: mne.channel_type(info, idx)
                for idx, ch_name in enumerate(info["ch_names"])
            },
            "meas_date": str(info["meas_date"]) if info["meas_date"] else None,
            "downsampled": sfreq != effective_sfreq,
        }

        return BiosignalResult(
            study_type=study_type,
            patient_id=patient_id,
            duration_seconds=round(duration, 2),
            channels=channels,
            events=events,
            metadata=metadata,
        )

    finally:
        if is_temp and os.path.exists(local_path):
            os.unlink(local_path)
