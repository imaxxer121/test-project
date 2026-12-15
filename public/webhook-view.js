const paths = {
    plus: 'M12 4v16M4 12h16',
    box: 'M3 6.5 12 2l9 4.5V17l-9 5-9-5ZM3 6.5 12 12l9-5.5M12 12v10M7 4.5l9 5',
    video: 'M4 5h10q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V7q0-2 2-2ZM16 10l6-4v12l-6-4',
    refresh: 'M20 10a8 8 0 0 0-14-4L3 9m0-5v5h5m-4 5a8 8 0 0 0 14 4l3-3m0 5v-5h-5',
    reset: 'M3 5v5h5M3 10a9 9 0 1 1 1 7',
    moon: 'M21 14A9 9 0 0 1 10 3a9.1 9.1 0 1 0 11 11Z',
    sun: 'M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5',
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0Zm-2 5 6 6',
    enter: 'M20 5v10H4m5-5-5 5 5 5',
    copy: 'M9 9h12v12H9ZM15 5V3H3v12h2',
    arrow: 'm9 6 6 6-6 6',
    history: 'M3 5v5h5M3 10a9 9 0 1 1 1 7M12 7v5l3 2',
    code: 'm7 6-6 6 6 6m10-12 6 6-6 6M14 4l-4 16',
    alert: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v6m0 4v-.5',
    cross: 'M6 6l12 12M6 18 18 6',
    done: 'm4 12 5 5L20 6',
    inbox: 'M3 12l3-8h12l3 8v8H3ZM3 12h5l2 3h4l2-3h5',
    clock: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v5l3 2',
};

const statuses = {processed: 'Processed', pending: 'Pending', failed: 'Failed'};
const allowedFields = ['id', 'event_id', 'type', 'status', 'last_error', 'received_at', 'processed_at'];
const activities = {
    'manual_create:pending': ['pending', 'plus', 'Event created · Pending'],
    'manual_create:failed': ['failed', 'plus', 'Event created · Failed'],
    'manual_create:processed': ['processed', 'plus', 'Event created · Processed'],
    'manual_status:pending_to_failed': ['failed', 'alert', 'Status changed · Pending → Failed'],
    'manual_status:pending_to_processed': ['processed', 'done', 'Status changed · Pending → Processed'],
    'manual_status:failed_to_processed': ['processed', 'done', 'Status changed · Failed → Processed'],
    'manual_status:failed_to_pending': ['pending', 'history', 'Status changed · Failed → Pending'],
    'delivery:accepted': ['processed', 'inbox', 'Delivery accepted'],
    'delivery:duplicate': ['neutral', 'copy', 'Duplicate ignored'],
    'delivery:conflict': ['failed', 'alert', 'Delivery conflict'],
    'processing:retry_scheduled': ['pending', 'clock', 'Automatic retry scheduled'],
    'processing:failed': ['failed', 'alert', 'Processing failed'],
    'processing:processed': ['processed', 'done', 'Processing complete'],
    'notification:queued': ['neutral', 'clock', 'Notification queued'],
    'notification:delivered': ['processed', 'done', 'Notification delivered'],
    'notification:retry_scheduled': ['pending', 'clock', 'HTTP retry scheduled'],
    'notification:failed': ['failed', 'alert', 'Notification failed'],
    'redelivery:queued': ['accent', 'reset', 'Manual redelivery queued'],
    'archive:archived': ['neutral', 'box', 'Event archived'],
    'archive:restored': ['accent', 'reset', 'Event restored'],
    'manual_retry:queued': ['accent', 'reset', 'Manual retry queued'],
};
const errorTitles = {
    marked_failed_by_operator: 'Marked as failed by an operator',
    demo_dependency_unavailable: 'Dependency unavailable',
    processing_unavailable: 'Processing unavailable',
};
const dateFormat = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'UTC', day: '2-digit', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
});
const utcTime = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'UTC', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
});

export const byId = id => document.getElementById(id);

