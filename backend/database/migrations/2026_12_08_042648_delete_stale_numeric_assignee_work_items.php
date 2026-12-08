<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 担当者名が数字だけになっている、計画額0円の古い作業明細を消す。
 *
 * 2026-12-08 時点の本番データで2件(サンライズ商事「ECサイト機能改修」の 2026-10・2026-11、担当者名「62500」)。
 * 2026-10-16 のインポートで、担当者が決まる前の明細(作業者名の位置に金額が入っていた)として作られ、
 * その後のインポートで同じ月に正しい担当者(鈴木 一郎)の明細ができて計画額は0円になった。インポートは
 * ファイルに無くなった明細を消さないため、そのまま残っていた。
 *
 * 担当者名が数字だけの人は居ないので、社員に紐づかず計画額0円のものに限って消す
 * (計画額が残っているものは、直接外注費(計画)が変わってしまうので触らない)。
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('project_work_items')
            ->whereNull('user_id')
            ->where('planned_cost', 0)
            ->get(['id', 'assignee_name'])
            ->filter(fn ($item) => preg_match('/^[0-9,.]+$/', $item->assignee_name) === 1)
            ->each(fn ($item) => DB::table('project_work_items')->where('id', $item->id)->delete());
    }

    /**
     * 消した明細は計画額0円で、戻しても使い道が無いので戻さない。
     */
    public function down(): void
    {
        //
    }
};
