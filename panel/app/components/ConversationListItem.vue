<script setup lang="ts">
import { computed } from 'vue'
import type { Conversation } from '~/types/api'
import { displayName, formatRelative, initials } from '~/utils/format'
import { messagePreview } from '~/utils/status'
import { stripWhatsappFormatting } from '~/utils/whatsapp'
import StatusBadge from '~/components/StatusBadge.vue'

const props = defineProps<{
  conversation: Conversation
  selected: boolean
  now: Date
}>()

defineEmits<{ select: [id: number] }>()

const needsHuman = computed(() => props.conversation.status === 'human' && props.conversation.awaiting_reply)
const preview = computed(() => {
  const last = props.conversation.last_message
  const text = stripWhatsappFormatting(messagePreview(last))

  const prefix = { customer: '', bot: 'Bot: ', agent: 'Atendente: ', system: 'Notificação: ' }[last?.author ?? 'customer']

  return `${prefix}${text}`
})
</script>

<template>
  <button
    type="button"
    class="flex w-full cursor-pointer gap-3 border-b border-line px-4 py-3 text-left transition-colors duration-150 hover:bg-canvas focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary"
    :class="selected ? 'bg-primary-soft hover:bg-primary-soft' : 'bg-surface'"
    :aria-current="selected ? 'true' : undefined"
    @click="$emit('select', conversation.id)"
  >
    <span
      class="flex size-10 shrink-0 items-center justify-center rounded-full bg-canvas text-sm font-semibold text-ink-muted"
      aria-hidden="true"
    >
      {{ initials(conversation.contact) }}
    </span>

    <span class="min-w-0 flex-1">
      <span class="flex items-baseline justify-between gap-2">
        <span class="truncate font-medium text-ink">{{ displayName(conversation.contact) }}</span>
        <time
          v-if="conversation.last_message_at"
          class="shrink-0 text-xs tabular-nums text-ink-muted"
          :datetime="conversation.last_message_at"
        >
          {{ formatRelative(conversation.last_message_at, now) }}
        </time>
      </span>

      <span class="mt-0.5 block truncate text-sm text-ink-muted">{{ preview }}</span>

      <span class="mt-1.5 flex items-center gap-2">
        <StatusBadge :status="conversation.status" />
        <span
          v-if="needsHuman"
          class="inline-flex items-center gap-1 text-xs font-semibold text-human"
          data-test="needs-human"
        >
          <span
            class="size-2 rounded-full bg-human"
            aria-hidden="true"
          />
          Aguardando resposta
        </span>
      </span>
    </span>
  </button>
</template>
