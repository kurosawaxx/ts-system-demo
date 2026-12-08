import apiClient from '@/shared/api/client';
import type { ClientMaster, PositionMaster } from '@/shared/types';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

// 取引先・ポジションのマスタ。参照と追加は管理者・ディレクター、名称の修正と削除は管理者のみ(API 側で判定)。
export type MasterKind = 'clients' | 'positions';

type MasterOf<K extends MasterKind> = K extends 'clients' ? ClientMaster : PositionMaster;

const mastersKey = (kind: MasterKind) => ['admin', kind] as const;

export function useMasters<K extends MasterKind>(kind: K) {
  return useQuery<MasterOf<K>[]>({
    queryKey: mastersKey(kind),
    queryFn: async () => {
      const { data } = await apiClient.get<MasterOf<K>[]>(`/admin/${kind}`);
      return data;
    },
  });
}

export function useCreateMaster<K extends MasterKind>(kind: K) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (name: string) => {
      const { data } = await apiClient.post<MasterOf<K>>(`/admin/${kind}`, { name });
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: mastersKey(kind) }),
  });
}

// 名称を変えると案件一覧・明細の表示名も変わるので、案件系のキャッシュも捨てる。
export function useRenameMaster(kind: MasterKind) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, name }: { id: number; name: string }) => apiClient.put(`/admin/${kind}/${id}`, { name }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: mastersKey(kind) });
      qc.invalidateQueries({ queryKey: ['admin', 'projects'] });
    },
  });
}

export function useDeleteMaster(kind: MasterKind) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiClient.delete(`/admin/${kind}/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: mastersKey(kind) }),
  });
}
