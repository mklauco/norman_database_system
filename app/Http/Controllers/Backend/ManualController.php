<?php

declare(strict_types=1);

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backend\StoreManualRequest;
use App\Http\Requests\Backend\UpdateManualRequest;
use App\Models\Backend\Manual;
use App\Services\Backend\ManualPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ManualController extends Controller
{
    public function __construct(private readonly ManualPages $pages) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Manual::class);

        $manuals = Manual::query()
            ->visibleTo($request->user())
            ->with('updater')
            ->orderBy('title')
            ->get();

        return view('backend.manuals.index', ['manuals' => $manuals, 'pages' => $this->pages]);
    }

    public function show(Manual $manual): View
    {
        Gate::authorize('view', $manual);

        $manual->load(['creator', 'updater']);

        return view('backend.manuals.show', [
            'manual' => $manual,
            'html' => $this->pages->render($manual->content),
            'linkedPages' => $this->pages->resolve($manual->route_names ?? []),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Manual::class);

        return view('backend.manuals.create', [
            'manual' => new Manual(['is_active' => true, 'roles' => ['admin', 'super_admin'], 'route_names' => []]),
            'allPages' => $this->pages->all(),
        ]);
    }

    public function store(StoreManualRequest $request): RedirectResponse
    {
        $manual = Manual::create([
            ...$request->safe()->except('is_active'),
            'route_names' => $request->validated('route_names') ?? [],
            'is_active' => $request->boolean('is_active'),
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        return redirect()->route('manuals.show', $manual)->with('success', 'Manual saved.');
    }

    public function edit(Manual $manual): View
    {
        Gate::authorize('update', $manual);

        return view('backend.manuals.edit', [
            'manual' => $manual,
            'allPages' => $this->pages->all(),
        ]);
    }

    public function update(UpdateManualRequest $request, Manual $manual): RedirectResponse
    {
        $manual->update([
            ...$request->safe()->except('is_active'),
            'route_names' => $request->validated('route_names') ?? [],
            'is_active' => $request->boolean('is_active'),
            'updated_by' => Auth::id(),
        ]);

        return redirect()->route('manuals.show', $manual)->with('success', 'Manual saved.');
    }

    public function preview(Request $request): JsonResponse
    {
        Gate::authorize('create', Manual::class);

        $content = $request->validate(['content' => ['nullable', 'string', 'max:200000']])['content'] ?? '';

        return response()->json(['html' => $this->pages->render(str_replace(["\r\n", "\r"], "\n", $content))]);
    }
}
