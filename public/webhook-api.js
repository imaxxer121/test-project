const messages = {
    401: 'Your session has expired. Sign in again.',
    403: 'You do not have access to this account or action.',
    404: 'The requested event is no longer available.',
    409: 'The event changed. Review its current state and try again.',
    422: 'Check the values you entered and try again.',
    429: 'Too many requests. Try again in a moment.',
};

export class ApiError extends Error {
    constructor(status, message, retryAfter = 0) {
        super(message);
        this.status = status;
        this.retryAfter = retryAfter;
    }
}

export class WebhookApi {
    #routes;
    #session = null;
    #refreshing = null;

    constructor(routes) {
        this.#routes = routes;
    }

    get signedIn() {
        return this.#session !== null;
    }

    async signIn(email, password) {
        try {
            const tokens = await this.#send('login', {method: 'POST', data: {email, password}});
            this.#store(tokens);
        } catch (error) {
            if (error.status === 401) throw new ApiError(401, 'The email or password is invalid.');
            throw error;
        }
    }

    async startTelegram() {
        try {
            const result = await this.#send('challenge', {method: 'POST'});
            if (!result?.challenge_id || !result.verifier || !Number.isFinite(result.expires_in)
                || !result.telegram_url?.startsWith('https://')) {
                throw new ApiError(0, 'Test Company returned an incomplete Telegram sign-in request.');
            }
            return result;
        } catch (error) {
            if (error.status === 503) throw new ApiError(503, 'Telegram sign-in is unavailable. Use your email and password.');
            throw error;
        }
    }

    async verifyTelegram({challenge_id, verifier}, code) {
        try {
            this.#store(await this.#send('verify', {method: 'POST', challenge: challenge_id, data: {verifier, code}}));
        } catch (error) {
            if (error.status === 422) throw new ApiError(422, 'Invalid or expired code. Check the code or request a new one.');
            throw error;
        }
    }

    cancelTelegram({challenge_id, verifier}) {
        return this.#send('cancel', {method: 'POST', challenge: challenge_id, data: {verifier}});
    }

    async resume() {
        this.#store(await this.#send('refresh', {method: 'POST'}));
    }

    async signOut() {
        try {
            await this.#refreshing;
            if (this.#session) await this.#authorized('logout', {method: 'POST'});
        } finally {
            this.#session = null;
        }
    }

    read(route, account, {event, query, signal} = {}) {
        return this.#authorized(route, {account, event, query, signal});
    }

    createEvent(account, data) {
        return this.#authorized('events', {method: 'POST', account, data});
    }

    changeStatus(account, event, status) {
        return this.#authorized('changeStatus', {
            method: 'PATCH', account, event: event.id,
            data: {status, expected_status: event.status, generation: event.generation},
        });
    }

    act(action, account, event, generation) {
        const data = action === 'redeliver' ? {generation} : undefined;
        return this.#authorized(action, {method: 'POST', account, event, data});
    }

    #store(tokens) {
        if (!tokens?.access_token || !Number.isFinite(tokens.expires_in)) {
            throw new ApiError(0, 'Test Company returned an incomplete session.');
        }

        this.#session = {
            access: tokens.access_token,
            expiresAt: Date.now() + 1000 * tokens.expires_in,
        };
    }

    async #authorized(route, options) {
        const initial = this.#session;
        if (!initial) throw new ApiError(401, messages[401]);

        if (this.#refreshing || Date.now() >= initial.expiresAt - 5000) await this.#rotate(initial.access);
        options.signal?.throwIfAborted();
        const access = this.#session?.access;
        if (!access) throw new ApiError(401, messages[401]);

        try {
            return await this.#send(route, {...options, access});
        } catch (error) {
            options.signal?.throwIfAborted();
            if (error.status !== 401) throw error;
            if (route === 'logout') throw error;

            await this.#rotate(access);
            options.signal?.throwIfAborted();
            if (options.method && options.method !== 'GET') {
                throw new ApiError(409, 'Session renewed. Check the event before confirming another action.');
            }
            try {
                return await this.#send(route, {...options, access: this.#session?.access});
            } catch (secondError) {
                if (secondError.status === 401) this.#session = null;
                throw secondError;
            }
        }
    }

    #rotate(access) {
        if (!this.#session) throw new ApiError(401, messages[401]);
        if (this.#session.access !== access) return Promise.resolve();
        if (this.#refreshing) return this.#refreshing;

        this.#refreshing = this.resume()
            .catch(error => {
                if (error.status === 401 || error.status === 422) {
                    this.#session = null;
                    throw new ApiError(401, messages[401]);
                }
                throw error;
            })
            .finally(() => { this.#refreshing = null; });

        return this.#refreshing;
    }

    async #send(route, {method = 'GET', data, account, event, challenge, access, query, signal} = {}) {
        const path = this.#routes[route]
            .replace('__challenge__', () => encodeURIComponent(challenge ?? ''))
            .replace('__account__', () => encodeURIComponent(account ?? ''))
            .replace('__event__', () => encodeURIComponent(event ?? ''));
        const url = new URL(path, location.origin);
        url.search = new URLSearchParams(query);
        const headers = {Accept: 'application/json'};
        if (['login', 'verify', 'refresh', 'logout'].includes(route)) headers['X-Monitor-Session'] = '1';
        if (data) headers['Content-Type'] = 'application/json';
        if (access) headers.Authorization = 'Bearer ' + access;
        const timeout = AbortSignal.timeout(10000);
        const requestSignal = signal ? AbortSignal.any([signal, timeout]) : timeout;

        let response;
        try {
            response = await fetch(url, {method, headers, body: data && JSON.stringify(data), signal: requestSignal, cache: 'no-store', redirect: 'error'});
        } catch (error) {
            signal?.throwIfAborted();
            const message = timeout.aborted ? 'Test Company took too long to respond.' : 'Could not reach Test Company.';
            throw new ApiError(0, message);
        }

        if (!response.ok) {
            const retryAfter = response.headers.get('Retry-After');
            const delay = /^\d+$/.test(retryAfter ?? '') ? Number(retryAfter) * 1000 : Math.max(0, Date.parse(retryAfter) - Date.now()) || 0;
            throw new ApiError(response.status, messages[response.status] ?? 'Test Company is temporarily unavailable.', delay);
        }
        if (response.status === 204) return null;

        try {
            return await response.json();
        } catch (error) {
            signal?.throwIfAborted();
            throw new ApiError(0, 'Test Company returned an unreadable response.');
        }
    }
}
