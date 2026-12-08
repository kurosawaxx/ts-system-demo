'use client';

import { apiErrorMessage } from '@/shared/lib/apiError';
import { Button } from '@/shared/ui/Button';
import type { ProjectWorkItem, User, WorkItemSavePayload } from '@/shared/types';
import { useState } from 'react';
import type { Option } from './ProjectForm';

type Member = Pick<User, 'id' | 'name' | 'is_active'>;

interface WorkItemsEditorProps {
  items: ProjectWorkItem[];
  members: Member[];
  positions: Option[];
  onAddPosition: (name: string) => Promise<Option>;
  onSave: (id: number | null, payload: WorkItemSavePayload) => Promise<void>;
  onDelete: (item: ProjectWorkItem) => Promise<void>;
}

const input = 'w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#0090B9]';
const cell = 'px-2 py-2 align-top';
const yen = (v: string | number | null) => (v == null ? '—' : `${Number(v).toLocaleString()}円`);

// 担当者は社員一覧から選ぶ。外注先など社員以外は「社員以外」を選んで名前を入れる。
const OTHER = 'other';
const ADD_POSITION = 'add';

/**
 * 作業明細(案件×担当者×月の計画)の一覧と、その場での追加・編集。
 * モーダルの中で使うので、行の編集にさらにモーダルを重ねず、行そのものを入力欄に切り替える。
 * 同時に編集できるのは1行だけ。
 */
export function WorkItemsEditor({ items, members, positions, onAddPosition, onSave, onDelete }: WorkItemsEditorProps) {
  // null: 編集なし / 'new': 追加の行 / 数値: その明細を編集中
  const [editingId, setEditingId] = useState<number | 'new' | null>(null);
  const [error, setError] = useState('');

  const total = items.reduce((sum, i) => sum + Number(i.planned_cost), 0);

  const handleDelete = async (item: ProjectWorkItem) => {
    // 削除は元に戻せないので、入れ直せるよう内容(ポジション・計画額)も見せる。
    const position = item.position_name ? `（${item.position_name}）` : '';
    if (!confirm(`${item.work_month} ${item.assignee_name}${position} 計画額 ${yen(item.planned_cost)} の明細を削除してもよいですか？\n削除すると元に戻せません。`)) return;
    setError('');
    try {
      await onDelete(item);
    } catch (err) {
      setError(apiErrorMessage(err, '削除に失敗しました。'));
    }
  };

  const rowEditor = (initial?: ProjectWorkItem) => (
    <WorkItemRowEditor
      key={initial?.id ?? 'new'}
      initial={initial}
      members={members}
      positions={positions}
      onAddPosition={onAddPosition}
      onSubmit={async payload => {
        await onSave(initial?.id ?? null, payload);
        setEditingId(null);
      }}
      onCancel={() => setEditingId(null)}
    />
  );

  return (
    <div className="space-y-3">
      {error && <div className="whitespace-pre-line rounded bg-red-50 p-3 text-sm text-red-600">{error}</div>}
      <div className="max-h-[60vh] overflow-auto">
        <table className="min-w-full text-sm">
          <thead>
            <tr className="border-b border-gray-200 text-left text-xs text-gray-500">
              <th className="w-36 px-2 py-2 font-medium">明細月</th>
              <th className="px-2 py-2 font-medium">担当者</th>
              <th className="w-40 px-2 py-2 font-medium">ポジション</th>
              <th className="w-32 px-2 py-2 text-right font-medium">計画額</th>
              <th className="w-28 px-2 py-2 text-right font-medium">人日単価</th>
              <th className="w-36 px-2 py-2" />
            </tr>
          </thead>
          <tbody>
            {items.map(item =>
              editingId === item.id ? (
                rowEditor(item)
              ) : (
                <tr key={item.id} className="border-b border-gray-100">
                  <td className={`${cell} whitespace-nowrap`}>{item.work_month}</td>
                  <td className={`${cell} whitespace-nowrap`}>
                    {item.assignee_name}
                    {item.user_id === null && <span className="ml-1 text-xs text-gray-400">（社員以外）</span>}
                    {item.user?.is_active === false && <span className="ml-1 text-xs text-gray-400">（無効）</span>}
                  </td>
                  <td className={`${cell} whitespace-nowrap`}>{item.position_name ?? '—'}</td>
                  <td className={`${cell} whitespace-nowrap text-right`}>{yen(item.planned_cost)}</td>
                  <td className={`${cell} whitespace-nowrap text-right`}>{yen(item.day_cost)}</td>
                  <td className={cell}>
                    <div className="flex justify-end gap-2">
                      <Button size="sm" variant="secondary" disabled={editingId !== null} onClick={() => setEditingId(item.id)}>編集</Button>
                      <Button size="sm" variant="danger" disabled={editingId !== null} onClick={() => handleDelete(item)}>削除</Button>
                    </div>
                  </td>
                </tr>
              ),
            )}
            {editingId === 'new' && rowEditor()}
            {items.length === 0 && editingId !== 'new' && (
              <tr>
                <td colSpan={6} className="py-6 text-center text-sm text-gray-400">作業明細はまだありません。</td>
              </tr>
            )}
          </tbody>
          <tfoot>
            <tr className="text-sm font-medium">
              <td className="px-2 py-2" colSpan={3}>合計（直接外注費(計画)）</td>
              <td className="whitespace-nowrap px-2 py-2 text-right">{yen(total)}</td>
              <td colSpan={2} />
            </tr>
          </tfoot>
        </table>
      </div>
      <div className="flex items-center justify-between">
        <p className="text-xs text-gray-500">社員の人日単価は登録した時点の値で固定します（担当者を変えたときだけ取り直します）。</p>
        <Button size="sm" disabled={editingId !== null} onClick={() => setEditingId('new')}>＋ 明細を追加</Button>
      </div>
    </div>
  );
}

