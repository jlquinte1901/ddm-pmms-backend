<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Requests\StoreDocumentVersionRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\DocumentVersionResource;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\DocumentDownloadService;
use App\Services\DocumentService;
use App\Services\ProjectAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PMMS supporting documents. These are project-scoped documents uploaded by the
 * owning Project Engineer; they are never served through the DDM routes.
 */
final class ProjectDocumentController extends Controller
{
    public function index(
        Request $request,
        Project $pmmsProject,
        ProjectAccessService $access,
        AuthorizationService $authorization,
    ): AnonymousResourceCollection {
        $access->ensureVisible($request->user(), $pmmsProject);

        $documents = Document::query()
            ->forProject($pmmsProject)
            ->with(['category', 'project', 'creator', 'latestVersion.uploader', 'versions.uploader'])
            ->orderByDesc('id')
            ->get();

        $documents->each(function (Document $document) use ($request, $pmmsProject, $authorization): void {
            $document->setAttribute(
                'can_download',
                $this->canDownload($request->user(), $pmmsProject, $document, $authorization),
            );
        });

        return DocumentResource::collection($documents);
    }

    public function store(
        StoreDocumentRequest $request,
        Project $pmmsProject,
        ProjectAccessService $access,
        DocumentService $documents,
        AuthorizationService $authorization,
    ): JsonResponse {
        $access->ensureOwner($request->user(), $pmmsProject);

        $document = $documents->create(
            Arr::except($request->validated(), ['file']),
            $request->file('file'),
            $request->user(),
            $pmmsProject->getKey(),
        );

        $document->load(['category', 'project', 'creator', 'latestVersion.uploader', 'versions.uploader']);
        $document->setAttribute(
            'can_download',
            $this->canDownload($request->user(), $pmmsProject, $document, $authorization),
        );

        return (new DocumentResource($document))
            ->response()
            ->setStatusCode(201);
    }

    public function storeVersion(
        StoreDocumentVersionRequest $request,
        Project $pmmsProject,
        Document $document,
        ProjectAccessService $access,
        DocumentService $documents,
    ): JsonResponse {
        $access->ensureOwner($request->user(), $pmmsProject);
        $this->ensureBelongs($pmmsProject, $document);

        $version = $documents->addVersion(
            $document,
            $request->file('file'),
            $request->input('change_note'),
            $request->user(),
        );

        return (new DocumentVersionResource($version->load('uploader')))
            ->response()
            ->setStatusCode(201);
    }

    public function download(
        Request $request,
        Project $pmmsProject,
        Document $document,
        ProjectAccessService $access,
        AuthorizationService $authorization,
        DocumentDownloadService $downloads,
    ): StreamedResponse {
        $access->ensureVisible($request->user(), $pmmsProject);
        $this->ensureBelongs($pmmsProject, $document);

        if (! $this->canDownload($request->user(), $pmmsProject, $document, $authorization)) {
            abort(403, 'You are not allowed to download this document.');
        }

        $version = $downloads->recordAndResolveVersion($document, $request->user());

        return Storage::disk($version->storage_disk)->download(
            $version->storage_path,
            $version->original_name,
            [
                'Content-Type' => $version->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    private function ensureBelongs(Project $project, Document $document): void
    {
        if ($document->project_id !== $project->getKey() || $document->trashed()) {
            abort(404);
        }
    }

    private function canDownload(
        User $user,
        Project $project,
        Document $document,
        AuthorizationService $authorization,
    ): bool {
        if ($document->trashed() || $document->project_id !== $project->getKey()) {
            return false;
        }

        if ($project->assigned_pe_id === $user->getKey()) {
            return true;
        }

        return $authorization->hasPermission($user, PermissionName::DdmDownloadsDirect);
    }
}
