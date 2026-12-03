# Agenda do Futebol

Fiz a Agenda do Futebol para o desafio técnico da DataBite. A ideia foi juntar tudo numa tela só. Escolha um campeonato ou digite o nome de um time, selecione **Próximos jogos** ou **Resultados recentes** e clique em **Buscar**. Dá pra digitar só parte do nome do time. Se aparecer mais de um, escolha qual você quer consultar.

As partidas aparecem numa tabela com data, horário, campeonato, mandante e visitante. O estádio aparece quando vem da API, e nos resultados também aparece o placar final.

## Favoritos

Clique na estrela da partida e informe um nome ou apelido pra salvar. Depois é só abrir **Favoritos** e digitar o mesmo nome pra ver a lista ou remover uma partida.

O nome vira maiúsculo enquanto você digita. No banco, `João`, `JOÃO` e ` João ` apontam pra mesma lista. Os favoritos ficam salvos no PostgreSQL, e quem informar o mesmo nome acessa a mesma lista.

## Como rodar no Windows

Você vai precisar de PHP 8.5 com Composer 2, Node.js 24 com npm e PostgreSQL. Habilite as extensões que o Laravel pede, incluindo `pdo_pgsql` para rodar a aplicação e `pdo_sqlite` para os testes. Também vai precisar de um token da Football-Data.org. [Cadastro gratuito](https://www.football-data.org/client/register)

No PowerShell, abra a pasta do projeto e rode os comandos abaixo. Se você já tem um `.env`, pule o `Copy-Item`.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
npm.cmd ci
```

Crie um banco no PostgreSQL. Dá pra fazer pelo DBeaver ou por outro cliente SQL.

```sql
CREATE DATABASE agenda_futebol;
```

No `.env`, preencha o usuário e a senha do banco e cole o token da Football-Data.org. O usuário precisa ter permissão pra criar tabelas no esquema usado.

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

Rode as migrations que criam as tabelas do projeto. Os dados vão entrando no banco conforme você faz as consultas. Dá pra começar com as tabelas vazias.

```powershell
php artisan migrate --path=database/migrations/2026_12_02_000001_create_championships_table.php --path=database/migrations/2026_12_02_000002_create_teams_table.php --path=database/migrations/2026_12_02_000003_create_matches_table.php --path=database/migrations/2026_12_03_000001_create_favoritos_table.php
```

Com o PostgreSQL rodando, inicie o Laravel e o Vite juntos com o comando abaixo. Use **Ctrl+C** pra encerrar os dois.

```powershell
npm.cmd run watch
```

Abra a [Agenda do Futebol](http://localhost:8000). Os caminhos `/campeonatos` e `/times` são atalhos pra mesma tela, já com o filtro correspondente selecionado.

Se quiser rodar com o frontend compilado, encerre o modo de desenvolvimento e rode:

```powershell
npm.cmd run build
php artisan serve
```

## Como organizei o projeto

Usei Laravel no backend e Vue 3 no front. A página Blade carrega o Vue pelo Vite. Os filtros e a tabela usam Bootstrap, e o Axios faz as consultas à API do Laravel.

Os controllers recebem a consulta e devolvem o JSON. O serviço de API conversa com a Football-Data.org, e o serviço de sincronização atualiza o banco e controla o cache. Os models usam Eloquent, com nomes como `campeonatos`, `times` e `partidas` no banco. Cada registro tem um `id_externo` único, que permite atualizar os dados sem criar duplicatas. O token da Football-Data.org fica no backend.

## Paginação, cache e limites da API

- **Paginação.** Usei o `paginate()` do Laravel pra trazer 10 partidas por página. Ao clicar em **Próxima**, a tela pede a página seguinte ao backend.
- **Datas.** As consultas pegam até 30 dias pra frente ou pra trás. Os horários ficam em UTC no banco e aparecem no horário de Brasília na tela. Os próximos jogos têm horário confirmado e aparecem em ordem de data. Os resultados aparecem do mais recente ao mais antigo e só incluem partidas encerradas (`FINISHED`).
- **Cache.** Campeonatos e times ficam em cache por 24 horas. As partidas ficam por 15 minutos. Próximos jogos e resultados compartilham a consulta ao provedor para o mesmo time ou campeonato. Se a API falhar, o sistema tenta usar os últimos dados válidos, mostra um aviso na tela e espera 30 segundos antes de tentar renovar aquela consulta. Limpar o cache também apaga os dados usados nessa recuperação.
- **Plano gratuito.** O limite é de 10 chamadas por minuto, e placares e calendários podem chegar com atraso. Na primeira busca por time, parte do catálogo pode ficar pendente se o limite for atingido. A tela avisa quando a busca foi parcial. O estádio depende do que vem na resposta da API. [Plano gratuito](https://www.football-data.org/pricing) · [Cobertura](https://www.football-data.org/coverage)

## Rotas da API

| Rota | O que retorna ou faz |
|---|---|
| `GET /api/championships` | Lista os campeonatos disponíveis. |
| `GET /api/championships/{id}/fixtures` | Lista os próximos jogos do campeonato. |
| `GET /api/championships/{id}/results` | Lista os resultados recentes do campeonato. |
| `GET /api/teams/search?q=arsenal` | Busca pelo nome completo, abreviado ou por parte do nome do time. |
| `GET /api/teams/{id}/fixtures` | Lista os próximos jogos do time. |
| `GET /api/teams/{id}/results` | Lista os resultados recentes do time. |
| `GET /api/favoritos?nome=JOAO` | Consulta uma lista de favoritos. |
| `PUT /api/favoritos/{partida}` | Salva uma partida na lista. Envie `nome` no corpo da requisição. |
| `DELETE /api/favoritos/{partida}?nome=JOAO` | Remove uma partida da lista. |

Nas rotas de partidas, use o `id` que voltou da listagem de campeonatos ou da busca de times. O `id_externo` é o código do registro na Football-Data.org. Os quatro endpoints de partidas começam na página 1 e aceitam `?page=2`. O campo `data` traz as partidas e `meta` traz a paginação (`current_page`, `last_page`, `per_page`, `total`), o período consultado e as informações de atualização. Na busca por time, `meta.partial` avisa quando o catálogo consultado está incompleto ou desatualizado.

Uma lista vazia é uma resposta válida (HTTP 200). A API usa 404 pra registro inexistente, 422 pra entrada inválida e 503 se o provedor falhar e o cache não tiver dados suficientes.

## Como rodar os testes

```powershell
npm.cmd run build
php artisan test
```

Os testes usam SQLite em memória e simulam as respostas da Football-Data.org. Eles verificam, entre outras coisas, a busca, os filtros de partidas, o cache, a paginação, os favoritos e a atualização de dados sem duplicatas.
