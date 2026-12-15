import {WebhookApi} from './webhook-api.js';
import {bindSignIn} from './webhook-auth.js';
import {byId, icon, message, showDetail, showEvents, showSummary, showTab, timeLabel} from './webhook-view.js';

const api = new WebhookApi(JSON.parse(byId('monitor-routes').textContent));
const signIn = byId('sign-in-form');
const accountForm = byId('account-form');
const accountDialog = byId('choose-account');
const confirmation = byId('confirm');
const editor = byId('event-editor');
const eventForm = byId('event-form');
let editingEvent = null;
const mobile = matchMedia('(max-width: 1000px)');
const pollInterval = 10000;
const state = {
    account: '', eventId: null, query: '', status: '', page: 1, activityPage: 1, httpPage: 1,
    live: true, summary: null, events: null, detail: null, detailMissing: false,
    lastUpdate: null, retrying: false, queuedId: null, verifyRetryId: null, chooseFromList: true,
};
let cycle = null;
let refreshRequested = false;
let pollTimer;
let toastTimer;
let nextPollDelay = pollInterval;
let confirmationTarget;

for (const element of document.querySelectorAll('[data-icon]')) element.append(icon(element.dataset.icon));

function announce(text) {
    const toast = byId('toast');
    clearTimeout(toastTimer);
    toast.textContent = text;
    toastTimer = setTimeout(() => { toast.textContent = ''; }, 5000);
}

function render() {
    byId('new-event').hidden = !state.summary?.can_manage;
    byId('new-event').disabled = state.retrying;
    showSummary(state.summary, state.status);
    showEvents(state.events, state, selectEvent);
    showDetail(state.detail, {
        ...state,
        canRetry: Boolean(state.summary?.can_retry) && state.eventId !== state.verifyRetryId,
    });
    byId('updated').textContent = state.lastUpdate ? 'Updated ' + timeLabel(state.lastUpdate) : 'Awaiting first update';
}

function resetAccount(account = '') {
    clearTimeout(toastTimer);
    byId('toast').textContent = '';
    byId('confirm-id').textContent = '';
    byId('account-name').textContent = '';
    accountForm.reset();
    nextPollDelay = pollInterval;
    Object.assign(state, {
        account, eventId: null, page: 1, activityPage: 1, httpPage: 1, query: '', status: '', summary: null, events: null,
        detail: null, detailMissing: false, lastUpdate: null, queuedId: null, verifyRetryId: null, chooseFromList: true,
    });
    byId('query').value = '';
    byId('status').value = '';
    showTab('activity');
    render();
}

function showAccount(account) {
    history.replaceState({account}, '');
    resetAccount(account);
    byId('sign-in').hidden = true;
    byId('monitor').hidden = false;
    byId('account-divider').hidden = false;
    byId('active-account').hidden = false;
    byId('account-name').textContent = account || 'Choose account';
    byId('presentation').hidden = false;
    byId('sign-out').hidden = false;
}

function dropSession(error = '') {
    history.replaceState(null, '');
    stopCycle();
    if (editor.open) editor.close();
    if (confirmation.open) confirmation.close('cancel');
    if (accountDialog.open) accountDialog.close();
    resetAccount();
    byId('monitor').hidden = true;
    byId('account-divider').hidden = true;
    byId('active-account').hidden = true;
    byId('presentation').hidden = true;
    byId('sign-out').hidden = true;
    document.body.classList.remove('frame');
    byId('presentation').setAttribute('aria-pressed', 'false');
    byId('sign-in').hidden = false;
    signIn.reset();
    message('feedback');
    message('sign-in-error', error);
    signIn.elements.email.focus({preventScroll: true});
}

function stopCycle() {
    clearTimeout(pollTimer);
    refreshRequested = false;
    cycle?.controller.abort();
    return cycle?.done;
}

function schedulePoll() {
    clearTimeout(pollTimer);
    if (!state.live || !state.account || document.hidden || confirmation.open || accountDialog.open || editor.open || state.retrying) return;
    pollTimer = setTimeout(update, nextPollDelay);
}

