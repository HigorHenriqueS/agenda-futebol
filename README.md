# Agenda do Futebol

Aplicação do desafio técnico da DataBite para consultar campeonatos, próximos jogos e resultados recentes. A busca aceita o nome completo, o nome abreviado ou parte do nome de um time. Quando há vários resultados, é possível escolher qual time consultar.

## Pré-requisitos

- PHP 8.5 e Composer 2. Habilite as extensões exigidas pelo Laravel e `pdo_pgsql` para a aplicação. Habilite `pdo_sqlite` para rodar os testes em memória.
- Node.js 24 e npm.
- PostgreSQL disponível localmente ou em outro servidor acessível pela aplicação. O DBeaver é opcional para criar e inspecionar o banco.
- Token gratuito da Football-Data.org. [Cadastro](https://www.football-data.org/client/register)

## Instalação no Windows

Abra o PowerShell na raiz do projeto e execute:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
npm.cmd ci
```

Se já existir um `.env`, preserve o arquivo e confira as variáveis abaixo. Crie um banco dedicado e conceda ao usuário da aplicação acesso ao banco e permissão para criar tabelas no esquema usado. Por exemplo, no editor SQL de uma conexão PostgreSQL existente no DBeaver, execute:

```sql
CREATE DATABASE agenda_futebol;
```

Preencha o `.env` local conforme seu ambiente:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=agenda_futebol
DB_USERNAME=
DB_PASSWORD=

FOOTBALL_DATA_API_URL=https://api.football-data.org/v4
FOOTBALL_DATA_API_TOKEN=
FOOTBALL_DATA_API_TIMEOUT=10

SESSION_DRIVER=file
CACHE_STORE=file
```

Use as credenciais do PostgreSQL e o token recebido no cadastro. O Laravel envia o token no cabeçalho `X-Auth-Token` ao provedor. O Vue consulta apenas a API local. Sessão e cache usam arquivos, então Redis e um servidor de e-mail são dispensáveis.

Aplique as migrations de domínio:

```powershell
php artisan migrate --path=database/migrations/2026_12_02_000001_create_championships_table.php --path=database/migrations/2026_12_02_000002_create_teams_table.php --path=database/migrations/2026_12_02_000003_create_matches_table.php --path=database/migrations/2026_12_03_000001_create_favoritos_table.php
```

As tabelas começam vazias e são preenchidas sob demanda pelas consultas. A aplicação funciona sem rodar seeders.

## Execução

```powershell
npm.cmd run watch
```

O comando inicia Laravel e Vite juntos. Abra [Agenda do Futebol](http://localhost:8000) e use os filtros para consultar campeonatos ou times. Os caminhos `/campeonatos` e `/times` abrem a mesma tela com o filtro correspondente. Use **Ctrl+C** para encerrar os dois processos. Mantenha o PostgreSQL em execução.

Para usar o frontend compilado, encerre o Vite e execute:

```powershell
npm.cmd run build
php artisan serve
```

## Favoritos

Use a estrela de uma partida para salvá-la em uma lista pelo nome ou apelido. O botão **Favoritos** permite consultar a lista e remover partidas. O nome é padronizado em maiúsculas. Quem informar o mesmo nome acessa a mesma lista.

## API REST

| Método e rota | Retorno |
|---|---|
| `GET /api/championships` | Campeonatos disponíveis para o token configurado. |
| `GET /api/championships/{id}/fixtures` | Próximos jogos de um campeonato. |
| `GET /api/championships/{id}/results` | Resultados recentes de um campeonato. |
| `GET /api/teams/search?q=arsenal` | Times cujo nome ou nome abreviado contém o termo. |
| `GET /api/teams/{id}/fixtures` | Próximos jogos do time, como mandante ou visitante. |
| `GET /api/teams/{id}/results` | Resultados recentes do time, como mandante ou visitante. |

Use o `id` retornado pela listagem ou pela busca. O campo `id_externo` identifica o registro no provedor.

Respostas bem-sucedidas trazem `data` e `meta`. Uma lista vazia válida retorna HTTP 200. A API retorna 404 para IDs inexistentes, 422 para busca inválida e 503 quando o provedor falha e não há dados suficientes em cache. `meta.stale` indica dados desatualizados, `meta.last_synced_at` indica a última atualização disponível, `meta.date_range` informa o período consultado nas listas de partidas e `meta.partial` sinaliza cobertura incompleta ou desatualizada na busca de times.

## Arquitetura

- `routes/` registra as páginas e a API. Os Controllers validam entradas, chamam os serviços e retornam JSON.
- `app/Services/` contém o cliente HTTP da Football-Data.org e o serviço de sincronização e cache. O primeiro lida com a integração externa. O segundo coordena consultas e gravações em transações.
- `app/Championship.php`, `app/Team.php` e `app/FootballMatch.php` representam as tabelas `campeonatos`, `times` e `partidas`. O `id_externo` é único em cada tabela e permite atualizar registros sem duplicá-los.
- `resources/views/` entrega a página Blade. `resources/js/` contém Vue 3 com Options API, Vue Router e Axios. O Vite compila o frontend e os estilos em Bootstrap e Sass. Laravel e Vue compartilham a mesma origem.
- `database/migrations/` define o esquema. `tests/` reúne os testes automatizados.

## Cache, datas e cobertura

O cache em arquivos mantém o catálogo de campeonatos e times por **24 horas** e os jogos por **15 minutos**. As listas de jogos futuros e resultados compartilham a mesma consulta externa por campeonato ou time. Se a renovação falhar, o serviço pode recuperar os IDs da última resposta válida e sinalizar desatualização. Após uma falha, o serviço aguarda 30 segundos antes de tentar renovar aquela consulta novamente. Limpar o cache remove também os conjuntos usados para recuperação.

As listas trazem dez partidas por página dentro de uma janela de 30 dias em cada direção. Os quatro endpoints de partidas aceitam `?page=2`, começando na página 1 por padrão. A resposta informa `current_page`, `last_page`, `per_page` e `total` em `meta`. Próximos jogos têm horário confirmado e aparecem em ordem crescente. Resultados aparecem do mais recente ao mais antigo e exigem o status `FINISHED` do provedor. Os horários são armazenados em UTC e exibidos em `America/Sao_Paulo`.

A Football-Data.org informa **10 chamadas por minuto** e atraso em placares e calendários no plano gratuito. Em uma instalação nova, o preenchimento do catálogo de times pode exceder essa quota e produzir resultados parciais até que os catálogos faltantes sejam consultados. A interface sinaliza essa condição. O estádio só é exibido quando consta na partida retornada pelo provedor. [Plano gratuito](https://www.football-data.org/pricing) · [Cobertura](https://www.football-data.org/coverage)

## Testes

Com as dependências PHP instaladas e o frontend compilado, execute:

```powershell
npm.cmd run build
php artisan test
```

A suíte usa SQLite em memória e respostas simuladas da Football-Data.org. As verificações cobrem integração, atualização sem duplicatas, busca, filtros de partidas, cache e respostas dos endpoints. Chamadas HTTP sem simulação pelo cliente do Laravel são bloqueadas.
