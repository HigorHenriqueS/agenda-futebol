<template>
    <section class="agenda">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
            <h1 class="display-6 fw-semibold mb-0">Agenda do Futebol</h1>
            <button type="button" class="btn btn-outline-success" @click="$refs.favoritos.abrir()">Favoritos</button>
        </div>

        <div class="painel-agenda">
            <form class="p-3 p-md-4 border-bottom" @submit.prevent="pesquisar">
                <h2 class="h6 mb-3">Filtros</h2>
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="modo">Buscar por</label>
                        <select id="modo" v-model="modo" class="form-select" @change="trocarModo">
                            <option value="championships">Campeonato</option>
                            <option value="teams">Time</option>
                        </select>
                    </div>
                    <div class="col-12 col-md">
                        <template v-if="modo === 'championships'">
                            <label class="form-label" for="campeonato">Campeonato</label>
                            <select id="campeonato" v-model="campeonatoId" class="form-select" required>
                                <option value="" disabled>
                                    {{ carregando ? 'Carregando…' : 'Selecione um campeonato' }}
                                </option>
                                <option v-for="campeonato in campeonatos" :key="campeonato.id" :value="campeonato.id">
                                    {{ campeonato.nome }}
                                </option>
                            </select>
                        </template>
                        <template v-else>
                            <label class="form-label" for="nome-time">Nome do time</label>
                            <input id="nome-time" v-model.trim="nome" type="search" class="form-control"
                                placeholder="Digite o nome ou parte dele" maxlength="100" required>
                        </template>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="lista">Exibir</label>
                        <select id="lista" v-model="lista" class="form-select">
                            <option value="fixtures">Próximos jogos</option>
                            <option value="results">Resultados recentes</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-auto">
                        <button class="btn btn-success w-100" type="submit"
                            :disabled="carregando || !(modo === 'teams' ? nome : campeonatoId)">
                            Buscar
                        </button>
                    </div>
                </div>
                <div v-if="times.length > 1" class="mt-3">
                    <label class="form-label" for="time-encontrado">Times encontrados</label>
                    <select id="time-encontrado" v-model="timeId" class="form-select" @change="selecionarTime">
                        <option value="" disabled>Selecione um time</option>
                        <option v-for="time in times" :key="time.id" :value="time.id">{{ time.nome }}</option>
                    </select>
                </div>
                <p v-if="carregando && modo === 'teams'" class="mt-3 mb-0" role="status">Buscando times…</p>
                <div v-if="erro" class="alert alert-danger mt-3 mb-0" role="alert">
                    {{ erro }}
                    <button v-if="modo === 'championships'" type="button" class="btn btn-sm btn-outline-danger ms-2"
                        @click="carregarCampeonatos">Tentar novamente</button>
                </div>
                <p v-if="aviso" class="alert alert-warning mt-3 mb-0" role="status">{{ aviso }}</p>
                <p v-if="buscou && !times.length" class="mt-3 mb-0" role="status">Nenhum time encontrado.</p>
                <p v-if="modo === 'championships' && catalogoVazio" class="mt-3 mb-0" role="status">
                    Nenhum campeonato disponível.
                </p>
            </form>

            <MatchList v-if="consulta" :key="consulta.versao" :title="consulta.nome"
                :endpoint="consulta.endpoint" :lista="consulta.lista" :favoritos="favoritos"
                @favoritar="$refs.favoritos.abrir($event)" />
            <p v-else class="p-3 p-md-4 mb-0 text-secondary">
                {{ times.length > 1 ? 'Selecione um time para ver as partidas.' : 'Use os filtros para consultar as partidas.' }}
            </p>
        </div>
        <FavoritosModal ref="favoritos" @atualizar="favoritos = $event" />
    </section>
</template>

<script>
import axios from 'axios'
import MatchList from '../components/MatchList.vue'
import FavoritosModal from '../components/FavoritosModal.vue'

export default {
    components: { MatchList, FavoritosModal },
    props: {
        modoInicial: { type: String, default: 'championships' },
    },
    data() {
        return {
            modo: this.modoInicial,
            favoritos: [],
            lista: 'fixtures',
            nome: '',
            campeonatos: [],
            campeonatoId: '',
            times: [],
            timeId: '',
            consulta: null,
            versao: 0,
            listaDaBusca: 'fixtures',
            nomeBuscado: '',
            catalogoVazio: false,
            buscou: false,
            carregando: false,
            erro: '',
            aviso: '',
            requisicao: null,
        }
    },
    mounted() {
        if (this.modo === 'championships') this.carregarCampeonatos()
    },
    beforeUnmount() {
        this.requisicao?.abort()
    },
    methods: {
        trocarModo() {
            this.requisicao?.abort()
            this.consulta = null
            this.times = []
            this.timeId = ''
            this.buscou = false
            this.carregando = false
            this.erro = ''
            this.aviso = ''

            if (this.modo === 'championships') this.carregarCampeonatos()
        },
        async consultarCatalogo(endpoint, mensagem, processar, params = {}) {
            this.requisicao?.abort()
            const requisicao = new AbortController()
            this.requisicao = requisicao
            this.carregando = true
            this.erro = ''
            this.aviso = ''

            try {
                const { data } = await axios.get(endpoint, { params, signal: requisicao.signal })
                if (!requisicao.signal.aborted) processar(data)
            } catch {
                if (!requisicao.signal.aborted) this.erro = mensagem
            } finally {
                if (!requisicao.signal.aborted) this.carregando = false
            }
        },
        carregarCampeonatos() {
            this.catalogoVazio = false
            return this.consultarCatalogo('/api/championships', 'Não foi possível carregar os campeonatos.', ({ data, meta }) => {
                this.campeonatos = data
                this.catalogoVazio = data.length === 0
                if (!data.some(campeonato => campeonato.id === this.campeonatoId)) this.campeonatoId = ''
                if (meta.stale) this.aviso = 'A lista de campeonatos pode estar desatualizada.'
            })
        },
        pesquisar() {
            if (this.modo === 'championships') {
                const campeonato = this.campeonatos.find(item => item.id === this.campeonatoId)
                if (campeonato) this.exibirPartidas(campeonato, this.lista)
                return
            }

            if (this.nome === this.nomeBuscado && this.timeId) {
                this.selecionarTime()
                return
            }

            this.consulta = null
            this.buscou = false
            this.times = []
            this.timeId = ''
            this.listaDaBusca = this.lista
            this.nomeBuscado = this.nome

            return this.consultarCatalogo('/api/teams/search', 'Não foi possível buscar os times. Tente novamente.',
                ({ data, meta }) => {
                    this.times = data
                    this.buscou = true
                    if (meta.partial) this.aviso = 'A busca consultou parte do catálogo ou usou dados desatualizados.'
                    if (data.length === 1) {
                        this.timeId = data[0].id
                        this.exibirPartidas(data[0], this.listaDaBusca)
                    }
                }, { q: this.nome })
        },
        selecionarTime() {
            const time = this.times.find(item => item.id === this.timeId)
            if (time) this.exibirPartidas(time, this.lista)
        },
        exibirPartidas(item, lista) {
            this.consulta = {
                versao: ++this.versao,
                nome: item.nome,
                endpoint: '/api/' + this.modo + '/' + item.id,
                lista,
            }
        },
    },
}
</script>