function update(replace = false) {
    clearTimeout(pollTimer);
    if (!state.account || confirmation.open || accountDialog.open || editor.open || state.retrying) return;

    if (cycle) {
        if (replace) {
            refreshRequested = true;
            cycle.controller.abort();
        }
        return cycle.done;
    }

    const current = {controller: new AbortController()};
    cycle = current;
    byId('refresh').disabled = true;
    byId('list').setAttribute('aria-busy', 'true');
    current.done = load(current.controller.signal).finally(() => {
        cycle = null;
        byId('refresh').disabled = false;
        byId('list').removeAttribute('aria-busy');
        if (refreshRequested) {
            refreshRequested = false;
            void update();
        } else {
            schedulePoll();
        }
    });
    return current.done;
}

async function load(signal) {
    const {account, eventId, page, activityPage, query, status, chooseFromList} = state;
    const filters = {page};
    let httpPage = state.httpPage;
    if (query) filters.event_id = query;
    if (status === 'archived') filters.archived = 1;
    else if (status) filters.status = status;
    if (!state.lastUpdate) message('feedback', 'Loading webhook events…');

    let detailId = eventId;
    let detailPage = activityPage;
    const listRequest = api.read('events', account, {query: filters, signal});
    const readDetail = () => detailId ? api.read('detail', account, {event: detailId, query: {page: detailPage, http_page: httpPage}, signal}) : null;
    const detailRequest = chooseFromList ? listRequest.then(list => {
        detailId = list.data.some(event => event.id === eventId) ? eventId : list.data[0]?.id ?? null;
        if (detailId !== eventId) detailPage = httpPage = 1;
        return readDetail();
    }, () => null) : readDetail();

    const [summary, events, detail] = await Promise.allSettled([api.read('summary', account, {signal}), listRequest, detailRequest]);
    if (signal.aborted) return;

    const failures = [summary, events, detail].filter(result => result.status === 'rejected').map(result => result.reason);
    nextPollDelay = Math.max(pollInterval, ...failures.map(error => error.retryAfter ?? 0));

    if (!api.signedIn) {
        dropSession('Your session has expired. Sign in again.');
        return;
    }
    if (failures.some(error => error.status === 403)) {
        showAccount('');
        message('feedback', 'Access to the account was lost. Choose an authorized account to continue.');
        byId('active-account').focus();
        return;
    }

    if (summary.status === 'fulfilled') state.summary = summary.value;
    if (events.status === 'fulfilled') {
        state.events = events.value;
        state.chooseFromList = false;
        if (page > events.value.meta.last_page) {
            state.page = events.value.meta.last_page;
            refreshRequested = true;
        }
        if (chooseFromList && detailId !== eventId) {
            Object.assign(state, {eventId: detailId, activityPage: detailPage, httpPage, detail: null, detailMissing: false});
            showTab('activity');
        }
    }

    if (detail.status === 'fulfilled' && (!chooseFromList || events.status === 'fulfilled')) {
        state.detail = detail.value;
        state.detailMissing = false;
        if (detail.value) {
            if (state.verifyRetryId === detailId) state.verifyRetryId = null;
            if (httpPage > detail.value.http?.last_page) {
                state.httpPage = detail.value.http.last_page;
                refreshRequested = true;
            }
            if (detailPage > detail.value.activity.last_page) {
                state.activityPage = detail.value.activity.last_page;
                refreshRequested = true;
            }
            if (state.queuedId === detailId && detail.value.data.status !== 'pending') {
                if (detail.value.data.status === 'processed') announce('Processing complete for ' + detail.value.data.event_id);
                state.queuedId = null;
            }
        }
    } else if (detail.status === 'rejected' && detail.reason.status === 404) {
        state.detail = null;
        state.detailMissing = true;
    }

    if (!failures.length) {
        state.lastUpdate = new Date();
        message('feedback');
    } else {
        const warning = state.lastUpdate && failures.some(error => !error.status || error.status === 429 || error.status >= 500)
            ? ' Showing the last available data.'
            : '';
        message('feedback', failures[0].message + warning);
    }
    render();
}

function selectEvent(eventId) {
    if (state.eventId === eventId) {
        if (mobile.matches) focusDetail();
        return;
    }
    Object.assign(state, {eventId, detail: null, detailMissing: false, activityPage: 1, httpPage: 1, chooseFromList: false});
    showTab('activity');
    render();
    if (mobile.matches) focusDetail();
    void update(true);
}

