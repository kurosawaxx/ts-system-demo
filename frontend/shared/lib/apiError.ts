type ApiErrorBody = { message?: string; errors?: Record<string, string[]> };

/**
 * API エラーから画面に出す文言を取り出す。
 * Laravel のバリデーションエラー(422)は message に「(and 1 more error)」が付くため、項目ごとの文言を並べて返す。
 */
export function apiErrorMessage(err: unknown, fallback = '保存に失敗しました。'): string {
  const body = (err as { response?: { data?: ApiErrorBody } })?.response?.data;
  const fieldMessages = body?.errors ? Object.values(body.errors).flat() : [];
  if (fieldMessages.length > 0) return fieldMessages.join('\n');
  return body?.message ?? fallback;
}
