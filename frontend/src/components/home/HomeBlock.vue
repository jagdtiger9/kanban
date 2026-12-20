<script setup lang="ts">
import { inject, onBeforeUnmount, ref } from 'vue'
import { homeBlockControlKey } from './homeBlockControl'

export type SummaryTone = 'muted' | 'danger' | 'warn'

withDefaults(defineProps<{ title: string; summary?: string; summaryTone?: SummaryTone }>(), {
    summary: '',
    summaryTone: 'muted',
})

const TONE_CLASS: Record<SummaryTone, string> = {
    muted: 'text-muted',
    danger: 'text-danger-text',
    warn: 'text-warn-text',
}

// Below lg the blocks start collapsed into header strips: short to drag, tap to open.
const query = window.matchMedia('(max-width: 1023.98px)')
const mobile = ref(query.matches)
const open = ref(!query.matches)

function onChange(event: MediaQueryListEvent): void {
    mobile.value = event.matches
    if (!event.matches) open.value = true
}
query.addEventListener('change', onChange)
onBeforeUnmount(() => query.removeEventListener('change', onChange))

const control = inject(homeBlockControlKey, null)

function toggle(): void {
    if (mobile.value) open.value = !open.value
}
</script>

<template>
    <section class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-line bg-panel shadow-card">
        <header
            class="home-drag flex cursor-grab items-center gap-2 bg-active px-4 py-3 dark:bg-raised select-none active:cursor-grabbing"
            :class="{ 'border-b border-line': open }"
            :aria-expanded="mobile ? open : undefined"
            @click="toggle">
            <i
                v-if="mobile"
                class="fa-solid fa-chevron-right text-xs text-faint transition-transform"
                :class="{ 'rotate-90': open }"
                aria-hidden="true"></i>
            <h2 class="font-semibold text-strong">{{ title }}</h2>
            <span v-if="summary" class="truncate text-xs" :class="TONE_CLASS[summaryTone]">{{ summary }}</span>
            <div class="ml-auto flex shrink-0 items-center gap-1" @click.stop>
                <slot name="actions"/>
                <button
                    v-if="control"
                    type="button"
                    class="flex size-7 cursor-pointer items-center justify-center rounded-md text-faint transition-colors hover:bg-panel hover:text-strong"
                    title="Close"
                    aria-label="Close"
                    @click="control.close()">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
        </header>
        <div v-show="open" class="flex min-w-0 flex-1 flex-col">
            <slot/>
        </div>
    </section>
</template>
