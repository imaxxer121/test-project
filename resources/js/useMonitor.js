import { onMounted, onUnmounted, reactive } from 'vue';

const pollInterval = 10000;

function initialState(account) {
    return {
        account, eventId: null, query: '', status: '', page: 1, activityPage: 1, httpPage: 1,
        summary: null, events: null, detail: null, detailMissing: false, tab: 'activity',
        lastUpdate: null, queuedId: null, verifyRetryId: null, chooseFromList: true,
        feedback: '', toast: '', dialog: '', saving: false, loading: false,
    };
}

export function useMonitor(api, expire, focusAccount) {
    const state = reactive({...initialState(''), live: true});
    let cycle = null;
    let refreshRequested = false;
    let pollTimer;
    let toastTimer;
    let nextPollDelay = pollInterval;

    function announce(text) {
        clearTimeout(toastTimer);
        state.toast = text;
        if (text) toastTimer = setTimeout(() => { state.toast = ''; }, 5000);
    }

    function reset(account) {
        stopCycle();
        clearTimeout(toastTimer);
        nextPollDelay = pollInterval;
        Object.assign(state, initialState(account));
    }

    function stopCycle() {
        clearTimeout(pollTimer);
        refreshRequested = false;
        cycle?.controller.abort();
        return cycle?.done;
    }

    function schedulePoll() {
        clearTimeout(pollTimer);
        if (!state.live || !state.account || document.hidden || state.dialog || state.saving) return;
        pollTimer = setTimeout(update, nextPollDelay);
    }

    function update(replace = false) {
        clearTimeout(pollTimer);
        if (!state.account || state.dialog || state.saving) return;

        if (cycle) {
            if (replace) {
                refreshRequested = true;
                cycle.controller.abort();
            }
            return cycle.done;
        }

        const current = {controller: new AbortController()};
        cycle = current;
        state.loading = true;
        current.done = load(current.controller.signal).finally(() => {
            cycle = null;
            state.loading = false;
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
        if (!state.lastUpdate) state.feedback = 'Loading webhook events…';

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
            expire();
            return;
        }
        if (failures.some(error => error.status === 403)) {
            reset('');
            history.replaceState({account: ''}, '');
            state.feedback = 'Access to the account was lost. Choose an authorized account to continue.';
            focusAccount();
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
                state.tab = 'activity';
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
            state.feedback = '';
        } else {
            const warning = state.lastUpdate && failures.some(error => !error.status || error.status === 429 || error.status >= 500)
                ? ' Showing the last available data.'
                : '';
            state.feedback = failures[0].message + warning;
        }
    }

    function choose(eventId, record = null) {
        Object.assign(state, {
            eventId, detail: record ? {data: record} : null, detailMissing: false,
            activityPage: 1, httpPage: 1, chooseFromList: false, tab: 'activity',
        });
        void update(true);
    }

    function filter(query, status) {
        Object.assign(state, {query, status, page: 1, chooseFromList: true});
        void update(true);
    }

    function page(field, number) {
        state[field] = number;
        void update(true);
    }

    function onVisibility() {
        if (document.hidden || !state.live) clearTimeout(pollTimer);
        else void update();
    }

    function toggleLive() {
        state.live = !state.live;
        onVisibility();
    }

    onMounted(() => document.addEventListener('visibilitychange', onVisibility));
    onUnmounted(() => {
        document.removeEventListener('visibilitychange', onVisibility);
        state.live = false;
        stopCycle();
        clearTimeout(toastTimer);
    });

    return {state, choose, filter, page, toggleLive, announce, update, reset, stopCycle, schedulePoll};
}
