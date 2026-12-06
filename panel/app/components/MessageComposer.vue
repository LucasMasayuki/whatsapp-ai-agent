<script setup lang="ts">
import { computed, ref } from 'vue'
import { SendHorizontal, LoaderCircle, TriangleAlert } from 'lucide-vue-next'
import type { Conversation } from '~/types/api'
import { serviceWindowLeft } from '~/utils/format'

const props = defineProps<{
  conversation: Conversation
  sending: boolean
  error: string | null
  now: Date
}>()

const emit = defineEmits<{ send: [body: string] }>()

const body = ref('')

const blockedReason = computed(() => {
  if (props.conversation.status === 'closed') return 'Conversa encerrada.'
  if (!props.conversation.within_service_window) {
    return 'Mais de 24h desde a última mensagem do cliente: o WhatsApp só permite templates aprovados.'
  }

  return null
})

const windowLeft = computed(() => serviceWindowLeft(props.conversation.service_window_ends_at, props.now))
const canSend = computed(() => !blockedReason.value && !props.sending && body.value.trim() !== '')

function submit() {
  if (!canSend.value) return
  emit('send', body.value.trim())
  body.value = ''
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    submit()
  }
}
</script>

<template>
  <div class="border-t border-line bg-surface px-5 py-3">
    <p
      v-if="blockedReason"
      class="flex items-start gap-2 rounded-md bg-human-soft px-3 py-2 text-sm text-human"
      data-test="blocked"
    >
      <TriangleAlert
        class="mt-0.5 size-4 shrink-0"
        aria-hidden="true"
      />
      {{ blockedReason }}
    </p>

    <form
      v-else
      class="flex items-end gap-2"
      @submit.prevent="submit"
    >
      <label class="flex-1">
        <span class="sr-only">Mensagem para o cliente</span>
        <textarea
          v-model="body"
          rows="2"
          maxlength="4096"
          placeholder="Escreva uma mensagem…"
          class="block w-full resize-none rounded-md border border-line px-3 py-2 text-sm placeholder:text-ink-muted focus:border-primary focus:outline-2 focus:outline-primary/30"
          @keydown="onKeydown"
        />
      </label>
      <button
        type="submit"
        class="inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-md bg-primary text-white transition-colors duration-150 hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="!canSend"
        aria-label="Enviar mensagem"
      >
        <LoaderCircle
          v-if="sending"
          class="size-5 animate-spin"
          aria-hidden="true"
        />
        <SendHorizontal
          v-else
          class="size-5"
          aria-hidden="true"
        />
      </button>
    </form>

    <p
      v-if="error"
      class="mt-2 text-sm text-danger"
      role="alert"
      data-test="error"
    >
      {{ error }}
    </p>

    <p
      v-else-if="!blockedReason"
      class="mt-2 text-xs text-ink-muted"
      data-test="hint"
    >
      <template v-if="conversation.status === 'bot'">
        Enviar uma mensagem assume a conversa e pausa o bot.
      </template>
      <template v-else>
        Enter envia · Shift+Enter quebra linha
      </template>
      <template v-if="windowLeft">
        · Janela de 24h: {{ windowLeft }} restantes
      </template>
    </p>
  </div>
</template>
