import type { Message } from '~/types/api'
import { dayLabel } from '~/utils/format'

export interface DayGroup {
  label: string
  messages: Message[]
}

/**
 * Splits an oldest-first message list into "Hoje", "Ontem", "3 de dezembro"...
 */
export function groupByDay(messages: Message[], now: Date = new Date()): DayGroup[] {
  const groups: DayGroup[] = []

  for (const message of messages) {
    const label = dayLabel(message.created_at, now)
    const last = groups.at(-1)

    if (last?.label === label) {
      last.messages.push(message)
    } else {
      groups.push({ label, messages: [message] })
    }
  }

  return groups
}
