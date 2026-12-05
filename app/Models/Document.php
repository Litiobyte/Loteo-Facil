<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Document extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'community_id'];

    protected $attributes = ['community_id' => 1];

    protected function casts(): array
    {
        return ['document_date' => 'date', 'file_size' => 'integer'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    protected static function booted(): void
    {
        static::saving(function (self $document): void {
            if ($document->document_category_id !== null && ! DocumentCategory::query()
                ->where('community_id', $document->community_id)->whereKey($document->document_category_id)->exists()) {
                throw ValidationException::withMessages([
                    'document_category_id' => 'La categoría no pertenece a esta comunidad.',
                ]);
            }
        });
    }

    public function links(): HasMany
    {
        return $this->hasMany(Documentable::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
