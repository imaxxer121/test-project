import assert from 'node:assert/strict';
import test from 'node:test';
import { eventActions, eventJson, eventNotice, timestamp } from '../../resources/js/presentation.js';

const operator = {can_manage: true, can_archive: true, can_retry: true, can_redeliver: true};
const visible = (status, event = {}, permissions = operator) => {
    const actions = eventActions(event, permissions, status);
    return Object.keys(actions).filter(key => actions[key]);
};

test('the event preview includes only the public support fields', () => {
    const event = {id: 7, event_id: 'demo_sample_7', status: 'processed', internal: 'hidden', generation: 1};
    assert.deepEqual(JSON.parse(eventJson(event)), {id: 7, event_id: 'demo_sample_7', status: 'processed'});
    assert.equal(eventJson(null), '');
});

test('activity and resource timestamps represent the same instant in UTC', () => {
    const activity = timestamp('2026-12-15 00:03:05');
    assert.deepEqual(activity, timestamp('2026-12-15T01:03:05+01:00'));
    assert.equal(activity.short, '00:03:05');
    assert.match(activity.full, /15 Dec 2026.*00:03:05 UTC$/);
    assert.equal(timestamp(null), null);
});

test('only a failed event offers processing retry', () => {
    assert.deepEqual(visible('failed'), ['changeStatus', 'retry', 'archive']);
    assert.deepEqual(visible('pending'), ['changeStatus']);
    assert.deepEqual(visible('processed'), ['redeliver', 'archive']);
    assert.deepEqual(visible('processed', {delivery_status: 'pending'}), []);
});

test('the archive only offers restore and readers see no mutations', () => {
    assert.deepEqual(visible('failed', {archived_at: '2026-12-15'}), ['restore']);
    for (const status of ['processed', 'failed', 'pending']) {
        assert.deepEqual(visible(status, {}, {}), []);
    }
    assert.deepEqual(visible('failed', {}, {can_manage: true}), []);
});

test('the pending retry notice cannot be mistaken for completed work', () => {
    assert.equal(eventNotice({}, 'pending', true)[1], 'Retry queued');
    assert.equal(eventNotice({}, 'processed', false)[1], 'Processing complete');
});
