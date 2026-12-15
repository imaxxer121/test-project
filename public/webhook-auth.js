import {byId, message} from './webhook-view.js';

export function bindSignIn(api, onLogin) {
    const password = byId('sign-in-form');
    const telegram = byId('telegram-form');
    const start = byId('telegram-start');
    const available = !start.disabled;
    const submit = byId('sign-in-submit');
    const link = byId('telegram-open');
    const verify = byId('telegram-verify');
    const code = telegram.elements.code;
    let current;
    let expiresAt = 0;
    let timer;
    let busy = false;
    let account;

    function lock(value) {
        busy = value;
        start.disabled = value || !available;
        submit.disabled = value;
        byId('telegram-new').disabled = value;
        byId('telegram-cancel').disabled = value;
        verify.disabled = value || !current || Date.now() >= expiresAt;
    }

    function tick() {
        const seconds = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
        byId('telegram-time').textContent = seconds
            ? 'Code expires in ' + Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')
            : 'Code expired. Request a new one.';
        if (!seconds) {
            clearInterval(timer);
            verify.disabled = true;
            code.disabled = true;
            link.removeAttribute('href');
        }
    }

    function reset() {
        current = null;
        clearInterval(timer);
        telegram.reset();
        link.removeAttribute('href');
        password.hidden = false;
        telegram.hidden = true;
        password.elements.password.value = '';
    }

    async function request(cancelOnly = false) {
        if (busy || !available || !password.elements.account.reportValidity()) return;
        lock(true);
        message('sign-in-error');
        account = password.elements.account.value.trim();
        password.elements.password.value = '';
        try {
            if (current) await api.cancelTelegram(current);
            reset();
            if (cancelOnly) return;
            current = await api.startTelegram();
            password.hidden = true;
            telegram.hidden = false;
            expiresAt = Date.now() + current.expires_in * 1000;
            link.href = current.telegram_url;
            code.disabled = false;
            tick();
            timer = setInterval(tick, 1000);
            link.focus();
        } catch (error) {
            if (cancelOnly) reset();
            message('sign-in-error', cancelOnly
                ? 'Cancelled locally. Test Company could not confirm cancellation. The code will expire automatically.'
                : error.message);
        } finally {
            lock(false);
            if (password.hidden === false) start.focus();
        }
    }

    async function login(event) {
        event.preventDefault();
        const useTelegram = event.currentTarget === telegram;
        if (busy || (useTelegram && (!current || Date.now() >= expiresAt))) return;
        lock(true);
        message('sign-in-error');
        const button = useTelegram ? verify : submit;
        button.textContent = 'Signing in…';
        try {
            if (useTelegram) {
                await api.verifyTelegram(current, code.value);
                reset();
            } else {
                account = password.elements.account.value.trim();
                await api.signIn(password.elements.email.value.trim(), password.elements.password.value);
            }
            const summary = await api.read('summary', account);
            onLogin(account, summary);
        } catch (error) {
            message('sign-in-error', error.message);
            if (api.signedIn) {
                try { await api.signOut(); } catch { /* Session cleared locally. */ }
            }
            if (current) code.focus();
        } finally {
            code.value = '';
            password.elements.password.value = '';
            button.textContent = useTelegram ? 'Verify code' : 'Sign in';
            lock(false);
        }
    }

    start.addEventListener('click', () => request());
    byId('telegram-new').addEventListener('click', () => request());
    byId('telegram-cancel').addEventListener('click', () => request(true));
    password.addEventListener('submit', login);
    telegram.addEventListener('submit', login);
    return lock;
}
