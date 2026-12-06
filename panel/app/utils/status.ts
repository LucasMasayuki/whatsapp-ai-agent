import type { ConversationStatus, MessageStatus } from '~/types/api'

export type Tone = 'bot' | 'human' | 'neutral' | 'danger' | 'info'

export const conversationStatus: Record<ConversationStatus, { label: string, tone: Tone }> = {
  bot: { label: 'Bot atendendo', tone: 'bot' },
  human: { label: 'Com atendente', tone: 'human' },
  closed: { label: 'Encerrada', tone: 'neutral' },
}

export type DeliveryIcon = 'clock' | 'check' | 'check-check' | 'alert'

/**
 * Delivery ticks for outbound messages. Each state has a text label too,
 * so meaning never depends on color alone.
 */
export function deliveryState(status: MessageStatus): { label: string, icon: DeliveryIcon, tone: Tone } | null {
  switch (status) {
    case 'pending':
      return { label: 'Enviando', icon: 'clock', tone: 'neutral' }
    case 'accepted':
    case 'sent':
      return { label: 'Enviada', icon: 'check', tone: 'neutral' }
    case 'delivered':
      return { label: 'Entregue', icon: 'check-check', tone: 'neutral' }
    case 'read':
      return { label: 'Lida', icon: 'check-check', tone: 'info' }
    case 'failed':
      return { label: 'Falhou', icon: 'alert', tone: 'danger' }
    default:
      return null
  }
}

export function messagePreview(message: { body: string | null, type: string } | null): string {
  if (!message) return 'Sem mensagens'
  if (message.body) return message.body

  const labels: Record<string, string> = {
    audio: 'Áudio',
    image: 'Imagem',
    video: 'Vídeo',
    document: 'Documento',
    sticker: 'Figurinha',
    location: 'Localização',
  }

  return labels[message.type] ?? 'Mensagem'
}
