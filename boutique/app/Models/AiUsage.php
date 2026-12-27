<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiUsage extends Model
{
    protected $fillable = ['store_id', 'model', 'input_tokens', 'output_tokens', 'counted'];

    protected function casts(): array
    {
        return ['input_tokens' => 'integer', 'output_tokens' => 'integer', 'counted' => 'boolean'];
    }
}
