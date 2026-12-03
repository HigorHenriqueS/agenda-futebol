<template>
    <dialog ref="dialogo" class="dialogo-favoritos border-0 rounded-3 p-0 shadow"
        aria-labelledby="titulo-favoritos" @close="aoFechar" @cancel="bloquearFechamento">
        <div class="p-4">
            <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                <h2 id="titulo-favoritos" class="h5 mb-0">{{ partida ? 'Favoritar partida' : 'Favoritos' }}</h2>
                <button type="button" class="btn-close" aria-label="Fechar" :disabled="ocupado"
                    @click="$refs.dialogo.close()"></button>
            </div>
            <p v-if="partida">{{ confronto(partida) }}</p>
            <form class="mb-3" @submit.prevent="enviar">
                <label class="form-label" for="nome-favoritos">Nome ou apelido da lista</label>
                <div class="input-group">
                    <input id="nome-favoritos" ref="campoNome" :value="nome" class="form-control"
                        type="text" maxlength="80" required autocomplete="off" :disabled="ocupado"
                        @input="digitarNome">
                    <button type="submit" class="btn btn-success" :disabled="ocupado || !nome.trim()">
                        {{ partida ? 'Salvar' : 'Consultar' }}
                    </button>
                </div>
            </form>
            <p v-if="ocupado" role="status">Aguarde…</p>
            <p v-if="erro" class="alert alert-danger mb-2" role="alert">{{ erro }}</p>
            <p v-if="consultado && !favoritos.length" class="mb-0" role="status">Nenhuma partida favoritada.</p>
            <ul v-if="consultado && favoritos.length" class="list-group">
                <li v-for="item in favoritos" :key="item.id"
                    class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <strong>{{ confronto(item) }}</strong>
                        <div class="small text-secondary">
                            {{ item.campeonato.nome }}
                            <span v-if="item.data_hora"> · {{ formatarData(item.data_hora) }}</span>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger" :disabled="ocupado"
                        :aria-label="'Remover ' + confronto(item)" @click="remover(item)">Remover</button>
                </li>
            </ul>
        </div>
    </dialog>
</template>

<script>
import axios from 'axios'

const formatador = new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'America/Sao_Paulo',
})

export default {
    emits: ['atualizar'],
    data() {
        return {
            nome: '',
            nomeDaLista: '',
            partida: null,
            favoritos: [],
            consultado: false,
            ocupado: false,
            erro: '',
            acionador: null,
        }
    },
    methods: {
        abrir(partida = null) {
            this.acionador = document.activeElement
            this.partida = partida
            this.nome = this.nomeDaLista
            this.consultado = false
            this.erro = ''
            this.$refs.dialogo.showModal()
            this.$refs.campoNome.focus()
        },
        aoFechar() {
            this.acionador?.focus()
        },
        bloquearFechamento(evento) {
            if (this.ocupado) evento.preventDefault()
        },
        digitarNome(evento) {
            const campo = evento.target
            const inicio = campo.value.slice(0, campo.selectionStart).toLocaleUpperCase('pt-BR').length
            const fim = campo.value.slice(0, campo.selectionEnd).toLocaleUpperCase('pt-BR').length
            this.nome = campo.value.toLocaleUpperCase('pt-BR')
            campo.value = this.nome
            campo.setSelectionRange(inicio, fim)
            this.consultado = false
            this.erro = ''
        },
        confronto(partida) {
            return partida.mandante.nome + ' × ' + partida.visitante.nome
        },
        formatarData(data) {
            return formatador.format(new Date(data))
        },
        async executar(operacao) {
            this.ocupado = true
            this.erro = ''
            try {
                await operacao()
            } catch (erro) {
                this.erro = erro.response?.data?.errors?.nome?.[0]
                    || 'Não foi possível atualizar ou consultar os favoritos. Tente novamente.'
            } finally {
                this.ocupado = false
            }
        },
        async carregar(nome) {
            const { data } = await axios.get('/api/favoritos', { params: { nome } })
            this.nomeDaLista = nome
            this.favoritos = data.data
            this.$emit('atualizar', this.favoritos.map(item => item.id))
        },
        enviar() {
            const nome = this.nome.trim()
            if (!nome || this.ocupado) return

            return this.executar(async () => {
                if (this.partida) {
                    await axios.put('/api/favoritos/' + this.partida.id, { nome })
                    await this.carregar(nome)
                    this.$refs.dialogo.close()
                    return
                }

                await this.carregar(nome)
                this.consultado = true
            })
        },
        remover(partida) {
            return this.executar(async () => {
                await axios.delete('/api/favoritos/' + partida.id, { params: { nome: this.nomeDaLista } })
                this.favoritos = this.favoritos.filter(item => item.id !== partida.id)
                this.$emit('atualizar', this.favoritos.map(item => item.id))
            })
        },
    },
}
</script>

<style scoped>
.dialogo-favoritos {
    width: min(40rem, calc(100% - 2rem));
    color: #162821;
}

.dialogo-favoritos::backdrop {
    background: rgb(13 33 25 / .55);
}
</style>