function focusDetail() {
    byId('detail').focus({preventScroll: true});
    byId('detail').scrollIntoView({block: 'start'});
}

function filter(query, status) {
    Object.assign(state, {query, status, page: 1, chooseFromList: true});
    byId('query').value = query;
    byId('status').value = status;
    render();
    void update(true);
}

function openMonitor(account, summary) {
    showAccount(account);
    state.summary = summary;
    render();
    byId('monitor-title').focus({preventScroll: true});
    void update();
}

const lockSignIn = bindSignIn(api, openMonitor);

async function restoreMonitor(account) {
    lockSignIn(true);
    byId('sign-in').hidden = true;
    try {
        await api.resume();
        openMonitor(account, await api.read('summary', account));
    } catch (error) {
        if (error.status === 403 && api.signedIn) {
            showAccount('');
            message('feedback', 'Choose an authorized account to continue.');
        } else if (error.status === 401 || error.status === 422) {
            dropSession('Your session has expired. Sign in again.');
        } else {
            byId('sign-in').hidden = false;
            message('sign-in-error', error.message + ' Reload to try again.');
        }
    } finally {
        lockSignIn(false);
    }
}

if (/^[a-z0-9-]{1,64}$/.test(history.state?.account ?? '')) {
    void restoreMonitor(history.state.account);
}

byId('sign-out').addEventListener('click', async () => {
    lockSignIn(true);
    dropSession();
    try {
        await api.signOut();
        announce('Signed out');
    } catch (error) {
        if (error.status !== 401) message('sign-in-error', 'Signed out locally. Test Company could not confirm session revocation.');
    } finally {
        lockSignIn(false);
    }
});

byId('active-account').addEventListener('click', () => {
    if (state.retrying) return;
    accountForm.elements.account.value = state.account;
    message('account-error');
    stopCycle();
    accountDialog.showModal();
});

byId('cancel-account').addEventListener('click', () => accountDialog.close());
accountDialog.addEventListener('cancel', event => {
    if (byId('apply-account').disabled) event.preventDefault();
});
accountDialog.addEventListener('close', schedulePoll);
accountForm.addEventListener('submit', async event => {
    event.preventDefault();
    const submit = byId('apply-account');
    if (submit.disabled) return;
    submit.disabled = true;
    byId('cancel-account').disabled = true;
    message('account-error');

    try {
        await stopCycle();
        const account = accountForm.elements.account.value.trim();
        const summary = await api.read('summary', account);
        accountDialog.close();
        openMonitor(account, summary);
    } catch (error) {
        if (api.signedIn) message('account-error', error.message);
        else dropSession('Your session has expired. Sign in again.');
    } finally {
        submit.disabled = false;
        byId('cancel-account').disabled = false;
    }
});

byId('filters').addEventListener('submit', event => {
    event.preventDefault();
    filter(byId('query').value.trim(), byId('status').value);
});
byId('status').addEventListener('change', () => filter(state.query, byId('status').value));
byId('query').addEventListener('input', () => {
    if (!byId('query').value && state.query) filter('', state.status);
});
byId('clear').addEventListener('click', () => {
    filter('', '');
    byId('query').focus();
});
for (const button of document.querySelectorAll('[data-status]')) {
    button.addEventListener('click', () => filter('', button.dataset.status));
}
for (const [id, field, step] of [
    ['previous', 'page', -1], ['next', 'page', 1],
    ['http-previous', 'httpPage', -1], ['http-next', 'httpPage', 1],
    ['activity-previous', 'activityPage', -1], ['activity-next', 'activityPage', 1],
]) {
    byId(id).addEventListener('click', () => {
        const pages = field === 'page' ? state.events?.meta : field === 'httpPage' ? state.detail?.http : state.detail?.activity;
        if (!pages) return;
        state[field] = Math.min(pages.last_page, Math.max(1, state[field] + step));
        void update(true);
    });
}

byId('back').addEventListener('click', () => {
    const button = byId('rows').querySelector('[aria-pressed="true"]');
    (button ?? byId('query')).focus();
    byId('list').scrollIntoView({block: 'start'});
});
for (const button of document.querySelectorAll('[data-tab]')) {
    button.addEventListener('click', () => showTab(button.dataset.tab));
}
byId('copy').addEventListener('click', async () => {
    const id = state.detail?.data.event_id;
    if (!id) return;
    try {
        await navigator.clipboard.writeText(id);
        announce('Event ID copied');
    } catch {
        const range = document.createRange();
        range.selectNodeContents(byId('identifier'));
        window.getSelection()?.removeAllRanges();
        window.getSelection()?.addRange(range);
        announce('Event ID selected for copying');
    }
});

