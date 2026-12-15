<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['reviewer_id', 'sent_event_id', 'version', 'message'])]
class EthicsInformationRequest extends Model
{
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