export function icon(name) {
    const namespace = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(namespace, 'svg');
    const path = document.createElementNS(namespace, 'path');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    path.setAttribute('d', paths[name]);
    svg.append(path);
    return svg;
}

export function timeLabel(date) {
    return utcTime.format(date) + ' UTC';
}

export function message(id, value = '') {
    const node = byId(id);
    node.textContent = value;
    node.hidden = !value;
}

function text(id, value) {
    const node = byId(id);
    if (node.textContent !== String(value)) node.textContent = value;
}

function add(parent, tag, value, className) {
    const child = document.createElement(tag);
    child.textContent = value;
    if (className) child.className = className;
    parent.append(child);
    return child;
}

function timestamp(parent, value, zoneLabel = true) {
    // Activity uses Laravel's UTC database timestamp, while the resource uses ISO 8601.
    const sqlDate = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value ?? '');
    const date = new Date(sqlDate ? value.replace(' ', 'T') + 'Z' : value ?? '');
    if (!Number.isFinite(date.getTime())) return add(parent, 'span', '—');
    const fullDate = dateFormat.format(date) + ' UTC';
    const node = add(parent, 'time', zoneLabel ? fullDate : utcTime.format(date), 'mono');
    node.dateTime = date.toISOString();
    if (!zoneLabel) {
        node.title = fullDate;
        node.setAttribute('aria-label', fullDate);
    }
    return node;
}

function setStatus(node, status) {
    node.textContent = statuses[status] ?? 'Unknown';
    node.className = 'pill ' + (Object.hasOwn(statuses, status) ? status : 'neutral');
}

export function showSummary(summary, status) {
    const counts = summary?.counts;
    const archived = document.querySelector('#status option[value="archived"]');
    archived.textContent = 'Archived' + (summary ? ' (' + summary.archived + ')' : '');
    const total = counts ? counts.processed + counts.pending + counts.failed : 0;
    text('count-all', counts ? total : '—');
    for (const name of Object.keys(statuses)) text('count-' + name, counts?.[name] ?? '—');

    const processed = total ? 100 * counts.processed / total : 0;
    const pending = total ? processed + 100 * counts.pending / total : 0;
    byId('ring').style.background = total
        ? `conic-gradient(#15a780 0 ${processed}%, #e6a024 ${processed}% ${pending}%, #e25669 ${pending}% 100%)`
        : '';
    for (const control of document.querySelectorAll('[data-status]')) {
        control.setAttribute('aria-pressed', String(control.dataset.status === status));
    }
}

let lastRows = '';

export function showEvents(events, state, onSelect) {
    const data = events?.data ?? [];
    const rows = byId('rows');
    const rowSignature = JSON.stringify([data, state.eventId]);
    if (lastRows !== rowSignature) {
        lastRows = rowSignature;
        const focusId = document.activeElement?.dataset.eventId;
        rows.replaceChildren();
        let focus;

        for (const event of data) {
            const row = rows.insertRow();
            const isSelected = state.eventId === event.id;
            row.dataset.active = String(isSelected);
            const button = add(row.insertCell(), 'button', event.event_id, 'id mono event-id');
            button.type = 'button';
            button.title = event.event_id;
            button.dataset.eventId = event.id;
            button.setAttribute('aria-pressed', String(isSelected));
            if (focusId === button.dataset.eventId) focus = button;

            const type = row.insertCell();
            type.className = 'evtype';
            type.textContent = event.type;
            const received = row.insertCell();
            received.className = 'received';
            timestamp(received, event.received_at, false);
            setStatus(add(row.insertCell(), 'span', ''), event.status);
            row.insertCell().append(icon('arrow'));
            row.addEventListener('click', () => onSelect(event.id));
        }

        if (focusId) (focus ?? byId('query')).focus({preventScroll: true});
    }

    const meta = events?.meta;
    byId('empty').hidden = !events || data.length > 0;
    const filtered = Boolean(state.query || state.status);
    const recovered = state.status === 'failed' && state.detail?.data.status === 'processed';
    text('empty-heading', recovered ? 'No failed events in this view' : filtered ? 'No matching events' : 'No events yet');
    const help = state.eventId ? 'The selected event is still open in the details panel.' : 'Check the exact event ID or clear your filters.';
    text('empty-message', filtered ? help : 'New deliveries will appear here.');
    byId('clear').hidden = !filtered;
    text('total', meta?.from ? `${meta.from}–${meta.to} of ${meta.total} events` : '0 events');
    text('page', meta ? `Page ${meta.current_page} of ${meta.last_page}` : 'Page 1');
    byId('previous').disabled = !meta || meta.current_page <= 1;
    byId('next').disabled = !meta || meta.current_page >= meta.last_page;
}

