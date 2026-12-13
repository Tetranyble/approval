<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Routes;

use Illuminate\Support\Facades\Route;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\PublishWorkflowDraftController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\RetireWorkflowVersionController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ValidateWorkflowDraftController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\WorkflowAssignmentController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\WorkflowAssignmentHistoryController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\WorkflowDraftController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\WorkflowVersionController;

class WorkflowAdminRoutes
{
    public static function register(): void
    {
        Route::prefix('workflows')->name('workflows.')->group(static function (): void {
            Route::get('/drafts', [WorkflowDraftController::class, 'index'])->name('drafts.index');
            Route::post('/drafts', [WorkflowDraftController::class, 'store'])->name('drafts.store');
            Route::get('/drafts/{uuid}', [WorkflowDraftController::class, 'show'])->whereUlid('uuid')->name('drafts.show');
            Route::put('/drafts/{uuid}', [WorkflowDraftController::class, 'update'])->whereUlid('uuid')->name('drafts.update');
            Route::post('/drafts/{uuid}/validate', ValidateWorkflowDraftController::class)->whereUlid('uuid')->name('drafts.validate');
            Route::post('/drafts/{uuid}/publish', PublishWorkflowDraftController::class)->whereUlid('uuid')->name('drafts.publish');
            Route::get('/versions', [WorkflowVersionController::class, 'index'])->name('versions.index');
            Route::get('/versions/{uuid}', [WorkflowVersionController::class, 'show'])->whereUlid('uuid')->name('versions.show');
            Route::get('/versions/{uuid}/stages/{stageKey}/assignments', [WorkflowAssignmentController::class, 'index'])->whereUlid('uuid')->name('assignments.index');
            Route::put('/versions/{uuid}/stages/{stageKey}/assignments', [WorkflowAssignmentController::class, 'update'])->whereUlid('uuid')->name('assignments.update');
            Route::get('/versions/{uuid}/stages/{stageKey}/assignments/history', WorkflowAssignmentHistoryController::class)->whereUlid('uuid')->name('assignments.history');
            Route::post('/versions/{uuid}/retire', RetireWorkflowVersionController::class)->whereUlid('uuid')->name('versions.retire');
        });
    }
}
