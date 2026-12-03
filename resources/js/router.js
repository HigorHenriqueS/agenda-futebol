import { createRouter, createWebHistory } from 'vue-router'
import Home from './routes/home.vue'

export default createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', name: 'home', component: Home },
        { path: '/campeonatos', name: 'championships', component: Home },
        { path: '/times', name: 'teams', component: Home, props: { modoInicial: 'teams' } },
    ],
})
