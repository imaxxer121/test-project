<script setup>
import { computed, nextTick, onUnmounted, ref } from 'vue';

const props = defineProps({ api: Object, telegramReady: Boolean, locked: Boolean, error: String });
const emit = defineEmits(['login', 'clearError']);
const password = ref(null);
const telegram = ref(null);
const link = ref(null);
const challenge = ref(null);
const seconds = ref(0);
const signingIn = ref(false);
const requesting = ref(false);
const failure = ref('');
const message = computed(() => failure.value || props.error);
const busy = computed(() => signingIn.value || requesting.value || props.locked);
const countdown = computed(() => seconds.value
    ? 'Code expires in ' + Math.floor(seconds.value / 60) + ':' + String(seconds.value % 60).padStart(2, '0')
    : 'Code expired. Request a new one.');
let expiresAt = 0;
let timer;

function tick() {
    seconds.value = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
    if (!seconds.value) clearInterval(timer);
}

function clearChallenge() {
    clearInterval(timer);
    challenge.value = null;
    seconds.value = 0;
    telegram.value.reset();
}

function reset() {
    clearChallenge();
    password.value.reset();
    failure.value = '';
    password.value.elements.email.focus({preventScroll: true});
}

async function request(cancelOnly = false) {
    const fields = password.value.elements;
    if (busy.value || !props.telegramReady || !fields.account.reportValidity()) return;
    requesting.value = true;
    failure.value = '';
    emit('clearError');
    fields.password.value = '';
    try {
        if (challenge.value) await props.api.cancelTelegram(challenge.value);
        clearChallenge();
        if (cancelOnly) return;
        challenge.value = await props.api.startTelegram();
        expiresAt = Date.now() + challenge.value.expires_in * 1000;
        timer = setInterval(tick, 1000);
        tick();
    } catch (error) {
        if (cancelOnly) clearChallenge();
        failure.value = cancelOnly
            ? 'Cancelled locally. Test Company could not confirm cancellation. The code will expire automatically.'
            : error.message;
    } finally {
        requesting.value = false;
        await nextTick();
        if (challenge.value) link.value.focus();
        else fields.namedItem('telegram-start').focus();
    }
}

async function login() {
    if (busy.value || (challenge.value && Date.now() >= expiresAt)) return;
    signingIn.value = true;
    failure.value = '';
    emit('clearError');
    const fields = password.value.elements;
    const code = telegram.value.elements.code;
    const account = fields.account.value.trim();
    try {
        if (challenge.value) {
            await props.api.verifyTelegram(challenge.value, code.value);
            clearChallenge();
        } else {
            await props.api.signIn(fields.email.value.trim(), fields.password.value);
        }
        emit('login', account, await props.api.read('summary', account));
        password.value.reset();
    } catch (error) {
        failure.value = error.message;
        if (props.api.signedIn) {
            try { await props.api.signOut(); } catch { /* Local session already cleared. */ }
        }
        if (challenge.value) code.focus();
    } finally {
        code.value = '';
        fields.password.value = '';
        signingIn.value = false;
    }
}

onUnmounted(() => clearInterval(timer));
defineExpose({ reset });
</script>

<template>
    <section class="panel auth" id="sign-in" aria-labelledby="sign-in-title">
        <h1 id="sign-in-title">Sign in to Test Company</h1>
        <form id="sign-in-form" ref="password" :hidden="!!challenge" @submit.prevent="login">
            <label>Support account
                <input name="account" value="demo-account" pattern="[a-z0-9\-]{1,64}" maxlength="64" autocomplete="off" required>
            </label>
            <label>Email
                <input name="email" type="email" maxlength="255" autocomplete="username" required>
            </label>
            <label>Password
                <input name="password" type="password" maxlength="1024" autocomplete="current-password" required>
            </label>
            <button class="mainact" id="sign-in-submit" type="submit" :disabled="busy">{{ signingIn && !challenge ? 'Signing in…' : 'Sign in' }}</button>
            <button class="control telegram-button" id="telegram-start" type="button" :disabled="busy || !telegramReady" @click="request()">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 4 3 11l7 3 3 6 3-4 3 2 2-14Z M10 14l8-7-5 7 3 2"/></svg>
                Sign in with Telegram
            </button>
            <small v-if="!telegramReady" class="soft">Telegram is not configured. Use email and password.</small>
        </form>
        <form id="telegram-form" ref="telegram" :hidden="!challenge" @submit.prevent="login">
            <p>Open the linked bot, press Start and enter the six-digit code for your account.</p>
            <a class="control telegram-button" id="telegram-open" ref="link" :href="seconds ? challenge?.telegram_url : null" target="_blank" rel="noopener noreferrer">Open Telegram</a>
            <label>Sign-in code
                <input name="code" :disabled="!seconds" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            </label>
            <span id="telegram-time" class="soft">{{ countdown }}</span>
            <button class="mainact" type="submit" id="telegram-verify" :disabled="busy || !seconds">{{ signingIn ? 'Signing in…' : 'Verify code' }}</button>
            <div class="between">
                <button class="control" type="button" id="telegram-new" :disabled="busy" @click="request()">Request new code</button>
                <button class="control" type="button" id="telegram-cancel" :disabled="busy" @click="request(true)">Cancel</button>
            </div>
        </form>
        <p class="form-error" id="sign-in-error" role="alert" :hidden="!message">{{ message }}</p>
    </section>
</template>
