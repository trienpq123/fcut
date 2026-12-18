<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Clip;
use App\Models\Project;
use App\Models\Video;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Coordinates the multi-step detector -> cutter pipeline for one VOD.
 * Queue concerns (attempts, timeout and failed status) remain in the Job.
 */
final class VideoProcessingService
{
    private const DETECT_TIMEOUT = 19800;
    private const CUT_TIMEOUT = 1200;
    private bool $progressErrorReported = false;

    public function __construct(private readonly ClipThumbnail $thumbnails)
    {
    }

    public function process(Video $video): void
    {
        $this->saveProgress($video, ['stage' => 'starting']);
        $video->update(['status' => 'processing', 'error_message' => null]);
        $disk = Storage::disk('local');
        $videoPath = $disk->path($video->stored_path);
        if (! $disk->exists($video->stored_path) || ! is_file($videoPath)) {
            throw new RuntimeException('Không tìm thấy file VOD đã lưu.');
        }

        $runtimeDirectory = 'runtime/videos/'.$video->id.'/'.bin2hex(random_bytes(6));
        if (! $disk->makeDirectory($runtimeDirectory) && ! $disk->directoryExists($runtimeDirectory)) {
            throw new RuntimeException('Không tạo được thư mục runtime cho video.');
        }

        $progressBuffer = '';
        $detect = $this->runProcess([
            'python3', 'worker/detect.py', $videoPath, '--sample-fps', '5', '--progress',
        ], 'Detector', self::DETECT_TIMEOUT, function (string $type, string $chunk) use ($video, &$progressBuffer): void {
            if ($type !== Process::ERR) {
                return;
            }
            $progressBuffer .= $chunk;
            while (($end = strpos($progressBuffer, "\n")) !== false) {
                $line = substr($progressBuffer, 0, $end);
                $progressBuffer = substr($progressBuffer, $end + 1);
                if (str_starts_with($line, 'FCUT_PROGRESS ')) {
                    $data = json_decode(substr($line, 14), true);
                    if (is_array($data)) {
                        $this->saveProgress($video, $data);
                    }
                }
            }
            // Do not retain unbounded diagnostics from an external process.
            if (strlen($progressBuffer) > 65536) {
                $progressBuffer = '';
            }
        });
        $payload = json_decode($detect, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($payload) || ! array_key_exists('events', $payload) || ! is_array($payload['events'])) {
            throw new RuntimeException('Detector trả JSON không có danh sách events hợp lệ.');
        }
        $events = $payload['events'];
        if (! $disk->put($runtimeDirectory.'/events.json', $detect)) {
            throw new RuntimeException('Không ghi được JSON events runtime.');
        }
        $video->update(['event_count' => count($events)]);
        if ($events === []) {
            $video->update(['status' => 'no_events', 'error_message' => 'Detector không thấy ứng viên nào (biểu tượng hạ gục, kill feed hoặc tiếng headshot).']);

            return;
        }

        // Every run gets a fresh directory so retries cannot overwrite review output.
        $outputDirectory = 'clips/web/'.$video->id.'-'.bin2hex(random_bytes(6));
        $this->saveProgress($video, ['stage' => 'cut']);
        $cut = $this->runProcess([
            'python3', 'worker/cut.py', $videoPath,
            '--events-json', $disk->path($runtimeDirectory.'/events.json'),
            '--output-dir', $outputDirectory,
        ], 'Cắt clip', self::CUT_TIMEOUT);
        $manifest = json_decode($cut, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ! isset($manifest['clips']) || ! is_array($manifest['clips'])) {
            throw new RuntimeException('Cutter trả manifest không có danh sách clips hợp lệ.');
        }

        $clips = DB::transaction(fn (): array => array_map(
            fn (mixed $clip): Clip => $this->saveClip($video, $clip),
            $manifest['clips'],
        ));

        // Make thumbnails here, in the queue worker, before the video is marked
        // done: otherwise the first page view asks the single-process web
        // server to run FFmpeg for every clip and video previews wait behind it.
        foreach ($clips as $index => $clip) {
            $this->saveProgress($video, ['stage' => 'thumbs', 'thumbs_done' => $index, 'thumbs_total' => count($clips)]);
            try {
                $this->thumbnails->ensure($clip);
            } catch (\Throwable $exception) {
                report($exception); // Optional: the web endpoint can still make it later.
            }
        }

        DB::transaction(function () use ($clips, $manifest, $video, $events): void {
            $video->update($clips !== []
                ? ['status' => 'completed', 'error_message' => null]
                : ['status' => 'no_events', 'error_message' => $this->noClipReason(count($events), $manifest)]);
            $this->pushToTimeline($video, array_map(static fn (Clip $clip): int => $clip->id, $clips));
        });
    }

