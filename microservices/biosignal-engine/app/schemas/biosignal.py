"""
Esquema Pydantic — Contrato fundamental entre backend y frontend.
Todo parser DEBE retornar un BiosignalResult.
"""

from pydantic import BaseModel, Field
from typing import Optional


class ChannelData(BaseModel):
    """Datos de un solo canal/pista de bioseñal."""

    name: str = Field(..., description="Nombre del canal (ej: 'Fp1', 'Lead II')")
    unit: str = Field(..., description="Unidad de medida (ej: 'µV', 'mV')")
    sampling_rate: float = Field(..., description="Frecuencia de muestreo en Hz")
    data: list[float] = Field(..., description="Array de muestras")


class BiosignalResult(BaseModel):
    """Resultado estandarizado de procesamiento de bioseñal."""

    study_type: str = Field(
        ..., description="Tipo de estudio: eeg, ecg, emg, polysomnography, ctg"
    )
    patient_id: int
    duration_seconds: float = Field(..., description="Duración total en segundos")
    channels: list[ChannelData]
    events: Optional[list[dict]] = None
    metadata: dict = Field(
        default_factory=dict, description="Info adicional del archivo"
    )


class ProcessRequest(BaseModel):
    """Request para procesar un archivo de bioseñal."""

    gcs_path: str = Field(..., description="Ruta del archivo en GCS bucket")
    file_type: str = Field(
        ..., description="Extensión del archivo: edf, eeg, ecg, bdf"
    )
    patient_id: int


class FilterRequest(BaseModel):
    """Request para aplicar filtro a datos de un canal."""

    data: list[float] = Field(..., description="Array de muestras del canal")
    sampling_rate: float = Field(..., description="Frecuencia de muestreo en Hz")
    filter_type: str = Field(
        ..., description="Tipo de filtro: lowpass, highpass, notch"
    )
    cutoff: Optional[float] = Field(
        None, description="Frecuencia de corte en Hz (para lowpass/highpass)"
    )
    notch_freq: Optional[float] = Field(
        60.0, description="Frecuencia de notch en Hz (default 60 Hz)"
    )
    order: int = Field(4, description="Orden del filtro Butterworth")
