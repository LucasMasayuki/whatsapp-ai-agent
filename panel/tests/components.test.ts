import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import type { Conversation, Message } from '~/types/api'
import MessageBubble from '~/components/MessageBubble.vue'
import MessageComposer from '~/components/MessageComposer.vue'
import ConversationListItem from '~/components/ConversationListItem.vue'
import ChatHeader from '~/components/ChatHeader.vue'
import MetricsBar from '~/components/MetricsBar.vue'

const now = new Date('2026-12-06T20:00:00-03:00')

function message(overrides: Partial<Message> = {}): Message {
  return {
    id: 1,
    direction: 'outbound',
    type: 'text',
    body: 'Olá!',
    status: 'delivered',
    error: null,
    author: 'bot',
    template: null,
    created_at: '2026-12-06T19:58:00-03:00',
    ...overrides,
  }
}

function conversation(overrides: Partial<Conversation> = {}): Conversation {
  return {
    id: 7,
    status: 'bot',
    handoff_reason: null,
    contact: { name: 'Maria Souza', wa_id: '5511999990000' },
    last_message: { body: 'tem margherita?', type: 'text', direction: 'inbound', author: 'customer', created_at: '2026-12-06T19:50:00-03:00' },
    awaiting_reply: true,
    within_service_window: true,
    service_window_ends_at: '2026-12-07T19:50:00-03:00',
    last_message_at: '2026-12-06T19:50:00-03:00',
    ...overrides,
  }
}

describe('MessageBubble', () => {
  it('labels bot and agent messages and shows delivery state', () => {
    const bot = mount(MessageBubble, { props: { message: message() } })
    expect(bot.get('[data-test=author]').text()).toBe('Bot')
    expect(bot.get('[data-test=delivery]').text()).toContain('Entregue')

    const agent = mount(MessageBubble, { props: { message: message({ author: 'agent' }) } })
    expect(agent.get('[data-test=author]').text()).toBe('Atendente')
  })

  it('shows no author nor ticks for customer messages', () => {
    const wrapper = mount(MessageBubble, {
      props: { message: message({ direction: 'inbound', author: 'customer', status: 'received' }) },
    })

    expect(wrapper.find('[data-test=author]').exists()).toBe(false)
    expect(wrapper.find('[data-test=delivery]').exists()).toBe(false)
  })

  it('shows the failure reason', () => {
    const wrapper = mount(MessageBubble, {
      props: { message: message({ status: 'failed', error: 'Re-engagement message' }) },
    })

    expect(wrapper.get('[data-test=delivery]').text()).toContain('Falhou')
    expect(wrapper.get('[data-test=error]').text()).toBe('Re-engagement message')
  })

  it('shows template notifications with their buttons', () => {
    const wrapper = mount(MessageBubble, {
      props: {
        message: message({
          author: 'system',
          type: 'template',
          template: { name: 'avaliacao_pedido', category: 'marketing', buttons: ['😀 Ótimo', '😞 Ruim'] },
        }),
      },
    })

    expect(wrapper.get('[data-test=author]').text()).toBe('Notificação · marketing')
    expect(wrapper.findAll('[data-test=template-buttons] li').map(li => li.text())).toEqual(['😀 Ótimo', '😞 Ruim'])
  })

  it('renders WhatsApp *bold* as strong text', () => {
    const wrapper = mount(MessageBubble, { props: { message: message({ body: 'Taxa de *R$ 8,00*' }) } })

    expect(wrapper.get('strong').text()).toBe('R$ 8,00')
    expect(wrapper.text()).not.toContain('*')
  })

  it('renders customer text as text, never as HTML', () => {
    const wrapper = mount(MessageBubble, {
      props: { message: message({ body: '<img src=x onerror=alert(1)>', direction: 'inbound', author: 'customer' }) },
    })

    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.text()).toContain('<img src=x onerror=alert(1)>')
  })
})

describe('MessageComposer', () => {
  it('sends the trimmed text on Enter and clears the field', async () => {
    const wrapper = mount(MessageComposer, {
      props: { conversation: conversation({ status: 'human' }), sending: false, error: null, now },
    })

    await wrapper.get('textarea').setValue('  Oi, aqui é a Ana  ')
    await wrapper.get('textarea').trigger('keydown', { key: 'Enter' })

    expect(wrapper.emitted('send')).toEqual([['Oi, aqui é a Ana']])
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')
  })

  it('does not send on Shift+Enter or when empty', async () => {
    const wrapper = mount(MessageComposer, {
      props: { conversation: conversation({ status: 'human' }), sending: false, error: null, now },
    })

    await wrapper.get('textarea').setValue('linha 1')
    await wrapper.get('textarea').trigger('keydown', { key: 'Enter', shiftKey: true })
    await wrapper.get('textarea').setValue('   ')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('send')).toBeUndefined()
  })

  it('warns that sending takes over a bot conversation and shows the window left', () => {
    const wrapper = mount(MessageComposer, {
      props: { conversation: conversation(), sending: false, error: null, now },
    })

    const hint = wrapper.get('[data-test=hint]').text()
    expect(hint).toContain('assume a conversa')
    expect(hint).toContain('23 h restantes')
  })

  it('blocks free-form messages outside the 24h window', () => {
    const wrapper = mount(MessageComposer, {
      props: { conversation: conversation({ within_service_window: false }), sending: false, error: null, now },
    })

    expect(wrapper.get('[data-test=blocked]').text()).toContain('templates aprovados')
    expect(wrapper.find('textarea').exists()).toBe(false)
  })
})

