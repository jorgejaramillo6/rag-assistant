<?php

namespace App\Models;

use Database\Factories\DocumentCollectionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un RECURSO de la empresa: una carpeta de documentos (RRHH, Operaciones, Seguridad…).
 * En la interfaz se llama "Recurso"; en la base de datos, "collections".
 *
 * Se llama DocumentCollection y no "Collection" para no confundirla con
 * las colecciones de Laravel (Illuminate\Support\Collection), que usamos en todo el código.
 */
class DocumentCollection extends Model
{
    /** @use HasFactory<DocumentCollectionFactory> */
    use HasFactory, HasUlids;

    protected $table = 'collections';

    protected $fillable = [
        'name',
        'description',
    ];

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'collection_id');
    }

    /** Perfiles con acceso (pivote "access": read | manage). Los perfiles admin acceden sin estar aquí. */
    public function profiles(): BelongsToMany
    {
        return $this->belongsToMany(Profile::class, 'collection_profile', 'collection_id', 'profile_id')
            ->withPivot('access');
    }
}
