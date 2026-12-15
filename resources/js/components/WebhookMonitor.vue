<script setup>
import { nextTick, onMounted, ref, watchEffect } from 'vue';
import { timeLabel } from '../presentation.js';
import { useMonitor } from '../useMonitor.js';
import { useEventActions } from '../useEventActions.js';
import AccountDialog from './AccountDialog.vue';
import ConfirmAction from './ConfirmAction.vue';
import EventDetails from './EventDetails.vue';
import EventEditor from './EventEditor.vue';
import EventList from './EventList.vue';
import Icon from './Icon.vue';
import SignIn from './SignIn.vue';

const props = defineProps({ api: Object, telegramReady: Boolean });
const api = props.api;
const accountButton = ref(null);
const title = ref(null);
const signIn = ref(null);
const list = ref(null);
const details = ref(null);
const signedIn = ref(false);
const authError = ref('');
const savedAccount = history.state?.account ?? '';
const restoring = ref(/^[a-z0-9-]{1,64}$/.test(savedAccount));
const signingOut = ref(false);
const presenting = ref(false);
const dark = ref(false);
const themePreference = 'test-company-webhooks-theme';
const monitor = useMonitor(api, expire, () => nextTick(() => accountButton.value.focus()));
const {state, choose, filter, page, toggleLive, announce, update, reset, stopCycle} = monitor;
const {error, record, queued, status, allowed, locked, confirmation, editing, open, cancel, save, confirm}
    = useEventActions(api, monitor, expire, () => details.value.focusOnMobile());

try { dark.value = localStorage.getItem(themePreference) === 'dark'; } catch { /* Storage is optional. */ }

watchEffect(() => {
    document.documentElement.classList.toggle('dark', dark.value);
    document.body.classList.toggle('frame', presenting.value);
});

function toggleTheme() {
    dark.value = !dark.value;
    try { localStorage.setItem(themePreference, dark.value ? 'dark' : 'light'); } catch { /* Storage is optional. */ }
}

function select(id) {
    if (state.eventId !== id) choose(id);
    nextTick(() => details.value.focusOnMobile());
}

function openMonitor(account, summary) {
    history.replaceState({account}, '');
    reset(account);
    signedIn.value = true;
    state.summary = summary;
    nextTick(() => title.value.focus({preventScroll: true}));
    void update();
}

function dropSession(message = '') {
    history.replaceState(null, '');
    reset('');
    presenting.value = false;
    signedIn.value = false;
    authError.value = message;
    error.value = '';
    nextTick(() => signIn.value.reset());
}

function expire() {
    dropSession('Your session has expired. Sign in again.');
}

async function signOut() {
    if (state.saving || signingOut.value) return;
    signingOut.value = true;
    dropSession();
    try {
        await api.signOut();
        announce('Signed out');
    } catch (failure) {
        if (failure.status !== 401) authError.value = 'Signed out locally. Test Company could not confirm session revocation.';
    } finally {
        signingOut.value = false;
    }
}

async function switchAccount(account) {
    if (state.saving || state.dialog !== 'account') return;
    state.saving = true;
    error.value = '';
    try {
        await stopCycle();
        openMonitor(account, await api.read('summary', account));
    } catch (failure) {
        if (api.signedIn) error.value = failure.message;
        else expire();
    } finally {
        state.saving = false;
    }
}

onMounted(async () => {
    if (!restoring.value) return;
    try {
        await api.resume();
        openMonitor(savedAccount, await api.read('summary', savedAccount));
    } catch (failure) {
        if (failure.status === 403 && api.signedIn) {
            openMonitor('', null);
            state.feedback = 'Choose an authorized account to continue.';
        } else if ([401, 422].includes(failure.status)) {
            expire();
        } else {
            authError.value = failure.message + ' Reload to try again.';
        }
    } finally {
        restoring.value = false;
    }
});
</script>

