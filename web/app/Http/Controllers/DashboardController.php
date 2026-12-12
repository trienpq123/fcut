<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessVideo;
use App\Models\Clip;
use App\Models\Video;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $videos = $request->user()->videos()->with(['clips' => fn ($query) => $query->latest()])->latest()->get();

        return view('dashboard', compact('videos'));
    }

    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vod' => ['required', 'file', 'mimes:mp4,mov', 'max:2097152'],
        ], [
            'vod.mimes' => 'Chỉ nhận video MP4 hoặc MOV.',
            'vod.max' => 'Video tối đa 2GB.',
        ]);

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

    public function download(Request $request, Clip $clip): Response
    {
        abort_unless($clip->user_id === $request->user()->id, 404);
        $path = realpath(base_path($clip->path));
        $clipRoot = realpath(base_path('clips'));
        abort_unless($path !== false && $clipRoot !== false && str_starts_with($path, $clipRoot.DIRECTORY_SEPARATOR), 404);

        return response()->file($path, ['Content-Type' => 'video/mp4']);
    }
}
