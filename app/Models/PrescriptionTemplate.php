<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionTemplate extends Model
{
    use HasFactory;

    /**
     * Tamaños de hoja en puntos (1/72 in), [ancho, alto] tal como entra la hoja a la impresora.
     * Los formatos de laboratorio se midieron con regla sobre la hoja física (2026-10-02).
     */
    public const PAPER_PRESETS = [
        'letter' => ['label' => 'Carta', 'width' => 612, 'height' => 792],
        'half_letter_landscape' => ['label' => 'Media carta (horizontal)', 'width' => 612, 'height' => 396],
        'half_letter_portrait' => ['label' => 'Media carta (vertical)', 'width' => 396, 'height' => 612],
        'lab_22x15' => ['label' => 'Formato de laboratorio (22 × 15 cm)', 'width' => 623.62, 'height' => 425.20],
        'lab_22x14' => ['label' => 'Formato de laboratorio (22.2 × 14.4 cm)', 'width' => 629.29, 'height' => 408.19],
    ];

    /**
     * Giro del texto para impresoras que meten la hoja de pie (media carta por el lado corto):
     * 0 = sin girar, 90 = a la derecha, 270 = a la izquierda (como gira macOS una hoja horizontal).
     */
    public const PRINT_ROTATIONS = [0, 90, 270];

    protected $fillable = [
        'user_id',
        'name',
        'type',
        'background_image_path',
        'layout_data',
        'is_active',
        'paper_preset',
        'paper_width_pt',
        'paper_height_pt',
        'offset_x_pt',
        'offset_y_pt',
        'print_background',
        'print_rotation',
    ];

    protected $casts = [
        'layout_data' => 'array',
        'is_active' => 'boolean',
        'paper_width_pt' => 'float',
        'paper_height_pt' => 'float',
        'offset_x_pt' => 'float',
        'offset_y_pt' => 'float',
        'print_background' => 'boolean',
        'print_rotation' => 'integer',
    ];

    /**
     * @return BelongsTo<User>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get active template for a user
     */
    public static function getActiveForUser(int $userId, string $type = 'prescription'): ?self
    {
        return self::where('user_id', $userId)
            ->where('type', $type)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Plantilla de hoja pre-impresa: tamaño exacto y coordenadas en puntos.
     */
    public function isOverlay(): bool
    {
        return $this->paper_width_pt !== null && $this->paper_height_pt !== null;
    }

    /**
     * Caja de papel para DomPDF::setPaper(): [0, 0, ancho, alto] en puntos.
     *
     * @return array{0: int, 1: int, 2: float, 3: float}
     */
    public function paperBox(): array
    {
        $w = (float) ($this->paper_width_pt ?? 612);
        $h = (float) ($this->paper_height_pt ?? 792);

        // Girada: la página sale de pie (alto × ancho) y overlay.blade.php gira el texto adentro.
        return $this->printRotation() ? [0, 0, $h, $w] : [0, 0, $w, $h];
    }

    /**
     * Giro efectivo (solo hojas pre-impresas): 0, 90 o 270.
     */
    public function printRotation(): int
    {
        $rotation = (int) $this->print_rotation;

        return $this->isOverlay() && in_array($rotation, [90, 270], true) ? $rotation : 0;
    }

    public function paperLabel(): ?string
    {
        if (! $this->isOverlay()) {
            return null;
        }

        $label = self::PAPER_PRESETS[$this->paper_preset]['label']
            ?? sprintf('%.1f × %.1f cm', $this->paper_width_pt / 72 * 2.54, $this->paper_height_pt / 72 * 2.54);

        return $this->printRotation() ? $label.' · girada para la impresora' : $label;
    }
}
