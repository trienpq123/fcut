<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessVideo;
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
}
