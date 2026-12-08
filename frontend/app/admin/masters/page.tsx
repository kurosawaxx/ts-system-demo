'use client';

import { useCreateMaster, useDeleteMaster, useMasters, useRenameMaster } from '@/features/master/model/useMasters';
import { MasterTable } from '@/features/master/ui/MasterTable';
import { TableSkeleton } from '@/shared/ui/Skeleton';

// 取引先・ポジションのマスタ管理(管理者のみ)。追加は案件・明細のフォームからディレクターもできる。
export default function MastersPage() {
  const clients = useMasters('clients');
  const positions = useMasters('positions');
  const createClient = useCreateMaster('clients');
  const createPosition = useCreateMaster('positions');
  const renameClient = useRenameMaster('clients');
  const renamePosition = useRenameMaster('positions');
  const deleteClient = useDeleteMaster('clients');
  const deletePosition = useDeleteMaster('positions');

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-900">マスタ管理</h2>
        <p className="mt-1 text-sm text-gray-500">案件や作業明細で使われているものは削除できません。名前を変えると、使っている案件・明細の表示も変わります。</p>
      </div>
      <div className="grid gap-6 lg:grid-cols-2">
        {clients.isLoading ? (
          <TableSkeleton />
        ) : (
          <MasterTable
            title="取引先（発注元）"
            usageLabel="案件数"
            rows={(clients.data ?? []).map(c => ({ id: c.id, name: c.name, usage: c.projects_count ?? 0 }))}
            onAdd={name => createClient.mutateAsync(name)}
            onRename={(id, name) => renameClient.mutateAsync({ id, name })}
            onDelete={id => deleteClient.mutateAsync(id)}
          />
        )}
        {positions.isLoading ? (
          <TableSkeleton />
        ) : (
          <MasterTable
            title="ポジション"
            usageLabel="明細数"
            rows={(positions.data ?? []).map(p => ({ id: p.id, name: p.name, usage: p.work_items_count ?? 0 }))}
            onAdd={name => createPosition.mutateAsync(name)}
            onRename={(id, name) => renamePosition.mutateAsync({ id, name })}
            onDelete={id => deletePosition.mutateAsync(id)}
          />
        )}
      </div>
    </div>
  );
}
