export const statuses = {processed: 'Processed', pending: 'Pending', failed: 'Failed'};
const allowedFields = ['id', 'event_id', 'type', 'status', 'last_error', 'received_at', 'processed_at'];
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

export function timeLabel(date) {
    return utcTime.format(date) + ' UTC';
}

export function timestamp(value) {
    // Activity uses Laravel's UTC database timestamp, while the resource uses ISO 8601.
    const sqlDate = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value ?? '');
    const date = new Date(sqlDate ? value.replace(' ', 'T') + 'Z' : value ?? '');
    if (!Number.isFinite(date.getTime())) return null;

    return {
        iso: date.toISOString(),
        full: dateFormat.format(date) + ' UTC',
        short: utcTime.format(date),
    };
}

export function eventJson(record) {
    if (!record) return '';
    const fields = allowedFields.filter(field => Object.hasOwn(record, field));
    return JSON.stringify(Object.fromEntries(fields.map(field => [field, record[field]])), null, 2);
}

export function eventNotice(record, status, queued) {
    if (status === 'failed') {
        const reason = errorTitles[record.last_error] ?? 'Processing failed';
        return ['alert', reason, 'The event was saved, but processing did not complete.'];
    }
    if (status === 'processed') {
        return ['done', 'Processing complete', 'The saved event was processed successfully.'];
    }
    if (queued) return ['clock', 'Retry queued', 'Waiting for the worker to process the saved event.'];
    return ['clock', 'Waiting for processing', 'The event is saved and waiting for the worker.'];
}

export function eventActions(record, summary, status) {
    if (!record || !summary) return {};
    if (record.archived_at) return {restore: summary.can_archive};

    const pending = status === 'pending' || record.delivery_status === 'pending';
    return {
        changeStatus: summary.can_manage && (status === 'pending' || (status === 'failed' && summary.can_retry)),
        retry: summary.can_retry && status === 'failed',
        redeliver: summary.can_redeliver && !pending && status === 'processed',
        archive: summary.can_archive && !pending,
    };
}
