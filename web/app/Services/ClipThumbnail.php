<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Clip;
use Symfony\Component\Process\Process;

/**
 * JPEG thumbnail of a clip's event moment, cached in clips/thumbs/{id}.jpg.
 * Clips start PRE_SECONDS (3s) before the event, so that frame is used; the
 * centre 16:9 band of the vertical 1080x1920 clip holds the gameplay.
 */
final class ClipThumbnail
{
    /** Absolute path of an up-to-date thumbnail, or null if it cannot be made. */
    public function ensure(Clip $clip): ?string
    {
        $source = realpath(base_path($clip->path));
        $clipRoot = realpath(base_path('clips'));
        if ($source === false || $clipRoot === false || ! str_starts_with($source, $clipRoot.DIRECTORY_SEPARATOR) || ! is_file($source)) {
            return null;
        }

        $directory = $clipRoot.DIRECTORY_SEPARATOR.'thumbs';
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return null;
        }
        $thumbnail = $directory.DIRECTORY_SEPARATOR.$clip->id.'.jpg';
        if (is_file($thumbnail) && filemtime($thumbnail) >= filemtime($source)) {
            return $thumbnail;
        }

        $at = min(3.0, max(0.0, ((float) $clip->end_seconds - (float) $clip->start_seconds) / 2));
        $temporary = $directory.DIRECTORY_SEPARATOR.$clip->id.'-'.bin2hex(random_bytes(4)).'.tmp.jpg';
        $process = new Process([
            'ffmpeg', '-v', 'error', '-y', '-ss', sprintf('%.2f', $at), '-i', $source,
            '-frames:v', '1', '-vf', 'crop=iw:trunc(iw*9/16/2)*2,scale=480:-2', '-q:v', '4', $temporary,
        ]);
        $process->setTimeout(30);
        $process->run();
        if (! $process->isSuccessful() || ! is_file($temporary)) {
            @unlink($temporary);

            return null;
        }
        rename($temporary, $thumbnail);

        return $thumbnail;
    }
}
