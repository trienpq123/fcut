<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Video;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Process\Process;

final class ProcessVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(private readonly Video $video)
    {
    }

    public function handle(): void
    {
        $this->video->update(['status' => 'processing', 'error_message' => null]);
        $videoPath = storage_path('app/private/'.$this->video->stored_path);
        $runtime = storage_path('app/private/runtime/videos/'.$this->video->id);
        if (! is_file($videoPath)) {
            throw new \RuntimeException('Không tìm thấy file VOD đã lưu.');
        }
        if (! is_dir($runtime) && ! mkdir($runtime, 0775, true) && ! is_dir($runtime)) {
            throw new \RuntimeException('Không tạo được thư mục runtime cho video.');
        }

        $detect = new Process(['python3', 'worker/detect.py', $videoPath, '--sample-fps', '5'], base_path());
        $detect->setTimeout($this->timeout);
        $detect->run();
        if (! $detect->isSuccessful()) {
            throw new \RuntimeException('Detector thất bại: '.trim($detect->getErrorOutput()));
        }
        $payload = json_decode($detect->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        file_put_contents($runtime.'/events.json', $detect->getOutput(), LOCK_EX);
        $events = $payload['events'] ?? [];
        $this->video->update(['event_count' => count($events)]);
        if ($events === []) {
            $this->video->update(['status' => 'no_events']);

            return;
        }

        // Keep every run in a fresh directory so a retry cannot overwrite an
        // earlier clip or a user's existing review output.
        $outputDirectory = 'clips/web/'.$this->video->id.'-'.bin2hex(random_bytes(6));
        $cut = new Process([
            'python3', 'worker/cut.py', $videoPath,
            '--events-json', $runtime.'/events.json',
            '--output-dir', $outputDirectory,
        ], base_path());
        $cut->setTimeout($this->timeout);
        $cut->run();
        if (! $cut->isSuccessful()) {
            throw new \RuntimeException('Cắt clip thất bại: '.trim($cut->getErrorOutput()));
        }
        $manifest = json_decode($cut->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        foreach ($manifest['clips'] ?? [] as $clip) {
            $path = (string) ($clip['path'] ?? '');
            if ($path === '' || ! is_file(base_path($path))) {
                continue;
            }
            $firstEvent = $clip['events'][0] ?? [];
            $this->video->clips()->create([
                'user_id' => $this->video->user_id,
                'path' => $path,
                'label' => $firstEvent['event'] ?? null,
                'start_seconds' => $clip['start_seconds'],
                'end_seconds' => $clip['end_seconds'],
                'status' => 'ready',
                'review_required' => true,
            ]);
        }
        $this->video->update(['status' => $this->video->clips()->exists() ? 'completed' : 'no_events']);
    }

    public function failed(\Throwable $exception): void
    {
        $this->video->update([
            'status' => 'error',
            'error_message' => $exception->getMessage(),
        ]);
    }
}
