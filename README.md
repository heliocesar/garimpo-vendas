# Garimpo Vendas — HC Tecnologia

SaaS de prospecção ativa nacional e qualificação automatizada de leads via WhatsApp para venda de Landing Pages Expressas (HC Tecnologia / HC Sistemas).

Stack: **PHP 8.4**, Laravel (arquitetura 11+), Docker, MySQL 8.0, Redis 7, Horizon, Livewire, Tailwind CSS e Evolution API. Postgres 15 fica isolado só para a Evolution API.

## Premissa anti-ban (1 chip maturado)

- Teto rígido: **20 disparos frios/dia** por chip
- Intervalo humanizado: **10 a 15 minutos** aleatórios (600–900s)
- Janela comercial: segunda a sexta, **08:30–17:45** (`America/Cuiaba`)
- Presença `composing` (3–6s) antes de cada mensagem
- Variação textual (Spintax + dados reais do lead)

Cuiabá (UTC−4) e Brasília (UTC−3) **não** compartilham o mesmo fuso. O padrão do sistema é `America/Cuiaba`; o horário comercial pode ser ajustado em Configurações.

## Subir o ambiente

```bash
cp .env.example .env
make up
make migrate
make seed
npm install && npm run build
make sync-ibge
```

Painel: [http://localhost:8088](http://localhost:8088)

- E-mail: `admin@hctecnologia.com.br`
- Senha: `password`

Evolution API (`evoapicloud/evolution-api:v2.3.8`): [http://localhost:8080](http://localhost:8080) (a chave está em `EVOLUTION_API_KEY`).

## Makefile

| Comando | Efeito |
|---|---|
| `make up` | Sobe a stack Docker |
| `make migrate` | Roda as migrations |
| `make seed` | Popula settings, chip e campanhas |
| `make sync-ibge` | Importa 27 UFs + 5.570 municípios |
| `make fresh` | `migrate:fresh --seed` |
| `make logs` | Logs dos containers |

## Fluxo operacional

1. Conecte o chip `chip-principal-01` no painel (QR Code da Evolution API).
2. Preencha as chaves (OpenAI, Serper.dev, WhatsApp/Telegram do gestor) em **Configurações**.
3. Sincronize a malha IBGE e dispare o garimpo da campanha (Brasil, estado ou cidades).
4. O scheduler aloca cota, gera copy única e dispara no máximo 20 abordagens/dia.
5. Respostas entram no webhook, passam por debounce de 12s e o agente SDR qualifica.
6. Intenção de fechamento gera handoff humano (WhatsApp do gestor + Telegram).

Containers: `garimpo_app`, `garimpo_nginx`, `garimpo_horizon`, `garimpo_scheduler`, `garimpo_mysql`, `garimpo_redis`, `garimpo_evolution` na rede `garimpo_network`.
