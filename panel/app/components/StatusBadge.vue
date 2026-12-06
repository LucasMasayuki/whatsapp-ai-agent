<script setup lang="ts">
import { computed } from 'vue'
import { Bot, Headset, CircleX } from 'lucide-vue-next'
import type { ConversationStatus } from '~/types/api'
import { conversationStatus } from '~/utils/status'

const props = defineProps<{ status: ConversationStatus }>()

const meta = computed(() => conversationStatus[props.status])
const icon = computed(() => ({ bot: Bot, human: Headset, closed: CircleX })[props.status])
const classes = computed(() => ({
  bot: 'bg-bot-soft text-bot',
  human: 'bg-human-soft text-human',
  closed: 'bg-canvas text-ink-muted',
})[props.status])
</script>

<template>
  <span
    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
    :class="classes"
  >
    <component
      :is="icon"
      class="size-3.5"
      aria-hidden="true"
    />
    {{ meta.label }}
  </span>
</template>
