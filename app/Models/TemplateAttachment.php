<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateAttachment extends Model
{
    protected $fillable = [
        'custom_template_id',
        'uploaded_by',
        'file_name',
        'file_path',
        'mime_type',
        'size_bytes',
        'disk',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function customTemplate(): BelongsTo
    {
        return $this->belongsTo(CustomTemplate::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
