<script setup lang="ts">
import { ref } from 'vue'
import { LoaderCircle, MessagesSquare } from 'lucide-vue-next'

const { login, logout } = useAuth()
const api = useApi()

const token = ref('')
const error = ref<string | null>(null)
const loading = ref(false)

async function submit() {
  error.value = null
  loading.value = true
  login(token.value.trim())

  try {
    await api.metrics()
    await navigateTo('/')
  }
  catch {
    logout()
    error.value = 'Token inválido ou API fora do ar. Confira o ADMIN_API_TOKEN no .env do backend.'
  }
  finally {
    loading.value = false
  }
}
</script>

<template>
  <main class="flex min-h-dvh items-center justify-center p-6">
    <form
      class="w-full max-w-sm space-y-5 rounded-xl border border-line bg-surface p-8 shadow-sm"
      @submit.prevent="submit"
    >
      <div class="space-y-1 text-center">
        <MessagesSquare
          class="mx-auto size-8 text-primary"
          aria-hidden="true"
        />
        <h1 class="text-lg font-semibold">
          Painel de atendimento
        </h1>
        <p class="text-sm text-ink-muted">
          Pizzaria Forno Demo · WhatsApp
        </p>
      </div>

      <div class="space-y-1.5">
        <label
          for="token"
          class="block text-sm font-medium"
        >Token de acesso</label>
        <input
          id="token"
          v-model="token"
          type="password"
          autocomplete="current-password"
          required
          class="h-11 w-full rounded-md border border-line px-3 text-sm focus:border-primary focus:outline-2 focus:outline-primary/30"
          :aria-invalid="error ? 'true' : undefined"
          aria-describedby="token-help"
        >
        <p
          id="token-help"
          class="text-xs text-ink-muted"
        >
          Valor de ADMIN_API_TOKEN no .env do backend.
        </p>
      </div>

      <p
        v-if="error"
        class="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger"
        role="alert"
      >
        {{ error }}
      </p>

      <button
        type="submit"
        class="inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-md bg-primary text-sm font-medium text-white transition-colors duration-150 hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="loading || token.trim() === ''"
      >
        <LoaderCircle
          v-if="loading"
          class="size-4 animate-spin"
          aria-hidden="true"
        />
        Entrar
      </button>
    </form>
  </main>
</template>
