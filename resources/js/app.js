import { createApp } from 'vue';
import Chat from './Chat.vue';

const root = document.querySelector('#app');
createApp(Chat, JSON.parse(root.dataset.initial)).mount(root);
