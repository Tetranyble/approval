<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Routes;

use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalBusinessExecutionController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalDecisionController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalExceptionInboxController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalExceptionReviewController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalHistoryController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalInboxController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalRequestController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalVetoReviewController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\CancelApprovalController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\RequestApprovalRevisionController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ResubmitApprovalController;

class ApprovalApiRoutes
{
    public static function register(string $prefix, array $middleware): void
    {
        if ($middleware === [] || ! is_string($prefix) || trim($prefix, '/') === '') {
            throw new InvalidArgumentException('Approval API requires a route prefix and authentication middleware');
        }
        Route::prefix(trim($prefix, '/'))
            ->middleware($middleware)
            ->name('approval.api.')
            ->group(static function (): void {
                if ((bool) config('approval.http.workflow_administration_enabled', false)) {
                    WorkflowAdminRoutes::register();
                }
                if ((bool) config('approval.http.delegation_administration_enabled', false)) {
                    DelegationAdministrationRoutes::register();
                }
                Route::get('/', [ApprovalRequestController::class, 'index'])->name('index');
                Route::post('/', [ApprovalRequestController::class, 'store'])->name('store');
                Route::get('/inbox', ApprovalInboxController::class)->name('inbox');
                Route::get('/exception-inbox', ApprovalExceptionInboxController::class)->name('exception-inbox');
                Route::get('/{uuid}', [ApprovalRequestController::class, 'show'])->whereUlid('uuid')->name('show');
                Route::get('/{uuid}/execution', ApprovalBusinessExecutionController::class)->whereUlid('uuid')->name('execution');
                Route::get('/{uuid}/history', ApprovalHistoryController::class)->whereUlid('uuid')->name('history');
                Route::post('/{uuid}/decisions', ApprovalDecisionController::class)->whereUlid('uuid')->name('decisions');
                Route::post('/{uuid}/exception-reviews', ApprovalExceptionReviewController::class)->whereUlid('uuid')->name('exception-reviews');
                Route::post('/{uuid}/veto-reviews', ApprovalVetoReviewController::class)->whereUlid('uuid')->name('veto-reviews');
                Route::post('/{uuid}/revisions', RequestApprovalRevisionController::class)->whereUlid('uuid')->name('revisions');
                Route::post('/{uuid}/resubmit', ResubmitApprovalController::class)->whereUlid('uuid')->name('resubmit');
                Route::post('/{uuid}/cancel', CancelApprovalController::class)->whereUlid('uuid')->name('cancel');
            });
    }
}
