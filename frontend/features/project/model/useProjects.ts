import apiClient from '@/shared/api/client';
import type {
  ImportResult,
  Project,
  ProjectEditValues,
  ProjectSavePayload,
  ProjectWorkItem,
  User,
  WorkItemSavePayload,
} from '@/shared/types';

export interface ProjectUsersHoursMonth {
  actual_hours: number;
  actual_cost: number;
  planned_days: number;
  planned_cost: number;
}

export interface ProjectUsersHours {
  months: string[];
  users: Array<{
    id: number;
    name: string;
    // 無効化されたメンバーも過去の実績として行が残るため、「（無効）」表示用のフラグを受け取る。
    is_active?: boolean;
    // 工数入力時/インポート時に固定された人日単価。案件途中の単価改定で min !== max になる。
    day_cost_min?: number | null;
    day_cost_max?: number | null;
    monthly: Record<string, ProjectUsersHoursMonth>;
    total_actual_hours: number;
    total_actual_cost: number;
    total_planned_days: number;
    total_planned_cost: number;
  }>;
  total_actual_cost: number;
  total_planned_cost: number;
}
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

const ADMIN_PROJECTS_KEY = ['admin', 'projects'] as const;
const USER_PROJECTS_KEY = ['projects'] as const;

export interface AdminProjectListFilters {
  work_status?: string;
  probability?: string;
  account_director_ids?: number[];
  billing_month_from?: string;
  billing_month_to?: string;
}

export function useAdminProjects(filters?: AdminProjectListFilters) {
  return useQuery<Project[]>({
    queryKey: [...ADMIN_PROJECTS_KEY, filters],
    queryFn: async () => {
      const { data } = await apiClient.get<Project[]>('/admin/projects', { params: filters });
      return data;
    },
  });
}

export function useAdminProject(id: number) {
  return useQuery<Project>({
    queryKey: [...ADMIN_PROJECTS_KEY, id],
    queryFn: async () => {
      const { data } = await apiClient.get<Project>(`/admin/projects/${id}`);
      return data;
    },
  });
}

export interface MyProjectListFilters {
  billing_month_from?: string;
  billing_month_to?: string;
}

export function useMyProjects(filters?: MyProjectListFilters) {
  return useQuery<Project[]>({
    queryKey: [...USER_PROJECTS_KEY, filters],
    queryFn: async () => {
      const { data } = await apiClient.get<Project[]>('/projects', { params: filters });
      return data;
    },
  });
}

// 作成・編集フォーム用の今の値。粗利を含む詳細(show)は管理者のみなので、編集用の口を分けている。
export function useProjectEditValues(id: number | null) {
  return useQuery<ProjectEditValues>({
    queryKey: [...ADMIN_PROJECTS_KEY, id, 'edit'],
    queryFn: async () => {
      const { data } = await apiClient.get<ProjectEditValues>(`/admin/projects/${id}/edit`);
      return data;
    },
    enabled: id !== null,
  });
}

export function useCreateProject() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (payload: ProjectSavePayload) => {
      const { data } = await apiClient.post<Project>('/admin/projects', payload);
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ADMIN_PROJECTS_KEY }),
  });
}

export function useUpdateProject(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (payload: Partial<ProjectSavePayload>) => {
      const { data } = await apiClient.put<Project>(`/admin/projects/${id}`, payload);
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ADMIN_PROJECTS_KEY }),
  });
}

const workItemsKey = (projectId: number) => [...ADMIN_PROJECTS_KEY, projectId, 'work-items'] as const;

export function useWorkItems(projectId: number) {
  return useQuery<ProjectWorkItem[]>({
    queryKey: workItemsKey(projectId),
    queryFn: async () => {
      const { data } = await apiClient.get<ProjectWorkItem[]>(`/admin/projects/${projectId}/work-items`);
      return data;
    },
  });
}

// 明細を変えると直接外注費(計画)と案件メンバーも変わるので、案件系のキャッシュをまとめて捨てる。
export function useSaveWorkItem(projectId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number | null; payload: WorkItemSavePayload }) => {
      const url = `/admin/projects/${projectId}/work-items`;
      const { data } = id === null
        ? await apiClient.post<ProjectWorkItem>(url, payload)
        : await apiClient.put<ProjectWorkItem>(`${url}/${id}`, payload);
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ADMIN_PROJECTS_KEY }),
  });
}

export function useDeleteWorkItem(projectId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiClient.delete(`/admin/projects/${projectId}/work-items/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ADMIN_PROJECTS_KEY }),
  });
}

export function useDeleteProject() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiClient.delete(`/admin/projects/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ADMIN_PROJECTS_KEY }),
  });
}

export function useProjectUsersHours(projectId: number) {
  return useQuery<ProjectUsersHours>({
    queryKey: [...ADMIN_PROJECTS_KEY, projectId, 'users-hours'],
    queryFn: async () => {
      const { data } = await apiClient.get<ProjectUsersHours>(`/admin/projects/${projectId}/users-hours`);
      return data;
    },
  });
}

export function useSyncProjectUsers(projectId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (userIds: number[]) =>
      apiClient.put<User[]>(`/admin/projects/${projectId}/users`, { user_ids: userIds }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ADMIN_PROJECTS_KEY }),
  });
}

export function useImportExcel() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (file: File): Promise<ImportResult> => {
      const form = new FormData();
      form.append('file', file);
      const { data } = await apiClient.post<ImportResult>('/admin/projects/import-csv', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ADMIN_PROJECTS_KEY }),
  });
}
