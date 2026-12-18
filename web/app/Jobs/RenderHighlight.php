<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Highlight;
use App\Services\HighlightService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class RenderHighlight implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    // Long timelines are normalised clip by clip; the queue worker allows 6h.
    public int $timeout = 21600;

    public function __construct(private readonly Highlight $highlight)
    {
    }

    public function handle(HighlightService $renderer): void
    {
        $renderer->render($this->highlight);
    }

    public function failed(\Throwable $exception): void
    {
        $this->highlight->update(['status' => 'error', 'error_message' => $exception->getMessage()]);
    }
}
