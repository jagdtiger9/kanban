<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import ColorPicker from 'primevue/colorpicker'
import Password from 'primevue/password'
import McpSettings from '../components/McpSettings.vue'
import OAuthConnections from '../components/OAuthConnections.vue'
import { useAuthStore } from '../stores/auth'
import { ApiError } from '../api/client'
import { AVATAR_ACCEPT, MAX_AVATAR_BYTES } from '../utils/attachments'
import { avatarColor } from '../utils/people'
import UserAvatar from '../components/UserAvatar.vue'
import AvatarCropper from '../components/AvatarCropper.vue'

const auth = useAuthStore()

const currentPassword = ref('')
const newPassword = ref('')
const newPasswordConfirmation = ref('')
const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})
const submitting = ref(false)
const success = ref<string | null>(null)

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

async function submit(): Promise<void> {
    error.value = null
    fieldErrors.value = {}
    success.value = null
    submitting.value = true
    try {
        const response = await auth.changePassword(
            currentPassword.value,
            newPassword.value,
            newPasswordConfirmation.value,
        )
        success.value = response.message
        currentPassword.value = ''
        newPassword.value = ''
        newPasswordConfirmation.value = ''
    } catch (e) {
        if (e instanceof ApiError) {
            for (const fieldError of e.errors) {
                fieldErrors.value[fieldError.property] = fieldError.message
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
</script>

<template>
    <main class="flex flex-1 flex-col items-center gap-6 overflow-y-auto p-6">
        <div class="w-full max-w-sm rounded-2xl border border-line bg-panel/60 p-8 shadow-xl">
            <div class="mb-8 text-center">
                <h1 class="text-2xl font-semibold">Settings</h1>
                <p class="mt-1 text-muted">Manage your photo, avatar color, and password</p>
            </div>

            <div class="mb-8 flex flex-col items-center gap-3">
                <UserAvatar
                    :user-id="auth.user?.id ?? ''"
                    :name="auth.user?.displayName ?? null"
                    :avatar-version="auth.user?.avatarVersion ?? null"
                    :color="editColor"
                    size="lg"
                />
                <input
                    ref="avatarInput"
                    type="file"
                    class="hidden"
                    :accept="AVATAR_ACCEPT"
                    @change="onAvatarSelected"
                />
                <AvatarCropper
                    v-if="cropFile !== null"
                    :file="cropFile"
                    @cancel="cropFile = null"
                    @done="onAvatarCropped"
                />
                <div class="flex items-center gap-2">
                    <Button
                        severity="secondary"
                        size="small"
                        label="Upload photo"
                        :disabled="avatarBusy"
                        @click="avatarInput?.click()"
                    />
                    <Button
                        v-if="auth.user?.avatarVersion"
                        severity="danger"
                        text
                        size="small"
                        label="Remove"
                        :disabled="avatarBusy"
                        @click="removeAvatar"
                    />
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
                        @update:model-value="(value: string) => (editColor = `#${value}`)"
                    />
                    <Button
                        size="small"
                        label="Apply"
                        :disabled="colorBusy || auth.user?.avatarColor === editColor"
                        @click="applyColor"
                    />
                    <Button
                        v-if="hasCustomColor"
                        severity="danger"
                        text
                        size="small"
                        label="Reset to auto"
                        :disabled="colorBusy"
                        @click="resetColor"
                    />
                </div>
                <p v-if="colorError" class="mt-1 text-xs text-danger-text">{{ colorError }}</p>
                <p v-if="colorSuccess" class="mt-1 text-xs text-body">{{ colorSuccess }}</p>
            </div>

            <div class="mb-6 border-t border-line"></div>

            <form class="space-y-4" @submit.prevent="submit">
                <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                    {{ error }}
                </p>
                <p
                    v-if="success"
                    class="rounded-lg border border-line bg-panel px-3 py-2 text-body"
                >
                    {{ success }}
                </p>
                <div>
                    <label for="current-password" class="mb-1 block font-medium text-body">Current password</label>
                    <Password
                        v-model="currentPassword"
                        input-id="current-password"
                        :input-props="{ autocomplete: 'current-password' }"
                        toggle-mask
                        :feedback="false"
                        fluid
                    />
                    <p v-if="fieldErrors.currentPassword" class="mt-1 text-xs text-danger-text">
                        {{ fieldErrors.currentPassword }}
                    </p>
                </div>
                <div>
                    <label for="new-password" class="mb-1 block font-medium text-body">New password</label>
                    <Password
                        v-model="newPassword"
                        input-id="new-password"
                        :input-props="{ autocomplete: 'new-password' }"
                        placeholder="At least 8 characters"
                        toggle-mask
                        :feedback="false"
                        fluid
                    />
                    <p v-if="fieldErrors.newPassword" class="mt-1 text-xs text-danger-text">
                        {{ fieldErrors.newPassword }}
                    </p>
                </div>
                <div>
                    <label for="new-password-confirmation" class="mb-1 block font-medium text-body">
                        Confirm new password
                    </label>
                    <Password
                        v-model="newPasswordConfirmation"
                        input-id="new-password-confirmation"
                        :input-props="{ autocomplete: 'new-password' }"
                        placeholder="Repeat the new password"
                        toggle-mask
                        :feedback="false"
                        fluid
                    />
                    <p v-if="fieldErrors.newPasswordConfirmation" class="mt-1 text-xs text-danger-text">
                        {{ fieldErrors.newPasswordConfirmation }}
                    </p>
                </div>
                <Button type="submit" label="Change password" class="w-full" :disabled="submitting"/>
            </form>
        </div>

        <McpSettings/>
        <OAuthConnections/>
    </main>
</template>
