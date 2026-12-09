# Integração SuperFrete — Documentação de Frete

Documentação completa para implementar o cálculo e a emissão de fretes na API Guinnu
Atacadão usando a **API SuperFrete**. Compilado a partir da documentação oficial em
<https://superfrete.readme.io/reference/primeiros-passos>.

> A SuperFrete cota frete de **Correios (PAC, SEDEX, Mini Envios), Jadlog, Loggi e J&T**,
> emite etiquetas e envia eventos via webhook. A integração é **gratuita e sem
> mensalidade** — paga-se apenas pelas etiquetas emitidas (debitadas do saldo da carteira).

---

## Sumário

1. [Ambientes e Base URLs](#1-ambientes-e-base-urls)
2. [Autenticação](#2-autenticação)
3. [Headers obrigatórios](#3-headers-obrigatórios)
4. [Saldo em Sandbox](#4-saldo-em-sandbox)
5. [Fluxo de integração ponta a ponta](#5-fluxo-de-integração-ponta-a-ponta)
6. [Endpoints](#6-endpoints)
   - [6.1 Calcular frete](#61-calcular-frete)
   - [6.2 Criar frete (carrinho / etiqueta)](#62-criar-frete-carrinho--etiqueta)
   - [6.3 Pagar etiqueta (checkout)](#63-pagar-etiqueta-checkout)
   - [6.4 Gerar link de impressão da etiqueta](#64-gerar-link-de-impressão-da-etiqueta)
   - [6.5 Informações / rastreio do pedido](#65-informações--rastreio-do-pedido)
   - [6.6 Listar etiquetas](#66-listar-etiquetas)
   - [6.7 Cancelar etiqueta](#67-cancelar-etiqueta)
   - [6.8 Dados do usuário / saldo](#68-dados-do-usuário--saldo)
7. [Status da etiqueta](#7-status-da-etiqueta)
8. [Códigos de serviço (transportadoras)](#8-códigos-de-serviço-transportadoras)
9. [Webhooks](#9-webhooks)
10. [Códigos de erro](#10-códigos-de-erro)
11. [Notas de implementação (Laravel)](#11-notas-de-implementação-laravel)

---

## 1. Ambientes e Base URLs

| Ambiente             | Base URL                           | Geração de token                                   |
| -------------------- | ---------------------------------- | -------------------------------------------------- |
| **Sandbox** (testes) | `https://sandbox.superfrete.com`   | `https://sandbox.superfrete.com/#/integrations`    |
| **Produção**         | `https://api.superfrete.com`       | `https://web.superfrete.com/#/integrations`        |

> ⚠️ Etiquetas geradas em **Sandbox não são válidas** para postagem real nas
> transportadoras. Servem apenas para validar a integração.

---

## 2. Autenticação

API usa **Bearer token** (API Key). Geração:

1. Acesse a página de integrações do ambiente (tabela acima).
2. Clique em **"Integrar em Desenvolvedores"** → **"Confirmar"**.
3. Copie o token gerado.

Token enviado em todas as requisições no header `Authorization`.

---

## 3. Headers obrigatórios

```http
Authorization: Bearer {TOKEN}
User-Agent: Guinnu Atacadao (allanranier18@gmail.com)
Accept: application/json
Content-Type: application/json
```

| Header          | Obrigatório | Observação                                                              |
| --------------- | ----------- | ----------------------------------------------------------------------- |
| `Authorization` | Sim         | Esquema `Bearer`.                                                        |
| `User-Agent`    | Sim         | Formato: `Nome da aplicação (email_de_contato)`. Usado para suporte.    |
| `Accept`        | Sim         | `application/json`.                                                      |
| `Content-Type`  | Sim (POST)  | `application/json`.                                                      |

---

## 4. Saldo em Sandbox

Para testar emissão de etiquetas é preciso ter saldo na carteira:

- Acesse `https://sandbox.superfrete.com/#/account/credits`.
- Selecione um valor de recarga (fictício no sandbox).

Valores de etiquetas canceladas retornam como crédito na carteira (nunca expiram).

---

## 5. Fluxo de integração ponta a ponta

```
1. CALCULAR         POST /api/v0/calculator
   └─ cliente escolhe uma opção de frete (PAC, SEDEX, etc.)

2. CRIAR ETIQUETA   POST /api/v0/cart
   └─ retorna { id, price, status: "pending" }

3. PAGAR            POST /api/v0/checkout          (body: { orders: [id] })
   └─ debita saldo → purchase.status "paid" (tracking vem depois)

4. IMPRIMIR         POST /api/v0/tag/print         (body: { orders: [id] })
   └─ retorna { url } do PDF da etiqueta

5. RASTREAR         GET  /api/v0/order/info/{id}
   └─ obtém tracking (disponível a partir de "released")

   (opcional) CANCELAR  POST /api/v0/order/cancel  → estorna saldo
```

Eventos de ciclo de vida também chegam por [webhook](#9-webhooks).

---

## 6. Endpoints

Todas as rotas abaixo são relativas à [Base URL](#1-ambientes-e-base-urls) do ambiente.

### 6.1 Calcular frete

Cota preço e prazo para uma ou mais transportadoras.

```
POST /api/v0/calculator
```

**Body**

| Campo                          | Tipo    | Obrigatório | Descrição                                                        |
| ------------------------------ | ------- | ----------- | ---------------------------------------------------------------- |
| `from.postal_code`             | string  | Sim         | CEP de origem. `XXXXX-XXX` ou `XXXXXXXX`.                         |
| `to.postal_code`               | string  | Sim         | CEP de destino.                                                  |
| `services`                     | string  | Sim         | Códigos de serviço separados por vírgula. Ver [seção 8](#8-códigos-de-serviço-transportadoras). |
| `options.own_hand`             | bool    | Não         | Mão própria.                                                     |
| `options.receipt`              | bool    | Não         | Aviso de recebimento.                                            |
| `options.insurance_value`      | float   | Não         | Valor declarado para seguro.                                     |
| `options.use_insurance_value`  | bool    | Não         | Inclui o seguro no cálculo.                                      |
| `package`                      | object  | Condicional | Use quando as dimensões da **caixa** já são conhecidas.          |
| `package.{weight,height,width,length}` | float | —    | `weight` em kg; dimensões em cm.                                 |
| `products`                     | array   | Condicional | Use para itens individuais; a API calcula a melhor caixa.        |
| `products[].quantity`          | int     | —           | Padrão `1`.                                                      |
| `products[].{weight,height,width,length}` | float | —  | Por item. `weight` em kg; dimensões em cm.                       |

> Use **`package`** OU **`products`** — não os dois.

**Request**

```json
{
  "from": { "postal_code": "01153000" },
  "to":   { "postal_code": "20020050" },
  "services": "1,2,17,3,33,31",
  "options": {
    "own_hand": false,
    "receipt": false,
    "insurance_value": 0,
    "use_insurance_value": false
  },
  "products": [
    { "quantity": 1, "height": 4, "length": 3, "width": 3, "weight": 0.03 }
  ]
}
```

**Response `200`** (array — uma entrada por serviço cotado)

```json
[
  {
    "id": 1,
    "name": "PAC",
    "price": 18.61,
    "discount": "5.59",
    "currency": "R$",
    "delivery_time": 5,
    "delivery_range": { "min": 5, "max": 5 },
    "packages": [
      {
        "price": 18.61,
        "discount": "5.59",
        "format": "box",
        "dimensions": { "height": "1", "width": "10", "length": "15" },
        "weight": "0.003",
        "insurance_value": 0
      }
    ],
    "additional_services": { "receipt": false, "own_hand": false },
    "company": {
      "id": 1,
      "name": "Correios",
      "picture": "https://storage.googleapis.com/sandbox-api-superfrete.appspot.com/logos/correios.png"
    },
    "has_error": false
  }
]
```

> Serviços com erro vêm com `"has_error": true` e um campo de mensagem; filtre antes
> de exibir ao cliente.

---

### 6.2 Criar frete (carrinho / etiqueta)

Cria a etiqueta com status `pending` (aguardando pagamento).

```
POST /api/v0/cart
```

**`from` (remetente)**

| Campo         | Tipo   | Obrigatório | Máx  | Observação                                       |
| ------------- | ------ | ----------- | ---- | ------------------------------------------------ |
| `name`        | string | Sim         | 50   | Nome e sobrenome.                                |
| `address`     | string | Sim         | 50   | Logradouro.                                      |
| `number`      | string | Não         | 10   | Envie string vazia se indisponível.              |
| `complement`  | string | Não         | 20   |                                                  |
| `district`    | string | Sim         | 60   | Envie `"NA"` se indisponível.                    |
| `city`        | string | Sim         | 50   |                                                  |
| `state_abbr`  | string | Sim         | —    | UF maiúscula, ex. `"SP"`.                        |
| `postal_code` | string | Sim         | 8    | CEP (só dígitos).                                |
| `document`    | string | Não         | —    | CPF/CNPJ; usa o padrão da conta se omitido.      |

**`to` (destinatário)**

| Campo         | Tipo   | Obrigatório | Máx  | Observação                                       |
| ------------- | ------ | ----------- | ---- | ------------------------------------------------ |
| `name`        | string | Sim         | 50   | Nome e sobrenome.                                |
| `address`     | string | Sim         | 50   |                                                  |
| `number`      | string | Não         | 10   | String vazia se indisponível.                    |
| `complement`  | string | Não         | 20   |                                                  |
| `district`    | string | Sim         | 50   | `"NA"` se indisponível.                           |
| `city`        | string | Sim         | 50   |                                                  |
| `state_abbr`  | string | Sim         | —    | UF maiúscula.                                    |
| `postal_code` | string | Sim         | 8    | CEP.                                             |
| `email`       | string | Não         | —    | Updates de rastreio; `null` se indisponível.     |
| `phone`       | string | Condicional | 11   | **Obrigatório para J&T**; só dígitos.            |
| `document`    | string | Sim         | —    | CPF/CNPJ obrigatório para todas transportadoras. |

**`service`** (int) — código da transportadora. Ver [seção 8](#8-códigos-de-serviço-transportadoras).

**`volumes`** (object)

| Campo    | Tipo   | Obrigatório | Observação     |
| -------- | ------ | ----------- | -------------- |
| `height` | number | Sim         | cm             |
| `width`  | number | Sim         | cm             |
| `length` | number | Sim         | cm             |
| `weight` | number | Sim         | kg             |

**`products`** (array, opcional — declaração de conteúdo)

| Campo           | Tipo   | Obrigatório | Observação     |
| --------------- | ------ | ----------- | -------------- |
| `name`          | string | Sim         | Nome do produto |
| `quantity`      | string | Não         |                |
| `unitary_value` | string | Não         | Valor unitário  |

**`options`** (object, opcional)

| Campo               | Tipo   | Observação                                                             |
| ------------------- | ------ | ---------------------------------------------------------------------- |
| `insurance_value`   | number | Valor para seguro; `null` se não precisar.                             |
| `receipt`           | bool   | Aviso de recebimento.                                                  |
| `own_hand`          | bool   | Mão própria.                                                           |
| `non_commercial`    | bool   | `true` = declaração de conteúdo; `false`/omitido = exige nota fiscal.  |
| `invoice.number`    | string | Chave de NF de 44 dígitos (obrigatória se não usar declaração).        |
| `invoice.key`       | string | Identificador da nota.                                                 |
| `tags`              | array  | Tags de rastreio, objetos com `tag` e `url`.                           |

**`platform`** (string) — nome da sua plataforma. Use `"Guinnu Atacadao"`.

**Request**

```json
{
  "from": {
    "name": "Guinnu Atacadao",
    "address": "Rua do remetente",
    "district": "Bairro",
    "state_abbr": "RJ",
    "postal_code": "20020050",
    "city": "Cidade"
  },
  "to": {
    "name": "Nome do destinatário",
    "address": "Rua do destinatário",
    "district": "Bairro",
    "city": "Cidade",
    "state_abbr": "SP",
    "postal_code": "01153000",
    "email": "email@mail.com"
  },
  "service": 1,
  "products": [
    { "name": "Produto 1", "quantity": 1, "unitary_value": 100 },
    { "name": "Produto 2", "quantity": 2, "unitary_value": 200 }
  ],
  "volumes": { "height": 2, "width": 11, "length": 16, "weight": 0.3 },
  "options": { "invoice": { "key": "123456" } },
  "platform": "Guinnu Atacadao"
}
```

**Response `200`**

```json
{
  "id": "r8p3dhqjn4I0tBpnvkpU",
  "price": 34.27,
  "status": "pending"
}
```

---

### 6.3 Pagar etiqueta (checkout)

Debita o valor da(s) etiqueta(s) do saldo da carteira. Aceita múltiplos pedidos.

> ✅ **Endpoint verificado em sandbox.** A documentação pública citava
> `POST /api/v1/orders/finalize`, mas o endpoint real é `POST /api/v0/checkout`.

```
POST /api/v0/checkout
```

**Request**

```json
{ "orders": ["<ID_DA_ETIQUETA_GERADA>"] }
```

**Response `200`**

```json
{
  "success": true,
  "purchase": {
    "id": "3ZrfRrZHfUJXBphVT2Fj",
    "status": "paid",
    "orders": [
      {
        "id": "3ZrfRrZHfUJXBphVT2Fj",
        "service_id": 1,
        "price": 22,
        "discount": 6.34,
        "tracking": "",
        "print": { "url": "https://.../_etiqueta/pdf/...?format=A4" }
      }
    ]
  }
}
```

> ⚠️ **Confirmação de pagamento:** confie em `success === true` e
> `purchase.status === "paid"`. Sem saldo, o checkout responde `200` com corpo
> **vazio** (`[]`) e **não** debita nada — não é erro HTTP.
>
> ⚠️ **Rastreio:** `tracking` costuma vir vazio no checkout; os Correios atribuem o
> código de forma assíncrona. Consulte [order/info](#65-informações--rastreio-do-pedido)
> depois para obtê-lo. O `print.url` já vem pronto.
>
> O campo `status` em [order/info](#65-informações--rastreio-do-pedido) reflete o estado
> de **postagem** (fica `pending` mesmo após pago) — não use para confirmar pagamento.

---

### 6.4 Gerar link de impressão da etiqueta

Retorna a URL do PDF da etiqueta. Aceita múltiplos pedidos de uma vez.

```
POST /api/v0/tag/print
```

**Request**

```json
{ "orders": ["01JK6D99A7SVYXV03C3ZFS7CXA"] }
```

**Response `200`**

```json
{
  "url": "https://sandbox.superfrete.com/_etiqueta/pdf/eyJvcmRlcl9pZCI6IjA2bXlaNWFjcE9KeWpMT1A4bWNMIiwidWlkIjoiTTJ0RFMwZHhlbXhRUm1aRFJXb3lXREZVYTI5aU1EZFRUakpOTWc9PSJ9"
}
```

---

### 6.5 Informações / rastreio do pedido

Retorna status, código de rastreio e detalhes do pedido. O `tracking` fica disponível a
partir do status `released`.

```
GET /api/v0/order/info/{id}
```

**Response `200`**

```json
{
  "id": "JlmCKlsK7G471C4ChJYX",
  "tracking": "EC451638075BR",
  "status": "pending",
  "posted_at": "2022-12-03T17:36:01.159Z",
  "delivered_at": null,
  "price": 19.79,
  "from": { "postal_code": "20020050", "state_abbr": "RJ" },
  "to":   { "postal_code": "01153000", "state_abbr": "SP" }
}
```

> A sincronização de rastreio deve ser **idempotente**: se a resposta vier incompleta,
> preserve `tracking` e URL do PDF já conhecidos (não sobrescreva com vazio).

---

### 6.6 Listar etiquetas

Lista os pedidos/etiquetas do usuário autenticado, com filtros e paginação.

```
GET /api/v0/me/orders
```

**Query params**

| Param      | Tipo   | Descrição                                                       |
| ---------- | ------ | --------------------------------------------------------------- |
| `status`   | string | `pending`, `released`, `posted`, `delivered`, `canceled`.       |
| `page`     | int    | Página (padrão `1`).                                            |
| `per_page` | int    | Resultados por página (padrão `20`).                            |
| `sort_by`  | string | `created_at` ou `updated_at`.                                   |
| `order`    | string | `asc` ou `desc`.                                                |

**Exemplo**

```
GET /api/v0/me/orders?status=pending&page=1&per_page=20&sort_by=created_at&order=desc
```

A resposta traz metadados de paginação + objetos de etiqueta (id, status, transportadora,
rastreio, preços, prazo, remetente/destinatário, datas de criação e atualização).

---

### 6.7 Cancelar etiqueta

Cancela uma etiqueta **ainda não postada**. O valor é estornado para a carteira.

```
POST /api/v0/order/cancel
```

**Request**

```json
{
  "order": {
    "id": "<ID_DA_ETIQUETA>",
    "description": "Cancelado pelo usuário"
  }
}
```

**Response `200`**

```json
{ "<ID_DA_ETIQUETA>": { "canceled": true } }
```

> Pedidos já postados/usados retornam erro com a explicação.

---

### 6.8 Dados do usuário / saldo

Retorna informações da conta, incluindo **saldo da carteira** e limites de envio.

```
GET /api/v0/user
```

**Response `200`**

```json
{
  "id": "3kCKGqzlPFfCEj2X1Tkob07SN2M2",
  "firstname": "Nome",
  "lastname": "Sobrenome",
  "balance": 1763.04,
  "limits": { "shipments": 3, "shipments_available": 2 }
}
```

> Consulte o saldo antes de chamar [finalize](#63-pagar-etiqueta-checkout) para evitar o
> erro "Saldo insuficiente".

---

## 7. Status da etiqueta

| Status      | Significado                          |
| ----------- | ------------------------------------ |
| `pending`   | Aguardando pagamento/emissão.        |
| `released`  | Paga, liberada para postagem.        |
| `posted`    | Postada (em trânsito).               |
| `delivered` | Entregue.                            |
| `canceled`  | Cancelada (valor estornado).         |

---

## 8. Códigos de serviço (transportadoras)

| Código | Serviço      | Transportadora |
| ------ | ------------ | -------------- |
| `1`    | PAC          | Correios       |
| `2`    | SEDEX        | Correios       |
| `17`   | Mini Envios  | Correios       |
| `3`    | Jadlog       | Jadlog         |
| `31`   | Loggi        | Loggi          |
| `33`   | J&T          | J&T            |

No `calculator`, passe como string separada por vírgula (`"1,2,17,3,33,31"`). No `cart`,
passe o inteiro único em `service`.

---

## 9. Webhooks

A SuperFrete notifica sua URL quando o pedido muda de estado.

**Registrar webhook**

```
POST /api/v0/webhook
```

```json
{
  "name": "Guinnu Atacadao Webhook",
  "url": "https://api.guinnu.com/webhooks/superfrete",
  "events": ["order.posted", "order.delivered"]
}
```

**Response `201`**

```json
{
  "id": "webhook-app-123",
  "name": "Guinnu Atacadao Webhook",
  "url": "https://api.guinnu.com/webhooks/superfrete",
  "events": ["order.posted", "order.delivered"],
  "is_active": true,
  "created_at": "2023-10-01T12:00:00Z"
}
```

**Listar webhooks:** `GET /api/v0/webhook`.

**Eventos disponíveis**

| Evento            | Quando dispara              |
| ----------------- | --------------------------- |
| `order.created`   | Etiqueta criada.            |
| `order.paid`      | Etiqueta paga.              |
| `order.released`  | Liberada para postagem.     |
| `order.generated` | Etiqueta gerada.            |
| `order.posted`    | Postada.                    |
| `order.delivered` | Entregue.                   |
| `order.cancelled` | Cancelada.                  |

> Valide a origem do webhook (secret/token) e responda `2xx` rápido; processe em fila.

---

## 10. Códigos de erro

A API usa um conjunto padronizado de códigos (estilo gRPC). Erros `400` costumam vir com
body vazio `{}` ou mensagem no campo de erro.

```
cancelled, unknown, invalid-argument, deadline-exceeded, not-found,
already-exists, permission-denied, resource-exhausted, failed-precondition,
aborted, out-of-range, unimplemented, internal, unavailable, data-loss,
unauthenticated
```

| Situação típica          | Código / causa                                    |
| ------------------------ | ------------------------------------------------- |
| Token inválido/ausente   | `unauthenticated`                                 |
| CEP/argumento inválido   | `invalid-argument`                                |
| Saldo insuficiente       | `failed-precondition` / `{"error": "Saldo..."}`   |
| Pedido não encontrado    | `not-found`                                       |
| Cancelar etiqueta postada| `failed-precondition`                             |

---

## 11. Notas de implementação (Laravel)

Sugestão de estrutura alinhada ao projeto (Laravel 13, PHP 8.3).

### Config

`config/services.php`:

```php
'superfrete' => [
    'base_url'   => env('SUPERFRETE_BASE_URL', 'https://sandbox.superfrete.com'),
    'token'      => env('SUPERFRETE_TOKEN'),
    'user_agent' => env('SUPERFRETE_USER_AGENT', 'Guinnu Atacadao (allanranier18@gmail.com)'),
],
```

`.env` (sandbox):

```dotenv
SUPERFRETE_BASE_URL=https://sandbox.superfrete.com
SUPERFRETE_TOKEN=seu_token_sandbox
SUPERFRETE_USER_AGENT="Guinnu Atacadao (allanranier18@gmail.com)"
```

### Client HTTP

Use um client pré-configurado com o pool de headers:

```php
use Illuminate\Support\Facades\Http;

Http::baseUrl(config('services.superfrete.base_url'))
    ->withToken(config('services.superfrete.token'))
    ->withHeaders([
        'User-Agent' => config('services.superfrete.user_agent'),
        'Accept'     => 'application/json',
    ])
    ->acceptJson();
```

Encapsule em um `SuperFreteService` com métodos: `calculate()`, `createLabel()`,
`payLabel()`, `printTag()`, `orderInfo()`, `cancel()`, `balance()`.

### Pontos de atenção

- **Nunca** cote frete no sandbox e emita em produção com o mesmo token — base URL e
  token mudam por ambiente.
- Cheque `has_error` em cada item da resposta do `calculator` antes de exibir.
- Consulte `GET /api/v0/user` (saldo) antes de `finalize` para evitar falha de pagamento.
- `tracking` só existe a partir de `released` — trate `null` nos estados anteriores.
- Processe webhooks em **fila** (projeto usa queue `database`); responda `2xx` rápido.
- Guarde o `id` da etiqueta no pedido local — é a chave para pagar, imprimir, rastrear e
  cancelar.
- Sincronização de rastreio deve ser idempotente (não apague dados ao receber resposta
  parcial).

---

### Referências oficiais

- Primeiros passos — <https://superfrete.readme.io/reference/primeiros-passos>
- Criar frete — <https://superfrete.readme.io/reference/adicionar-frete-carrinho>
- Link de impressão — <https://superfrete.readme.io/reference/tag-link>
- Listar etiquetas — <https://superfrete.readme.io/reference/listar-etiquetas-na-superfrete>
- Portal de devs — <https://developers.superfrete.com/>
