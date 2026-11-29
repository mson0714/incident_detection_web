import './bootstrap';
import { createApp } from 'vue';
import App from './App.vue';

const root = document.getElementById('app');
createApp(App, { canOperate: root.dataset.operator === 'yes' }).mount(root);