describe('ConversationListItem', () => {
  it('flags conversations waiting for a human', () => {
    const waiting = mount(ConversationListItem, {
      props: { conversation: conversation({ status: 'human' }), selected: false, now },
    })
    expect(waiting.find('[data-test=needs-human]').exists()).toBe(true)
    expect(waiting.text()).toContain('Maria Souza')
    expect(waiting.text()).toContain('10 min')

    const withBot = mount(ConversationListItem, {
      props: { conversation: conversation(), selected: false, now },
    })
    expect(withBot.find('[data-test=needs-human]').exists()).toBe(false)
  })

  it('prefixes the preview with who sent the last message', () => {
    const wrapper = mount(ConversationListItem, {
      props: {
        conversation: conversation({ last_message: { body: 'Imagina!', type: 'text', direction: 'outbound', author: 'bot', created_at: '2026-12-06T19:50:00-03:00' } }),
        selected: false,
        now,
      },
    })

    expect(wrapper.text()).toContain('Bot: Imagina!')
  })

  it('shows notification previews without WhatsApp formatting marks', () => {
    const wrapper = mount(ConversationListItem, {
      props: {
        conversation: conversation({ last_message: { body: 'Seu pedido *FD-1042* saiu', type: 'template', direction: 'outbound', author: 'system', created_at: '2026-12-06T19:50:00-03:00' } }),
        selected: false,
        now,
      },
    })

    expect(wrapper.text()).toContain('Notificação: Seu pedido FD-1042 saiu')
  })

  it('emits select with the conversation id', async () => {
    const wrapper = mount(ConversationListItem, { props: { conversation: conversation(), selected: true, now } })

    await wrapper.get('button').trigger('click')

    expect(wrapper.emitted('select')).toEqual([[7]])
    expect(wrapper.get('button').attributes('aria-current')).toBe('true')
  })
})

describe('ChatHeader', () => {
  it('offers take over while the bot is answering', async () => {
    const wrapper = mount(ChatHeader, { props: { conversation: conversation(), busy: null } })

    expect(wrapper.find('[data-test=hand-back]').exists()).toBe(false)
    await wrapper.get('[data-test=take-over]').trigger('click')
    expect(wrapper.emitted('take-over')).toHaveLength(1)
  })

  it('offers hand back and shows the reason when a human has it', () => {
    const wrapper = mount(ChatHeader, {
      props: { conversation: conversation({ status: 'human', handoff_reason: 'pizza chegou fria' }), busy: null },
    })

    expect(wrapper.find('[data-test=take-over]').exists()).toBe(false)
    expect(wrapper.get('[data-test=handoff-reason]').text()).toBe('pizza chegou fria')
  })

  it('tells when the customer opted out of notifications', () => {
    const wrapper = mount(ChatHeader, {
      props: { conversation: conversation({ contact: { name: 'Maria', wa_id: '5511999990000', opted_out: true } }), busy: null },
    })

    expect(wrapper.get('[data-test=opted-out]').text()).toBe('Não recebe notificações')
  })

  it('disables actions while one is running and hides them when closed', () => {
    const busy = mount(ChatHeader, { props: { conversation: conversation(), busy: 'take-over' } })
    expect(busy.get('[data-test=close]').attributes('disabled')).toBeDefined()

    const closed = mount(ChatHeader, { props: { conversation: conversation({ status: 'closed' }), busy: null } })
    expect(closed.find('[data-test=close]').exists()).toBe(false)
  })
})

describe('MetricsBar', () => {
  it('shows placeholders while loading and values after', async () => {
    const wrapper = mount(MetricsBar, { props: { metrics: null } })
    expect(wrapper.text()).toContain('—')

    await wrapper.setProps({
      metrics: {
        period_hours: 24,
        active_conversations: 12,
        waiting_for_human: 2,
        resolved_by_bot_rate: 0.75,
        messages_received: 40,
        messages_sent: 38,
        failed_messages: 0,
      },
    })

    expect(wrapper.text()).toContain('75%')
    expect(wrapper.text()).toContain('40 / 38')
  })
})