interface WorkItemRowEditorProps {
  initial?: ProjectWorkItem;
  members: Member[];
  positions: Option[];
  onAddPosition: (name: string) => Promise<Option>;
  onSubmit: (payload: WorkItemSavePayload) => Promise<void>;
  onCancel: () => void;
}

export function WorkItemRowEditor({ initial, members, positions, onAddPosition, onSubmit, onCancel }: WorkItemRowEditorProps) {
  const formId = `work-item-${initial?.id ?? 'new'}`;
  const [assignee, setAssignee] = useState(initial ? (initial.user_id ? String(initial.user_id) : OTHER) : '');
  const [assigneeName, setAssigneeName] = useState(initial && !initial.user_id ? initial.assignee_name : '');
  const [positionId, setPositionId] = useState(initial?.position_id ? String(initial.position_id) : '');
  const [workMonth, setWorkMonth] = useState(initial?.work_month ?? '');
  const [plannedCost, setPlannedCost] = useState(initial ? String(Number(initial.planned_cost)) : '');
  const [newPositionName, setNewPositionName] = useState<string | null>(null);
  const [error, setError] = useState('');
  const [isLoading, setIsLoading] = useState(false);

  // 無効(退職等)の社員は選択肢に出さない。ただし既に担当になっている明細では残す。
  // ディレクターには一般メンバーしか返らないので、管理者・ディレクターが担当の明細はその人を選択肢に足す。
  const choices = members.filter(m => m.is_active !== false || String(m.id) === assignee);
  if (initial?.user_id && !choices.some(m => m.id === initial.user_id)) {
    choices.push({ id: initial.user_id, name: initial.assignee_name, is_active: initial.user?.is_active });
  }

  const handleAddPosition = async () => {
    if (!newPositionName?.trim()) return;
    setError('');
    try {
      const created = await onAddPosition(newPositionName.trim());
      setPositionId(String(created.id));
      setNewPositionName(null);
    } catch (err) {
      setError(apiErrorMessage(err, 'ポジションの追加に失敗しました。'));
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setIsLoading(true);
    try {
      const isMember = assignee !== OTHER;
      await onSubmit({
        user_id: isMember ? Number(assignee) : null,
        assignee_name: isMember ? null : assigneeName.trim(),
        position_id: positionId ? Number(positionId) : null,
        work_month: workMonth,
        planned_cost: Number(plannedCost || 0),
      });
    } catch (err) {
      setError(apiErrorMessage(err));
      setIsLoading(false);
    }
  };

  return (
    <>
      <tr className="bg-sky-50">
        <td className={cell}>
          <input aria-label="明細月" form={formId} type="month" className={input} value={workMonth} onChange={e => setWorkMonth(e.target.value)} required />
        </td>
        <td className={cell}>
          <select aria-label="担当者" form={formId} className={input} value={assignee} onChange={e => setAssignee(e.target.value)} required>
            <option value="" disabled>選択してください</option>
            {choices.map(m => (
              <option key={m.id} value={m.id}>{m.name}{m.is_active === false ? '（無効）' : ''}</option>
            ))}
            <option value={OTHER}>社員以外（名前を入力）</option>
          </select>
          {assignee === OTHER && (
            <input
              aria-label="担当者名"
              form={formId}
              className={`${input} mt-1`}
              value={assigneeName}
              onChange={e => setAssigneeName(e.target.value)}
              placeholder="外注先などの名前"
              required
              maxLength={255}
            />
          )}
        </td>
        <td className={cell}>
          {newPositionName === null ? (
            <select
              aria-label="ポジション"
              form={formId}
              className={input}
              value={positionId}
              onChange={e => (e.target.value === ADD_POSITION ? setNewPositionName('') : setPositionId(e.target.value))}
            >
              <option value="">（未設定）</option>
              {positions.map(p => <option key={p.id} value={p.id}>{p.name}</option>)}
              <option value={ADD_POSITION}>＋ 新規追加</option>
            </select>
          ) : (
            <div className="space-y-1">
              <input
                aria-label="追加するポジション"
                className={input}
                value={newPositionName}
                onChange={e => setNewPositionName(e.target.value)}
                onKeyDown={e => {
                  // Enter で明細の保存ではなくポジションの追加をする。
                  if (e.key === 'Enter') {
                    e.preventDefault();
                    handleAddPosition();
                  }
                }}
                placeholder="ポジション名"
                maxLength={255}
                autoFocus
              />
              <div className="flex gap-1">
                <Button type="button" size="sm" onClick={handleAddPosition} disabled={!newPositionName.trim()}>追加</Button>
                <Button type="button" size="sm" variant="secondary" onClick={() => setNewPositionName(null)}>やめる</Button>
              </div>
            </div>
          )}
        </td>
        <td className={cell}>
          <input
            aria-label="計画額（円）"
            form={formId}
            type="number"
            className={`${input} text-right`}
            value={plannedCost}
            onChange={e => setPlannedCost(e.target.value)}
            min="0"
            required
          />
        </td>
        <td className={`${cell} whitespace-nowrap text-right text-gray-500`}>{yen(initial?.day_cost ?? null)}</td>
        <td className={cell}>
          {/* 表の行は form で囲めないので、入力欄は form 属性でこの form に紐づける */}
          <form id={formId} onSubmit={handleSubmit} className="flex justify-end gap-2">
            <Button type="submit" size="sm" disabled={isLoading || newPositionName !== null}>{isLoading ? '保存中...' : '保存'}</Button>
            <Button type="button" size="sm" variant="secondary" onClick={onCancel}>やめる</Button>
          </form>
        </td>
      </tr>
      {error && (
        <tr className="bg-sky-50">
          <td colSpan={6} className="px-2 pb-2">
            <div className="whitespace-pre-line rounded bg-red-50 p-2 text-sm text-red-600">{error}</div>
          </td>
        </tr>
      )}
    </>
  );
}
