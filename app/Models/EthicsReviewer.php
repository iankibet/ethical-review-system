<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['email', 'accepted_by', 'code_hash', 'expires_at'])]
#[Hidden(['code_hash'])]
class EthicsReviewer extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }
}
