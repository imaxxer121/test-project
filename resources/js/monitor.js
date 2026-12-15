import { createApp } from 'vue';
import '../css/webhook-monitor.css';
import WebhookMonitor from './components/WebhookMonitor.vue';
import { WebhookApi } from './webhook-api.js';

const container = document.getElementById('app');
const routes = JSON.parse(document.getElementById('monitor-routes').textContent);

createApp(WebhookMonitor, {
    api: new WebhookApi(routes),
    telegramReady: container.dataset.telegramReady === '1',
}).mount(container);
