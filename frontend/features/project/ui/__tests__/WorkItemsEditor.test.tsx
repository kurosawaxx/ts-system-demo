import { describe, it, expect, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { WorkItemsEditor } from '@/features/project/ui/WorkItemsEditor';
import type { ProjectWorkItem } from '@/shared/types';

const members = [
  { id: 1, name: 'テスト太郎', is_active: true },
  { id: 9, name: '退職太郎', is_active: false },
];
const positions = [{ id: 3, name: 'システム' }];

function buildItem(overrides: Partial<ProjectWorkItem> = {}): ProjectWorkItem {
  return {
    id: 7,
    project_id: 5,
    user_id: 1,
    position_id: 3,
    position_name: 'システム',
    assignee_name: 'テスト太郎',
    work_month: '2026-12',
    planned_cost: '200000.00',
    day_cost: '40000.00',
    ...overrides,
  };
}

function renderEditor(props: Partial<Parameters<typeof WorkItemsEditor>[0]> = {}) {
  const onSave = vi.fn().mockResolvedValue(undefined);
  const onDelete = vi.fn().mockResolvedValue(undefined);
  const onAddPosition = vi.fn().mockResolvedValue({ id: 4, name: 'デザイナー' });
  render(
    <WorkItemsEditor
      items={[]}
      members={members}
      positions={positions}
      onAddPosition={onAddPosition}
      onSave={onSave}
      onDelete={onDelete}
      {...props}
    />,
  );
  return { onSave, onDelete, onAddPosition };
}

describe('WorkItemsEditor', () => {
  it('明細の一覧と計画額の合計を表示する', () => {
    renderEditor({ items: [buildItem(), buildItem({ id: 8, user_id: null, assignee_name: '外注先A', planned_cost: '50000.00', day_cost: null })] });

    expect(screen.getByText('外注先A')).toBeInTheDocument();
    expect(screen.getByText('（社員以外）')).toBeInTheDocument();
    expect(screen.getByText('250,000円')).toBeInTheDocument();
  });

  it('追加の行で社員を選ぶと user_id を送り、名前は送らない', async () => {
    const user = userEvent.setup();
    const { onSave } = renderEditor();

    await user.click(screen.getByRole('button', { name: '＋ 明細を追加' }));
    await user.type(screen.getByLabelText('明細月'), '2026-12');
    await user.selectOptions(screen.getByLabelText('担当者'), '1');
    await user.selectOptions(screen.getByLabelText('ポジション'), '3');
    await user.type(screen.getByLabelText('計画額（円）'), '150000');
    await user.click(screen.getByRole('button', { name: '保存' }));

    expect(onSave).toHaveBeenCalledWith(null, {
      user_id: 1,
      assignee_name: null,
      position_id: 3,
      work_month: '2026-12',
      planned_cost: 150000,
    });
    // 保存できたら入力の行は閉じる。
    expect(screen.queryByLabelText('担当者')).not.toBeInTheDocument();
  });

  it('既存の明細をその場で編集し、社員以外の名前を送る', async () => {
    const user = userEvent.setup();
    const { onSave } = renderEditor({ items: [buildItem({ user_id: null, assignee_name: '外注先A', day_cost: null })] });

    await user.click(screen.getByRole('button', { name: '編集' }));
    expect(screen.getByLabelText('担当者名')).toHaveValue('外注先A');
    await user.clear(screen.getByLabelText('担当者名'));
    await user.type(screen.getByLabelText('担当者名'), '外注先B');
    await user.click(screen.getByRole('button', { name: '保存' }));

    expect(onSave).toHaveBeenCalledWith(7, expect.objectContaining({ user_id: null, assignee_name: '外注先B' }));
  });

  it('編集中はほかの行の編集・削除と追加ができない', async () => {
    const user = userEvent.setup();
    renderEditor({ items: [buildItem(), buildItem({ id: 8, assignee_name: '別の人', user_id: null })] });

    await user.click(screen.getAllByRole('button', { name: '編集' })[0]);

    const otherRow = screen.getByText('別の人').closest('tr')!;
    expect(within(otherRow).getByRole('button', { name: '編集' })).toBeDisabled();
    expect(within(otherRow).getByRole('button', { name: '削除' })).toBeDisabled();
    expect(screen.getByRole('button', { name: '＋ 明細を追加' })).toBeDisabled();
  });

  it('保存に失敗したら API のエラーを行の下に出し、入力の行は残す', async () => {
    const user = userEvent.setup();
    const onSave = vi.fn().mockRejectedValue({
      response: { data: { errors: { assignee_name: ['この担当者の同じ月の明細は既に登録されています。'] } } },
    });
    renderEditor({ items: [buildItem()], onSave });

    await user.click(screen.getByRole('button', { name: '編集' }));
    await user.click(screen.getByRole('button', { name: '保存' }));

    expect(await screen.findByText('この担当者の同じ月の明細は既に登録されています。')).toBeInTheDocument();
    expect(screen.getByLabelText('担当者')).toBeInTheDocument();
  });

  it('ポジションを行の中から追加すると、追加したポジションが選ばれる', async () => {
    const user = userEvent.setup();
    const { onSave, onAddPosition } = renderEditor({ items: [buildItem()] });

    await user.click(screen.getByRole('button', { name: '編集' }));
    await user.selectOptions(screen.getByLabelText('ポジション'), 'add');
    await user.type(screen.getByLabelText('追加するポジション'), 'デザイナー');
    await user.click(screen.getByRole('button', { name: '追加' }));
    expect(onAddPosition).toHaveBeenCalledWith('デザイナー');

    await user.click(screen.getByRole('button', { name: '保存' }));
    expect(onSave).toHaveBeenCalledWith(7, expect.objectContaining({ position_id: 4 }));
  });

  it('削除の確認に計画額まで出し、承認したら削除する', async () => {
    const user = userEvent.setup();
    const confirmSpy = vi.fn().mockReturnValue(true);
    vi.stubGlobal('confirm', confirmSpy);
    const { onDelete } = renderEditor({ items: [buildItem()] });

    await user.click(screen.getByRole('button', { name: '削除' }));

    expect(confirmSpy.mock.calls[0][0]).toContain('2026-12 テスト太郎（システム） 計画額 200,000円');
    expect(onDelete).toHaveBeenCalledWith(expect.objectContaining({ id: 7 }));
    vi.unstubAllGlobals();
  });

  it('無効の社員は新しい明細の選択肢に出さない', async () => {
    const user = userEvent.setup();
    renderEditor();

    await user.click(screen.getByRole('button', { name: '＋ 明細を追加' }));
    expect(screen.queryByRole('option', { name: /退職太郎/ })).not.toBeInTheDocument();
  });

  it('既に無効の社員や、社員一覧に無い人が担当の明細では、その人を選択状態で残す', async () => {
    const user = userEvent.setup();
    renderEditor({
      items: [
        buildItem({ user_id: 9, assignee_name: '退職太郎', user: { id: 9, name: '退職太郎', is_active: false } }),
        buildItem({ id: 8, user_id: 20, assignee_name: '管理 次郎', work_month: '2027-01' }),
      ],
    });

    await user.click(screen.getAllByRole('button', { name: '編集' })[0]);
    expect(screen.getByLabelText('担当者')).toHaveValue('9');
    await user.click(screen.getByRole('button', { name: 'やめる' }));

    await user.click(screen.getAllByRole('button', { name: '編集' })[1]);
    expect(screen.getByLabelText('担当者')).toHaveValue('20');
  });
});
