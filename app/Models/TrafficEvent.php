<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrafficEvent extends Model
{
    public const STATUSES = ['suspected' => 'Chờ xác minh', 'confirmed' => 'Đã xác nhận', 'false_positive' => 'Báo nhầm'];
    public const SOURCES = ['sample' => 'Clip mẫu', 'upload' => 'Clip tải lên', 'live' => 'Camera trực tiếp'];
    public const TYPES = ['red_light_violation' => 'Vượt đèn đỏ', 'no_helmet' => 'Không đội mũ', 'traffic_accident' => 'Tai nạn'];
    protected $casts = ['detail' => 'array', 'acknowledged_at' => 'datetime'];
    public $incrementing = false;
    protected $keyType = 'string';

    public function actions(): HasMany
    {
        return $this->hasMany(TrafficEventAction::class, 'event_id');
    }

    public function helmetRun(): BelongsTo
    {
        return $this->belongsTo(HelmetRun::class, 'helmet_run_id');
    }

    public function evidencePath(): string
    {
        return match ($this->event_type) {
            'no_helmet' => 'helmet/'.$this->helmet_run_id.'/evidence.jpg',
            'traffic_accident' => 'accident/'.$this->id.'/evidence.jpg',
            default => 'redlight/'.$this->run_id.'/'.$this->evidence_index.'.jpg',
        };
    }

    public function sourceLabel(): string
    {
        if ($this->event_type === 'no_helmet') {
            return $this->source_kind === 'sample' ? 'Ảnh mẫu' : 'Ảnh tải lên';
        }

        return self::SOURCES[$this->source_kind] ?? $this->source_kind;
    }
}
