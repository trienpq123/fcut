<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectRequest;
use App\Http\Requests\ProjectVideoUploadRequest;
use App\Http\Requests\TimelineRequest;
use App\Jobs\ProcessVideo;
use App\Models\Project;
use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ProjectController extends Controller
{
    /** Statuses from which a video may be (re)cut. */
    private const CUTTABLE = ['uploaded', 'error', 'no_events'];

    public function index(Request $request): View
    {
        return view('projects.index', ['projects' => $request->user()->projects()->latest()->get()]);
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        $project = $request->user()->projects()->create($request->validated());

        return redirect()->route('projects.show', $project)->with('status', 'Đã tạo project. Hãy upload video vào project.');
    }

    public function show(Request $request, int $project): View
    {
        $owned = $this->owned($request, $project);
        $videos = $owned->videos()->withCount('clips')->latest()->get();
        $clips = $owned->clips()
            ->with('video:id,original_name')
            ->orderBy('videos.id')
            ->orderBy('clips.start_seconds')
            ->get(['clips.id', 'clips.video_id', 'clips.label', 'clips.start_seconds', 'clips.end_seconds', 'clips.review_required']);

        return view('projects.show', [
            'project' => $owned,
            'videos' => $videos,
            'clips' => $clips,
            'timeline' => $this->validItems($owned->timeline ?? [], $clips->pluck('id')->all(), $videos->pluck('id')->all()),
        ]);
    }

    public function update(ProjectRequest $request, int $project): RedirectResponse
    {
        $ownedProject = $this->owned($request, $project);
        $ownedProject->update($request->validated());

        return redirect()->route('projects.show', $ownedProject)->with('status', 'Đã đổi tên project.');
    }

    /** PE 1.2: upload one or more videos into the project; nothing is cut yet. */
    public function storeVideos(ProjectVideoUploadRequest $request, int $project): RedirectResponse
    {
        $owned = $this->owned($request, $project);
        $files = $request->validated()['vods'];
        foreach ($files as $file) {
            $owned->videos()->create([
                'user_id' => $request->user()->id,
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $file->store('uploads/'.$request->user()->id, 'local'),
                'status' => 'uploaded',
            ]);
        }
        $owned->touch();

        return redirect()->route('projects.show', $owned)
            ->with('status', 'Đã upload '.count($files).' video. Chọn video rồi bấm Cắt nhanh.');
    }

    /** PE 2.1: quick-cut the selected project video in the background. */
    public function cutVideo(Request $request, int $project): RedirectResponse
    {
        $owned = $this->owned($request, $project);
        $videoId = $request->validate(['video_id' => ['required', 'integer']], ['video_id.required' => 'Chọn video cần cắt.'])['video_id'];
        $target = $owned->videos()->findOrFail($videoId);
        if (! Storage::disk('local')->exists($target->stored_path)) {
            return back()->withErrors(['video' => 'Không tìm thấy file video nguồn.']);
        }

        // Conditional claim so a double click cannot queue two jobs.
        $claimed = Video::query()->whereKey($target->id)->whereIn('status', self::CUTTABLE)
            ->update(['status' => 'queued', 'error_message' => null, 'event_count' => null]);
        if ($claimed !== 1) {
            return back()->with('status', 'Video đang được cắt hoặc đã cắt xong; không tạo thêm job.');
        }

        try {
            Bus::dispatch(new ProcessVideo($target->fresh()));
        } catch (\Throwable $exception) {
            Video::query()->whereKey($target->id)->where('status', 'queued')
                ->update(['status' => 'error', 'error_message' => 'Không thể xếp hàng cắt video. Hãy kiểm tra Redis và thử lại.']);
            report($exception);

            return back()->withErrors(['video' => 'Không thể xếp hàng cắt video. Hãy kiểm tra Redis.']);
        }

        return back()->with('status', 'Đã xếp hàng cắt nhanh "'.$target->original_name.'". Xong sẽ tự đẩy clip xuống track Video chính.');
    }

    /** Save the main video track; the version guards against overwriting clips pushed by a finished cut. */
    public function updateTimeline(TimelineRequest $request, int $project): JsonResponse
    {
        $owned = $this->owned($request, $project);
        $data = $request->validated();
        $clipIds = $owned->clips()->pluck('clips.id')->all();
        $videoIds = $owned->videos()->pluck('id')->all();
        $items = $this->validItems($data['items'], $clipIds, $videoIds);
        if (count($items) !== count($data['items'])) {
            return response()->json(['message' => 'Timeline có mục không thuộc project.'], 422);
        }

        $saved = Project::query()->whereKey($owned->id)->where('timeline_version', $data['version'])
            ->update(['timeline' => json_encode($items), 'timeline_version' => $data['version'] + 1, 'updated_at' => now()]);
        if ($saved !== 1) {
            return response()->json([
                'message' => 'Timeline đã thay đổi ở nơi khác (ví dụ vừa cắt xong video).',
                'version' => $owned->fresh()->timeline_version,
            ], 409);
        }

        return response()->json(['version' => $data['version'] + 1]);
    }

    /** Stream a source video for preview (supports range requests). */
    public function videoFile(Request $request, int $project, int $video): BinaryFileResponse
    {
        $target = $this->owned($request, $project)->videos()->findOrFail($video);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($target->stored_path), 404);

        return response()->file($disk->path($target->stored_path));
    }

    private function owned(Request $request, int $project): Project
    {
        return $request->user()->projects()->findOrFail($project);
    }

    /**
     * Keep only items that reference this project's clips/videos.
     *
     * @param  array<int, mixed>  $items
     * @param  list<int>  $clipIds
     * @param  list<int>  $videoIds
     * @return list<array{type: string, id: int}>
     */
    private function validItems(array $items, array $clipIds, array $videoIds): array
    {
        $allowed = ['clip' => array_flip($clipIds), 'video' => array_flip($videoIds)];
        $valid = [];
        foreach ($items as $item) {
            $type = is_array($item) ? ($item['type'] ?? null) : null;
            $id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;
            if (is_string($type) && isset($allowed[$type][$id])) {
                $valid[] = ['type' => $type, 'id' => $id];
            }
        }

        return $valid;
    }
}
