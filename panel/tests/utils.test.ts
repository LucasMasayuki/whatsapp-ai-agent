import { describe, expect, it } from 'vitest'
import type { Message } from '~/types/api'
import {
  dayLabel,
  displayName,
  formatPercent,
  formatPhone,
  formatRelative,
  initials,
  serviceWindowLeft,
} from '~/utils/format'
import { deliveryState, messagePreview } from '~/utils/status'
import { groupByDay } from '~/utils/messages'
import { whatsappSegments } from '~/utils/whatsapp'

const now = new Date('2026-12-06T20:00:00-03:00')

describe('format', () => {
  it('formats Brazilian mobile and landline numbers', () => {
    expect(formatPhone('5511999990000')).toBe('+55 11 99999-0000')
    expect(formatPhone('551133334444')).toBe('+55 11 3333-4444')
    expect(formatPhone('14155550100')).toBe('+14155550100')
  })

  it('falls back to the phone when there is no name', () => {
    expect(displayName({ name: '  ', wa_id: '5511999990000' })).toBe('+55 11 99999-0000')
    expect(displayName({ name: 'Maria', wa_id: '5511999990000' })).toBe('Maria')
  })

  it('builds initials from first and last name', () => {
    expect(initials({ name: 'maria da silva', wa_id: '1' })).toBe('MS')
    expect(initials({ name: 'João', wa_id: '1' })).toBe('J')
    expect(initials({ name: null, wa_id: '5511999990042' })).toBe('42')
  })

  it('shows compact relative times', () => {
    expect(formatRelative('2026-12-06T19:59:30-03:00', now)).toBe('agora')
    expect(formatRelative('2026-12-06T19:45:00-03:00', now)).toBe('15 min')
    expect(formatRelative('2026-12-06T09:05:00-03:00', now)).toBe('09:05')
    expect(formatRelative('2026-12-05T22:00:00-03:00', now)).toBe('ontem')
    expect(formatRelative('2026-11-28T22:00:00-03:00', now)).toBe('28/11')
  })

  it('labels days for the thread', () => {
    expect(dayLabel('2026-12-06T08:00:00-03:00', now)).toBe('Hoje')
    expect(dayLabel('2026-12-05T08:00:00-03:00', now)).toBe('Ontem')
    expect(dayLabel('2026-12-01T08:00:00-03:00', now)).toBe('1 de dezembro')
  })

  it('reports time left in the 24h window', () => {
    expect(serviceWindowLeft('2026-12-07T05:30:00-03:00', now)).toBe('9 h')
    expect(serviceWindowLeft('2026-12-06T20:20:00-03:00', now)).toBe('20 min')
    expect(serviceWindowLeft('2026-12-06T19:00:00-03:00', now)).toBeNull()
    expect(serviceWindowLeft(null, now)).toBeNull()
  })

  it('formats rates', () => {
    expect(formatPercent(0.834)).toBe('83%')
    expect(formatPercent(null)).toBe('—')
  })
})

describe('status', () => {
  it('maps delivery states with a text label for each', () => {
    expect(deliveryState('pending')).toMatchObject({ icon: 'clock', label: 'Enviando' })
    expect(deliveryState('accepted')).toMatchObject({ icon: 'check' })
    expect(deliveryState('delivered')).toMatchObject({ icon: 'check-check', tone: 'neutral' })
    expect(deliveryState('read')).toMatchObject({ icon: 'check-check', tone: 'info', label: 'Lida' })
    expect(deliveryState('failed')).toMatchObject({ icon: 'alert', tone: 'danger' })
    expect(deliveryState('received')).toBeNull()
  })

  it('previews media without text', () => {
    expect(messagePreview({ body: null, type: 'audio' })).toBe('Áudio')
    expect(messagePreview({ body: 'oi', type: 'text' })).toBe('oi')
    expect(messagePreview(null)).toBe('Sem mensagens')
  })
})

describe('groupByDay', () => {
  const message = (id: number, createdAt: string): Message => ({
    id, direction: 'inbound', type: 'text', body: 'x', status: 'received', error: null, author: 'customer', created_at: createdAt,
  })

  it('groups consecutive messages of the same day', () => {
    const groups = groupByDay([
      message(1, '2026-12-05T21:00:00-03:00'),
      message(2, '2026-12-05T21:05:00-03:00'),
      message(3, '2026-12-06T10:00:00-03:00'),
    ], now)

    expect(groups.map(g => g.label)).toEqual(['Ontem', 'Hoje'])
    expect(groups[0]!.messages.map(m => m.id)).toEqual([1, 2])
  })
})

describe('whatsappSegments', () => {
  it('splits *bold* parts and keeps the rest as text', () => {
    expect(whatsappSegments('Taxa de *R$ 8,00* e *40 min*.')).toEqual([
      { text: 'Taxa de ', bold: false },
      { text: 'R$ 8,00', bold: true },
      { text: ' e ', bold: false },
      { text: '40 min', bold: true },
      { text: '.', bold: false },
    ])
  })

  it('leaves unmatched or multi-line asterisks alone', () => {
    expect(whatsappSegments('2 * 3 = 6')).toEqual([{ text: '2 * 3 = 6', bold: false }])
    expect(whatsappSegments('*a\nb*')).toEqual([{ text: '*a\nb*', bold: false }])
  })
})
