<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Position;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ポジションマスタ。追加は作業明細のフォームから管理者・ディレクターの両方ができ、
 * 名称の修正・削除は管理者だけができる(名前を変えると全明細の表示が変わるため)。
 */
class PositionController extends Controller
{
    public function index(): JsonResponse
    {
        // 管理画面で「使用中は削除できない」ことを示せるよう、使っている作業明細の件数も返す。
        $positions = Position::withCount('workItems')
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json($positions);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePosition($request, null);

        return response()->json(Position::create($data), 201);
    }

    public function update(Request $request, Position $position): JsonResponse
    {
        $data = $this->validatePosition($request, $position);

        $position->update($data);

        return response()->json($position);
    }

    public function destroy(Position $position): JsonResponse
    {
        abort_if(
            $position->workItems()->exists(),
            422,
            'このポジションは作業明細で使われているため削除できません。'
        );

        $position->delete();

        return response()->json(null, 204);
    }

    private function validatePosition(Request $request, ?Position $position): array
    {
        // 前後の空白だけ違う名前を別物として登録しないよう、重複チェックの前に空白を除く。
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => 'required|string|max:255|unique:positions,name'.($position ? ",{$position->id}" : ''),
        ], [
            'name.required' => 'ポジション名を入力してください。',
            'name.unique' => 'このポジションは既に登録されています。',
        ]);

        return $data;
    }
}