<template>
    <header>
        <div class="nav wrap">
            <div class="brand">
                <svg viewBox="0 0 36 32" aria-hidden="true"><path d="M10 2H36L31 10H5Z" fill="#bcb6ff"/><path d="M5 13H27L22 21H0Z" fill="#8c82ff"/><path d="M5 24H15L11 31H1Z" fill="#6ee6c3"/></svg>
                Test Company
            </div>
            <span id="account-divider" class="divider" :hidden="!signedIn"></span>
            <button class="account" id="active-account" ref="accountButton" type="button" title="Switch support account"
                :hidden="!signedIn" :disabled="state.saving" @click="open('account')">
                <span><Icon name="box" /></span><span id="account-name">{{ signedIn ? state.account || 'Choose account' : '' }}</span>
            </button>
            <div class="actions">
                <button class="ico" id="presentation" type="button" aria-label="Presentation mode" title="Presentation mode"
                    :aria-pressed="presenting" :hidden="!signedIn" @click="presenting = !presenting"><Icon name="video" /></button>
                <button class="ico" id="theme" type="button" aria-label="Dark theme" title="Dark theme"
                    :aria-pressed="dark" @click="toggleTheme"><Icon :name="dark ? 'sun' : 'moon'" /></button>
                <button class="sign-out" id="sign-out" type="button" :hidden="!signedIn" :disabled="state.saving" @click="signOut">Sign out</button>
            </div>
        </div>
    </header>
    <main class="wrap">
        <SignIn ref="signIn" :hidden="signedIn || restoring" :locked="signingOut || restoring" :api="api"
            :telegram-ready="telegramReady" :error="authError" @login="openMonitor" @clear-error="authError = ''" />
        <section id="monitor" aria-labelledby="monitor-title" :hidden="!signedIn">
            <div class="between intro">
                <h1 id="monitor-title" ref="title" tabindex="-1">Webhook monitor</h1>
                <div class="flex sync">
                    <span id="updated" class="updated">{{ state.lastUpdate ? 'Updated ' + timeLabel(state.lastUpdate) : 'Awaiting first update' }}</span>
                    <button id="live" type="button" role="switch" :aria-checked="state.live" class="control" @click="toggleLive">
                        <span class="track"></span>Live
                    </button>
                    <button class="control" id="refresh" type="button" aria-label="Refresh" title="Refresh"
                        :disabled="state.loading || state.saving" @click="update()">
                        <span><Icon name="refresh" /></span><span class="caption">Refresh</span>
                    </button>
                    <button class="mainact" id="new-event" type="button" aria-label="New event" title="New event"
                        :hidden="!state.summary?.can_manage" :disabled="state.saving" @click="open('create')">
                        <span><Icon name="plus" /></span><span class="caption">New event</span>
                    </button>
                </div>
            </div>
            <p id="feedback" class="feedback" role="status" aria-live="polite" :hidden="!state.feedback">{{ state.feedback }}</p>
            <div class="grid">
                <EventList ref="list" :key="state.account" :summary="state.summary" :events="state.events" :selected-id="state.eventId"
                    :query="state.query" :status="state.status" :loading="state.loading" :recovered="status === 'processed'"
                    @filter="filter" @select="select" @page="page('page', $event)" />
                <EventDetails ref="details" :detail="state.detail" :selected-id="state.eventId" :missing="state.detailMissing"
                    :actions="allowed" :locked="locked" :queued="queued" :status="status" :tab="state.tab"
                    @act="open" @announce="announce" @back="list.back()" @tab="state.tab = $event" @page="page" />
            </div>
        </section>
    </main>
    <EventEditor :active="!!editing || state.dialog === 'create'" :account="state.account" :record="editing"
        :busy="state.saving" :error="error" @save="save" @cancel="cancel" />
    <ConfirmAction :action="confirmation" :event-id="record?.event_id" :busy="state.saving" @confirm="confirm" @cancel="cancel" />
    <AccountDialog :active="state.dialog === 'account'" :account="state.account" :busy="state.saving"
        :error="error" @open="switchAccount" @cancel="cancel" />
    <div role="status" id="toast" aria-live="polite" class="toast">{{ state.toast }}</div>
</template>
