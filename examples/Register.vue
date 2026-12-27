<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { onBeforeUnmount, onMounted, ref } from 'vue'

interface TurnstileApi {
    ready(callback: () => void): void
    render(element: HTMLElement, options: {
        sitekey: string
        action: string
        callback: (token: string) => void
        'expired-callback': () => void
        'error-callback': () => void
    }): string | undefined
    reset(id: string): void
    remove(id: string): void
}

const props = defineProps<{ siteKey: string }>()
const form = useForm({ email: '', 'cf-turnstile-response': '' })
const element = ref<HTMLElement | null>(null)
const error = ref('')
let widget: string | undefined
let active = false
let api: TurnstileApi | undefined

function clearToken() {
    form['cf-turnstile-response'] = ''
}

function reset() {
    clearToken()
    if (active && widget !== undefined) api?.reset(widget)
}

onMounted(() => {
    active = true
    api = (window as Window & { turnstile?: TurnstileApi }).turnstile
    if (!api) {
        error.value = 'Verification could not load. Reload this page.'
        return
    }

    api.ready(() => {
        if (!active || !element.value || widget !== undefined || !api) return
        widget = api.render(element.value, {
            sitekey: props.siteKey,
            action: 'register',
            callback(token) {
                if (!active) return
                error.value = ''
                form.clearErrors('cf-turnstile-response')
                form['cf-turnstile-response'] = token
            },
            'expired-callback': reset,
            'error-callback'() {
                clearToken()
                error.value = 'Verification failed. Please try again.'
            },
        })
        if (widget === undefined) error.value = 'Unable to display verification.'
    })
})

function submit() {
    if (form.processing || !form['cf-turnstile-response']) return
    form.post('/register', { onFinish: reset })
}

onBeforeUnmount(() => {
    active = false
    clearToken()
    if (widget !== undefined) api?.remove(widget)
    widget = undefined
})
</script>

<template>
    <form @submit.prevent="submit">
        <label>Email <input v-model="form.email" type="email" required></label>
        <p v-if="form.errors.email">{{ form.errors.email }}</p>
        <div ref="element"></div>
        <p role="alert">{{ error || form.errors['cf-turnstile-response'] }}</p>
        <button :disabled="form.processing || !form['cf-turnstile-response']">Register</button>
    </form>
</template>
