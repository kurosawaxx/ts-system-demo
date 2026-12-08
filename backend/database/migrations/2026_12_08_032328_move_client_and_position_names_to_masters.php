<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 案件の取引先名(projects.client_name)と作業明細のポジション名(project_work_items.position_name)を
 * マスタ(clients / positions)へ移し、IDで参照する形に変える。
 *
 * 既存の名前は前後の空白を除いた値でマスタを作り、同じ名前の行は同じマスタに紐づける。
 * 名前が空(NULL・空文字)の行はマスタを作らず、IDもNULLのままにする。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->foreignId('client_id')->nullable()->after('ts_job_id')->constrained()->restrictOnDelete();
        });

        Schema::table('project_work_items', function (Blueprint $table): void {
            $table->foreignId('position_id')->nullable()->after('user_id')->constrained()->restrictOnDelete();
        });

        $this->moveNamesToMaster('projects', 'client_name', 'client_id', 'clients');
        $this->moveNamesToMaster('project_work_items', 'position_name', 'position_id', 'positions');

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('client_name');
        });

        Schema::table('project_work_items', function (Blueprint $table): void {
            $table->dropColumn('position_name');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('client_name')->nullable()->after('ts_job_id');
        });

        Schema::table('project_work_items', function (Blueprint $table): void {
            $table->string('position_name')->nullable()->after('user_id');
        });

        $this->restoreNamesFromMaster('projects', 'client_name', 'client_id', 'clients');
        $this->restoreNamesFromMaster('project_work_items', 'position_name', 'position_id', 'positions');

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('client_id');
        });

        Schema::table('project_work_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('position_id');
        });
    }

    private function moveNamesToMaster(string $table, string $nameColumn, string $idColumn, string $masterTable): void
    {
        $now = now();
        $masterIds = [];

        DB::table($table)->whereNotNull($nameColumn)->orderBy('id')->get(['id', $nameColumn])
            ->each(function ($row) use ($table, $nameColumn, $idColumn, $masterTable, $now, &$masterIds): void {
                $name = trim((string) $row->{$nameColumn});
                if ($name === '') {
                    return;
                }

                $masterIds[$name] ??= DB::table($masterTable)->insertGetId([
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table($table)->where('id', $row->id)->update([$idColumn => $masterIds[$name]]);
            });
    }

    private function restoreNamesFromMaster(string $table, string $nameColumn, string $idColumn, string $masterTable): void
    {
        $names = DB::table($masterTable)->pluck('name', 'id');

        DB::table($table)->whereNotNull($idColumn)->orderBy('id')->get(['id', $idColumn])
            ->each(function ($row) use ($table, $nameColumn, $idColumn, $names): void {
                DB::table($table)->where('id', $row->id)->update([$nameColumn => $names[$row->{$idColumn}] ?? null]);
            });
    }
};
