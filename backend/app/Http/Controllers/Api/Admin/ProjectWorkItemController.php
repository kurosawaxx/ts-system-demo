<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * 作業明細(案件×担当者×月の計画)を画面から登録・編集する。インポートで作られる明細と同じ形で保存する。
 * - 担当者は社員一覧から選ぶ(user_id)。社員以外(外注先など)は名前だけを入れる(user_id は NULL)
 * - 人日単価は登録時点の社員の単価で固定する(インポートと同じく、単価改定で過去の人日換算が動かないようにするため)
 * - 保存・削除のたびに案件の直接外注費(計画)を明細の計画額の合計で更新する
 */
class ProjectWorkItemController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        return response()->json($this->itemsOf($project));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $data = $this->validateItem($request, $project, null);

        $item = new ProjectWorkItem(['project_id' => $project->id]);
        $this->fillItem($item, $data);
        $item->save();

        $this->afterChange($project, $item);

        return response()->json($item->fresh(), 201);
    }

    public function update(Request $request, Project $project, ProjectWorkItem $workItem): JsonResponse
    {
        abort_unless($workItem->project_id === $project->id, 404);

        $data = $this->validateItem($request, $project, $workItem);

        $this->fillItem($workItem, $data);
        $workItem->save();

        $this->afterChange($project, $workItem);

        return response()->json($workItem->fresh());
    }

    public function destroy(Project $project, ProjectWorkItem $workItem): JsonResponse
    {
        abort_unless($workItem->project_id === $project->id, 404);

        $workItem->delete();
        $project->recalculateDirectOutsourcingCostPlan();

        return response()->json(null, 204);
    }

    private function itemsOf(Project $project): Collection
    {
        return $project->workItems()
            ->with('user:id,name,is_active')
            ->orderBy('work_month')
            ->orderBy('assignee_name')
            ->get();
    }

    private function validateItem(Request $request, Project $project, ?ProjectWorkItem $item): array
    {
        $data = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'assignee_name' => 'required_without:user_id|nullable|string|max:255',
            'position_id' => 'nullable|integer|exists:positions,id',
            'work_month' => 'required|date_format:Y-m',
            'planned_cost' => 'required|numeric|min:0',
        ], [
            'assignee_name.required_without' => '担当者を選ぶか、社員以外の場合は名前を入力してください。',
            'work_month.required' => '作業月を入力してください。',
            'planned_cost.required' => '計画額を入力してください。',
        ]);

        // 社員を選んだときは名前を社員の登録名にそろえる(インポートと同じく、明細は担当者名×月で1行にするため)。
        $data['assignee_name'] = ! empty($data['user_id'])
            ? User::find($data['user_id'])->name
            : trim((string) $data['assignee_name']);
        $data['user_id'] = ! empty($data['user_id']) ? (int) $data['user_id'] : null;
        $data['position_id'] = ! empty($data['position_id']) ? (int) $data['position_id'] : null;
        $data['work_month'] = $data['work_month'].'-01';

        // 1つの案件で同じ担当者・同じ月の明細は1行まで(DBの一意制約と同じ条件)。
        $duplicated = ProjectWorkItem::where('project_id', $project->id)
            ->where('assignee_name', $data['assignee_name'])
            ->where('work_month', $data['work_month'])
            ->when($item, fn ($q) => $q->whereKeyNot($item->id))
            ->exists();

        if ($duplicated) {
            throw ValidationException::withMessages([
                'assignee_name' => 'この担当者の同じ月の明細は既に登録されています。',
            ]);
        }

        return $data;
    }

    private function fillItem(ProjectWorkItem $item, array $data): void
    {
        $userChanged = $item->user_id !== $data['user_id'];

        $item->fill($data);

        // 単価は担当者を決めた時点の値で固定する。担当者を変えたときだけ取り直す。
        // 社員以外や単価未設定の社員は NULL にし、読み出し時に現在の単価へフォールバックさせる(インポートと同じ扱い)。
        if (! $item->exists || $userChanged) {
            $rate = $data['user_id'] ? (float) User::find($data['user_id'])->day_cost : 0.0;
            $item->day_cost = $rate > 0 ? $rate : null;
        }
    }

    private function afterChange(Project $project, ProjectWorkItem $item): void
    {
        $project->recalculateDirectOutsourcingCostPlan();

        // インポートと同じく、明細の担当者を案件の担当者に追加する(工数を入力できるようにするため)。
        // 既存の割り当ては消さない。外すときは従来どおり担当者設定の画面で行う。
        if ($item->user_id !== null) {
            $project->users()->syncWithoutDetaching([$item->user_id]);
        }
    }
}
