<?php

use App\Enums\DocumentCategoryScope;
use App\Enums\PermissionName;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DocumentCategoryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\DocumentDownloadRequestController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProjectAdministerController;
use App\Http\Controllers\ProjectCategoryController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDashboardController;
use App\Http\Controllers\ProjectDocumentController;
use App\Http\Controllers\ProjectLifecycleController;
use App\Http\Controllers\ProjectReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPermissionController;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentDownloadRequest;
use App\Models\Project;
use App\Models\ProjectCategory;
use Illuminate\Support\Facades\Route;

Route::bind('ddmCategory', function (string $value): DocumentCategory {
    return DocumentCategory::query()
        ->whereKey($value)
        ->where('scope', DocumentCategoryScope::Ddm->value)
        ->firstOrFail();
});

Route::bind('ddmDocument', function (string $value): Document {
    return Document::query()
        ->withoutProject()
        ->whereKey($value)
        ->firstOrFail();
});

Route::bind('ddmDeletedDocument', function (string $value): Document {
    return Document::withTrashed()
        ->withoutProject()
        ->whereKey($value)
        ->firstOrFail();
});

Route::bind('ddmDownloadRequest', function (string $value): DocumentDownloadRequest {
    return DocumentDownloadRequest::query()
        ->whereKey($value)
        ->whereHas('document', fn ($query) => $query->withoutProject())
        ->firstOrFail();
});

Route::bind('pmmsCategory', function (string $value): ProjectCategory {
    return ProjectCategory::query()->whereKey($value)->firstOrFail();
});

Route::bind('pmmsProject', function (string $value): Project {
    return Project::query()->whereKey($value)->firstOrFail();
});

