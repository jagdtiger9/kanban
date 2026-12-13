<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import DatePicker from 'primevue/datepicker'
import Select from 'primevue/select'
import type { DndMode } from '../api/auth'
import { ApiError } from '../api/client'
import { createTelegramLink, type TelegramLinkPayload } from '../api/users'
import { useAuthStore } from '../stores/auth'
import { detectedTimeZone, timeZoneOptions } from '../utils/timezones'

const auth = useAuthStore()

const detected = detectedTimeZone()

const timezone = ref<string | null>(auth.user?.timezone ?? detected)
const dndMode = ref<DndMode>(auth.user?.dndMode ?? 'off')
const dndFromDate = ref<Date | null>(auth.user?.dndFrom ? hhmmToDate(auth.user.dndFrom) : null)
const dndToDate = ref<Date | null>(auth.user?.dndTo ? hhmmToDate(auth.user.dndTo) : null)

const allZones = timeZoneOptions()
if (detected !== null && !allZones.includes(detected)) {
    allZones.unshift(detected)
}
const timezoneOptions = [
    { label: 'Server default (UTC)', value: null },
    ...allZones.map((zone) => ({ label: zone, value: zone })),
] satisfies Array<{ label: string; value: string | null }>

const dndOptions: Array<{ label: string; value: DndMode }> = [
    { label: 'Off', value: 'off' },
    { label: 'During a time window', value: 'window' },
    { label: 'Always on', value: 'always_on' },
]

const showingDetected = computed(
    () => timezone.value !== null && timezone.value === detected && auth.user?.timezone === null,
)

const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})
const submitting = ref(false)
const success = ref<string | null>(null)

function hhmmToDate(hhmm: string): Date {
    const [hours, minutes] = hhmm.split(':').map(Number)
    const date = new Date()
    date.setHours(hours ?? 0, minutes ?? 0, 0, 0)
    return date
}

