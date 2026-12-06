export type ConversationStatus = 'bot' | 'human' | 'closed'

export type MessageStatus = 'received' | 'pending' | 'accepted' | 'sent' | 'delivered' | 'read' | 'failed'

export type MessageAuthor = 'customer' | 'bot' | 'agent' | 'system'

export interface Message {
  id: number
  direction: 'inbound' | 'outbound'
  type: string
  body: string | null
  status: MessageStatus
  error: string | null
  author: MessageAuthor
  template: { name: string | null, category: string | null, buttons: string[] } | null
  created_at: string
}

export interface Conversation {
  id: number
  status: ConversationStatus
  handoff_reason: string | null
  contact: { name: string | null, wa_id: string, opted_out?: boolean }
  last_message: {
    body: string | null
    type: string
    direction: 'inbound' | 'outbound'
    author: MessageAuthor
    created_at: string
  } | null
  awaiting_reply: boolean
  within_service_window: boolean
  service_window_ends_at: string | null
  last_message_at: string | null
  messages?: Message[]
}

export interface Metrics {
  period_hours: number
  active_conversations: number
  waiting_for_human: number
  resolved_by_bot_rate: number | null
  messages_received: number
  messages_sent: number
  failed_messages: number
}

export type ConversationFilter = 'all' | ConversationStatus
