<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Clip;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Renders one owned clip to a new file using its saved editor settings. */
final class ClipExportService
{
    private const PROCESS_TIMEOUT = 900;
    private const SLOW_RATE = 0.8;

    public function export(Clip $clip): void
    {
        $clip->update(['export_status' => 'processing', 'export_error' => null]);
        $source = $this->safeClipPath($clip->path);
        $duration = $this->probeDuration($source);
        $settings = is_array($clip->edit_settings) ? $clip->edit_settings : [];
        $start = (float) ($settings['trim_start'] ?? 0);
        $endSetting = $settings['trim_end'] ?? null;
        $end = $endSetting === null || $endSetting === '' ? $duration : (float) $endSetting;
        if ($start < 0 || $end <= $start || $end > $duration + 0.05) {
            throw new RuntimeException('Thiết lập trim không nằm trong thời lượng clip thực.');
        }
        $end = min($duration, $end);

        $outputDirectory = base_path('clips/exports');
        if (! is_dir($outputDirectory) && ! mkdir($outputDirectory, 0775, true) && ! is_dir($outputDirectory)) {
            throw new RuntimeException('Không tạo được thư mục export.');
        }
        $relativeOutput = 'clips/exports/'.$clip->id.'-'.bin2hex(random_bytes(6)).'.mp4';
        $output = base_path($relativeOutput);
        $captionRelative = null;
        $exported = false;
        try {
            $filters = $this->filters($settings, $source, $start, $end, $clip->id);
            $captionRelative = $filters['caption_relative'];
            $command = ['ffmpeg', '-hide_banner', '-loglevel', 'error', '-y', '-i', $source];
            $command[] = '-filter_complex';
            $command[] = $filters['graph'];
            $command[] = '-map';
            $command[] = '[v]';
            if ($filters['has_audio']) {
                $command[] = '-map';
                $command[] = '[a]';
            }
            $command = array_merge($command, [
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20',
                '-pix_fmt', 'yuv420p', '-movflags', '+faststart',
            ]);
            if ($filters['has_audio']) {
                $command = array_merge($command, ['-c:a', 'aac', '-b:a', '160k']);
            }
            $command = array_merge($command, ['-shortest', $output]);
            $process = new Process($command, base_path());
            $process->setTimeout(self::PROCESS_TIMEOUT);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($output)) {
                $diagnostic = trim($process->getErrorOutput());
                throw new RuntimeException('FFmpeg export thất bại'.($diagnostic === '' ? '.' : ': '.$diagnostic));
            }
            $clip->update(['export_status' => 'completed', 'export_path' => $relativeOutput]);
            $exported = true;
        } finally {
            if (! $exported && is_file($output)) {
                unlink($output);
            }
            if ($captionRelative !== null) {
                Storage::disk('local')->delete($captionRelative);
            }
        }
    }

    /** @return array{graph:string,has_audio:bool,caption_relative:?string} */
    private function filters(array $settings, string $source, float $start, float $end, int $clipId): array
    {
        $hasAudio = $this->hasAudio($source);
        $trimEnd = ':end='.self::number($end);
        $video = '[0:v]trim=start='.self::number($start).$trimEnd.',setpts=PTS-STARTPTS';
        if ((bool) ($settings['slow_mo'] ?? false)) {
            $video .= ',setpts=PTS/'.self::SLOW_RATE;
        }
        $color = $settings['color'] ?? 'giat-giat';
        $video .= $color === 'cinematic' ? ',eq=contrast=1.08:saturation=0.86' : ',eq=contrast=1.08:saturation=1.15';
        $layout = $settings['layout'] ?? 'original';
        if (! in_array($layout, ['original', 'blur_16x9', 'large_16x9'], true)) {
            throw new RuntimeException('Bố cục export không hợp lệ.');
        }
        if ($layout === 'original') {
            $video .= ',scale=1080:1920:force_original_aspect_ratio=decrease,pad=1080:1920:(ow-iw)/2:(oh-ih)/2:black';
        } else {
            // Only the explicit 16:9 choices remove padding; never infer dark
            // pixels as padding, because they may belong to the gameplay.
            $video .= ',crop=iw:floor(iw*9/16/2)*2:0:(ih-oh)/2,split=2[bg][fg];';
            $video .= '[bg]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,gblur=sigma=20[background];';
            $video .= $layout === 'large_16x9'
                ? '[fg]scale=1350:-2,crop=1080:ih:(iw-ow)/2:0[foreground];'
                : '[fg]scale=1080:-2[foreground];';
            $video .= '[background][foreground]overlay=(W-w)/2:(H-h)/2';
        }
        $captionRelative = null;
        $caption = trim((string) ($settings['caption'] ?? ''));
        if ($caption !== '') {
            $captionRelative = 'runtime/exports/'.$clipId.'-'.bin2hex(random_bytes(6)).'.txt';
            // drawtext parses '%' expansions even when the caption comes from
            // textfile; escape it before writing so user text remains literal.
            $captionForDrawtext = str_replace('%', '\\%', $this->formatCaption($caption));
            if (! Storage::disk('local')->put($captionRelative, $captionForDrawtext)) {
                throw new RuntimeException('Không ghi được caption tạm cho export.');
            }
            $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
            if (! is_file($font)) {
                Storage::disk('local')->delete($captionRelative);
                throw new RuntimeException('Không tìm thấy font Unicode cho caption export.');
            }
            $video .= ',drawtext=fontfile='.self::filterPath($font).':textfile='.self::filterPath(Storage::disk('local')->path($captionRelative)).':fontcolor=yellow:fontsize=min(h/28\\,w/18):x=(w-text_w)/2:y=h-text_h-h*0.08:fix_bounds=1:box=1:boxcolor=black@0.45:boxborderw=12';
        }
        $video .= '[v]';
        $graph = $video;
        if ($hasAudio) {
            $audio = '[0:a]atrim=start='.self::number($start).$trimEnd.',asetpts=PTS-STARTPTS';
            if ((bool) ($settings['slow_mo'] ?? false)) {
                $audio .= ',atempo='.self::SLOW_RATE;
            }
            $graph .= ';'.$audio.'[a]';
        }

        return ['graph' => $graph, 'has_audio' => $hasAudio, 'caption_relative' => $captionRelative];
    }

    private static function number(float $value): string
    {
        return number_format($value, 3, '.', '');
    }

    private function formatCaption(string $caption): string
    {
        if (mb_strlen($caption) > 72) {
            throw new RuntimeException('Caption tối đa 72 ký tự để không che HUD.');
        }
        $words = preg_split('/\\s+/u', trim($caption), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            if (mb_strlen($word) > 24) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                while (mb_strlen($word) > 24) {
                    $lines[] = mb_substr($word, 0, 24);
                    $word = mb_substr($word, 24);
                }
                $line = $word;
                continue;
            }
            $candidate = $line === '' ? $word : $line.' '.$word;
            if (mb_strlen($candidate) > 24) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        if (count($lines) > 3) {
            throw new RuntimeException('Caption dài quá vùng an toàn (tối đa 3 dòng).');
        }

        return implode("\n", $lines);
    }

    private static function filterPath(string $path): string
    {
        return str_replace(['\\', ':', "'"], ['\\\\', '\\:', "\\'"], $path);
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

    private function probeDuration(string $source): float
    {
        $process = new Process(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=nw=1:nk=1', $source]);
        $process->setTimeout(30);
        $process->run();
        $duration = (float) trim($process->getOutput());
        if (! $process->isSuccessful() || $duration <= 0) {
            throw new RuntimeException('Không đọc được thời lượng clip nguồn.');
        }

        return $duration;
    }

    private function hasAudio(string $source): bool
    {
        $process = new Process(['ffprobe', '-v', 'error', '-select_streams', 'a:0', '-show_entries', 'stream=index', '-of', 'csv=p=0', $source]);
        $process->setTimeout(30);
        $process->run();

        return $process->isSuccessful() && trim($process->getOutput()) !== '';
    }
}
