<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'collection_id',
        'original_name',
        'path',
        'sha256',
        'size_bytes',
        'pages',
        'status',
        'error',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'size_bytes' => 'integer',
            'pages' => 'integer',
        ];
    }

    /** "RH-REG-001_Reglamento_Interno.pdf" → "RH-REG-001 Reglamento Interno" */
    public function title(): string
    {
        return str_replace('_', ' ', pathinfo($this->original_name, PATHINFO_FILENAME));
    }

    /** Quién lo subió. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(DocumentCollection::class, 'collection_id');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(Chunk::class);
    }
}
