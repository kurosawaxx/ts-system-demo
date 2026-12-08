<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * マスタ化したあともインポートが動き続けることと、作業者名の空白の違いで社員と一致しなくならないことのテスト。
 */
class ImportMasterAndNameMatchingTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['プロジェクトコード', '発注元', 'プロジェクト名', 'アカウントディレクター', '作成日', '開始日', '終了予定日', '請求月', '売上予定額', '直接外注費(計画)', '作業項目明細名', '明細月', '確度'];

    private function makeXlsxUpload(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([self::HEADER, ...$rows], null, 'A1');

        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'import.xlsx', null, null, true);
    }

    public function test_import_registers_unknown_client_and_position_in_masters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Client::create(['name' => '㈱既存']);

        $file = $this->makeXlsxUpload([
            ['TS-101', '㈱既存', '案件A', '', '2026-12-01', '2026-12-01', '2027-03-31', '2026-12-05', '100', '50', '案件A_システム_外注先A_20261201', '2026/12', '受注'],
            ['TS-102', '㈱新規', '案件B', '', '2026-12-01', '2026-12-01', '2027-03-31', '2026-12-05', '100', '50', '案件B_デザイナー_外注先B_20261201', '2026/12', '受注'],
        ]);

        $this->actingAs($admin)->postJson('/api/admin/projects/import-csv', ['file' => $file])->assertOk();

        $this->assertEqualsCanonicalizing(['㈱既存', '㈱新規'], Client::pluck('name')->all());
        $this->assertEqualsCanonicalizing(['システム', 'デザイナー'], Position::pluck('name')->all());
        $this->assertSame('デザイナー', ProjectWorkItem::where('assignee_name', '外注先B')->firstOrFail()->position_name);
    }

    public function test_work_item_without_assignee_is_read_as_position_and_subject(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Position::create(['name' => 'システム']);

        // 担当者の無い明細(件名_ポジション_日付)。末尾から読むと「システム」が担当者に、件名がポジションになってしまう形。
        $file = $this->makeXlsxUpload([
            ['TS-301', '㈱A', '㈱A_月次運用保守対応(8月分)', '', '2026-08-01', '2026-08-01', '2026-08-31', '2026-08-05', '100', '20000', '月次運用保守対応(8月分)_システム_20260801', '2026/08', '受注'],
        ]);

        $this->actingAs($admin)->postJson('/api/admin/projects/import-csv', ['file' => $file])->assertOk();

        $item = ProjectWorkItem::firstOrFail();
        $this->assertSame('月次運用保守対応(8月分)', $item->assignee_name);
        $this->assertSame('システム', $item->position_name);
        $this->assertSame(['システム'], Position::pluck('name')->all());
    }

    public function test_position_first_seen_in_the_same_file_is_recognized_in_later_rows(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $file = $this->makeXlsxUpload([
            ['TS-401', '㈱A', '案件', '', '2026-08-01', '2026-08-01', '2026-09-30', '2026-08-05', '100', '1', '案件_デザイナー_外注先A_20260801', '2026/08', '受注'],
            ['TS-401', '㈱A', '案件', '', '2026-08-01', '2026-08-01', '2026-09-30', '2026-08-05', '100', '1', 'SSL更新作業_デザイナー_20260901', '2026/09', '受注'],
        ]);

        $this->actingAs($admin)->postJson('/api/admin/projects/import-csv', ['file' => $file])->assertOk();

        $this->assertSame('デザイナー', ProjectWorkItem::where('assignee_name', 'SSL更新作業')->firstOrFail()->position_name);
        $this->assertSame(['デザイナー'], Position::pluck('name')->all());
    }

    public function test_migration_fixes_work_items_misread_before(): void
    {
        $system = Position::create(['name' => 'システム']);
        $misread = Position::create(['name' => '月次運用保守対応(8月分)']);
        $project = Project::create(['project_name' => '案件']);
        $broken = ProjectWorkItem::create(['project_id' => $project->id, 'assignee_name' => 'システム', 'position_id' => $misread->id, 'work_month' => '2026-08-01', 'planned_cost' => 20000]);
        $normal = ProjectWorkItem::create(['project_id' => $project->id, 'assignee_name' => '外注先A', 'position_id' => $system->id, 'work_month' => '2026-08-01', 'planned_cost' => 1]);

        (require database_path('migrations/2026_12_08_042047_fix_misparsed_work_item_positions.php'))->up();

        $broken->refresh();
        $this->assertSame('月次運用保守対応(8月分)', $broken->assignee_name);
        $this->assertSame($system->id, $broken->position_id);
        $this->assertSame('外注先A', $normal->fresh()->assignee_name);
        // 読み違いでできたポジションは使われなくなったので消える。
        $this->assertModelMissing($misread);
        $this->assertModelExists($system);
    }

    public function test_migration_deletes_stale_work_items_with_numeric_assignee(): void
    {
        $project = Project::create(['project_name' => '案件']);
        $stale = ProjectWorkItem::create(['project_id' => $project->id, 'assignee_name' => '62500', 'work_month' => '2026-10-01', 'planned_cost' => 0]);
        $hasCost = ProjectWorkItem::create(['project_id' => $project->id, 'assignee_name' => '62500', 'work_month' => '2026-11-01', 'planned_cost' => 62500]);
        $named = ProjectWorkItem::create(['project_id' => $project->id, 'assignee_name' => '外注先A', 'work_month' => '2026-10-01', 'planned_cost' => 0]);

        (require database_path('migrations/2026_12_08_042648_delete_stale_numeric_assignee_work_items.php'))->up();

        $this->assertModelMissing($stale);
        $this->assertModelExists($hasCost);
        $this->assertModelExists($named);
    }

    public function test_assignee_with_full_width_space_matches_member(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user', 'name' => '鈴木 一郎', 'day_cost' => 30000]);

        $file = $this->makeXlsxUpload([
            ['TS-201', '㈱A', '案件', '', '2026-12-01', '2026-12-01', '2027-03-31', '2026-12-05', '100', '50', '案件_システム_鈴木　一郎_20261201', '2026/12', '受注'],
        ]);

        $this->actingAs($admin)->postJson('/api/admin/projects/import-csv', ['file' => $file])->assertOk();

        $item = ProjectWorkItem::firstOrFail();
        $this->assertSame($member->id, $item->user_id);
        $this->assertSame('30000.00', $item->day_cost);
    }
}
