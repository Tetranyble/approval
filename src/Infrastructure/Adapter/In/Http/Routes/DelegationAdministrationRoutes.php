<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Routes;

use Illuminate\Support\Facades\Route;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalDelegationController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\ApprovalDelegationHistoryController;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers\RevokeApprovalDelegationController;

class DelegationAdministrationRoutes
{
    public static function register(): void
    {
        Route::prefix('delegations')->name('delegations.')->group(static function (): void {
            Route::get('/', [ApprovalDelegationController::class, 'index'])->name('index');
            Route::post('/', [ApprovalDelegationController::class, 'store'])->name('store');
            Route::get('/{uuid}', [ApprovalDelegationController::class, 'show'])->whereUlid('uuid')->name('show');
            Route::get('/{uuid}/history', ApprovalDelegationHistoryController::class)->whereUlid('uuid')->name('history');
            Route::post('/{uuid}/revoke', RevokeApprovalDelegationController::class)->whereUlid('uuid')->name('revoke');
        });
    }
}
