'use client';

import { apiErrorMessage } from '@/shared/lib/apiError';
import { Button } from '@/shared/ui/Button';
import { useState } from 'react';

export interface MasterRow {
  id: number;
  name: string;
  // 使っている案件・明細の件数。1件以上なら削除できない。
  usage: number;
}

interface MasterTableProps {
  title: string;
  usageLabel: string;
  rows: MasterRow[];
  onAdd: (name: string) => Promise<unknown>;
  onRename: (id: number, name: string) => Promise<unknown>;
  onDelete: (id: number) => Promise<unknown>;
}

const input = 'w-full rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#0090B9]';

export function MasterTable({ title, usageLabel, rows, onAdd, onRename, onDelete }: MasterTableProps) {
  const [newName, setNewName] = useState('');
  const [editing, setEditing] = useState<{ id: number; name: string } | null>(null);
  const [error, setError] = useState('');

  const run = async (action: () => Promise<unknown>, after?: () => void) => {
    setError('');
    try {
      await action();
      after?.();
    } catch (err) {
      setError(apiErrorMessage(err));
    }
  };

  const handleDelete = (row: MasterRow) => {
    if (!confirm(`「${row.name}」を削除してもよいですか？`)) return;
    run(() => onDelete(row.id));
  };

  return (
    <section className="rounded-lg border border-gray-200 bg-white p-4">
      <h2 className="mb-3 text-base font-semibold text-gray-900">{title}</h2>
      {error && <div className="mb-3 whitespace-pre-line rounded bg-red-50 p-3 text-sm text-red-600">{error}</div>}
      <form
        className="mb-3 flex gap-2"
        onSubmit={e => {
          e.preventDefault();
          if (newName.trim()) run(() => onAdd(newName.trim()), () => setNewName(''));
        }}
      >
        <input aria-label={`${title}の追加`} className={input} value={newName} onChange={e => setNewName(e.target.value)} placeholder="追加する名前" maxLength={255} />
        <Button type="submit" size="sm" className="shrink-0" disabled={!newName.trim()}>追加</Button>
      </form>
      <table className="min-w-full text-sm">
        <thead>
          <tr className="border-b border-gray-200 text-left text-xs text-gray-500">
            <th className="px-3 py-2 font-medium">名前</th>
            <th className="whitespace-nowrap px-3 py-2 text-right font-medium">{usageLabel}</th>
            <th className="px-3 py-2" />
          </tr>
        </thead>
        <tbody>
          {rows.map(row => (
            <tr key={row.id} className="border-b border-gray-100">
              <td className="px-3 py-2">
                {editing?.id === row.id ? (
                  <input
                    aria-label="名前の変更"
                    className={input}
                    value={editing.name}
                    onChange={e => setEditing({ id: row.id, name: e.target.value })}
                    maxLength={255}
                    autoFocus
                  />
                ) : (
                  row.name
                )}
              </td>
              <td className="whitespace-nowrap px-3 py-2 text-right">{row.usage.toLocaleString()}</td>
              {/* 操作列は幅を固定せずボタンの幅に合わせ、ボタンを折り返さない。残りの幅は名前の列に回す */}
              <td className="w-px whitespace-nowrap px-3 py-2">
                <div className="flex justify-end gap-2">
                  {editing?.id === row.id ? (
                    <>
                      <Button
                        size="sm"
                        disabled={!editing.name.trim()}
                        onClick={() => run(() => onRename(row.id, editing.name.trim()), () => setEditing(null))}
                      >
                        保存
                      </Button>
                      <Button size="sm" variant="secondary" onClick={() => setEditing(null)}>やめる</Button>
                    </>
                  ) : (
                    <>
                      <Button size="sm" variant="secondary" onClick={() => setEditing({ id: row.id, name: row.name })}>名前を変更</Button>
                      <Button
                        size="sm"
                        variant="danger"
                        disabled={row.usage > 0}
                        title={row.usage > 0 ? '使われているので削除できません' : undefined}
                        onClick={() => handleDelete(row)}
                      >
                        削除
                      </Button>
                    </>
                  )}
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}
