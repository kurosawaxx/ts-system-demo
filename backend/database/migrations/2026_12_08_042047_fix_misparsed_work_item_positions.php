<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * インポートが担当者の無い作業明細を読み違えて入れたデータを直す。
 *
 * TS の作業明細名は「件名_ポジション_担当者_日付」だが、担当者の無い明細(例: 「月次運用保守対応(8月分)_システム_20260801」)
 * を末尾から読んだため、担当者名に「システム」、ポジションに件名が入っていた。2026-12-08 時点の本番データで4件、
 * それによって「月次運用保守対応(8月分)」などのゴミのポジションが3つできている。
 *
 * 担当者名がポジションマスタの名前と一致し、社員にも紐づいていない明細をこの形とみなし、
 * ポジションを担当者名の位置にあった名前に、担当者名を件名に入れ替える(CsvImportController::parseWorkItem と同じ判定)。
 * 本番・ステージングでも migrate だけで同じ修正がかかるよう、ID ではなく条件で対象を決める。
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('project_work_items as w')
            ->join('positions as p', 'p.id', '=', 'w.position_id')
            ->whereNull('w.user_id')
            ->whereIn('w.assignee_name', DB::table('positions')->select('name'))
            ->whereColumn('p.name', '<>', 'w.assignee_name')
            ->get(['w.id', 'w.project_id', 'w.work_month', 'w.assignee_name', 'w.position_id', 'p.name as position_name']);

        $misreadPositionIds = [];

        foreach ($rows as $row) {
            // 入れ替えると (案件, 担当者名, 明細月) の一意制約にぶつかる場合は触らない(画面から直す)。
            $conflicts = DB::table('project_work_items')
                ->where('project_id', $row->project_id)
                ->where('assignee_name', $row->position_name)
                ->where('work_month', $row->work_month)
                ->exists();
            if ($conflicts) {
                continue;
            }

            DB::table('project_work_items')->where('id', $row->id)->update([
                'assignee_name' => $row->position_name,
                'position_id' => DB::table('positions')->where('name', $row->assignee_name)->value('id'),
                'updated_at' => now(),
            ]);
            $misreadPositionIds[] = $row->position_id;
        }

        // 読み違いでできたポジションのうち、どの明細にも使われなくなったものを消す。
        DB::table('positions')
            ->whereIn('id', array_unique($misreadPositionIds))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('project_work_items')
                ->whereColumn('project_work_items.position_id', 'positions.id'))
            ->delete();
    }

    /**
     * データの修正なので戻さない(読み違えた状態に戻す理由が無い)。
     */
    public function down(): void
    {
        //
    }
};
