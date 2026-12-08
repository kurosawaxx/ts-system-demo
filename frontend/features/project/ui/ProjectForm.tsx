'use client';

import { apiErrorMessage } from '@/shared/lib/apiError';
import { Button } from '@/shared/ui/Button';
import { useModalClose } from '@/shared/ui/Modal';
import type { Probability, ProjectEditValues, ProjectSavePayload, WorkStatus } from '@/shared/types';
import { useState } from 'react';
import { probabilityLabel } from '../config/probability';

export interface Option {
  id: number;
  name: string;
}

interface ProjectFormProps {
  // 編集時は今の値。新規作成時は undefined。
  initial?: ProjectEditValues;
  clients: Option[];
  directors: Option[];
  // 取引先マスタに無い名前をフォームから追加する。追加したマスタを返す。
  onAddClient: (name: string) => Promise<Option>;
  onSubmit: (payload: Partial<ProjectSavePayload>) => Promise<void>;
}

const field = 'block text-sm font-medium text-gray-700 mb-1';
const input = 'w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#0090B9]';

const toNumberOrNull = (v: string) => (v === '' ? null : Number(v));

export function ProjectForm({ initial, clients, directors, onAddClient, onSubmit }: ProjectFormProps) {
  const modalClose = useModalClose();
  const [code, setCode] = useState(initial?.ts_project_code ?? '');
  const [name, setName] = useState(initial?.project_name ?? '');
  const [clientId, setClientId] = useState(initial?.client_id ? String(initial.client_id) : '');
  const [directorId, setDirectorId] = useState(initial?.account_director_id ? String(initial.account_director_id) : '');
  const [createdDate, setCreatedDate] = useState(initial?.ts_created_date ?? '');
  const [startDate, setStartDate] = useState(initial?.start_month ?? '');
  const [endDate, setEndDate] = useState(initial?.end_month ?? '');
  const [billingMonth, setBillingMonth] = useState(initial?.billing_month ?? '');
  const [amount, setAmount] = useState(initial?.amount != null ? String(Number(initial.amount)) : '');
  const [probability, setProbability] = useState<Probability>(initial?.probability ?? 'pending');
  const [workStatus, setWorkStatus] = useState<WorkStatus>(initial?.work_status ?? 'in_progress');
  const [notes, setNotes] = useState(initial?.notes ?? '');
  const [newClientName, setNewClientName] = useState<string | null>(null);
  const [error, setError] = useState('');
  const [isLoading, setIsLoading] = useState(false);

  // 社員に該当しない名前がアカウントディレクターに入っている案件は、選び直さない限りその名前を残す。
  const unmatchedDirector = initial?.account_director && !initial.account_director_id ? initial.account_director : null;

  const handleAddClient = async () => {
    if (!newClientName?.trim()) return;
    setError('');
    try {
      const created = await onAddClient(newClientName.trim());
      setClientId(String(created.id));
      setNewClientName(null);
    } catch (err) {
      setError(apiErrorMessage(err, '取引先の追加に失敗しました。'));
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (startDate && endDate && endDate < startDate) {
      setError('終了予定日は開始日以降にしてください。');
      return;
    }
    setError('');
    setIsLoading(true);
    try {
      const payload: Partial<ProjectSavePayload> = {
        ts_project_code: code.trim() || null,
        project_name: name.trim(),
        client_id: toNumberOrNull(clientId),
        ts_created_date: createdDate || null,
        start_month: startDate || null,
        end_month: endDate || null,
        billing_month: billingMonth || null,
        amount: Number(amount || 0),
        probability,
        work_status: workStatus,
        notes: notes || null,
      };
      // 変えていなければ送らない(社員に該当しない名前を消してしまわないように)。
      const nextDirectorId = toNumberOrNull(directorId);
      if (!initial || nextDirectorId !== initial.account_director_id) {
        payload.account_director_id = nextDirectorId;
      }
      await onSubmit(payload);
    } catch (err) {
      setError(apiErrorMessage(err));
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-4">
      {error && <div className="whitespace-pre-line rounded bg-red-50 p-3 text-sm text-red-600">{error}</div>}
      {/* overflow で入力欄のフォーカスリング(外側2px)が切れないよう、内側に余白を取り負マージンで位置を戻す */}
      <div className="-m-1 max-h-[65vh] space-y-4 overflow-y-auto p-1">
        <div className="grid grid-cols-2 gap-4">
          <div>
            <label className={field} htmlFor="pf-code">プロジェクトコード</label>
            <input id="pf-code" className={input} value={code} onChange={e => setCode(e.target.value)} maxLength={20} />
          </div>
          <div>
            <label className={field} htmlFor="pf-created">作成日</label>
            <input id="pf-created" type="date" className={input} value={createdDate} onChange={e => setCreatedDate(e.target.value)} />
          </div>
        </div>
        <div>
          <label className={field} htmlFor="pf-name">プロジェクト名</label>
          <input id="pf-name" className={input} value={name} onChange={e => setName(e.target.value)} required maxLength={255} />
        </div>
        <div>
          <label className={field} htmlFor="pf-client">発注元</label>
          {newClientName === null ? (
            <div className="flex gap-2">
              <select id="pf-client" className={input} value={clientId} onChange={e => setClientId(e.target.value)}>
                <option value="">（未設定）</option>
                {clients.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <Button type="button" variant="secondary" size="sm" className="shrink-0" onClick={() => setNewClientName('')}>
                新規追加
              </Button>
            </div>
          ) : (
            <div className="flex gap-2">
              <input
                id="pf-client"
                className={input}
                value={newClientName}
                onChange={e => setNewClientName(e.target.value)}
                placeholder="追加する取引先の名前"
                maxLength={255}
                autoFocus
              />
              <Button type="button" size="sm" className="shrink-0" onClick={handleAddClient} disabled={!newClientName.trim()}>
                追加
              </Button>
              <Button type="button" variant="secondary" size="sm" className="shrink-0" onClick={() => setNewClientName(null)}>
                やめる
              </Button>
            </div>
          )}
        </div>
        <div>
          <label className={field} htmlFor="pf-director">アカウントディレクター</label>
          <select id="pf-director" className={input} value={directorId} onChange={e => setDirectorId(e.target.value)}>
            <option value="">{unmatchedDirector ? `${unmatchedDirector}（社員に該当なし）` : '（未設定）'}</option>
            {directors.map(d => <option key={d.id} value={d.id}>{d.name}</option>)}
          </select>
        </div>
        <div className="grid grid-cols-2 gap-4">
          <div>
            <label className={field} htmlFor="pf-start">開始日</label>
            <input id="pf-start" type="date" className={input} value={startDate} onChange={e => setStartDate(e.target.value)} />
          </div>
          <div>
            <label className={field} htmlFor="pf-end">終了予定日</label>
            <input id="pf-end" type="date" className={input} value={endDate} onChange={e => setEndDate(e.target.value)} />
          </div>
          <div>
            <label className={field} htmlFor="pf-billing">請求月</label>
            <input id="pf-billing" type="month" className={input} value={billingMonth} onChange={e => setBillingMonth(e.target.value)} />
          </div>
          <div>
            <label className={field} htmlFor="pf-amount">売上予定額（円）</label>
            <input id="pf-amount" type="number" className={input} value={amount} onChange={e => setAmount(e.target.value)} min="0" />
          </div>
          <div>
            <label className={field} htmlFor="pf-probability">確度</label>
            <select id="pf-probability" className={input} value={probability} onChange={e => setProbability(e.target.value as Probability)}>
              {(['won', 'pending', 'lost'] as const).map(p => <option key={p} value={p}>{probabilityLabel[p]}</option>)}
            </select>
          </div>
          <div>
            <label className={field} htmlFor="pf-status">作業状況</label>
            <select id="pf-status" className={input} value={workStatus} onChange={e => setWorkStatus(e.target.value as WorkStatus)}>
              <option value="in_progress">進行中</option>
              <option value="completed">完了</option>
            </select>
          </div>
        </div>
        {initial && (
          <p className="text-xs text-gray-500">
            直接外注費(計画)は作業明細の計画額の合計から自動で計算します（現在 {Number(initial.direct_outsourcing_cost_plan ?? 0).toLocaleString()} 円）。
          </p>
        )}
        <div>
          <label className={field} htmlFor="pf-notes">備考</label>
          <textarea id="pf-notes" className={input} rows={3} value={notes} onChange={e => setNotes(e.target.value)} />
        </div>
      </div>
      <div className="flex justify-end gap-3 pt-2">
        <Button type="button" variant="secondary" onClick={modalClose}>キャンセル</Button>
        <Button type="submit" disabled={isLoading || newClientName !== null}>{isLoading ? '保存中...' : '保存'}</Button>
      </div>
    </form>
  );
}