byId('refresh').addEventListener('click', () => { void update(); });
byId('live').addEventListener('click', () => {
    state.live = !state.live;
    byId('live').setAttribute('aria-checked', String(state.live));
    if (state.live) void update();
    else clearTimeout(pollTimer);
});
document.addEventListener('visibilitychange', () => {
    if (document.hidden) clearTimeout(pollTimer);
    else if (state.live) void update();
});

const statusDescriptions = {
    pending: 'Queue the saved event for background processing.',
    failed: 'Hold this event for review. It will stay failed until an operator acts.',
    processed: 'Record the demo payment now and queue its notification if enabled. This is final.',
};

function showStatusNote() {
    byId('status-note').textContent = statusDescriptions[eventForm.elements.status.value];
}

function openEditor(record = null) {
    if (state.retrying || !state.summary?.can_manage) return;
    if (record && (record.archived_at || record.status === 'processed' || record.id !== state.eventId)) return;
    stopCycle();
    clearTimeout(toastTimer);
    byId('toast').textContent = '';
    editingEvent = record;
    eventForm.reset();
    byId('payment-fields').disabled = Boolean(record);
    byId('payment-fields').hidden = Boolean(record);
    byId('editor-title').textContent = record ? 'Change status' : 'New event';
    byId('editor-context').textContent = record
        ? record.event_id + ' · Currently ' + record.status
        : state.account + ' · payment.succeeded · Demo only';
    byId('status-label').textContent = record ? 'New status' : 'Initial status';
    byId('save-event').textContent = record ? 'Change status' : 'Create event';
    byId('save-event').disabled = false;
    message('editor-error');
    const select = eventForm.elements.status;
    select.replaceChildren();
    for (const name of Object.keys(statusDescriptions)) {
        if (name !== record?.status) select.add(new Option(name[0].toUpperCase() + name.slice(1), name));
    }
    if (!record) eventForm.elements.event_id.value = 'demo_' + crypto.randomUUID().replaceAll('-', '').slice(0, 12);
    showStatusNote();
    editor.showModal();
    if (record) select.focus();
    else eventForm.elements.event_id.select();
}

byId('new-event').addEventListener('click', () => openEditor());
byId('change-status').addEventListener('click', () => openEditor(state.detail.data));
eventForm.elements.status.addEventListener('change', showStatusNote);
byId('cancel-editor').addEventListener('click', () => editor.close());
editor.addEventListener('cancel', event => {
    if (state.retrying) event.preventDefault();
});
editor.addEventListener('close', () => {
    editingEvent = null;
    if (!cycle) schedulePoll();
});

eventForm.addEventListener('submit', async event => {
    event.preventDefault();
    const record = editingEvent;
    const save = byId('save-event');
    if (!editor.open || save.disabled || state.retrying) return;
    const fields = Object.fromEntries(new FormData(eventForm));
    state.retrying = true;
    save.disabled = true;
    byId('cancel-editor').disabled = true;
    message('editor-error');
    let refresh = false;
    try {
        await stopCycle();
        const result = record
            ? await api.changeStatus(state.account, record, fields.status)
            : await api.createEvent(state.account, {...fields, amount_cents: Number(fields.amount_cents)});
        const saved = result.data;
        if (!record) {
            Object.assign(state, {query: '', status: '', page: 1, events: null});
            byId('query').value = '';
            byId('status').value = '';
        }
        Object.assign(state, {
            eventId: saved.id, activityPage: 1, httpPage: 1, detailMissing: false,
            chooseFromList: false, detail: {data: saved}, queuedId: null, verifyRetryId: null,
        });
        showTab('activity');
        editor.close();
        announce((record ? 'Status changed · ' : 'Event created · ') + saved.event_id);
        refresh = true;
    } catch (error) {
        if (!api.signedIn) {
            dropSession('Your session has expired. Sign in again.');
        } else if (error.status === 403 || (record && [404, 409].includes(error.status))) {
            editor.close();
            announce(error.message);
            refresh = true;
        } else if (error.status === 409) {
            message('editor-error', 'That ID already exists. Choose another ID or search for it in Events.');
            eventForm.elements.event_id.focus();
        } else if (!error.status || error.status >= 500) {
            message('editor-error', 'The result is unknown. Check this event ID before submitting again.');
        } else {
            message('editor-error', error.message);
        }
    } finally {
        state.retrying = false;
        save.disabled = false;
        byId('cancel-editor').disabled = false;
        if (refresh) {
            render();
            void update(true);
            if (!record && mobile.matches) focusDetail();
        }
    }
});

