import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ProjectForm } from '@/features/project/ui/ProjectForm';
import type { ProjectEditValues } from '@/shared/types';

const clients = [{ id: 1, name: '㈱既存' }];
const directors = [{ id: 10, name: '山田 太郎' }, { id: 11, name: '佐藤 花子' }];

function buildInitial(overrides: Partial<ProjectEditValues> = {}): ProjectEditValues {
  return {
    id: 5,
    ts_project_code: '2026120001',
    project_name: '既存案件',
    client_id: 1,
    client_name: '㈱既存',
    account_director: '山田 太郎',
    account_director_id: 10,
    ts_created_date: '2026-12-01',
    amount: '100000.00',
    probability: 'won',
    billing_month: '2026-12',
    start_month: '2026-12-01',
    end_month: '2027-03-31',
    work_status: 'in_progress',
    notes: null,
    direct_outsourcing_cost_plan: '50000.00',
    ...overrides,
  };
}

function renderForm(props: Partial<Parameters<typeof ProjectForm>[0]> = {}) {
  const onSubmit = vi.fn().mockResolvedValue(undefined);
  const onAddClient = vi.fn().mockResolvedValue({ id: 2, name: '㈱新規' });
  render(<ProjectForm clients={clients} directors={directors} onAddClient={onAddClient} onSubmit={onSubmit} {...props} />);
  return { onSubmit, onAddClient };
}

describe('ProjectForm', () => {
  it('新規作成では入力した値を送り、空欄は null にする', async () => {
    const user = userEvent.setup();
    const { onSubmit } = renderForm();

    await user.type(screen.getByLabelText('プロジェクト名'), '新しい案件');
    await user.selectOptions(screen.getByLabelText('発注元'), '1');
    await user.selectOptions(screen.getByLabelText('アカウントディレクター'), '11');
    await user.type(screen.getByLabelText('売上予定額（円）'), '300000');
    await user.click(screen.getByRole('button', { name: '保存' }));

    expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({
      project_name: '新しい案件',
      ts_project_code: null,
      client_id: 1,
      account_director_id: 11,
      amount: 300000,
      start_month: null,
      probability: 'pending',
      work_status: 'in_progress',
    }));
  });

  it('編集でアカウントディレクターを変えていなければ送らない(社員に該当しない名前を消さないため)', async () => {
    const user = userEvent.setup();
    const { onSubmit } = renderForm({ initial: buildInitial({ account_director: '外部の人', account_director_id: null }) });

    expect(screen.getByRole('option', { name: '外部の人（社員に該当なし）' })).toBeInTheDocument();
    await user.selectOptions(screen.getByLabelText('作業状況'), 'completed');
    await user.click(screen.getByRole('button', { name: '保存' }));

    const payload = onSubmit.mock.calls[0][0];
    expect(payload).not.toHaveProperty('account_director_id');
    expect(payload.work_status).toBe('completed');
    expect(payload.billing_month).toBe('2026-12');
  });

  it('終了予定日が開始日より前なら送らずにエラーを出す', async () => {
    const user = userEvent.setup();
    const { onSubmit } = renderForm({ initial: buildInitial({ end_month: '2026-11-30' }) });

    await user.click(screen.getByRole('button', { name: '保存' }));

    expect(onSubmit).not.toHaveBeenCalled();
    expect(screen.getByText('終了予定日は開始日以降にしてください。')).toBeInTheDocument();
  });

  it('API のバリデーションエラーを項目ごとの文言で表示する', async () => {
    const user = userEvent.setup();
    const onSubmit = vi.fn().mockRejectedValue({
      response: { data: { message: 'x (and 1 more error)', errors: { ts_project_code: ['このプロジェクトコードは既に使われています。'] } } },
    });
    renderForm({ initial: buildInitial(), onSubmit });

    await user.click(screen.getByRole('button', { name: '保存' }));

    expect(await screen.findByText('このプロジェクトコードは既に使われています。')).toBeInTheDocument();
  });

  it('取引先をフォームから追加すると、追加した取引先が選ばれる', async () => {
    const user = userEvent.setup();
    const onAddClient = vi.fn().mockResolvedValue({ id: 2, name: '㈱新規' });
    const { onSubmit } = renderForm({ onAddClient, clients });

    await user.type(screen.getByLabelText('プロジェクト名'), '案件');
    await user.click(screen.getByRole('button', { name: '新規追加' }));
    await user.type(screen.getByPlaceholderText('追加する取引先の名前'), '㈱新規');
    await user.click(screen.getByRole('button', { name: '追加' }));
    expect(onAddClient).toHaveBeenCalledWith('㈱新規');

    await user.click(screen.getByRole('button', { name: '保存' }));
    expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ client_id: 2 }));
  });
});
