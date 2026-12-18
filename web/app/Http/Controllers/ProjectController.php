<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        return view('projects.index', ['projects' => $request->user()->projects()->latest()->get()]);
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        $project = $request->user()->projects()->create($request->validated());

        return redirect()->route('projects.show', $project)->with('status', 'Đã tạo project.');
    }

    public function show(Request $request, int $project): View
    {
        // Videos are not linked to projects yet (backlog PE 1.2), so the editor
        // library lists every clip of the signed-in user.
        return view('projects.show', [
            'project' => $request->user()->projects()->findOrFail($project),
            'clips' => $request->user()->clips()
                ->with('video:id,original_name')
                ->orderBy('video_id')
                ->orderBy('start_seconds')
                ->get(['id', 'video_id', 'label', 'start_seconds', 'end_seconds', 'review_required']),
        ]);
    }

    public function update(ProjectRequest $request, int $project): RedirectResponse
    {
        $ownedProject = $request->user()->projects()->findOrFail($project);
        $ownedProject->update($request->validated());

        return redirect()->route('projects.show', $ownedProject)->with('status', 'Đã đổi tên project.');
    }
}
