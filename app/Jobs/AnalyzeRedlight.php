<?php

namespace App\Jobs;

use App\Models\RedlightRun;
use App\Services\RedlightEventIngest;
use App\Services\RedlightWorker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AnalyzeRedlight implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 1200;
    public bool $failOnTimeout = true;

    public function __construct(public string $runId)
    {
        $this->onConnection('redlight')->onQueue('redlight');
    }

    public function handle(RedlightWorker $worker): void
    {
        if (! RedlightRun::whereKey($this->runId)->where('status', 'queued')->update(['status' => 'processing'])) {
            return;
        }
        $run = RedlightRun::findOrFail($this->runId);
        $report = $worker->analyze($run);
        DB::transaction(function () use ($run, $report) {
            $run->update(['status' => 'completed', 'report' => RedlightEventIngest::record($run, $report)]);
        }, 3);
        Storage::disk('local')->delete($run->folder().'/input');
    }

    public function failed(?Throwable $reason): void
    {
        $run = RedlightRun::find($this->runId);
        if ($run && $run->status !== 'completed') {
            Storage::disk('local')->deleteDirectory($run->folder());
            $run->update(['status' => 'failed', 'error' => 'Không thể hoàn tất phân tích. Kiểm tra video và worker rồi gửi lại.']);
        }
    }
}
