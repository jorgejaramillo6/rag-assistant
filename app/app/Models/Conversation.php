<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use HasUlids;

    protected $fillable = ['title'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /**
     * Los últimos $turns intercambios (pregunta + respuesta), del más antiguo al
     * más nuevo, en el formato que entiende el modelo de lenguaje.
     *
     * @return list<array{role: string, content: string}>
     */
    public function history(int $turns = 3): array
    {
        return $this->messages()
            ->reorder('id', 'desc')
            ->limit($turns * 2)
            ->get(['role', 'content'])
            ->reverse()
            ->map(fn (Message $m) => ['role' => $m->role, 'content' => $m->content])
            ->values()
            ->all();
    }
}
