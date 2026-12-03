<template>
    <section :aria-label="title">
        <div class="px-3 px-md-4 pt-3">
            <h2 class="h5">
                {{ lista === 'fixtures' ? 'Próximos jogos' : 'Resultados recentes' }} · {{ title }}
            </h2>
            <p v-if="carregando" role="status">Carregando partidas…</p>
            <div v-else-if="erro" class="alert alert-danger" role="alert">
                {{ erro }}
                <button type="button" class="btn btn-sm btn-outline-danger ms-2" @click="carregarPartidas()">
                    Tentar novamente
                </button>
            </div>
            <template v-else>
                <p v-if="meta.stale" class="alert alert-warning" role="status">
                    Os dados podem estar desatualizados.
                </p>
                <p v-if="meta.last_synced_at" class="small text-secondary">
                    Atualizado em {{ formatarData(meta.last_synced_at) }} · Horário de Brasília
                </p>
                <p v-if="!partidas.length" role="status">
                    {{ lista === 'fixtures' ? 'Nenhum próximo jogo encontrado.' : 'Nenhum resultado recente encontrado.' }}
                </p>
            </template>
        </div>
        <div v-if="!carregando && !erro && partidas.length" class="table-responsive" tabindex="0"
            role="region" aria-label="Tabela de partidas">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Data e hora</th>
                        <th scope="col">Competição</th>
                        <th scope="col">Mandante</th>
                        <th v-if="lista === 'results'" scope="col" class="text-center">Placar final</th>
                        <th scope="col">Visitante</th>
                        <th scope="col">Estádio</th>
                        <th scope="col" class="text-center">Favorito</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="partida in partidas" :key="partida.id">
                        <td class="text-nowrap">
                            <time v-if="partida.data_hora" :datetime="partida.data_hora">
                                {{ formatarData(partida.data_hora) }}
                            </time>
                            <span v-else>—</span>
                        </td>
                        <td>{{ partida.campeonato.nome }}</td>
                        <td>{{ partida.mandante.nome }}</td>
                        <td v-if="lista === 'results'" class="text-center text-nowrap fw-semibold">
                            <template v-if="partida.placar_mandante !== null && partida.placar_visitante !== null">
                                {{ partida.placar_mandante }} × {{ partida.placar_visitante }}
                            </template>
                            <template v-else>—</template>
                        </td>
                        <td>{{ partida.visitante.nome }}</td>
                        <td>{{ partida.estadio || '—' }}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-success fs-5"
                                :aria-label="'Favoritar ' + partida.mandante.nome + ' × ' + partida.visitante.nome"
                                @click="$emit('favoritar', partida)">
                                <span aria-hidden="true">{{ favoritos.includes(partida.id) ? '★' : '☆' }}</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav v-if="meta.last_page > 1" class="d-flex justify-content-center p-3"
            aria-label="Paginação das partidas" :aria-busy="carregando">
            <ul class="pagination pagination-sm flex-wrap justify-content-center mb-0">
                <li class="page-item">
                    <button class="page-link" type="button" :disabled="carregando || meta.current_page === 1"
                        @click="carregarPartidas(1)">Primeira</button>
                </li>
                <li class="page-item">
                    <button class="page-link" type="button" :disabled="carregando || meta.current_page === 1"
                        @click="carregarPartidas(meta.current_page - 1)">Anterior</button>
                </li>
                <li v-for="numero in paginas" :key="numero" class="page-item"
                    :class="{ active: numero === meta.current_page }">
                    <button class="page-link" type="button" :aria-current="numero === meta.current_page ? 'page' : undefined"
                        :disabled="carregando" @click="numero !== meta.current_page && carregarPartidas(numero)">
                        {{ numero }}
                    </button>
                </li>
                <li class="page-item">
                    <button class="page-link" type="button" :disabled="carregando || meta.current_page === meta.last_page"
                        @click="carregarPartidas(meta.current_page + 1)">Próxima</button>
                </li>
                <li class="page-item">
                    <button class="page-link" type="button" :disabled="carregando || meta.current_page === meta.last_page"
                        @click="carregarPartidas(meta.last_page)">Última</button>
                </li>
            </ul>
        </nav>
    </section>
</template>

<script>
import axios from 'axios'

const formatador = new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'America/Sao_Paulo',
})

export default {
    emits: ['favoritar'],
    props: {
        title: { type: String, required: true },
        endpoint: { type: String, required: true },
        lista: { type: String, required: true },
        favoritos: { type: Array, required: true },
    },
    data() {
        return {
            partidas: [],
            meta: {},
            paginaSolicitada: 1,
            carregando: true,
            erro: '',
            requisicao: null,
        }
    },
    computed: {
        paginas() {
            const primeira = Math.max(1, this.meta.current_page - 2)
            const ultima = Math.min(this.meta.last_page, this.meta.current_page + 2)

            return Array.from({ length: ultima - primeira + 1 }, (_, indice) => primeira + indice)
        },
    },
    mounted() {
        this.carregarPartidas()
    },
    beforeUnmount() {
        this.requisicao?.abort()
    },
    methods: {
        formatarData(data) {
            return formatador.format(new Date(data))
        },
        carregarPartidas(pagina = this.paginaSolicitada) {
            this.requisicao?.abort()
            const requisicao = new AbortController()
            this.requisicao = requisicao
            this.carregando = true
            this.erro = ''
            this.paginaSolicitada = pagina

            axios.get(this.endpoint + '/' + this.lista, { params: { page: pagina }, signal: requisicao.signal })
                .then(({data: resposta}) => {
                    if (requisicao.signal.aborted) return
                    if (pagina > resposta.meta.last_page) {
                        this.carregarPartidas(resposta.meta.last_page)
                        return
                    }
                    this.partidas = resposta.data
                    this.meta = resposta.meta
                })
                .catch(() => {
                    if (!requisicao.signal.aborted) this.erro = 'Não foi possível carregar as partidas.'
                })
                .finally(() => {
                    if (!requisicao.signal.aborted) this.carregando = false
                })
        },
    },
}
</script>
