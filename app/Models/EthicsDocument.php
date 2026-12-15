<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'kind', 'path'])]
#[Hidden(['path'])]
class EthicsDocument extends Model
{
    public $timestamps = false;
}
