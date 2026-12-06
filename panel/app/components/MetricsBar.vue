<script setup lang="ts">
import { computed } from 'vue'
import type { Metrics } from '~/types/api'
import { formatPercent } from '~/utils/format'

const props = defineProps<{ metrics: Metrics | null }>()

const tiles = computed(() => {
  const m = props.metrics

  return [
    { label: 'Conversas (24h)', value: m?.active_conversations ?? '—', alert: false },
    { label: 'Aguardando atendente', value: m?.waiting_for_human ?? '—', alert: (m?.waiting_for_human ?? 0) > 0 },
    { label: 'Resolvidas pelo bot', value: formatPercent(m?.resolved_by_bot_rate ?? null), alert: false },
    { label: 'Recebidas / enviadas', value: m ? `${m.messages_received} / ${m.messages_sent}` : '—', alert: false },
    { label: 'Falhas de envio', value: m?.failed_messages ?? '—', alert: (m?.failed_messages ?? 0) > 0, danger: true },
  ]
})
</script>

<template>
  <section
    aria-label="Métricas das últimas 24 horas"
    class="grid grid-cols-2 gap-3 md:grid-cols-5"
  >
    <div
      v-for="tile in tiles"
      :key="tile.label"
      class="rounded-lg border bg-surface px-4 py-3"
      :class="tile.alert ? (tile.danger ? 'border-danger/40' : 'border-human/40') : 'border-line'"
    >
      <p class="text-xs font-medium text-ink-muted">
        {{ tile.label }}
      </p>
      <p
        class="mt-1 text-2xl font-semibold tabular-nums"
        :class="tile.alert ? (tile.danger ? 'text-danger' : 'text-human') : 'text-ink'"
      >
        {{ tile.value }}
      </p>
    </div>
  </section>
</template>