function dateToHhmm(date: Date): string {
    return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`
}

function typedTimeToDate(text: string | null | undefined): Date | null {
    const raw = text?.trim() ?? ''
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

type TimeField = 'from' | 'to'

// PrimeVue's time-only DatePicker commits only strict HH:mm and clears the field on
// blur without parsing it, so the blur payload is already empty. Cache the text of
// each keystroke here and commit it yourself on blur/Enter.
const typedTimes: Record<TimeField, string> = { from: '', to: '' }

function onTimeInput(event: Event, which: TimeField): void {
    typedTimes[which] = (event.target as HTMLInputElement | null)?.value ?? ''
}

function clearTypedTime(which: TimeField): void {
    typedTimes[which] = ''
}

function commitTypedTime(which: TimeField): void {
    const date = typedTimeToDate(typedTimes[which])
    typedTimes[which] = ''
    if (date === null) {
        return
    }
    if (which === 'from') {
        dndFromDate.value = date
    } else {
        dndToDate.value = date
    }
}

function onTimeKeydown(event: Event, which: TimeField): void {
    if (event instanceof KeyboardEvent && event.key === 'Enter') {
        commitTypedTime(which)
    }
}

async function submit(): Promise<void> {
    error.value = null
    fieldErrors.value = {}
    success.value = null

    const from = dndFromDate.value !== null ? dateToHhmm(dndFromDate.value) : null
    const to = dndToDate.value !== null ? dateToHhmm(dndToDate.value) : null

    if (dndMode.value === 'window' && (from === null || to === null || from === to)) {
        fieldErrors.value.dnd = 'A DND window needs two different times'
        return
    }

    submitting.value = true
    try {
        await auth.updateNotificationSettings({
            timezone: timezone.value,
            dndMode: dndMode.value,
            dndFrom: dndMode.value === 'window' ? from : null,
            dndTo: dndMode.value === 'window' ? to : null,
        })
        success.value = 'Notification settings saved'
    } catch (e) {
        if (e instanceof ApiError) {
            for (const fieldError of e.errors) {
                if (fieldError.property === '') {
                    error.value = fieldError.message
                } else {
                    fieldErrors.value[fieldError.property] = fieldError.message
                }
            }
            if (e.errors.length === 0) {
                error.value = e.message
            }
        } else {
            error.value = 'Something went wrong'
        }
    } finally {
        submitting.value = false
    }
}

const telegramLink = ref<TelegramLinkPayload | null>(null)
const telegramError = ref<string | null>(null)
const telegramSubmitting = ref(false)
const copied = ref(false)

async function getTelegramLink(): Promise<void> {
    telegramError.value = null
    telegramSubmitting.value = true
    try {
        telegramLink.value = await createTelegramLink()
    } catch (e) {
        telegramError.value = e instanceof ApiError ? e.message : 'Something went wrong'
    } finally {
        telegramSubmitting.value = false
    }
}

async function copyTelegramLink(): Promise<void> {
    if (telegramLink.value?.link === null || telegramLink.value?.link === undefined) return
    try {
        await navigator.clipboard.writeText(telegramLink.value.link)
        copied.value = true
        setTimeout(() => {
            copied.value = false
        }, 1500)
    } catch {
        // clipboard unavailable (e.g. plain http) — the text stays selectable
    }
}

function formatExpiry(iso: string): string {
    return new Date(iso).toLocaleString()
}
</script>

<template>
    <section class="w-full max-w-sm rounded-2xl border border-line bg-panel/60 p-8 shadow-xl">
        <div class="mb-6 text-center">
            <h2 class="text-2xl font-semibold">Notifications</h2>
            <p class="mt-1 text-sm text-muted">
                For Telegram and future messengers. In-app events always arrive immediately.
            </p>
        </div>

        <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
            {{ error }}
        </p>
        <p v-if="success" class="rounded-lg border border-line bg-panel px-3 py-2 text-sm text-body">
            {{ success }}
        </p>

        <div class="space-y-6">
            <div>
                <label for="settings-timezone" class="mb-1 block text-sm font-medium text-body">Time zone</label>
                <Select
                    v-model="timezone"
                    input-id="settings-timezone"
                    :options="timezoneOptions"
                    option-label="label"
                    option-value="value"
                    filter
                    class="w-full"/>
                <p v-if="showingDetected" class="mt-1 text-xs text-muted">
                    Detected from your browser — stored when you save.
                </p>
                <p v-if="fieldErrors.timezone" class="mt-1 text-xs text-danger-text">{{ fieldErrors.timezone }}</p>
            </div>

            <div>
                <label for="settings-dnd" class="mb-1 block text-sm font-medium text-body">Do not disturb</label>
                <Select
                    v-model="dndMode"
                    input-id="settings-dnd"
                    :options="dndOptions"
                    option-label="label"
                    option-value="value"
                    class="w-full"/>
                <p class="mt-1 text-xs text-muted">Pauses outgoing messages during quiet hours.</p>
                <div v-if="dndMode === 'window'" class="mt-3 flex items-center gap-2">
                    <DatePicker
                        time-only manual-input class="flex-1" hour-format="24"
                        v-model="dndFromDate"
                        @input="onTimeInput($event, 'from')"
                        @date-select="clearTypedTime('from')"
                        @blur="commitTypedTime('from')"
                        @keydown="onTimeKeydown($event, 'from')"/>
                    <span class="text-muted">–</span>
                    <DatePicker
                        time-only manual-input class="flex-1" hour-format="24"
                        v-model="dndToDate"
                        @input="onTimeInput($event, 'to')"
                        @date-select="clearTypedTime('to')"
                        @blur="commitTypedTime('to')"
                        @keydown="onTimeKeydown($event, 'to')" />
                </div>
                <p
                    v-if="fieldErrors.dndMode || fieldErrors.dndFrom || fieldErrors.dndTo || fieldErrors.dnd"
                    class="mt-1 text-xs text-danger-text">
                    {{ fieldErrors.dndMode ?? fieldErrors.dndFrom ?? fieldErrors.dndTo ?? fieldErrors.dnd }}
                </p>
            </div>

            <Button label="Save notification settings" class="w-full" :disabled="submitting" @click="submit"/>
        </div>

        <div class="my-6 border-t border-line"></div>

        <div class="space-y-4">
            <p class="text-sm font-medium text-body">Telegram</p>
            <p v-if="telegramError"
               class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-xs text-danger-text">
                {{ telegramError }}
            </p>
            <div v-if="telegramLink?.link !== null && telegramLink?.link !== undefined">
                <p class="mb-2 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-xs text-danger-text">
                    <template v-if="telegramLink.expiresAt !== null">
                        Copy it now — it expires {{ formatExpiry(telegramLink.expiresAt) }}.
                    </template>
                    <template v-else>Copy it now — it will not be shown again.</template>
                </p>
                <div class="flex items-center gap-2">
                    <code class="min-w-0 flex-1 break-all rounded-lg border border-line bg-panel px-3 py-2 text-xs">
                        {{ telegramLink.link }}
                    </code>
                    <Button
                        :label="copied ? 'Copied' : 'Copy'"
                        size="small"
                        severity="secondary"
                        @click="copyTelegramLink"/>
                </div>
            </div>
            <p v-else-if="telegramLink !== null" class="text-xs text-muted">
                Telegram is not configured on this server yet.
            </p>

            <Button
                :label="telegramLink ? 'Get a new link' : 'Connect Telegram'"
                class="w-full"
                :disabled="telegramSubmitting"
                @click="getTelegramLink"/>
            <p class="text-xs text-muted">
                Notifications will be sent to your Telegram after you open the link and press Start.
            </p>
        </div>
    </section>
</template>
