<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 取引先マスタ。追加は案件フォームから管理者・ディレクターの両方ができ、
 * 名称の修正・削除は管理者だけができる(名前を変えると全案件の表示が変わるため)。
 */
class ClientController extends Controller
{
    public function index(): JsonResponse
    {
        // 管理画面で「使用中は削除できない」ことを示せるよう、使っている案件の件数も返す(論理削除済みの案件も数える)。
        $clients = Client::withCount(['projects' => fn ($q) => $q->withTrashed()])
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json($clients);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateClient($request, null);

        return response()->json(Client::create($data), 201);
    }

    public function update(Request $request, Client $client): JsonResponse
    {
        $data = $this->validateClient($request, $client);

        $client->update($data);

        return response()->json($client);
    }

    public function destroy(Client $client): JsonResponse
    {
        abort_if(
            $client->projects()->withTrashed()->exists(),
            422,
            'この取引先は案件で使われているため削除できません。'
        );

        $client->delete();

        return response()->json(null, 204);
    }

    private function validateClient(Request $request, ?Client $client): array
    {
        // 前後の空白だけ違う名前を別物として登録しないよう、重複チェックの前に空白を除く。
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => 'required|string|max:255|unique:clients,name'.($client ? ",{$client->id}" : ''),
        ], [
            'name.required' => '取引先名を入力してください。',
            'name.unique' => 'この取引先は既に登録されています。',
        ]);

        return $data;
    }
}
