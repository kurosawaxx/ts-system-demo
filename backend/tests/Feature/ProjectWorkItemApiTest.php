<?php

namespace Tests\Feature;

use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 作業明細(案件×担当者×月の計画)を画面から登録・編集する API のテスト。
 * インポートと同じく、単価は登録時点で固定し、担当者を案件に追加し、直接外注費(計画)を明細の合計で更新する。
 */
class ProjectWorkItemApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_can_add_work_item_for_a_member(): void
    {
        $director = User::factory()->create(['role' => 'director']);
        $member = User::factory()->create(['role' => 'user', 'name' => 'テスト花子', 'day_cost' => 40000]);
        $position = Position::create(['name' => 'システム']);
        $project = Project::create(['project_name' => '案件']);

        $response = $this->actingAs($director)->postJson("/api/admin/projects/{$project->id}/work-items", [
            'user_id' => $member->id,
            'position_id' => $position->id,
            'work_month' => '2026-12',
            'planned_cost' => 200000,
        ]);

        $response->assertCreated()
            ->assertJsonPath('assignee_name', 'テスト花子')
            ->assertJsonPath('position_name', 'システム')
            ->assertJsonPath('work_month', '2026-12');

        $item = ProjectWorkItem::firstOrFail();
        $this->assertSame('40000.00', $item->day_cost);
        $this->assertTrue($project->users()->where('user_id', $member->id)->exists());
        $this->assertSame('200000.00', $project->fresh()->direct_outsourcing_cost_plan);
    }

    public function test_non_member_assignee_can_be_entered_by_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件']);

        $this->actingAs($admin)->postJson("/api/admin/projects/{$project->id}/work-items", [
            'assignee_name' => '  外注先A  ',
            'work_month' => '2026-12',
            'planned_cost' => 50000,
        ])->assertCreated()->assertJsonPath('assignee_name', '外注先A')->assertJsonPath('user_id', null);

        $this->assertNull(ProjectWorkItem::firstOrFail()->day_cost);
        $this->assertSame(0, $project->users()->count());
    }

    public function test_assignee_is_required(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件']);

        $this->actingAs($admin)->postJson("/api/admin/projects/{$project->id}/work-items", [
            'work_month' => '2026-12',
            'planned_cost' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('assignee_name');
    }

    public function test_same_assignee_and_month_cannot_be_registered_twice(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件']);
        $payload = ['assignee_name' => '外注先A', 'work_month' => '2026-12', 'planned_cost' => 1];

        $this->actingAs($admin)->postJson("/api/admin/projects/{$project->id}/work-items", $payload)->assertCreated();
        $this->actingAs($admin)->postJson("/api/admin/projects/{$project->id}/work-items", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignee_name');
    }

    public function test_updating_keeps_day_cost_unless_assignee_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $memberA = User::factory()->create(['role' => 'user', 'day_cost' => 30000]);
        $memberB = User::factory()->create(['role' => 'user', 'day_cost' => 50000]);
        $project = Project::create(['project_name' => '案件']);

        $id = $this->actingAs($admin)->postJson("/api/admin/projects/{$project->id}/work-items", [
            'user_id' => $memberA->id, 'work_month' => '2026-12', 'planned_cost' => 100,
        ])->json('id');

        // 単価が改定されても、担当者が同じなら登録時点の単価のまま。
        $memberA->update(['day_cost' => 35000]);
        $this->actingAs($admin)->putJson("/api/admin/projects/{$project->id}/work-items/{$id}", [
            'user_id' => $memberA->id, 'work_month' => '2026-12', 'planned_cost' => 300,
        ])->assertOk();
        $this->assertSame('30000.00', ProjectWorkItem::find($id)->day_cost);
        $this->assertSame('300.00', $project->fresh()->direct_outsourcing_cost_plan);

        // 担当者を変えたら、その人の今の単価で取り直す。
        $this->actingAs($admin)->putJson("/api/admin/projects/{$project->id}/work-items/{$id}", [
            'user_id' => $memberB->id, 'work_month' => '2026-12', 'planned_cost' => 300,
        ])->assertOk();
        $this->assertSame('50000.00', ProjectWorkItem::find($id)->day_cost);
    }

    public function test_deleting_recalculates_direct_outsourcing_cost_plan(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件']);
        $keep = ProjectWorkItem::create(['project_id' => $project->id, 'assignee_name' => 'A', 'work_month' => '2026-12-01', 'planned_cost' => 100]);
        $drop = ProjectWorkItem::create(['project_id' => $project->id, 'assignee_name' => 'B', 'work_month' => '2026-12-01', 'planned_cost' => 900]);

        $this->actingAs($admin)->deleteJson("/api/admin/projects/{$project->id}/work-items/{$drop->id}")->assertNoContent();

        $this->assertModelExists($keep);
        $this->assertModelMissing($drop);
        $this->assertSame('100.00', $project->fresh()->direct_outsourcing_cost_plan);
    }

    public function test_work_item_of_another_project_is_not_found(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $project = Project::create(['project_name' => '案件']);
        $other = Project::create(['project_name' => '別案件']);
        $item = ProjectWorkItem::create(['project_id' => $other->id, 'assignee_name' => 'A', 'work_month' => '2026-12-01', 'planned_cost' => 1]);

        $this->actingAs($admin)->deleteJson("/api/admin/projects/{$project->id}/work-items/{$item->id}")->assertNotFound();
        $this->assertModelExists($item);
    }

    public function test_general_user_cannot_manage_work_items(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $project = Project::create(['project_name' => '案件']);

        $this->actingAs($user)->getJson("/api/admin/projects/{$project->id}/work-items")->assertForbidden();
        $this->actingAs($user)->postJson("/api/admin/projects/{$project->id}/work-items", [
            'assignee_name' => 'A', 'work_month' => '2026-12', 'planned_cost' => 1,
        ])->assertForbidden();
    }

    public function test_guest_cannot_list_work_items(): void
    {
        $project = Project::create(['project_name' => '案件']);

        $this->getJson("/api/admin/projects/{$project->id}/work-items")->assertUnauthorized();
    }
}