export function showTab(tab) {
    byId('activity').hidden = tab !== 'activity';
    byId('raw').hidden = tab !== 'json';
    byId('http').hidden = tab !== 'http';
    for (const button of document.querySelectorAll('[data-tab]')) {
        button.setAttribute('aria-pressed', String(button.dataset.tab === tab));
    }
}

let lastActivity = '';
let lastNoticeIcon;

export function showDetail(detail, {eventId, canRetry, retrying, queuedId, detailMissing, summary, verifyRetryId}) {
    const record = detail?.data;
    const controlsFocus = document.activeElement === byId('retry');
    byId('selected').hidden = !record;
    byId('selection').hidden = Boolean(record);
    byId('back').hidden = !eventId;

    if (!record) {
        text('selection-heading', detailMissing ? 'Event unavailable' : eventId ? 'Loading event' : 'Select an event');
        text('selection-message', detailMissing ? 'Select another event or refresh to check again.' : eventId ? 'Fetching event activity.' : 'Its delivery and processing history will appear here.');
        byId('history').replaceChildren();
        byId('http-log').replaceChildren();
        text('delivery-status', '');
        lastHttp = '';
        text('identifier', '');
        text('event-type', '');
        text('badge', '');
        text('notice-title', '');
        text('notice-message', '');
        text('notice-code', '');
        byId('retry').hidden = true;
        text('json', '');
        lastActivity = '';
        return;
    }

    text('identifier', record.event_id);
    text('event-type', record.type);
    const queued = record.id === queuedId;
    const status = queued && record.status === 'failed' ? 'pending' : record.status;
    setStatus(byId('badge'), status);
    const retry = byId('retry');
    const archived = Boolean(record.archived_at);
    const pending = status === 'pending' || record.delivery_status === 'pending';
    retry.hidden = archived || !canRetry || status !== 'failed';
    byId('change-status').hidden = !summary?.can_manage || archived || status === 'processed'
        || (status === 'failed' && !summary.can_retry);
    byId('redeliver').hidden = archived || !summary?.can_redeliver || pending || status !== 'processed';
    byId('archive').hidden = archived || !summary?.can_archive || pending;
    byId('restore').hidden = !archived || !summary?.can_archive;
    for (const id of ['redeliver', 'archive', 'restore', 'change-status']) {
        byId(id).disabled = retrying || record.id === verifyRetryId;
    }
    const delivery = {pending: 'Sending…', delivered: 'Delivered', failed: 'Delivery failed'};
    const label = delivery[record.delivery_status] ?? 'Not sent';
    text('delivery-status', (archived ? 'Archived · ' : '') + 'HTTP · ' + label);
    byId('delivery-status').classList.toggle('form-error', record.delivery_status === 'failed');
    showHttp(detail.http);
    retry.disabled = retrying;
    if (controlsFocus && retry.hidden) byId('copy').focus({preventScroll: true});

    let notice = ['clock', 'Waiting for processing', 'The event is saved and waiting for the worker.'];
    if (status === 'failed') {
        const reason = errorTitles[record.last_error] ?? 'Processing failed';
        notice = ['alert', reason, 'The event was saved, but processing did not complete.'];
    } else if (status === 'processed') {
        notice = ['done', 'Processing complete', 'The saved event was processed successfully.'];
    } else if (queued) {
        notice = ['clock', 'Retry queued', 'Waiting for the worker to process the saved event.'];
    }

    byId('notice').className = 'notice ' + (Object.hasOwn(statuses, status) ? status : 'neutral');
    if (lastNoticeIcon !== notice[0]) byId('notice-icon').replaceChildren(icon(notice[0]));
    lastNoticeIcon = notice[0];
    text('notice-title', notice[1]);
    text('notice-message', notice[2]);
    message('notice-code', status === 'failed' ? record.last_error : '');
    text('json', JSON.stringify(Object.fromEntries(allowedFields.filter(field => Object.hasOwn(record, field)).map(field => [field, record[field]])), null, 2));
    showActivity(detail.activity);
}

