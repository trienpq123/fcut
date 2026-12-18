<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Clip;
use App\Models\Highlight;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Concatenates owned clips in the requested order without changing sources. */
final class HighlightService
{
    /** Upper bound per merge; matches CreateHighlightRequest. */
    public const MAX_CLIPS = 300;

    private const PROCESS_TIMEOUT = 900;

    /**
     * Each clip is first normalised alone (1080x1920, 30fps, stereo AAC) into
     * a temporary segment, then the identical segments are joined with the
     * concat demuxer without re-encoding. Only one clip is decoded at a time,
     * so memory stays flat for long timelines (one FFmpeg with N inputs would
     * open N decoders at once, which is why merges used to be capped at 20).
     */
    public function render(Highlight $highlight): void
    {
        $highlight->update(['status' => 'processing', 'error_message' => null]);
        $ids = array_values(array_map('intval', (array) $highlight->clip_ids));
        if (count($ids) < 2) {
            throw new RuntimeException('Highlight cần ít nhất hai clip.');
        }

        $clips = Clip::query()->where('user_id', $highlight->user_id)->whereIn('id', $ids)->get()->keyBy('id');
        if ($clips->count() !== count(array_unique($ids))) {
            throw new RuntimeException('Một clip không còn thuộc tài khoản hoặc đã bị xóa.');
        }

        $directory = base_path('clips/highlights');
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Không tạo được thư mục highlight.');
        }
        $work = $directory.'/tmp-'.$highlight->id.'-'.bin2hex(random_bytes(4));
        if (! mkdir($work, 0775) && ! is_dir($work)) {
            throw new RuntimeException('Không tạo được thư mục tạm để ghép.');
        }
        $relativeOutput = 'clips/highlights/'.$highlight->id.'-'.bin2hex(random_bytes(6)).'.mp4';
        $output = base_path($relativeOutput);

        try {
            $list = [];
            foreach ($ids as $index => $id) {
                $clip = $clips->get($id);
                if (! $clip instanceof Clip) {
                    throw new RuntimeException('Không đọc được clip đã chọn.');
                }
                $source = $this->safeClipPath($this->renderedOrSource($clip));
                $segment = sprintf('%s/seg-%04d.mp4', $work, $index);
                $this->normalise($source, $segment);
                $list[] = "file '".basename($segment)."'";
            }
            file_put_contents($work.'/list.txt', implode("\n", $list)."\n");
            $this->run([
                'ffmpeg', '-hide_banner', '-loglevel', 'error', '-y', '-f', 'concat', '-safe', '0',
                '-i', $work.'/list.txt', '-c', 'copy', '-movflags', '+faststart', $output,
            ], 'nối các đoạn');
        } catch (\Throwable $exception) {
            if (is_file($output)) {
                unlink($output);
            }
            throw $exception;
        } finally {
            foreach (glob($work.'/*') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($work);
        }
        $highlight->update(['status' => 'completed', 'output_path' => $relativeOutput]);
    }

    /** Re-encode one clip to the shared segment format (silent audio if it has none). */
    private function normalise(string $source, string $segment): void
    {
        $command = ['ffmpeg', '-hide_banner', '-loglevel', 'error', '-y', '-i', $source];
        $hasAudio = $this->hasAudio($source);
        if (! $hasAudio) {
            array_push($command, '-f', 'lavfi', '-i', 'anullsrc=channel_layout=stereo:sample_rate=48000');
        }
        array_push(
            $command,
            '-map', '0:v:0', '-map', $hasAudio ? '0:a:0' : '1:a:0',
            '-vf', 'fps=30,scale=1080:1920:force_original_aspect_ratio=decrease,pad=1080:1920:(ow-iw)/2:(oh-ih)/2:black,setsar=1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '160k', '-ar', '48000', '-ac', '2', '-shortest', $segment,
        );
        $this->run($command, 'chuẩn hóa clip');
    }

    /** @param list<string> $command */
    private function run(array $command, string $step): void
    {
        $process = new Process($command, base_path());
        $process->setTimeout(self::PROCESS_TIMEOUT);
        $process->run();
        if (! $process->isSuccessful()) {
            $diagnostic = trim($process->getErrorOutput());
            throw new RuntimeException('FFmpeg ghép highlight thất bại ở bước '.$step.($diagnostic === '' ? '.' : ': '.$diagnostic));
        }
    }

    private function renderedOrSource(Clip $clip): string
    {
        if ($clip->export_status === 'completed' && is_string($clip->export_path) && is_file(base_path($clip->export_path))) {
            return $clip->export_path;
        }

        return $clip->path;
    }

    private function safeClipPath(string $relative): string
    {
        $path = realpath(base_path($relative));
        $root = realpath(base_path('clips'));
        if ($path === false || $root === false || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            throw new RuntimeException('Không tìm thấy clip nguồn hoặc đường dẫn nằm ngoài clips.');
        }

        return $path;
    }

    private function hasAudio(string $path): bool
    {
        $process = new Process(['ffprobe', '-v', 'error', '-select_streams', 'a:0', '-show_entries', 'stream=index', '-of', 'csv=p=0', $path]);
        $process->setTimeout(30);
        $process->run();

        return $process->isSuccessful() && trim($process->getOutput()) !== '';
    }

}
