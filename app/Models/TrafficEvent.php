<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrafficEvent extends Model
{
    public const STATUSES = ['suspected' => 'Chờ xác minh', 'confirmed' => 'Đã xác nhận', 'false_positive' => 'Báo nhầm'];
    public const SOURCES = ['sample' => 'Clip mẫu', 'upload' => 'Clip tải lên'];
    public $incrementing = false;
    protected $keyType = 'string';

    public function actions(): HasMany
    {
        return $this->hasMany(TrafficEventAction::class, 'event_id');
    }

    public function evidencePath(): string
    {
        return 'redlight/'.$this->run_id.'/'.$this->evidence_index.'.jpg';
    }
}
