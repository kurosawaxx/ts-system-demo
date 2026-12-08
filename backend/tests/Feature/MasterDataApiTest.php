<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 取引先・ポジションのマスタ API のテスト。
 * 参照と追加は管理者・ディレクター、名称の修正と削除は管理者のみ。使用中のマスタは削除できない。
 */
class MasterDataApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_can_list_and_add_clients_and_positions(): void
    {
        $director = User::factory()->create(['role' => 'director']);

        $this->actingAs($director)->postJson('/api/admin/clients', ['name' => '  ㈱新規  '])
            ->assertCreated()->assertJsonPath('name', '㈱新規');
        $this->actingAs($director)->postJson('/api/admin/positions', ['name' => 'デザイナー'])->assertCreated();

        $this->actingAs($director)->getJson('/api/admin/clients')->assertOk()->assertJsonPath('0.name', '㈱新規');
        $this->actingAs($director)->getJson('/api/admin/positions')->assertOk()->assertJsonPath('0.name', 'デザイナー');
    }

    public function test_duplicate_name_is_rejected_even_with_surrounding_spaces(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Client::create(['name' => '㈱重複']);

        $this->actingAs($admin)->postJson('/api/admin/clients', ['name' => ' ㈱重複 '])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_director_cannot_rename_or_delete_masters(): void
    {
        $director = User::factory()->create(['role' => 'director']);
        $client = Client::create(['name' => '㈱A']);
        $position = Position::create(['name' => 'P']);

        $this->actingAs($director)->putJson("/api/admin/clients/{$client->id}", ['name' => '㈱B'])->assertForbidden();
        $this->actingAs($director)->deleteJson("/api/admin/clients/{$client->id}")->assertForbidden();
        $this->actingAs($director)->putJson("/api/admin/positions/{$position->id}", ['name' => 'Q'])->assertForbidden();
        $this->actingAs($director)->deleteJson("/api/admin/positions/{$position->id}")->assertForbidden();
    }

    public function test_admin_rename_is_reflected_in_projects(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = Client::create(['name' => '㈱旧名']);
        $project = Project::create(['project_name' => '案件', 'client_id' => $client->id]);

        $this->actingAs($admin)->putJson("/api/admin/clients/{$client->id}", ['name' => '㈱新名'])->assertOk();

        $this->assertSame('㈱新名', $project->fresh()->client_name);
    }

    public function test_masters_in_use_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = Client::create(['name' => '㈱使用中']);
        $position = Position::create(['name' => '使用中']);
        $project = Project::create(['project_name' => '案件', 'client_id' => $client->id]);
        ProjectWorkItem::create(['project_id' => $project->id, 'position_id' => $position->id, 'assignee_name' => 'A', 'work_month' => '2026-12-01']);
        // 論理削除した案件が使っている取引先も消せない(案件を戻したときに取引先が無くならないように)。
        $project->delete();

        $this->actingAs($admin)->deleteJson("/api/admin/clients/{$client->id}")->assertUnprocessable();
        $this->actingAs($admin)->deleteJson("/api/admin/positions/{$position->id}")->assertUnprocessable();
    }

    public function test_admin_can_delete_unused_masters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = Client::create(['name' => '㈱未使用']);

        $this->actingAs($admin)->deleteJson("/api/admin/clients/{$client->id}")->assertNoContent();
        $this->assertModelMissing($client);
    }

    public function test_general_user_cannot_access_masters(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->getJson('/api/admin/clients')->assertForbidden();
        $this->actingAs($user)->postJson('/api/admin/positions', ['name' => 'x'])->assertForbidden();
    }

    public function test_guest_cannot_access_masters(): void
    {
        $this->getJson('/api/admin/clients')->assertUnauthorized();
    }

    public function test_setting_client_name_creates_or_reuses_master(): void
    {
        // インポートは取引先を名前で書き込む。未知の名前はマスタに追加し、既知の名前は同じマスタを使う。
        $a = Project::create(['project_name' => 'A', 'client_name' => '㈱自動追加']);
        $b = Project::create(['project_name' => 'B', 'client_name' => ' ㈱自動追加 ']);

        $this->assertSame(1, Client::count());
        $this->assertSame($a->client_id, $b->client_id);
        $this->assertSame('㈱自動追加', $b->fresh()->client_name);
    }
}
