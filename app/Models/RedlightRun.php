<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class RedlightRun extends Model
{
    use HasUuids;

    protected $table = 'redlight_runs';
    protected $guarded = [];
    protected $visible = ['id', 'camera', 'filename', 'source_kind', 'status', 'error', 'report', 'max_frames'];

    protected function casts(): array
    {
        return ['report' => 'array', 'max_frames' => 'integer'];
    }

    public function folder(): string
    {
        return 'redlight/'.$this->id;
    }
}
