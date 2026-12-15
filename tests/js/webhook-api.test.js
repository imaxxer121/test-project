import assert from 'node:assert/strict';
import test from 'node:test';
import { WebhookApi } from '../../resources/js/webhook-api.js';

function client(t, onRequest) {
    globalThis.location = {origin: 'http://127.0.0.1'};
    t.after(() => { delete globalThis.location; });
    t.mock.method(globalThis, 'fetch', async (url, init) => {
        assert.equal(url.origin, location.origin);
        if (url.pathname === '/login') {
            assert.equal(init.headers['X-Monitor-Session'], '1');
            return Response.json({access_token: 'demo', expires_in: 300});
        }
        return onRequest(url.pathname, init);
    });
    return new WebhookApi({
        login: '/login', refresh: '/refresh', events: '/__account__/events',
        changeStatus: '/__account__/events/__event__/status',
    });
}

test('concurrent reads share a single renewal and retry with the new session', async t => {
    let renewals = 0;
    const api = client(t, (path, {headers}) => {
        if (path === '/refresh') {
            assert.equal(headers['X-Monitor-Session'], '1');
            renewals++;
            return Response.json({access_token: 'renewed', expires_in: 300});
        }
        assert.equal(path, '/demo-account/events');
        if (headers.Authorization === 'Bearer demo') return new Response(null, {status: 401});
        assert.equal(headers.Authorization, 'Bearer renewed');
        return Response.json({data: []});
    });
    await api.signIn('reader@example.test', 'demo');
    const read = () => api.read('events', 'demo-account');
    const results = await Promise.all([read(), read(), read()]);
    assert.equal(renewals, 1);
    assert.deepEqual(results, [{data: []}, {data: []}, {data: []}]);
});

test('a status change includes its original version and is never silently replayed', async t => {
    let writes = 0;
    const api = client(t, (path, init) => {
        if (path === '/refresh') return Response.json({access_token: 'renewed', expires_in: 300});
        assert.equal(path, '/demo-account/events/8/status');
        assert.equal(init.method, 'PATCH');
        assert.deepEqual(JSON.parse(init.body), {status: 'pending', expected_status: 'failed', generation: 3});
        writes++;
        return new Response(null, {status: 401});
    });
    await api.signIn('operator@example.test', 'demo');
    const event = {id: 8, status: 'failed', generation: 3};
    await assert.rejects(api.changeStatus('demo-account', event, 'pending'), {status: 409});
    assert.equal(writes, 1);
    assert.equal(api.signedIn, true);
});
