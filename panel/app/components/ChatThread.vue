<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import type { Message } from '~/types/api'
import { groupByDay } from '~/utils/messages'
import MessageBubble from '~/components/MessageBubble.vue'

const props = defineProps<{ messages: Message[], now: Date }>()

const scroller = ref<HTMLElement | null>(null)
const groups = computed(() => groupByDay(props.messages, props.now))

// Follow new messages only if the agent is already at the bottom,
// so reading older messages isn't interrupted by polling.
watch(() => props.messages.at(-1)?.id, async (current, previous) => {
  const el = scroller.value
  if (!el) return

  const nearBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 120
  if (previous !== undefined && !nearBottom) return

  await nextTick()
  el.scrollTop = el.scrollHeight
}, { flush: 'post', immediate: true })
</script>

<template>
  <div
    ref="scroller"
    class="min-h-0 flex-1 overflow-y-auto bg-canvas px-5 py-4"
    role="log"
    aria-live="polite"
    aria-label="Mensagens da conversa"
  >
    <section
      v-for="group in groups"
      :key="group.label"
      class="space-y-2"
    >
      <h3 class="sticky top-0 z-10 py-2 text-center">
        <span class="rounded-full bg-surface px-3 py-1 text-xs font-medium text-ink-muted shadow-sm">
          {{ group.label }}
        </span>
      </h3>
      <MessageBubble
        v-for="message in group.messages"
        :key="message.id"
        :message="message"
      />
    </section>
  </div>
</template>
