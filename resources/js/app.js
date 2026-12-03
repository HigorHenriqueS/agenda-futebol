import { createApp } from 'vue'
import './bootstrap'
import App from './App.vue'
import router from './router'
import '../sass/app.scss'

createApp(App).use(router).mount('#app')
