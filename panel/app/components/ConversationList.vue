<script setup lang="ts">
import { Search, Inbox } from 'lucide-vue-next'
import type { Conversation, ConversationFilter } from '~/types/api'
import ConversationListItem from '~/components/ConversationListItem.vue'

defineProps<{
  conversations: Conversation[]
  selectedId: number | null
  loading: boolean
  now: Date
}>()

const filter = defineModel<ConversationFilter>('filter', { required: true })
const search = defineModel<string>('search', { required: true })

defineEmits<{ select: [id: number] }>()

const tabs: { value: ConversationFilter, label: string }[] = [
  { value: 'all', label: 'Todas' },
  { value: 'human', label: 'Atendente' },
  { value: 'bot', label: 'Bot' },
  { value: 'closed', label: 'Encerradas' },
]
</script>

<template>
  <div class="flex h-full flex-col">
    <div class="space-y-3 border-b border-line p-4">
      <label class="relative block">
        <span class="sr-only">Buscar por nome ou número</span>
        <Search
          class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-muted"
          aria-hidden="true"
        />
        <input
          v-model="search"
          type="search"
          placeholder="Buscar nome ou número"
          class="h-10 w-full rounded-md border border-line bg-surface pr-3 pl-9 text-sm placeholder:text-ink-muted focus:border-primary focus:outline-2 focus:outline-primary/30"
        >
      </label>

      <div
        role="tablist"
        aria-label="Filtrar conversas"
        class="flex gap-1 rounded-md bg-canvas p-1"
      >
        <button
          v-for="tab in tabs"
          :key="tab.value"
          type="button"
          role="tab"
          :aria-selected="filter === tab.value"
          class="h-8 flex-1 cursor-pointer rounded text-sm font-medium transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-primary"
          :class="filter === tab.value ? 'bg-surface text-ink shadow-sm' : 'text-ink-muted hover:text-ink'"
          @click="filter = tab.value"
        >
          {{ tab.label }}
        </button>
      </div>
    </div>

    <div class="min-h-0 flex-1 overflow-y-auto">
      <template v-if="loading && conversations.length === 0">
        <div
          v-for="n in 6"
          :key="n"
          class="flex animate-pulse gap-3 border-b border-line px-4 py-3"
          aria-hidden="true"
        >
          <div class="size-10 rounded-full bg-line" />
          <div class="flex-1 space-y-2 py-1">
            <div class="h-3 w-1/2 rounded bg-line" />
            <div class="h-3 w-3/4 rounded bg-line" />
          </div>
        </div>
      </template>

      <div
        v-else-if="conversations.length === 0"
        class="flex flex-col items-center gap-2 px-6 py-16 text-center text-ink-muted"
      >
        <Inbox
          class="size-8"
          aria-hidden="true"
        />
        <p class="text-sm">
          Nenhuma conversa {{ search ? 'encontrada' : 'por aqui ainda' }}.
        </p>
      </div>

      <ul v-else>
        <li
          v-for="conversation in conversations"
          :key="conversation.id"
        >
          <ConversationListItem
            :conversation="conversation"
            :selected="conversation.id === selectedId"
            :now="now"
            @select="$emit('select', $event)"
          />
        </li>
      </ul>
    </div>
  </div>
</template>
