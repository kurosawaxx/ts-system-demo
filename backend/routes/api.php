<?php

use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\WorkHourController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // 一般ユーザー向けルート
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::get('/projects/{project}', [ProjectController::class, 'show']);
    Route::get('/projects/{project}/work-hours', [WorkHourController::class, 'index']);
    Route::post('/projects/{project}/work-hours', [WorkHourController::class, 'store']);
    Route::put('/projects/{project}/work-hours/{workHour}', [WorkHourController::class, 'update']);
    Route::delete('/projects/{project}/work-hours/{workHour}', [WorkHourController::class, 'destroy']);

    // 管理者向けルート
    Route::middleware('role:admin')->prefix('admin')->group(function (): void {
        // ユーザー管理
        Route::post('/users', [Admin\UserController::class, 'store']);
        Route::get('/users/{user}', [Admin\UserController::class, 'show']);
        Route::put('/users/{user}', [Admin\UserController::class, 'update']);

        // 案件管理（詳細は粗利・粗利率を含むため管理者のみ。削除も管理者のみ。登録・編集は下の共通ルート）
        Route::get('/projects/{project}', [Admin\ProjectController::class, 'show']);
        Route::delete('/projects/{project}', [Admin\ProjectController::class, 'destroy']);

        // CSVインポート・TS同期 (Phase 4-5)
        Route::post('/projects/import-csv', [Admin\CsvImportController::class, 'import']);
        Route::post('/projects/sync-ts', [Admin\TsSyncController::class, 'sync']);

        // マスタの名称修正・削除（名前を変えると全案件・全明細の表示が変わるため管理者のみ）
        Route::put('/clients/{client}', [Admin\ClientController::class, 'update']);
        Route::delete('/clients/{client}', [Admin\ClientController::class, 'destroy']);
        Route::put('/positions/{position}', [Admin\PositionController::class, 'update']);
        Route::delete('/positions/{position}', [Admin\PositionController::class, 'destroy']);
    });

    // 管理者・ディレクター共通ルート（担当者設定・工数集計・案件と作業明細の登録・編集）
    Route::middleware('role:admin,director')->prefix('admin')->group(function (): void {
        Route::get('/users', [Admin\UserController::class, 'index']);
        Route::get('/account-directors', [Admin\UserController::class, 'accountDirectors']);
        Route::get('/projects', [Admin\ProjectController::class, 'index']);
        Route::post('/projects', [Admin\ProjectController::class, 'store']);
        // 編集フォーム用。粗利・粗利率を含む詳細(show)はディレクターに見せないため、編集できる項目だけを返す。
        Route::get('/projects/{project}/edit', [Admin\ProjectController::class, 'edit']);
        Route::put('/projects/{project}', [Admin\ProjectController::class, 'update']);
        Route::get('/projects/{project}/users', [Admin\ProjectController::class, 'assignedUsers']);
        Route::put('/projects/{project}/users', [Admin\ProjectController::class, 'syncUsers']);
        Route::get('/projects/{project}/users-hours', [Admin\ProjectController::class, 'usersHours']);

        // 作業明細（案件×担当者×月の計画）
        Route::get('/projects/{project}/work-items', [Admin\ProjectWorkItemController::class, 'index']);
        Route::post('/projects/{project}/work-items', [Admin\ProjectWorkItemController::class, 'store']);
        Route::put('/projects/{project}/work-items/{workItem}', [Admin\ProjectWorkItemController::class, 'update']);
        Route::delete('/projects/{project}/work-items/{workItem}', [Admin\ProjectWorkItemController::class, 'destroy']);

        // マスタの参照と追加（案件・作業明細のフォームから追加できるようにする）
        Route::get('/clients', [Admin\ClientController::class, 'index']);
        Route::post('/clients', [Admin\ClientController::class, 'store']);
        Route::get('/positions', [Admin\PositionController::class, 'index']);
        Route::post('/positions', [Admin\PositionController::class, 'store']);
    });
});
