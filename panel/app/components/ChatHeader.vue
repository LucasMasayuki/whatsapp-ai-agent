<script setup lang="ts">
import { Headset, Undo2, CircleX, LoaderCircle, BellOff } from 'lucide-vue-next'
import type { Conversation } from '~/types/api'
import { displayName, formatPhone } from '~/utils/format'
import StatusBadge from '~/components/StatusBadge.vue'

defineProps<{
  conversation: Conversation
  busy: 'take-over' | 'hand-back' | 'close' | null
}>()

defineEmits<{
  'take-over': []
  'hand-back': []
  'close': []
}>()
</script>

<template>
  <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-surface px-5 py-3">
    <div class="min-w-0">
      <div class="flex items-center gap-2">
        <h2 class="truncate text-base font-semibold text-ink">
          {{ displayName(conversation.contact) }}
        </h2>
        <StatusBadge :status="conversation.status" />
      </div>
      <p class="text-sm text-ink-muted">
        {{ formatPhone(conversation.contact.wa_id) }}
        <template v-if="conversation.status === 'human' && conversation.handoff_reason">
          · Motivo: <span data-test="handoff-reason">{{ conversation.handoff_reason }}</span>
        </template>
        <template v-if="conversation.contact.opted_out">
          · <span
            class="inline-flex items-center gap-1"
            data-test="opted-out"
          ><BellOff
            class="size-3.5"
            aria-hidden="true"
          />Não recebe notificações</span>
        </template>
      </p>
    </div>

    <div
      v-if="conversation.status !== 'closed'"
      class="flex items-center gap-2"
    >
      <button
        v-if="conversation.status === 'bot'"
        type="button"
        class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-white transition-colors duration-150 hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="busy !== null"
        data-test="take-over"
        @click="$emit('take-over')"
      >
        <LoaderCircle
          v-if="busy === 'take-over'"
          class="size-4 animate-spin"
          aria-hidden="true"
        />
        <Headset
          v-else
          class="size-4"
          aria-hidden="true"
        />
        Assumir atendimento
      </button>

      <button
        v-else
        type="button"
        class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-4 text-sm font-medium text-ink transition-colors duration-150 hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="busy !== null"
        data-test="hand-back"
        @click="$emit('hand-back')"
      >
        <LoaderCircle
          v-if="busy === 'hand-back'"
          class="size-4 animate-spin"
          aria-hidden="true"
        />
        <Undo2
          v-else
          class="size-4"
          aria-hidden="true"
        />
        Devolver para o bot
      </button>

      <button
        type="button"
        class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-md px-3 text-sm font-medium text-danger transition-colors duration-150 hover:bg-danger-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="busy !== null"
        data-test="close"
        @click="$emit('close')"
      >
        <CircleX
          class="size-4"
          aria-hidden="true"
        />
        Encerrar
      </button>
    </div>
  </header>
</template>
