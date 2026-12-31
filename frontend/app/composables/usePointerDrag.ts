/**
 * Drag and drop with pointer events, for mouse and touch alike (the native HTML
 * drag and drop does not work on touch screens).
 *
 * Drop targets are the elements with a `data-drop` key; `onDrop` receives the
 * dragged id and the key it was released on. The page scrolls while dragging near
 * its top or bottom edge. Draggable elements need `touch-action: none`.
 *
 * Releasing without dragging is a tap, reported by `onTap` with the key passed
 * to `onPointerDown`. It does not wait for the click, which browsers may drop
 * right after a touch drag; elements still handle the click, for the keyboard
 * and assistive technology, unless `isPointerClick` says it was already handled.
 */
const THRESHOLD = 6
const SCROLL_EDGE = 72
const SCROLL_STEP = 10
const CLICK_DELAY = 500

export function usePointerDrag(
  onDrop: (id: number, key: string) => void,
  onTap: (key: string, id?: number) => void,
) {
  /** The id being dragged and the pointer position; null while not dragging. */
  const dragging = ref<{ id: number; x: number; y: number } | null>(null)
  /** The key of the drop target under the pointer. */
  const over = ref<string | null>(null)

  let start: { key: string; id?: number; pointerId: number; x: number; y: number } | null = null
  let frame = 0
  let releasedAt = -Infinity

  function updateTarget() {
    if (!dragging.value) return
    const element = document.elementFromPoint(dragging.value.x, dragging.value.y)
    over.value = element?.closest<HTMLElement>('[data-drop]')?.dataset.drop ?? null
  }

  function scrollNearEdges() {
    if (!dragging.value) return
    const { y } = dragging.value
    if (y < SCROLL_EDGE) window.scrollBy(0, -SCROLL_STEP)
    else if (y > window.innerHeight - SCROLL_EDGE) window.scrollBy(0, SCROLL_STEP)
    updateTarget()
    frame = requestAnimationFrame(scrollNearEdges)
  }

  function onMove(event: PointerEvent) {
    if (!start || event.pointerId !== start.pointerId) return
    const { clientX: x, clientY: y } = event

    if (!dragging.value) {
      if (start.id === undefined || Math.hypot(x - start.x, y - start.y) < THRESHOLD) return
      dragging.value = { id: start.id, x, y }
      frame = requestAnimationFrame(scrollNearEdges)
    }

    event.preventDefault()
    dragging.value = { id: start.id!, x, y }
    updateTarget()
  }

  function stop() {
    window.removeEventListener('pointermove', onMove)
    window.removeEventListener('pointerup', onUp)
    window.removeEventListener('pointercancel', stop)
    cancelAnimationFrame(frame)
    start = null
    dragging.value = null
    over.value = null
  }

  function onUp(event: PointerEvent) {
    if (!start || event.pointerId !== start.pointerId) return
    const dropped = dragging.value
    const target = over.value
    const { key, id, x, y } = start
    stop()
    releasedAt = event.timeStamp

    if (dropped) {
      if (target) onDrop(dropped.id, target)
    } else if (Math.hypot(event.clientX - x, event.clientY - y) < THRESHOLD) {
      onTap(key, id)
    }
  }

  /** Whether the click only repeats a tap or drag already handled. */
  function isPointerClick(event: MouseEvent) {
    return event.detail > 0 && event.timeStamp - releasedAt < CLICK_DELAY
  }

  /** Start tracking a tap on the given key or, with an id, a possible drag. */
  function onPointerDown(event: PointerEvent, key: string, id?: number) {
    if (event.button !== 0 || start) return
    start = { key, id, pointerId: event.pointerId, x: event.clientX, y: event.clientY }
    window.addEventListener('pointermove', onMove, { passive: false })
    window.addEventListener('pointerup', onUp)
    window.addEventListener('pointercancel', stop)
  }

  onBeforeUnmount(stop)

  return { dragging, over, onPointerDown, isPointerClick }
}