    /** @param list<string> $command */
    private function runProcess(array $command, string $name, int $timeout, ?callable $callback = null): string
    {
        $process = new Process($command, base_path());
        $process->setTimeout($timeout);
        $process->run($callback);
        if (! $process->isSuccessful()) {
            $diagnostic = trim(preg_replace('/^FCUT_PROGRESS .*\R?/m', '', $process->getErrorOutput()) ?? '');
            throw new RuntimeException($name.' thất bại'.($diagnostic === '' ? '.' : ': '.$diagnostic));
        }

        return $process->getOutput();
    }

    private function saveProgress(Video $video, array $progress): void
    {
        try {
            Cache::put('video-progress:'.$video->id, $progress, now()->addHours(12));
        } catch (\Throwable $exception) {
            // Progress is optional; a cache outage must not abort a video job.
            if (! $this->progressErrorReported) {
                report($exception);
                $this->progressErrorReported = true;
            }
        }
    }

    /** Explain why candidates produced no clip, so "N candidates, 0 clips" is not a mystery. */
    private function noClipReason(int $candidates, array $manifest): string
    {
        $skipped = is_array($manifest['skipped_events'] ?? null) ? $manifest['skipped_events'] : [];

        return sprintf(
            '%d ứng viên nhưng không ứng viên nào đủ tín hiệu để cắt (%d chỉ là Knock, %d tín hiệu đơn lẻ hoặc biểu tượng dịch chuyển không ổn định).',
            $candidates,
            (int) ($skipped['knock'] ?? 0),
            (int) ($skipped['single_signal'] ?? 0),
        );
    }

    /**
     * PE 2.2: put the new clips on the project's main video track. If the
     * source video sits on the track, its first occurrence is replaced by the
     * clips (other occurrences removed); otherwise the clips are appended.
     * The version bump makes an open editor reload instead of overwriting.
     *
     * @param  list<int>  $clipIds
     */
    private function pushToTimeline(Video $video, array $clipIds): void
    {
        if ($video->project_id === null || $clipIds === []) {
            return;
        }
        $project = Project::query()->whereKey($video->project_id)->lockForUpdate()->first();
        if ($project === null) {
            return;
        }
        $clipItems = array_map(static fn (int $id): array => ['type' => 'clip', 'id' => $id], $clipIds);
        $items = [];
        $placed = false;
        foreach ($project->timeline ?? [] as $item) {
            if (is_array($item) && ($item['type'] ?? null) === 'video' && (int) ($item['id'] ?? 0) === (int) $video->id) {
                if (! $placed) {
                    array_push($items, ...$clipItems);
                    $placed = true;
                }

                continue;
            }
            $items[] = $item;
        }
        if (! $placed) {
            array_push($items, ...$clipItems);
        }
        $project->forceFill(['timeline' => $items, 'timeline_version' => $project->timeline_version + 1])->save();
    }

    /** @param mixed $clip */
    private function saveClip(Video $video, mixed $clip): Clip
    {
        if (! is_array($clip)) {
            throw new RuntimeException('Cutter trả một clip không hợp lệ.');
        }
        $path = $clip['path'] ?? null;
        $events = $clip['events'] ?? null;
        if (! is_string($path) || $path === '' || ! is_array($events)
            || ! isset($clip['start_seconds'], $clip['end_seconds'])
            || ! is_numeric($clip['start_seconds']) || ! is_numeric($clip['end_seconds'])) {
            throw new RuntimeException('Manifest có clip thiếu path, mốc thời gian hoặc events.');
        }

        $absolutePath = realpath(base_path($path));
        $clipRoot = realpath(base_path('clips'));
        if ($absolutePath === false || $clipRoot === false
            || ! str_starts_with($absolutePath, $clipRoot.DIRECTORY_SEPARATOR)
            || ! is_file($absolutePath)) {
            throw new RuntimeException('Manifest trỏ tới file clip không tồn tại hoặc ngoài thư mục clips.');
        }
        $firstEvent = $events[0] ?? [];
        if (! is_array($firstEvent)) {
            throw new RuntimeException('Manifest có event trong clip không hợp lệ.');
        }

        return $video->clips()->create([
            'user_id' => $video->user_id,
            'path' => $path,
            'label' => is_string($firstEvent['event'] ?? null) ? $firstEvent['event'] : null,
            'start_seconds' => (float) $clip['start_seconds'],
            'end_seconds' => (float) $clip['end_seconds'],
            'status' => 'ready',
            // cut.py marks a clip review-free only when every event is confirmed and scored.
            'review_required' => (bool) ($clip['review_required'] ?? true),
        ]);
    }
}
