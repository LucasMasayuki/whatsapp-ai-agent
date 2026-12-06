<script setup lang="ts">
import { computed } from 'vue'
import { Check, CheckCheck, Clock, CircleAlert } from 'lucide-vue-next'
import type { Message } from '~/types/api'
import { formatTime } from '~/utils/format'
import { deliveryState, messagePreview } from '~/utils/status'
import { whatsappSegments } from '~/utils/whatsapp'

const props = defineProps<{ message: Message }>()

const outbound = computed(() => props.message.direction === 'outbound')
const delivery = computed(() => (outbound.value ? deliveryState(props.message.status) : null))
const deliveryIcon = computed(() => delivery.value && ({
  'clock': Clock,
  'check': Check,
  'check-check': CheckCheck,
  'alert': CircleAlert,
})[delivery.value.icon])

const author = computed(() => ({
  customer: null,
  bot: 'Bot',
  agent: 'Atendente',
  system: props.message.template?.category === 'marketing' ? 'Notificação · marketing' : 'Notificação automática',
})[props.message.author])
const authorClass = computed(() => ({ customer: '', bot: 'text-bot', agent: 'text-primary', system: 'text-ink-muted' })[props.message.author])
const bubbleClass = computed(() => ({
  customer: 'bg-surface border border-line rounded-tl-sm',
  bot: 'bg-bot-soft rounded-tr-sm',
  agent: 'bg-primary-soft rounded-tr-sm',
  system: 'bg-surface border border-dashed border-ink-muted/40 rounded-tr-sm',
})[props.message.author])
const segments = computed(() => whatsappSegments(props.message.body || `[${messagePreview(props.message)}]`))
</script>

<template>
  <div
    class="flex"
    :class="outbound ? 'justify-end' : 'justify-start'"
  >
    <div
      class="max-w-[75%] rounded-xl px-3 py-2 shadow-sm"
      :class="bubbleClass"
    >
      <p
        v-if="author"
        class="mb-0.5 text-xs font-semibold"
        :class="authorClass"
        data-test="author"
      >
        {{ author }}
      </p>

      <p class="text-sm leading-relaxed break-words whitespace-pre-wrap text-ink"><template
        v-for="(segment, i) in segments"
        :key="i"
      ><strong
        v-if="segment.bold"
        class="font-semibold"
      >{{ segment.text }}</strong><template v-else>{{ segment.text }}</template></template></p>

      <ul
        v-if="message.template?.buttons.length"
        class="mt-2 flex flex-wrap gap-1.5"
        aria-label="Botões da mensagem"
        data-test="template-buttons"
      >
        <li
          v-for="label in message.template.buttons"
          :key="label"
          class="rounded-full border border-line bg-canvas px-2.5 py-0.5 text-xs text-ink-muted"
        >
          {{ label }}
        </li>
      </ul>

      <p class="mt-1 flex items-center justify-end gap-1 text-[11px] text-ink-muted">
        <time
          class="tabular-nums"
          :datetime="message.created_at"
        >{{ formatTime(message.created_at) }}</time>
        <span
          v-if="delivery"
          class="inline-flex items-center gap-0.5"
          :class="{ 'text-info': delivery.tone === 'info', 'text-danger font-medium': delivery.tone === 'danger' }"
          data-test="delivery"
        >
          <component
            :is="deliveryIcon"
            class="size-3.5"
            aria-hidden="true"
          />
          <span :class="delivery.tone === 'danger' ? '' : 'sr-only'">{{ delivery.label }}</span>
        </span>
      </p>

      <p
        v-if="message.status === 'failed' && message.error"
        class="mt-1 text-xs text-danger"
        role="note"
        data-test="error"
      >
        {{ message.error }}
      </p>
    </div>
  </div>
</template>
