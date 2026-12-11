<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pgvector\Laravel\HasNeighbors;
use Pgvector\Laravel\Vector;

class Chunk extends Model
{
    use HasNeighbors;

    // La tabla chunks no tiene created_at / updated_at
    public $timestamps = false;

    protected $fillable = [
        'page',
        'chunk_index',
        'content',
        'embedding',
    ];

    // Nunca mandar los 384 números al navegador
    protected $hidden = [
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'embedding' => Vector::class,
            'page' => 'integer',
            'chunk_index' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}