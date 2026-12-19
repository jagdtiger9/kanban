<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import ColorPicker from 'primevue/colorpicker'
import { useAuthStore } from '../stores/auth'
import { ApiError } from '../api/client'
import { AVATAR_ACCEPT, MAX_AVATAR_BYTES } from '../utils/attachments'
import { avatarColor } from '../utils/people'
import UserAvatar from './UserAvatar.vue'
import AvatarCropper from './AvatarCropper.vue'

const auth = useAuthStore()

const avatarInput = ref<HTMLInputElement | null>(null)
const avatarBusy = ref(false)
const avatarError = ref<string | null>(null)
const avatarSuccess = ref<string | null>(null)
// the chosen photo waiting in the crop dialog; the upload happens after "Save"
const cropFile = ref<File | null>(null)

function onAvatarSelected(event: Event): void {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ''
    if (file === undefined) return

    avatarError.value = null
    avatarSuccess.value = null
    if (!AVATAR_ACCEPT.split(',').includes(file.type)) {
        avatarError.value = 'Choose a JPEG, PNG, WebP, or GIF image'
        return
    }
    if (file.size > MAX_AVATAR_BYTES) {
        avatarError.value = 'The photo must be 5 MB or smaller'
        return
    }

    cropFile.value = file
}

async function onAvatarCropped(file: File): Promise<void> {
    cropFile.value = null
    avatarBusy.value = true
    try {
        await auth.updateAvatar(file)
        avatarSuccess.value = 'Photo updated'
    } catch (e) {
        avatarError.value = e instanceof ApiError ? e.message : 'Failed to upload photo'
    } finally {
        avatarBusy.value = false
    }
}

async function removeAvatar(): Promise<void> {
    avatarError.value = null
    avatarSuccess.value = null
    avatarBusy.value = true
    try {
        await auth.removeAvatar()
        avatarSuccess.value = 'Photo removed'
    } catch (e) {
        avatarError.value = e instanceof ApiError ? e.message : 'Failed to remove photo'
    } finally {
        avatarBusy.value = false
    }
}

const autoColor = computed(() => avatarColor(auth.user?.id ?? ''))
const editColor = ref<string>(auth.user?.avatarColor ?? autoColor.value)
const colorBusy = ref(false)
const colorError = ref<string | null>(null)
const colorSuccess = ref<string | null>(null)
const hasCustomColor = computed(() => auth.user?.avatarColor != null)

async function applyColor(): Promise<void> {
    colorError.value = null
    colorSuccess.value = null
    colorBusy.value = true
    try {
        await auth.updateColor(editColor.value)
        colorSuccess.value = 'Color updated'
    } catch (e) {
        colorError.value = e instanceof ApiError ? e.message : 'Failed to update color'
    } finally {
        colorBusy.value = false
    }
}

async function resetColor(): Promise<void> {
    colorError.value = null
    colorSuccess.value = null
    colorBusy.value = true
    try {
        await auth.updateColor(null)
        editColor.value = autoColor.value
        colorSuccess.value = 'Color reset to auto'
    } catch (e) {
        colorError.value = e instanceof ApiError ? e.message : 'Failed to reset color'
    } finally {
        colorBusy.value = false
    }
}
</script>

<template>
    <div class="w-full max-w-sm">
        <h1 class="mb-6 text-2xl font-semibold">Avatar</h1>
        <div class="mb-8 flex flex-col items-start gap-3">
            <UserAvatar
                :user-id="auth.user?.id ?? ''"
                :name="auth.user?.displayName ?? null"
                :avatar-version="auth.user?.avatarVersion ?? null"
                :color="editColor"
                size="lg"/>
            <input
                ref="avatarInput"
                type="file"
                class="hidden"
                :accept="AVATAR_ACCEPT"
                @change="onAvatarSelected"/>
            <AvatarCropper
                v-if="cropFile !== null"
                :file="cropFile"
                @cancel="cropFile = null"
                @done="onAvatarCropped"/>
            <div class="flex items-center gap-2">
                <Button
                    severity="secondary"
                    size="small"
                    label="Upload photo"
                    :disabled="avatarBusy"
                    @click="avatarInput?.click()"/>
                <Button
                    v-if="auth.user?.avatarVersion"
                    severity="danger"
                    text
                    size="small"
                    label="Remove"
                    :disabled="avatarBusy"
                    @click="removeAvatar"/>
            </div>
            <p v-if="avatarError" class="text-xs text-danger-text">{{ avatarError }}</p>
            <p v-if="avatarSuccess" class="text-xs text-body">{{ avatarSuccess }}</p>
        </div>

        <div class="mb-8">
            <p class="mb-1 block font-medium text-body">Avatar color</p>
            <p class="mb-2 text-xs text-muted">
                Used for your initials and card marks. The default is derived from your account.
            </p>
            <div class="flex items-center gap-2">
                <ColorPicker
                    :model-value="editColor"
                    format="hex"
                    @update:model-value="(value: string) => (editColor = `#${value}`)"/>
                <Button
                    size="small"
                    label="Apply"
                    :disabled="colorBusy || auth.user?.avatarColor === editColor"
                    @click="applyColor"/>
                <Button
                    v-if="hasCustomColor"
                    severity="danger"
                    text
                    size="small"
                    label="Reset to auto"
                    :disabled="colorBusy"
                    @click="resetColor"/>
            </div>
            <p v-if="colorError" class="mt-1 text-xs text-danger-text">{{ colorError }}</p>
            <p v-if="colorSuccess" class="mt-1 text-xs text-body">{{ colorSuccess }}</p>
        </div>
    </div>
</template>
