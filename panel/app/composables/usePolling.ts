/**
 * Runs `task` now and every `intervalMs` while the tab is visible.
 *
 * Polling keeps the demo simple; WebSockets (e.g. Laravel Reverb) would be
 * the next step for a busy inbox.
 */
export function usePolling(task: () => Promise<unknown>, intervalMs: number) {
  let timer: ReturnType<typeof setInterval> | undefined
  let running = false

  async function tick() {
    if (running || document.hidden) return
    running = true

    try {
      await task()
    }
    catch {
      // A failed poll is retried on the next tick; 401s are handled by useApi.
    }
    finally {
      running = false
    }
  }

  function onVisibility() {
    if (!document.hidden) tick()
  }

  onMounted(() => {
    tick()
    timer = setInterval(tick, intervalMs)
    document.addEventListener('visibilitychange', onVisibility)
  })

  onBeforeUnmount(() => {
    clearInterval(timer)
    document.removeEventListener('visibilitychange', onVisibility)
  })

  return { refresh: tick }
}
