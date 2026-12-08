<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TS解約に向けて、案件を画面から登録・編集できるようにした API のテスト。
 * 登録・編集は管理者とディレクター、削除と詳細(粗利を含む)は管理者のみ。
 */
class ProjectManualEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_project_with_master_client_and_account_director(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $director = User::factory()->create(['role' => 'director', 'name' => '田中 ディレクター']);
        $client = Client::create(['name' => '㈱テスト商事']);

        $response = $this->actingAs($admin)->postJson('/api/admin/projects', [
            'ts_project_code' => '2026120001',
            'project_name' => '新規案件',
            'client_id' => $client->id,
            'account_director_id' => $director->id,
            'amount' => 1000000,
            'probability' => 'won',
            'billing_month' => '2026-12',
            'start_month' => '2026-12-01',
            'end_month' => '2027-03-31',
            'work_status' => 'in_progress',
        ]);

        $response->assertCreated()
            ->assertJsonPath('client_name', '㈱テスト商事')
            ->assertJsonPath('account_director', '田中 ディレクター');

        $project = Project::where('ts_project_code', '2026120001')->firstOrFail();
        $this->assertSame($client->id, $project->client_id);
        $this->assertSame('2026-12-01', $project->getRawOriginal('billing_month'));
    }

    public function test_director_can_create_and_update_project(): void
    {
        $director = User::factory()->create(['role' => 'director']);

        $id = $this->actingAs($director)->postJson('/api/admin/projects', ['project_name' => 'ディレクター作成'])
            ->assertCreated()
            ->json('id');

        $this->actingAs($director)->putJson("/api/admin/projects/{$id}", ['work_status' => 'completed'])
            ->assertOk();

        $this->assertSame('completed', Project::find($id)->work_status);
    }

    public function test_general_user_cannot_create_project(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->postJson('/api/admin/projects', ['project_name' => 'x'])->assertForbidden();
    }

    public function test_guest_cannot_create_project(): void
    {
        $this->postJson('/api/admin/projects', ['project_name' => 'x'])->assertUnauthorized();
    }

    public function test_project_name_is_required_on_create(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->postJson('/api/admin/projects', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_name');
    }

    public function test_project_code_must_be_unique_including_deleted_projects(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Project::create(['project_name' => '削除済み', 'ts_project_code' => 'DUP-001'])->delete();

        $this->actingAs($admin)->postJson('/api/admin/projects', ['project_name' => '新規', 'ts_project_code' => 'DUP-001'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ts_project_code');
    }

    public function test_project_code_is_limited_to_20_characters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->postJson('/api/admin/projects', ['project_name' => '新規', 'ts_project_code' => str_repeat('1', 21)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ts_project_code');
    }

    public function test_updating_a_project_keeps_its_own_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件', 'ts_project_code' => 'KEEP-001']);

        $this->actingAs($admin)->putJson("/api/admin/projects/{$project->id}", [
            'ts_project_code' => 'KEEP-001',
            'project_name' => '案件(改)',
        ])->assertOk();
    }

    public function test_account_director_can_be_cleared(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件', 'account_director' => '誰か']);

        $this->actingAs($admin)->putJson("/api/admin/projects/{$project->id}", ['account_director_id' => null])->assertOk();

        $this->assertNull($project->fresh()->account_director);
    }

    public function test_direct_outsourcing_cost_plan_is_not_accepted_from_input(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件']);

        $this->actingAs($admin)->putJson("/api/admin/projects/{$project->id}", ['direct_outsourcing_cost_plan' => 999])->assertOk();

        $this->assertNull($project->fresh()->direct_outsourcing_cost_plan);
    }

    public function test_director_can_read_edit_values_without_profit_metrics(): void
    {
        $director = User::factory()->create(['role' => 'director', 'name' => '担当D']);
        $client = Client::create(['name' => '㈱編集']);
        $project = Project::create([
            'project_name' => '案件',
            'client_id' => $client->id,
            'account_director' => '担当D',
            'billing_month' => '2026-12-01',
            'start_month' => '2026-12-01',
        ]);

        $response = $this->actingAs($director)->getJson("/api/admin/projects/{$project->id}/edit");

        $response->assertOk()
            ->assertJsonPath('client_id', $client->id)
            ->assertJsonPath('client_name', '㈱編集')
            ->assertJsonPath('account_director_id', $director->id)
            ->assertJsonPath('billing_month', '2026-12')
            ->assertJsonPath('start_month', '2026-12-01')
            ->assertJsonMissingPath('gross_profit')
            ->assertJsonMissingPath('margin');
    }

    public function test_general_user_cannot_read_edit_values(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $project = Project::create(['project_name' => '案件']);

        $this->actingAs($user)->getJson("/api/admin/projects/{$project->id}/edit")->assertForbidden();
    }

    public function test_director_still_cannot_delete_project(): void
    {
        $director = User::factory()->create(['role' => 'director']);
        $project = Project::create(['project_name' => '案件']);

        $this->actingAs($director)->deleteJson("/api/admin/projects/{$project->id}")->assertForbidden();
        $this->assertNotSoftDeleted($project);
    }
}
