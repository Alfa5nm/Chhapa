<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DesignAsset extends Model
{
    public const ALLOWED_MIME_TYPES = [
        'image/png',
        'image/jpeg',
        'image/svg+xml',
        'application/pdf',
    ];

    public const RASTER_MIME_TYPES = [
        'image/png',
        'image/jpeg',
    ];

    public const MAX_FILE_SIZE_BYTES = 10485760; // 10 MB
    public const MAX_FILE_SIZE_KB = 10240;

    protected $fillable = [
        'design_project_id',
        'user_id',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
    ];

    protected function casts(): array
    {
        return [
            'design_project_id' => 'integer',
            'user_id' => 'integer',
            'file_size' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class, 'design_project_id');
    }

    public function artworkVersions(): HasMany
    {
        return $this->hasMany(ArtworkVersion::class);
    }

    public function elements(): HasMany
    {
        return $this->hasMany(DesignElement::class);
    }

    /**
     * Validate asset metadata and verify the private file exists within size and MIME limits.
     */
    public function validate(): bool
    {
        if (!is_string($this->file_path) || $this->file_path === '') {
            return false;
        }

        if (!in_array($this->mime_type, self::ALLOWED_MIME_TYPES, true)) {
            return false;
        }

        if ($this->file_size <= 0 || $this->file_size > self::MAX_FILE_SIZE_BYTES) {
            return false;
        }

        return Storage::disk('local')->exists($this->file_path);
    }

    public function isRaster(): bool
    {
        return in_array($this->mime_type, self::RASTER_MIME_TYPES, true);
    }

    public function extensionLabel(): string
    {
        return match ($this->mime_type) {
            'image/png' => 'PNG',
            'image/jpeg' => 'JPG',
            'image/svg+xml' => 'SVG',
            'application/pdf' => 'PDF',
            default => 'FILE',
        };
    }

    /**
     * Store an uploaded artwork asset on the private local disk and persist its record.
     */
    public static function storeUploadedFile(UploadedFile $file, User $owner, ?DesignProject $project = null): self
    {
        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/svg+xml' => 'svg',
            'application/pdf' => 'pdf',
            default => strtolower((string) $file->getClientOriginalExtension()) ?: 'bin',
        };

        $directory = 'artwork/assets/'.$owner->id;
        $filename = Str::uuid()->toString().'.'.$ext;
        $path = Storage::disk('local')->putFileAs($directory, $file, $filename);

        $originalName = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
        if ($originalName === '' || $originalName === '.' || $originalName === '..') {
            $originalName = 'artwork.'.$ext;
        }

        return self::create([
            'design_project_id' => $project?->id,
            'user_id' => $owner->id,
            'original_name' => mb_substr($originalName, 0, 255),
            'file_path' => $path,
            'mime_type' => $mime,
            'file_size' => (int) $file->getSize(),
        ]);
    }
}
