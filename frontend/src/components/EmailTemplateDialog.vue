<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Modal from './Modal.vue'
import MdEditor from './MdEditor.vue'
import { MARKDOWN_CLASS } from '../utils/markdown'
import { renderEmailHtml } from '../utils/emailTemplate'
import type { EmailTemplatePayload } from '../api/registrationSettings'

// The admin writes markdown; the html part of the letter is rendered here on save.
const props = defineProps<{
    title: string
    template: EmailTemplatePayload
    needsLink: boolean
    saving: boolean
    error: string | null
}>()

// Saving text identical to the built-in letter goes back to the built-in one.
const emit = defineEmits<{
    save: [template: { subject: string, markdown: string, html: string }]
    reset: []
    close: []
}>()

const subject = ref(props.template.subject)
const markdown = ref(props.template.markdown)
const html = computed(() => renderEmailHtml(markdown.value))
const linkMissing = computed(() => props.needsLink && !markdown.value.includes('{link}'))

function restoreBuiltIn(): void {
    subject.value = props.template.builtIn.subject
    markdown.value = props.template.builtIn.markdown
}

function save(): void {
    const builtIn = props.template.builtIn
    if (subject.value === builtIn.subject && markdown.value === builtIn.markdown) {
        emit('reset')
        return
    }
    emit('save', { subject: subject.value, markdown: markdown.value, html: html.value })
}
</script>

<template>
    <Modal size="xl" @close="emit('close')">
        <template #title>{{ props.title }}</template>

        <p v-if="props.error" class="mb-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
            {{ props.error }}
        </p>

        <div class="mb-3">
            <label for="email-subject" class="mb-1 block text-body">Subject</label>
            <InputText id="email-subject" v-model="subject" maxlength="200" size="small" class="w-full"/>
        </div>
        <p class="mb-3 text-xs text-muted">
            Placeholders: <code>{link}</code> — the link of the letter, <code>{hours}</code> — how long the link is valid.
        </p>

        <div class="grid gap-4 lg:grid-cols-2">
            <MdEditor v-model="markdown" height="55vh"/>
            <div
                :class="['h-[55vh] w-full overflow-y-auto rounded-lg border border-line p-3 markdown-body', MARKDOWN_CLASS]"
                v-html="html"/>
        </div>

        <p v-if="linkMissing" class="mt-2 text-xs text-danger-text">The letter must contain <code>{link}</code>.</p>

        <div class="mt-4 flex justify-end">
            <div class="flex gap-2">
                <Button severity="secondary" label="Cancel" size="small" @click="emit('close')"/>
                <Button
                    severity="secondary"
                    label="Default"
                    title="Put the built-in letter into the editor; nothing is saved until Save"
                    size="small"
                    :disabled="props.saving"
                    @click="restoreBuiltIn"/>
                <Button
                    label="Save"
                    size="small"
                    :loading="props.saving"
                    :disabled="props.saving || linkMissing || subject.trim() === '' || markdown.trim() === ''"
                    @click="save"/>
            </div>
        </div>
    </Modal>
</template>
