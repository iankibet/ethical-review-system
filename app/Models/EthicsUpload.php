<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ethics_application_id', 'ethics_document_id', 'field_key', 'name', 'sha256', 'size', 'next_chunk'])]
class EthicsUpload extends Model
{
    use HasUuids;

    public function document(): BelongsTo
    {
        return $this->belongsTo(EthicsDocument::class, 'ethics_document_id');
    }

    public function directory(): string
    {
        return 'ethics/uploads/'.$this->id;
    }
}
