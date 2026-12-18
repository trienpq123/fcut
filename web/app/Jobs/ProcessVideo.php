<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\VideoProcessingService;
use App\Models\Video;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 21600;

    public function __construct(private readonly Video $video)
    {
    }

    public function handle(VideoProcessingService $processor): void
    {
        $processor->process($this->video);
    }

    public function failed(\Throwable $exception): void
    {
        $this->video->update([
            'status' => 'error',
            'error_message' => $exception->getMessage(),
        ]);
    }
}
