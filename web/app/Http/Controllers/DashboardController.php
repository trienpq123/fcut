<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessVideo;
use App\Jobs\ExportClip;
use App\Http\Requests\ClipEditorRequest;
use App\Http\Requests\ExportClipRequest;
use App\Http\Requests\UploadVodRequest;
use App\Models\Clip;
use App\Models\Video;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $videos = $request->user()->videos()->with(['clips' => fn ($query) => $query->latest()])->latest()->get();

        return view('dashboard', compact('videos'));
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

    public function downloadExport(Request $request, Clip $clip): BinaryFileResponse
    {
        Gate::authorize('view', $clip);
        abort_unless($clip->export_status === 'completed' && is_string($clip->export_path), 404);
        $path = realpath(base_path($clip->export_path));
        $exportRoot = realpath(base_path('clips/exports'));
        abort_unless($path !== false && $exportRoot !== false && str_starts_with($path, $exportRoot.DIRECTORY_SEPARATOR), 404);

        return response()->download($path, basename($path), ['Content-Type' => 'video/mp4']);
    }
}
