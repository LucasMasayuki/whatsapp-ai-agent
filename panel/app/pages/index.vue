<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ArrowLeft, LogOut, MessagesSquare } from 'lucide-vue-next'
import type { Conversation, ConversationFilter, Message, Metrics } from '~/types/api'
import { apiErrorMessage } from '~/composables/useApi'
import MetricsBar from '~/components/MetricsBar.vue'
import ConversationList from '~/components/ConversationList.vue'
import ChatHeader from '~/components/ChatHeader.vue'
import ChatThread from '~/components/ChatThread.vue'
import MessageComposer from '~/components/MessageComposer.vue'

const api = useApi()
const { logout } = useAuth()
const route = useRoute()
const router = useRouter()

const conversations = ref<Conversation[]>([])
const metrics = ref<Metrics | null>(null)
const current = ref<Conversation | null>(null)
const listLoading = ref(true)

const filter = ref<ConversationFilter>('all')
const search = ref('')
const debouncedSearch = ref('')

const busy = ref<'take-over' | 'hand-back' | 'close' | null>(null)
const sending = ref(false)
const sendError = ref<string | null>(null)
const actionError = ref<string | null>(null)

// Relative times ("5 min") re-render without refetching.
const now = ref(new Date())
let clock: ReturnType<typeof setInterval> | undefined
onMounted(() => (clock = setInterval(() => (now.value = new Date()), 30_000)))
onBeforeUnmount(() => clearInterval(clock))

// Selected conversation lives in the URL (?c=12): deep-linkable, survives reload.
const selectedId = computed(() => {
  const id = Number(route.query.c)
  return Number.isInteger(id) && id > 0 ? id : null
})

function select(id: number | null) {
  router.replace({ query: id ? { c: String(id) } : {} })
}

async function loadList() {
  const [list, stats] = await Promise.all([
    api.conversations(filter.value, debouncedSearch.value),
    api.metrics(),
  ])
  conversations.value = list
  metrics.value = stats
  listLoading.value = false
}

async function loadCurrent() {
  if (!selectedId.value) {
    current.value = null
    return
  }

  const conversation = await api.conversation(selectedId.value)

  // Ignore a late response for a conversation that is no longer selected.
  if (conversation.id === selectedId.value) {
    current.value = conversation
  }
}

const listPolling = usePolling(loadList, 5_000)
const threadPolling = usePolling(loadCurrent, 3_000)

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => (debouncedSearch.value = value), 300)
})
watch([filter, debouncedSearch], () => {
  listLoading.value = true
  listPolling.refresh()
})
watch(selectedId, () => {
  current.value = null
  sendError.value = null
  actionError.value = null
  threadPolling.refresh()
})

async function runAction(action: 'take-over' | 'hand-back' | 'close') {
  if (!current.value) return
  if (action === 'close' && !window.confirm('Encerrar esta conversa? A próxima mensagem do cliente abre uma nova.')) return

  busy.value = action
  actionError.value = null

  try {
    const id = current.value.id
    await ({ 'take-over': api.takeOver, 'hand-back': api.handBack, 'close': api.close })[action](id)
    await Promise.all([loadCurrent(), loadList()])
  }
  catch (error) {
    actionError.value = apiErrorMessage(error, 'Não foi possível concluir a ação. Tente de novo.')
  }
  finally {
    busy.value = null
  }
}

async function send(body: string) {
  if (!current.value) return

  const conversation = current.value
  const optimistic: Message = {
    id: -Date.now(),
    direction: 'outbound',
    type: 'text',
    body,
    status: 'pending',
    error: null,
    author: 'agent',
    created_at: new Date().toISOString(),
  }

  conversation.messages = [...(conversation.messages ?? []), optimistic]
  sending.value = true
  sendError.value = null

  try {
    await api.sendMessage(conversation.id, body)
    await Promise.all([loadCurrent(), loadList()])
  }
  catch (error) {
    sendError.value = apiErrorMessage(error, 'A mensagem não foi enviada. Tente de novo.')
    conversation.messages = conversation.messages?.map(m =>
      m.id === optimistic.id ? { ...m, status: 'failed', error: sendError.value } : m,
    )
  }
  finally {
    sending.value = false
  }
}

async function signOut() {
  logout()
  await navigateTo('/login')
}
</script>

<template>
  <div class="flex h-dvh flex-col">
    <header class="flex items-center justify-between border-b border-line bg-surface px-5 py-3">
      <div class="flex items-center gap-2">
        <MessagesSquare
          class="size-5 text-primary"
          aria-hidden="true"
        />
        <h1 class="font-semibold">
          Atendimento <span class="hidden font-normal text-ink-muted sm:inline">· Pizzaria Forno Demo</span>
        </h1>
      </div>
      <button
        type="button"
        class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-md px-3 text-sm text-ink-muted transition-colors duration-150 hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-primary"
        @click="signOut"
      >
        <LogOut
          class="size-4"
          aria-hidden="true"
        />
        Sair
      </button>
    </header>

    <div
      class="border-b border-line px-5 py-4"
      :class="selectedId ? 'hidden md:block' : 'block'"
    >
      <MetricsBar :metrics="metrics" />
    </div>

    <main class="grid min-h-0 flex-1 md:grid-cols-[24rem_1fr]">
      <aside
        class="min-h-0 border-r border-line bg-surface"
        :class="selectedId ? 'hidden md:block' : 'block'"
        aria-label="Conversas"
      >
        <ConversationList
          v-model:filter="filter"
          v-model:search="search"
          :conversations="conversations"
          :selected-id="selectedId"
          :loading="listLoading"
          :now="now"
          @select="select"
        />
      </aside>

      <section
        class="min-h-0 flex-col"
        :class="selectedId ? 'flex' : 'hidden md:flex'"
        aria-label="Conversa selecionada"
      >
        <template v-if="current">
          <button
            type="button"
            class="flex h-11 cursor-pointer items-center gap-2 border-b border-line bg-surface px-5 text-sm text-ink-muted md:hidden"
            @click="select(null)"
          >
            <ArrowLeft
              class="size-4"
              aria-hidden="true"
            />
            Conversas
          </button>

          <ChatHeader
            :conversation="current"
            :busy="busy"
            @take-over="runAction('take-over')"
            @hand-back="runAction('hand-back')"
            @close="runAction('close')"
          />

          <p
            v-if="actionError"
            class="bg-danger-soft px-5 py-2 text-sm text-danger"
            role="alert"
          >
            {{ actionError }}
          </p>

          <ChatThread
            :messages="current.messages ?? []"
            :now="now"
          />

          <MessageComposer
            :conversation="current"
            :sending="sending"
            :error="sendError"
            :now="now"
            @send="send"
          />
        </template>

        <div
          v-else-if="selectedId"
          class="flex flex-1 items-center justify-center text-sm text-ink-muted"
        >
          Carregando conversa…
        </div>

        <div
          v-else
          class="flex flex-1 flex-col items-center justify-center gap-2 text-center text-ink-muted"
        >
          <MessagesSquare
            class="size-10"
            aria-hidden="true"
          />
          <p class="text-sm">
            Selecione uma conversa para ver as mensagens.
          </p>
        </div>
      </section>
    </main>
  </div>
</template>
