<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['steps', 'published_by'])]
class EthicsFormVersion extends Model
{
    protected function casts(): array
    {
        return ['steps' => 'array'];
    }
}
