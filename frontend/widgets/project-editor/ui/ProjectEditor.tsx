'use client';

import { useCreateMaster, useMasters } from '@/features/master/model/useMasters';
import {
  useCreateProject,
  useDeleteWorkItem,
  useProjectEditValues,
  useSaveWorkItem,
  useUpdateProject,
  useWorkItems,
} from '@/features/project/model/useProjects';
import { ProjectForm } from '@/features/project/ui/ProjectForm';
import { WorkItemsEditor } from '@/features/project/ui/WorkItemsEditor';
import { useAccountDirectors, useUsers } from '@/features/user/model/useUsers';
import { Button } from '@/shared/ui/Button';
import { Modal } from '@/shared/ui/Modal';
import type { Project, ProjectSavePayload } from '@/shared/types';
import { useState } from 'react';

/**
 * 案件の作成・編集と作業明細の編集。管理者・ディレクターの両方の画面に置く。
 * TS を解約しても、今インポートしている項目をこの画面から登録できるようにするためのもの。
 */

function useProjectFormOptions() {
  const { data: clients = [] } = useMasters('clients');
  const { data: directors = [] } = useAccountDirectors();
  const createClient = useCreateMaster('clients');
  return { clients, directors, addClient: (name: string) => createClient.mutateAsync(name) };
}

export function NewProjectButton({ onCreated }: { onCreated: (project: Project) => void }) {
  const [open, setOpen] = useState(false);
  const options = useProjectFormOptions();
  const createProject = useCreateProject();

  return (
    <>
      <Button size="sm" onClick={() => setOpen(true)}>＋ 新規案件</Button>
      {open && (
        <Modal title="案件の新規作成" onClose={() => setOpen(false)}>
          <ProjectForm
            clients={options.clients}
            directors={options.directors}
            onAddClient={options.addClient}
            onSubmit={async payload => {
              const project = await createProject.mutateAsync(payload as ProjectSavePayload);
              setOpen(false);
              onCreated(project);
            }}
          />
        </Modal>
      )}
    </>
  );
}

function EditProjectModal({ projectId, onClose, onSaved }: { projectId: number; onClose: () => void; onSaved?: () => void }) {
  const options = useProjectFormOptions();
  const { data: initial, isLoading } = useProjectEditValues(projectId);
  const updateProject = useUpdateProject(projectId);

  return (
    <Modal title="案件の編集" onClose={onClose}>
      {isLoading || !initial ? (
        <p className="text-sm text-gray-500">読み込み中...</p>
      ) : (
        <ProjectForm
          initial={initial}
          clients={options.clients}
          directors={options.directors}
          onAddClient={options.addClient}
          onSubmit={async payload => {
            await updateProject.mutateAsync(payload);
            onClose();
            onSaved?.();
          }}
        />
      )}
    </Modal>
  );
}

export function EditProjectButton({ projectId, onSaved }: { projectId: number; onSaved?: () => void }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <Button size="sm" variant="secondary" onClick={() => setOpen(true)}>案件を編集</Button>
      {open && <EditProjectModal projectId={projectId} onClose={() => setOpen(false)} onSaved={onSaved} />}
    </>
  );
}

// 作業明細は詳細画面の「担当者別・月次稼働」に予定として出ているので常時は表示せず、編集するときだけモーダルで開く。
export function EditWorkItemsButton({ projectId, onChanged }: { projectId: number; onChanged?: () => void }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <Button size="sm" variant="secondary" onClick={() => setOpen(true)}>作業明細を編集</Button>
      {open && (
        <Modal title="作業明細（計画）の編集" size="4xl" onClose={() => setOpen(false)}>
          <WorkItemsModalBody projectId={projectId} onChanged={onChanged} />
        </Modal>
      )}
    </>
  );
}

function WorkItemsModalBody({ projectId, onChanged }: { projectId: number; onChanged?: () => void }) {
  const { data: items = [], isLoading } = useWorkItems(projectId);
  const { data: members = [] } = useUsers();
  const { data: positions = [] } = useMasters('positions');
  const createPosition = useCreateMaster('positions');
  const saveWorkItem = useSaveWorkItem(projectId);
  const deleteWorkItem = useDeleteWorkItem(projectId);

  if (isLoading) return <p className="text-sm text-gray-500">読み込み中...</p>;

  return (
    <WorkItemsEditor
      items={items}
      members={members}
      positions={positions}
      onAddPosition={name => createPosition.mutateAsync(name)}
      onSave={async (id, payload) => {
        await saveWorkItem.mutateAsync({ id, payload });
        onChanged?.();
      }}
      onDelete={async item => {
        await deleteWorkItem.mutateAsync(item.id);
        onChanged?.();
      }}
    />
  );
}
