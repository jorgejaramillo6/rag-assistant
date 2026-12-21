<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    protected $fillable = ['role', 'content', 'sources', 'search_query', 'seconds'];

    /** Cada mensaje nuevo actualiza updated_at de la conversación (orden de "recientes"). */
    protected $touches = ['conversation'];

    protected $casts = [
        'sources' => 'array',
        'seconds' => 'float',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
