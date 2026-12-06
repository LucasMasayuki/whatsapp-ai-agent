const MINUTE = 60_000
const HOUR = 60 * MINUTE

/**
 * "5511999990000" -> "+55 11 99999-0000". Other formats are returned with a "+" prefix.
 */
export function formatPhone(waId: string): string {
  const br = waId.match(/^55(\d{2})(\d{4,5})(\d{4})$/)

  return br ? `+55 ${br[1]} ${br[2]}-${br[3]}` : `+${waId}`
}

export function displayName(contact: { name: string | null, wa_id: string }): string {
  return contact.name?.trim() || formatPhone(contact.wa_id)
}

export function initials(contact: { name: string | null, wa_id: string }): string {
  const words = contact.name?.trim().split(/\s+/).filter(Boolean) ?? []

  if (words.length === 0) {
    return contact.wa_id.slice(-2)
  }

  return (words[0]![0]! + (words.length > 1 ? words.at(-1)![0]! : '')).toUpperCase()
}

export function formatTime(iso: string): string {
  return new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
}

function isSameDay(a: Date, b: Date): boolean {
  return a.toDateString() === b.toDateString()
}

function isYesterday(date: Date, now: Date): boolean {
  const yesterday = new Date(now)
  yesterday.setDate(now.getDate() - 1)

  return isSameDay(date, yesterday)
}

/**
 * Compact timestamp for the conversation list.
 */
export function formatRelative(iso: string, now: Date = new Date()): string {
  const date = new Date(iso)
  const diff = now.getTime() - date.getTime()

  if (diff < MINUTE) return 'agora'
  if (diff < HOUR) return `${Math.floor(diff / MINUTE)} min`
  if (isSameDay(date, now)) return formatTime(iso)
  if (isYesterday(date, now)) return 'ontem'

  return date.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })
}

/**
 * Day separator in the chat thread.
 */
export function dayLabel(iso: string, now: Date = new Date()): string {
  const date = new Date(iso)

  if (isSameDay(date, now)) return 'Hoje'
  if (isYesterday(date, now)) return 'Ontem'

  return date.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long' })
}

/**
 * Time left to answer freely before WhatsApp requires a template.
 */
export function serviceWindowLeft(endsAt: string | null, now: Date = new Date()): string | null {
  if (!endsAt) return null

  const left = new Date(endsAt).getTime() - now.getTime()

  if (left <= 0) return null
  if (left < HOUR) return `${Math.max(1, Math.floor(left / MINUTE))} min`

  return `${Math.floor(left / HOUR)} h`
}

export function formatPercent(rate: number | null): string {
  return rate === null ? '—' : `${Math.round(rate * 100)}%`
}
