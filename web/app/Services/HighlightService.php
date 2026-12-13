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
    private const PROCESS_TIMEOUT = 900;

    public function render(Highlight $highlight): void
    {
        $highlight->update(['status' => 'processing', 'error_message' => null]);
        $ids = array_values(array_map('intval', (array) $highlight->clip_ids));
        if (count($ids) < 2) {
            throw new RuntimeException('Highlight cần ít nhất hai clip.');
        }

        $clips = Clip::query()->where('user_id', $highlight->user_id)->whereIn('id', $ids)->get()->keyBy('id');
        if ($clips->count() !== count($ids)) {
            throw new RuntimeException('Một clip không còn thuộc tài khoản hoặc đã bị xóa.');
        }

        $inputs = [];
        foreach ($ids as $id) {
            $clip = $clips->get($id);
            if (! $clip instanceof Clip) {
                throw new RuntimeException('Không đọc được clip đã chọn.');
            }
            $relative = $this->renderedOrSource($clip);
            $inputs[] = ['path' => $this->safeClipPath($relative), 'duration' => $this->duration($this->safeClipPath($relative)), 'audio' => $this->hasAudio($this->safeClipPath($relative))];
        }

        $directory = base_path('clips/highlights');
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Không tạo được thư mục highlight.');
        }
        $relativeOutput = 'clips/highlights/'.$highlight->id.'-'.bin2hex(random_bytes(6)).'.mp4';
        $output = base_path($relativeOutput);
        $command = ['ffmpeg', '-hide_banner', '-loglevel', 'error', '-y'];
        foreach ($inputs as $input) {
            $command[] = '-i';
            $command[] = $input['path'];
        }
        $filters = [];
        foreach ($inputs as $index => $input) {
            $videoLabel = 'v'.$index;
            $filters[] = '['.$index.':v]fps=30,scale=1080:1920:force_original_aspect_ratio=decrease,pad=1080:1920:(ow-iw)/2:(oh-ih)/2:black,setsar=1,setpts=PTS-STARTPTS['.$videoLabel.']';
            $audioLabel = 'a'.$index;
            if ($input['audio']) {
                $filters[] = '['.$index.':a]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,asetpts=PTS-STARTPTS['.$audioLabel.']';
            } else {
                $filters[] = 'anullsrc=channel_layout=stereo:sample_rate=48000,atrim=duration='.self::number($input['duration']).',asetpts=PTS-STARTPTS['.$audioLabel.']';
            }
        }
        $concatInputs = '';
        foreach (range(0, count($inputs) - 1) as $index) {
            $concatInputs .= '[v'.$index.'][a'.$index.']';
        }
        $filters[] = $concatInputs.'concat=n='.count($inputs).':v=1:a=1[vout][aout]';
        $command = array_merge($command, ['-filter_complex', implode(';', $filters), '-map', '[vout]', '-map', '[aout]', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '160k', '-movflags', '+faststart', '-shortest', $output]);
        $process = new Process($command, base_path());
        $process->setTimeout(self::PROCESS_TIMEOUT);
        $process->run();
        if (! $process->isSuccessful() || ! is_file($output)) {
            if (is_file($output)) {
                unlink($output);
            }
            $diagnostic = trim($process->getErrorOutput());
            throw new RuntimeException('FFmpeg ghép highlight thất bại'.($diagnostic === '' ? '.' : ': '.$diagnostic));
        }
        $highlight->update(['status' => 'completed', 'output_path' => $relativeOutput]);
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

    private function duration(string $path): float
    {
        $process = new Process(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=nw=1:nk=1', $path]);
        $process->setTimeout(30);
        $process->run();
        $duration = (float) trim($process->getOutput());
        if (! $process->isSuccessful() || $duration <= 0) {
            throw new RuntimeException('Không đọc được thời lượng clip để ghép.');
        }

        return $duration;
    }

    private function hasAudio(string $path): bool
    {
        $process = new Process(['ffprobe', '-v', 'error', '-select_streams', 'a:0', '-show_entries', 'stream=index', '-of', 'csv=p=0', $path]);
        $process->setTimeout(30);
        $process->run();

        return $process->isSuccessful() && trim($process->getOutput()) !== '';
    }

    private static function number(float $value): string
    {
        return number_format($value, 3, '.', '');
    }
}
