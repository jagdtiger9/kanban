<script setup lang="ts">
import { ref } from 'vue'
import DatePicker from 'primevue/datepicker'

const model = defineModel<Date | null>({ default: null })

// PrimeVue's time-only DatePicker commits only strict HH:mm and clears the field on
// blur without parsing it, so the blur payload is already empty. Cache the keystroke
// text here and commit it explicitly on blur/Enter.
const typedText = ref('')

function typedTimeToDate(text: string): Date | null {
    const raw = text.trim()
    if (raw === '') {
        return null
    }

    let hours: number
    let minutes: number

    const separated = raw.match(/^(\d{1,2})\s*[:.]\s*(\d{1,2})$/)
    if (separated !== null) {
        hours = Number(separated[1])
        minutes = Number(separated[2])
    } else if (/^\d{1,4}$/.test(raw)) {
        hours = Number(raw.length <= 2 ? raw : raw.slice(0, -2))
        minutes = raw.length <= 2 ? 0 : Number(raw.slice(-2))
    } else {
        return null
    }

    if (hours > 23 || minutes > 59) {
        return null
    }

    const date = new Date()
    date.setHours(hours, minutes, 0, 0)
    return date
}

function onModelUpdate(value: Date | Date[] | Array<Date | null> | null | undefined): void {
    model.value = value instanceof Date ? value : null
}

function onInput(event: Event): void {
    typedText.value = (event.target as HTMLInputElement | null)?.value ?? ''
}

function commitTyped(): void {
    const date = typedTimeToDate(typedText.value)
    typedText.value = ''
    if (date !== null) {
        model.value = date
    }
}

function onKeydown(event: Event): void {
    if (event instanceof KeyboardEvent && event.key === 'Enter') {
        commitTyped()
    }
}
</script>

<template>
    <DatePicker
        time-only
        manual-input
        hour-format="24"
        :model-value="model"
        @update:model-value="onModelUpdate"
        @input="onInput"
        @date-select="typedText = ''"
        @blur="commitTyped"
        @keydown="onKeydown"/>
</template>