const actions = {
    retry: ['Retry processing', 'Queue another attempt using the saved event. The worker records the result in Activity.', 'Retry queued'],
    redeliver: ['Redeliver', 'Send another HTTP notification with the same idempotency key. The payment stays processed.', 'Redelivery queued'],
    archive: ['Archive', 'Move this event out of the active list. The history stays available in Archived. You can restore it later.', 'Archived'],
    restore: ['Restore', 'Return this event to the active list. No payment or notification will run.', 'Restored'],
};

function canAct(action) {
    return !state.retrying && state.detail && state.detail.data.id === state.eventId
        && state.verifyRetryId !== state.eventId && !byId(action).hidden && !byId(action).disabled;
}

for (const [action, [title, description]] of Object.entries(actions)) {
    byId(action).addEventListener('click', () => {
        if (!canAct(action)) return;
        stopCycle();
        const record = state.detail.data;
        confirmationTarget = {action, account: state.account, id: record.id, externalId: record.event_id, generation: record.delivery_generation};
        byId('confirm-id').textContent = record.event_id;
        byId('retry-title').textContent = title + '?';
        byId('confirm-description').textContent = description;
        byId('confirm-action').textContent = title;
        byId('confirm-action').value = action;
        confirmation.returnValue = '';
        confirmation.showModal();
    });
}

confirmation.addEventListener('close', async () => {
    const target = confirmationTarget;
    confirmationTarget = null;
    if (!target || confirmation.returnValue !== target.action || !canAct(target.action) || target.id !== state.eventId) {
        if (target && canAct(target.action)) byId(target.action).focus({preventScroll: true});
        schedulePoll();
        return;
    }

    state.retrying = true;
    state.verifyRetryId = target.id;
    byId('active-account').disabled = true;
    byId('sign-out').disabled = true;
    byId('refresh').disabled = true;
    let outcome = '';
    render();

    try {
        await stopCycle();
        const result = await api.act(target.action, target.account, target.id, target.generation);
        if (target.action === 'retry' && result.status === 'pending') state.queuedId = target.id;
        if (state.eventId === target.id) {
            state.activityPage = state.httpPage = 1;
            showTab(target.action === 'redeliver' ? 'http' : 'activity');
        }
        render();
        announce(actions[target.action][2] + ' · ' + target.externalId);
    } catch (error) {
        if (!api.signedIn) {
            dropSession('Your session has expired. Sign in again.');
        } else if (!error.status || error.status >= 500) {
            outcome = 'The result is unknown. Refresh the event before acting again.';
        } else {
            outcome = error.message;
        }
    } finally {
        state.retrying = false;
        byId('refresh').disabled = false;
        byId('active-account').disabled = false;
        byId('sign-out').disabled = false;
        if (state.account === target.account) {
            await update();
            if (outcome && state.account === target.account) announce(outcome);
        }
    }
});

const root = document.documentElement;
const theme = byId('theme');
function setTheme(dark) {
    root.classList.toggle('dark', dark);
    theme.setAttribute('aria-pressed', String(dark));
    theme.replaceChildren(icon(dark ? 'sun' : 'moon'));
}
const themePreference = 'test-company-webhooks-theme';
try { setTheme(localStorage.getItem(themePreference) === 'dark'); } catch { setTheme(false); }
theme.addEventListener('click', () => {
    const dark = !root.classList.contains('dark');
    setTheme(dark);
    try { localStorage.setItem(themePreference, dark ? 'dark' : 'light'); } catch { /* This preference is optional. */ }
});
byId('presentation').addEventListener('click', () => {
    const enabled = document.body.classList.toggle('frame');
    byId('presentation').setAttribute('aria-pressed', String(enabled));
});