Route::bind('pmmsDeletedProject', function (string $value): Project {
    return Project::withTrashed()->whereKey($value)->firstOrFail();
});

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/change-password', [AuthController::class, 'changePassword'])
            ->name('auth.change-password');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');

        Route::prefix('ddm')->group(function (): void {
            Route::middleware('permission:'.PermissionName::DdmDocumentsView->value)->group(function (): void {
                Route::get('categories', [DocumentCategoryController::class, 'index'])
                    ->name('ddm.categories.index');
                Route::get('categories/{ddmCategory}', [DocumentCategoryController::class, 'show'])
                    ->name('ddm.categories.show');
                Route::get('documents', [DocumentController::class, 'index'])
                    ->name('ddm.documents.index');
                Route::get('documents/{ddmDocument}', [DocumentController::class, 'show'])
                    ->name('ddm.documents.show');
                Route::get('documents/{ddmDocument}/download', [DocumentDownloadController::class, 'download'])
                    ->name('ddm.documents.download');
            });

            Route::middleware('permission:'.implode(',', [
                PermissionName::DdmDocumentsView->value,
                PermissionName::DdmDownloadsRequest->value,
                PermissionName::DdmDownloadsApproveRestricted->value,
                PermissionName::DdmDownloadsApproveConfidential->value,
            ]))->group(function (): void {
                Route::get('download-requests', [DocumentDownloadRequestController::class, 'index'])
                    ->name('ddm.download-requests.index');
                Route::get('download-requests/{ddmDownloadRequest}', [DocumentDownloadRequestController::class, 'show'])
                    ->name('ddm.download-requests.show');
            });

            Route::middleware([
                'permission:'.PermissionName::DdmDocumentsView->value,
                'permission:'.PermissionName::DdmDownloadsRequest->value,
            ])->group(function (): void {
                Route::post('documents/{ddmDocument}/download-requests', [DocumentDownloadRequestController::class, 'store'])
                    ->name('ddm.documents.download-requests.store');
            });

            Route::middleware('permission:'.implode(',', [
                PermissionName::DdmDocumentsView->value,
                PermissionName::DdmDownloadsApproveRestricted->value,
                PermissionName::DdmDownloadsApproveConfidential->value,
            ]))->group(function (): void {
                Route::post('download-requests/{ddmDownloadRequest}/approve', [DocumentDownloadRequestController::class, 'approve'])
                    ->name('ddm.download-requests.approve');
                Route::post('download-requests/{ddmDownloadRequest}/deny', [DocumentDownloadRequestController::class, 'deny'])
                    ->name('ddm.download-requests.deny');
            });

            Route::middleware('permission:'.PermissionName::DdmCategoriesManage->value)->group(function (): void {
                Route::post('categories', [DocumentCategoryController::class, 'store'])
                    ->name('ddm.categories.store');
                Route::match(['put', 'patch'], 'categories/{ddmCategory}', [DocumentCategoryController::class, 'update'])
                    ->name('ddm.categories.update');
            });

            Route::middleware('permission:'.PermissionName::DdmDocumentsUpload->value)->group(function (): void {
                Route::post('documents', [DocumentController::class, 'store'])
                    ->name('ddm.documents.store');
                Route::match(['put', 'patch'], 'documents/{ddmDocument}', [DocumentController::class, 'update'])
                    ->name('ddm.documents.update');
                Route::post('documents/{ddmDocument}/versions', [DocumentController::class, 'storeVersion'])
                    ->name('ddm.documents.versions.store');
            });

            Route::middleware('permission:'.PermissionName::DdmDocumentsArchive->value)->group(function (): void {
                Route::post('documents/{ddmDocument}/archive', [DocumentController::class, 'archive'])
                    ->name('ddm.documents.archive');
                Route::post('documents/{ddmDocument}/unarchive', [DocumentController::class, 'unarchive'])
                    ->name('ddm.documents.unarchive');
            });

            Route::middleware('permission:'.PermissionName::DdmDocumentsDelete->value)->group(function (): void {
                Route::delete('documents/{ddmDocument}', [DocumentController::class, 'destroy'])
                    ->name('ddm.documents.destroy');
                Route::post('documents/{ddmDeletedDocument}/restore', [DocumentController::class, 'restore'])
                    ->name('ddm.documents.restore');
            });
        });

        Route::prefix('pmms')->group(function (): void {
            Route::middleware('permission:'.implode(',', [
                PermissionName::PmmsProjectsViewAll->value,
                PermissionName::PmmsProjectsViewOwn->value,
            ]))->group(function (): void {
                Route::get('categories', [ProjectCategoryController::class, 'index'])
                    ->name('pmms.categories.index');
                Route::get('categories/{pmmsCategory}', [ProjectCategoryController::class, 'show'])
                    ->name('pmms.categories.show');
                Route::get('projects', [ProjectController::class, 'index'])
                    ->name('pmms.projects.index');
                Route::get('projects/{pmmsProject}', [ProjectController::class, 'show'])
                    ->name('pmms.projects.show');
                Route::get('projects/{pmmsProject}/history', [ProjectController::class, 'history'])
                    ->name('pmms.projects.history');
                Route::get('projects/{pmmsProject}/updates', [ProjectController::class, 'updates'])
                    ->name('pmms.projects.updates');
                Route::get('projects/{pmmsProject}/documents', [ProjectDocumentController::class, 'index'])
                    ->name('pmms.projects.documents.index');
                Route::get('projects/{pmmsProject}/documents/{document}/download', [ProjectDocumentController::class, 'download'])
                    ->name('pmms.projects.documents.download');
            });

            Route::middleware('permission:'.PermissionName::PmmsCategoriesManage->value)->group(function (): void {
                Route::post('categories', [ProjectCategoryController::class, 'store'])
                    ->name('pmms.categories.store');
                Route::match(['put', 'patch'], 'categories/{pmmsCategory}', [ProjectCategoryController::class, 'update'])
                    ->name('pmms.categories.update');
            });

            Route::middleware('permission:'.PermissionName::PmmsProjectsCreate->value)->group(function (): void {
                Route::post('projects', [ProjectController::class, 'store'])
                    ->name('pmms.projects.store');
            });

            Route::middleware('permission:'.PermissionName::PmmsProjectsManageOwn->value)->group(function (): void {
                Route::match(['put', 'patch'], 'projects/{pmmsProject}', [ProjectController::class, 'update'])
                    ->name('pmms.projects.update');
                Route::post('projects/{pmmsProject}/start', [ProjectLifecycleController::class, 'start'])
                    ->name('pmms.projects.start');
                Route::post('projects/{pmmsProject}/progress', [ProjectLifecycleController::class, 'progress'])
                    ->name('pmms.projects.progress');
                Route::post('projects/{pmmsProject}/pause', [ProjectLifecycleController::class, 'pause'])
                    ->name('pmms.projects.pause');
                Route::post('projects/{pmmsProject}/resume', [ProjectLifecycleController::class, 'resume'])
                    ->name('pmms.projects.resume');
                Route::post('projects/{pmmsProject}/documents', [ProjectDocumentController::class, 'store'])
                    ->name('pmms.projects.documents.store');
                Route::post('projects/{pmmsProject}/documents/{document}/versions', [ProjectDocumentController::class, 'storeVersion'])
                    ->name('pmms.projects.documents.versions.store');
            });

            Route::middleware('permission:'.PermissionName::PmmsProjectsAdminister->value)->group(function (): void {
                Route::get('assignable-engineers', [ProjectAdministerController::class, 'assignableEngineers'])
                    ->name('pmms.projects.assignable-engineers');
                Route::post('projects/{pmmsProject}/correct-planned-dates', [ProjectAdministerController::class, 'correctPlannedDates'])
                    ->name('pmms.projects.correct-planned-dates');
                Route::post('projects/{pmmsProject}/terminate', [ProjectAdministerController::class, 'terminate'])
                    ->name('pmms.projects.terminate');
                Route::post('projects/{pmmsProject}/reopen', [ProjectAdministerController::class, 'reopen'])
                    ->name('pmms.projects.reopen');
                Route::post('projects/{pmmsProject}/reassign', [ProjectAdministerController::class, 'reassign'])
                    ->name('pmms.projects.reassign');
                Route::delete('projects/{pmmsProject}', [ProjectAdministerController::class, 'destroy'])
                    ->name('pmms.projects.destroy');
                Route::post('projects/{pmmsDeletedProject}/restore', [ProjectAdministerController::class, 'restore'])
                    ->name('pmms.projects.restore');
            });

            Route::middleware([
                'permission:'.PermissionName::PmmsDashboardView->value,
                'permission:'.implode(',', [
                    PermissionName::PmmsProjectsViewAll->value,
                    PermissionName::PmmsProjectsViewOwn->value,
                ]),
            ])->get('dashboard', ProjectDashboardController::class)
                ->name('pmms.dashboard');

            Route::middleware([
                'permission:'.PermissionName::PmmsReportsView->value,
                'permission:'.implode(',', [
                    PermissionName::PmmsProjectsViewAll->value,
                    PermissionName::PmmsProjectsViewOwn->value,
                ]),
            ])->group(function (): void {
                Route::get('reports/projects', [ProjectReportController::class, 'index'])
                    ->name('pmms.reports.projects');
                Route::get('reports/projects/export', [ProjectReportController::class, 'export'])
                    ->name('pmms.reports.projects.export');
            });
        });

        Route::middleware('permission:'.PermissionName::UsersManage->value)->group(function (): void {
            Route::apiResource('users', UserController::class);
            Route::post('users/{user}/restore', [UserController::class, 'restore'])
                ->withTrashed()
                ->name('users.restore');
            Route::post('users/{user}/activate', [UserController::class, 'activate'])
                ->name('users.activate');
            Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])
                ->name('users.deactivate');
            Route::put('users/{user}/permissions', [UserPermissionController::class, 'update'])
                ->name('users.permissions.update');
        });

        Route::middleware('permission:'.PermissionName::RolesManage->value)->group(function (): void {
            Route::apiResource('roles', RoleController::class);
            Route::put('roles/{role}/permissions', [RolePermissionController::class, 'update'])
                ->name('roles.permissions.update');

            Route::apiResource('permissions', PermissionController::class);
        });

        Route::middleware('permission:'.PermissionName::AuditView->value)->group(function (): void {
            Route::get('audit-logs', [AuditLogController::class, 'index'])
                ->name('audit-logs.index');
            Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])
                ->name('audit-logs.show');
        });
    });
});
