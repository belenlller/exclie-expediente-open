<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StoredFile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uploaded_by_user_id',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function toArrayForUi(): array
    {
        $url = null;

        // Use public disk URL for previews (images / PDFs). Requires `php artisan storage:link`.
        if ($this->disk === 'public') {
            $url = Storage::disk('public')->url($this->path);
        } else {
            try {
                // Private files (e.g. GCS/local private) are exposed via short-lived signed URL.
                $url = Storage::disk($this->disk)->temporaryUrl($this->path, now()->addMinutes(20));
            } catch (\Throwable $e) {
                // If the selected disk does not support temporary URLs, keep URL null.
                $url = null;
            }
        }

        $extension = Str::lower(pathinfo($this->original_name, PATHINFO_EXTENSION));

        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'extension' => $extension,
            'size_bytes' => $this->size_bytes,
            'url' => $url,
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
