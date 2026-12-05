"""
Filtros digitales para bioseñales.
Implementación con scipy.signal (Butterworth IIR).
"""

import numpy as np
from scipy.signal import butter, sosfiltfilt, iirnotch, filtfilt


def lowpass(data: list[float], sampling_rate: float, cutoff: float, order: int = 4) -> list[float]:
    """
    Filtro pasa-bajas Butterworth.

    Args:
        data: Array de muestras.
        sampling_rate: Frecuencia de muestreo en Hz.
        cutoff: Frecuencia de corte en Hz.
        order: Orden del filtro (default 4).

    Returns:
        Array filtrado.
    """
    nyquist = sampling_rate / 2.0
    normalized_cutoff = cutoff / nyquist

    if normalized_cutoff >= 1.0:
        return data  # Cutoff >= Nyquist, no filtrar

    sos = butter(order, normalized_cutoff, btype="low", output="sos")
    filtered = sosfiltfilt(sos, np.array(data))
    return filtered.tolist()


def highpass(data: list[float], sampling_rate: float, cutoff: float, order: int = 4) -> list[float]:
    """
    Filtro pasa-altas Butterworth.

    Args:
        data: Array de muestras.
        sampling_rate: Frecuencia de muestreo en Hz.
        cutoff: Frecuencia de corte en Hz.
        order: Orden del filtro (default 4).

    Returns:
        Array filtrado.
    """
    nyquist = sampling_rate / 2.0
    normalized_cutoff = cutoff / nyquist

    if normalized_cutoff <= 0.0:
        return data  # Cutoff inválido

    sos = butter(order, normalized_cutoff, btype="high", output="sos")
    filtered = sosfiltfilt(sos, np.array(data))
    return filtered.tolist()


def notch(data: list[float], sampling_rate: float, freq: float = 60.0, quality: float = 30.0) -> list[float]:
    """
    Filtro notch (rechaza-banda) para eliminar interferencia eléctrica.

    Args:
        data: Array de muestras.
        sampling_rate: Frecuencia de muestreo en Hz.
        freq: Frecuencia a eliminar (default 60 Hz, estándar México/EEUU).
        quality: Factor de calidad Q (default 30).

    Returns:
        Array filtrado.
    """
    nyquist = sampling_rate / 2.0

    if freq >= nyquist:
        return data  # Frecuencia de notch >= Nyquist

    b, a = iirnotch(freq, quality, sampling_rate)
    filtered = filtfilt(b, a, np.array(data))
    return filtered.tolist()


def bandpass(data: list[float], sampling_rate: float, low: float, high: float, order: int = 4) -> list[float]:
    """
    Filtro pasa-banda Butterworth.

    Args:
        data: Array de muestras.
        sampling_rate: Frecuencia de muestreo en Hz.
        low: Frecuencia de corte inferior en Hz.
        high: Frecuencia de corte superior en Hz.
        order: Orden del filtro (default 4).

    Returns:
        Array filtrado.
    """
    nyquist = sampling_rate / 2.0
    low_norm = low / nyquist
    high_norm = high / nyquist

    if low_norm <= 0.0 or high_norm >= 1.0 or low_norm >= high_norm:
        return data

    sos = butter(order, [low_norm, high_norm], btype="band", output="sos")
    filtered = sosfiltfilt(sos, np.array(data))
    return filtered.tolist()
