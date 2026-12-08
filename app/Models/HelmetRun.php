<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HelmetRun extends Model
{
    use HasUuids;

    protected $guarded = [];
    protected $visible = [
        'id', 'camera', 'filename', 'source_kind', 'status', 'error', 'report',
        'profile', 'weights_sha256', 'created_at',
    ];

    protected function casts(): array
    {
        return ['report' => 'array'];
    }

    public function folder(): string
    {
        return 'helmet/'.$this->id;
    }
}
