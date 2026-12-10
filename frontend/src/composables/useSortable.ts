import { onBeforeUnmount, watch, type Ref } from 'vue'
import Sortable from 'sortablejs'

interface UseSortableOptions {
    root: Ref<HTMLElement | null>
    selector?: string
    options: (el: HTMLElement) => Sortable.Options
    reinitOn?: () => unknown
}

const SHARED_DEFAULTS: Sortable.Options = {
    animation: 150,
    delay: 250,
    delayOnTouchOnly: true,
}

export function useSortable({ root, selector, options, reinitOn }: UseSortableOptions): { reinit: () => void } {
    const instances: Sortable[] = []

    function create(): void {
        const container = root.value
        if (container === null) return
        const targets = selector !== undefined
            ? Array.from(container.querySelectorAll<HTMLElement>(selector))
            : [container]
        for (const target of targets) {
            instances.push(Sortable.create(target, { ...SHARED_DEFAULTS, ...options(target) }))
        }
    }

    function destroy(): void {
        for (const instance of instances) instance.destroy()
        instances.length = 0
    }

    function reinit(): void {
        destroy()
        create()
    }

    watch(root, (el) => {
        destroy()
        if (el !== null) create()
    }, { flush: 'post' })

    if (reinitOn !== undefined) {
        watch(reinitOn, () => reinit(), { flush: 'post' })
    }

    onBeforeUnmount(destroy)

    return { reinit }
}
