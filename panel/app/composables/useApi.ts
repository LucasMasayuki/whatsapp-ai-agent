import type { Conversation, ConversationFilter, Message, Metrics } from '~/types/api'

/**
 * Typed client for the Laravel panel API. A 401 logs out and goes to /login.
 */
export function useApi() {
  const { apiBase } = useRuntimeConfig().public
  const { token, logout } = useAuth()

  const request = $fetch.create({
    baseURL: apiBase,
    headers: { Accept: 'application/json' },
    onRequest({ options }) {
      options.headers.set('Authorization', `Bearer ${token.value ?? ''}`)
    },
    async onResponseError({ response }) {
      if (response.status === 401) {
        logout()
        await navigateTo('/login')
      }
    },
  })

  return {
    metrics: () => request<Metrics>('/admin/metrics'),

    conversations: (filter: ConversationFilter, search: string) =>
      request<{ data: Conversation[] }>('/admin/conversations', {
        query: {
          status: filter === 'all' ? undefined : filter,
          search: search.trim() || undefined,
        },
      }).then(r => r.data),

    conversation: (id: number) =>
      request<{ data: Conversation }>(`/admin/conversations/${id}`).then(r => r.data),

    takeOver: (id: number) => request(`/admin/conversations/${id}/take-over`, { method: 'POST' }),
    handBack: (id: number) => request(`/admin/conversations/${id}/hand-back`, { method: 'POST' }),
    close: (id: number) => request(`/admin/conversations/${id}/close`, { method: 'POST' }),

    sendMessage: (id: number, body: string) =>
      request<{ data: Message }>(`/admin/conversations/${id}/messages`, { method: 'POST', body: { body } })
        .then(r => r.data),
  }
}

/**
 * Laravel error message from a failed $fetch call, if any.
 */
export function apiErrorMessage(error: unknown, fallback: string): string {
  const data = (error as { data?: { message?: string } })?.data

  return data?.message ?? fallback
}
