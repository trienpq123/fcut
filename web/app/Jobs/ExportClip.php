<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Clip;
use App\Services\ClipExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ExportClip implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(private readonly Clip $clip)
    {
    }

    public function handle(ClipExportService $exporter): void
    {
        $exporter->export($this->clip);
    }

    public function failed(\Throwable $exception): void
    {
        $this->clip->update([
            'export_status' => 'error',
            'export_error' => $exception->getMessage(),
        ]);
    }
}