function showActivity(activity) {
    const data = activity?.data ?? [];
    const history = byId('history');
    const signature = JSON.stringify(data);
    if (lastActivity !== signature) {
        lastActivity = signature;
        history.replaceChildren();
        if (!data.length) add(history, 'li', 'No activity yet.', 'soft');

        for (const item of data) {
            const description = activities[item.kind + ':' + item.outcome] ?? ['neutral', 'history', 'Event activity'];
            const row = add(history, 'li', '');
            add(row, 'span', '', 'iconbox ' + description[0]).append(icon(description[1]));
            const content = add(row, 'div', '', 'logline');
            const heading = add(content, 'div', '', 'between');
            add(heading, 'strong', description[2]);
            timestamp(heading, item.created_at);
            const details = [];
            if (item.generation) details.push('Run ' + item.generation);
            if (item.attempt) details.push('Attempt ' + item.attempt);
            if (item.error_code) details.push(item.error_code);
            if (details.length) add(content, 'small', details.join(' · '));
        }
    }

    byId('activity-pages').hidden = !activity || activity.last_page <= 1;
    if (!activity) return;
    text('activity-page', `Page ${activity.current_page} of ${activity.last_page}`);
    byId('activity-previous').disabled = activity.current_page <= 1;
    byId('activity-next').disabled = activity.current_page >= activity.last_page;
}

let lastHttp = '';

function showHttp(http) {
    const log = byId('http-log');
    const data = http?.data ?? [];
    const signature = JSON.stringify(data);
    if (signature !== lastHttp) {
        lastHttp = signature;
        log.replaceChildren();
        if (!data.length) add(log, 'li', 'No HTTP attempts recorded.', 'soft');
        for (const row of data) {
            const item = add(log, 'li', '');
            const heading = add(item, 'div', '', 'between');
            const outbound = row.direction === 'outbound';
            const attempt = (outbound ? 'Outbound · Run ' + row.generation : 'Inbound') + ' · Attempt ' + row.attempt;
            add(heading, 'strong', attempt);
            timestamp(heading, row.created_at);
            const status = row.status ? 'HTTP ' + row.status : row.error_code ? 'No response' : 'In progress';
            const duration = row.duration_ms == null ? '' : row.duration_ms + ' ms';
            add(item, 'p', [status, duration, row.error_code].filter(Boolean).join(' · '), row.error_code ? 'form-error' : 'soft');
            add(item, 'code', row.method + ' ' + row.address);
            add(item, 'small', 'Attempt ID · ' + row.attempt_id, 'soft');
            add(item, 'code', 'Request  ' + row.request_preview);
            add(item, 'code', 'Response ' + (row.response_preview ?? '—'));
        }
    }
    byId('http-pages').hidden = !http || http.last_page <= 1;
    if (!http) return;
    text('http-page', 'Page ' + http.current_page + ' of ' + http.last_page);
    byId('http-previous').disabled = http.current_page <= 1;
    byId('http-next').disabled = http.current_page >= http.last_page;
}