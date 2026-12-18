<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessVideo;
use App\Jobs\ExportClip;
use App\Jobs\RenderHighlight;
use App\Http\Requests\ClipEditorRequest;
use App\Http\Requests\CreateHighlightRequest;
use App\Http\Requests\ExportClipRequest;
use App\Http\Requests\UploadVodRequest;
use App\Models\Clip;
use App\Models\Video;
use App\Models\Highlight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Process\Process;

final class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $videos = $request->user()->videos()->with(['clips' => fn ($query) => $query->orderBy('start_seconds')])->latest()->get();
        $highlights = $request->user()->highlights()->latest()->get();
        $projects = $request->user()->projects()->latest()->get();

        return view('dashboard', compact('videos', 'highlights', 'projects'));
    }

    public function upload(UploadVodRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $file = $data['vod'];
        $directory = 'uploads/'.$request->user()->id;
        $storedPath = $file->store($directory, 'local');
        $video = $request->user()->videos()->create([
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'queued',
        ]);

        ProcessVideo::dispatch($video);

        return redirect()->route('dashboard')->with('status', 'Đã nhận video. Worker đang xử lý nền.');
    }

    public function download(Request $request, Clip $clip): BinaryFileResponse
    {
        Gate::authorize('view', $clip);
        $path = realpath(base_path($clip->path));
        $clipRoot = realpath(base_path('clips'));
        abort_unless($path !== false && $clipRoot !== false && str_starts_with($path, $clipRoot.DIRECTORY_SEPARATOR), 404);

        return response()->file($path, ['Content-Type' => 'video/mp4']);
    }

    /**
     * JPEG thumbnail of the clip's event moment, cached next to the clips.
     * Clips start PRE_SECONDS (3s) before the event, so that frame is used;
     * the centre 16:9 band of the vertical 1080x1920 clip holds the gameplay.
     */
    public function thumbnail(Request $request, Clip $clip): BinaryFileResponse
    {
        Gate::authorize('view', $clip);
        $source = realpath(base_path($clip->path));
        $clipRoot = realpath(base_path('clips'));
        abort_unless($source !== false && $clipRoot !== false && str_starts_with($source, $clipRoot.DIRECTORY_SEPARATOR), 404);

        $directory = $clipRoot.DIRECTORY_SEPARATOR.'thumbs';
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            abort(500, 'Không tạo được thư mục thumbnail.');
        }
        $thumbnail = $directory.DIRECTORY_SEPARATOR.$clip->id.'.jpg';
        if (! is_file($thumbnail) || filemtime($thumbnail) < filemtime($source)) {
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
                abort(404);
            }
            rename($temporary, $thumbnail);
        }

        return response()->file($thumbnail, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function retryVideo(Request $request, Video $video): RedirectResponse
    {
        abort_unless((int) $video->user_id === (int) $request->user()->id, 403);
        if (! Storage::disk('local')->exists($video->stored_path)) {
            return redirect()->route('dashboard')->withErrors(['video' => 'Không tìm thấy video nguồn để thử lại.']);
        }

        // Chuyển trạng thái có điều kiện để hai lần bấm không tạo hai job.
        $claimed = Video::query()->whereKey($video->id)
            ->where('user_id', $request->user()->id)->where('status', 'error')
            ->update(['status' => 'queued', 'error_message' => null, 'event_count' => null]);
        if ($claimed !== 1) {
            return redirect()->route('dashboard')->with('status', 'Video không còn ở trạng thái lỗi; không tạo thêm job.');
        }

        try {
            Bus::dispatch(new ProcessVideo($video->fresh()));
        } catch (\Throwable $exception) {
            Video::query()->whereKey($video->id)->where('status', 'queued')
                ->update(['status' => 'error', 'error_message' => 'Không thể xếp hàng thử lại. Hãy kiểm tra Redis và thử lại.']);
            report($exception);

            return redirect()->route('dashboard')->withErrors(['video' => 'Không thể xếp hàng thử lại. Hãy kiểm tra Redis.']);
        }

        return redirect()->route('dashboard')->with('status', 'Đã xếp hàng thử lại video.');
    }

    public function videoProgress(Request $request, Video $video): JsonResponse
    {
        abort_unless((int) $video->user_id === (int) $request->user()->id, 403);
        $progress = null;
        if ($video->status === 'processing') {
            try {
                $progress = Cache::get('video-progress:'.$video->id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return response()->json(['status' => $video->status, 'progress' => $progress]);
    }

    public function edit(Request $request, Clip $clip): View
    {
        Gate::authorize('view', $clip);

        return view('clips.edit', [
            'clip' => $clip,
            'settings' => $clip->edit_settings ?? [
                'caption' => '',
                'music' => 'none',
                'slow_mo' => false,
                'trim_start' => 0,
                'trim_end' => null,
                'color' => 'giat-giat',
            ],
            'musicAssets' => [],
        ]);
    }

    public function update(ClipEditorRequest $request, Clip $clip): RedirectResponse
    {
        $data = $request->validated();
        $clip->update([
            'edit_settings' => [
                'caption' => $data['caption'] ?? '',
                'music' => $data['music'],
                'slow_mo' => (bool) ($data['slow_mo'] ?? false),
                'trim_start' => (float) $data['trim_start'],
                'trim_end' => ($data['trim_end'] ?? null) === null || $data['trim_end'] === ''
                    ? null : (float) $data['trim_end'],
                'color' => $data['color'],
                'layout' => $data['layout'],
            ],
        ]);

        return redirect()->route('clips.edit', $clip)->with('status', 'Đã lưu tùy chọn review cho clip.');
    }

    public function export(ExportClipRequest $request, Clip $clip): RedirectResponse
    {
        if ($clip->export_status === 'processing' || $clip->export_status === 'queued') {
            return redirect()->route('clips.edit', $clip)->with('status', 'Export đang được xử lý.');
        }
        $clip->update(['export_status' => 'queued', 'export_error' => null]);
        ExportClip::dispatch($clip);

        return redirect()->route('clips.edit', $clip)->with('status', 'Đã xếp hàng export; hãy tải lại để xem trạng thái.');
    }

    public function createHighlight(CreateHighlightRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $order = array_map('intval', $data['order']);
        $clipIds = array_map('intval', $data['clip_ids']);
        usort($clipIds, static fn (int $left, int $right): int => ($order[$left] ?? PHP_INT_MAX) <=> ($order[$right] ?? PHP_INT_MAX));
        $highlight = $request->user()->highlights()->create([
            'clip_ids' => $clipIds,
            'status' => 'queued',
        ]);
        RenderHighlight::dispatch($highlight)->onQueue('highlights');

        return redirect()->route('dashboard')->with('status', 'Đã xếp hàng ghép highlight; hãy tải lại để xem trạng thái.');
    }

    public function downloadExport(Request $request, Clip $clip): BinaryFileResponse
    {
        Gate::authorize('view', $clip);
        abort_unless($clip->export_status === 'completed' && is_string($clip->export_path), 404);
        $path = realpath(base_path($clip->export_path));
        $exportRoot = realpath(base_path('clips/exports'));
        abort_unless($path !== false && $exportRoot !== false && str_starts_with($path, $exportRoot.DIRECTORY_SEPARATOR), 404);

        return response()->download($path, basename($path), ['Content-Type' => 'video/mp4']);
    }

    public function downloadHighlight(Request $request, Highlight $highlight): BinaryFileResponse
    {
        Gate::authorize('view', $highlight);
        abort_unless($highlight->status === 'completed' && is_string($highlight->output_path), 404);
        $path = realpath(base_path($highlight->output_path));
        $root = realpath(base_path('clips/highlights'));
        abort_unless($path !== false && $root !== false && str_starts_with($path, $root.DIRECTORY_SEPARATOR), 404);

        return response()->download($path, basename($path), ['Content-Type' => 'video/mp4']);
    }
}
