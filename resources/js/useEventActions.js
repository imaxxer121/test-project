import { computed, nextTick, ref } from 'vue';
import { eventActions } from './presentation.js';

export const actions = {
    retry: ['Retry processing', 'Queue another attempt using the saved event. The worker records the result in Activity.', 'Retry queued'],
    redeliver: ['Redeliver', 'Send another HTTP notification with the same idempotency key. The payment stays processed.', 'Redelivery queued'],
    archive: ['Archive', 'Move this event out of the active list. The history stays available in Archived. You can restore it later.', 'Archived'],
    restore: ['Restore', 'Return this event to the active list. No payment or notification will run.', 'Restored'],
};

export function useEventActions(api, monitor, expire, focusNew) {
    const {state, stopCycle, schedulePoll, announce, choose, update} = monitor;
    const error = ref('');
    const record = computed(() => state.detail?.data);
    const queued = computed(() => !!record.value && record.value.id === state.queuedId);
    const status = computed(() => queued.value && record.value.status === 'failed' ? 'pending' : record.value?.status);
    const allowed = computed(() => eventActions(record.value, state.summary, status.value));
    const locked = computed(() => state.saving || state.eventId === state.verifyRetryId);
    const confirmation = computed(() => Object.hasOwn(actions, state.dialog) ? state.dialog : '');
    const editing = computed(() => state.dialog === 'changeStatus' ? record.value : null);

    function open(action) {
        if (state.saving || state.dialog) return;
        if (action === 'create' && !state.summary?.can_manage) return;
        if (!['create', 'account'].includes(action) && (locked.value || !allowed.value[action])) return;
        stopCycle();
        announce('');
        error.value = '';
        state.dialog = action;
    }

    function cancel() {
        if (state.saving) return;
        const target = confirmation.value;
        state.dialog = '';
        if (target) nextTick(() => document.getElementById(target)?.focus({preventScroll: true}));
        schedulePoll();
    }

    async function save(fields) {
        if (state.saving || !['create', 'changeStatus'].includes(state.dialog)) return;
        const original = editing.value;
        state.saving = true;
        error.value = '';
        try {
            await stopCycle();
            const {data} = original
                ? await api.changeStatus(state.account, original, fields.status)
                : await api.createEvent(state.account, fields);
            if (!original) Object.assign(state, {query: '', status: '', page: 1, events: null});
            Object.assign(state, {dialog: '', saving: false, queuedId: null, verifyRetryId: null});
            choose(data.id, data);
            announce((original ? 'Status changed · ' : 'Event created · ') + data.event_id);
            if (!original) nextTick(focusNew);
        } catch (failure) {
            state.saving = false;
            if (!api.signedIn) {
                expire();
            } else if (failure.status === 403 || (original && [404, 409].includes(failure.status))) {
                state.dialog = '';
                announce(failure.message);
                void update(true);
            } else if (failure.status === 409) {
                error.value = 'That ID already exists. Choose another ID or search for it in Events.';
            } else if (!failure.status || failure.status >= 500) {
                error.value = 'The result is unknown. Check this event ID before submitting again.';
            } else {
                error.value = failure.message;
            }
        }
    }

    async function confirm() {
        const action = confirmation.value;
        const target = record.value;
        if (!action || locked.value || !allowed.value[action] || target.id !== state.eventId) return;
        state.saving = true;
        state.dialog = '';
        state.verifyRetryId = target.id;
        let outcome = '';
        try {
            await stopCycle();
            const result = await api.act(action, state.account, target.id, target.delivery_generation);
            if (action === 'retry' && result.status === 'pending') state.queuedId = target.id;
            if (state.eventId === target.id) {
                state.activityPage = state.httpPage = 1;
                state.tab = action === 'redeliver' ? 'http' : 'activity';
            }
            announce(actions[action][2] + ' · ' + target.event_id);
        } catch (failure) {
            if (!api.signedIn) return expire();
            outcome = !failure.status || failure.status >= 500
                ? 'The result is unknown. Refresh the event before acting again.'
                : failure.message;
        } finally {
            state.saving = false;
            await update();
            if (outcome && state.account) announce(outcome);
        }
    }

    return {error, record, queued, status, allowed, locked, confirmation, editing, open, cancel, save, confirm};
}
