
# BACKEND_SPEC.md — GUINU Store (especificação para o back-end em Laravel)

> Gerado em 07/12/2026 a partir da leitura do código do front-end (`C:\Trabalho\Guinu`, 558 arquivos em `src/`, mais `mock/`, `tests/`, `docs/`). Nenhum arquivo do front foi alterado.
>
> **Convenções de marcação**
> - `[INFERIDO]` = deduzido do código, sem estar explícito. Vem com uma linha de raciocínio.
> - `[A DEFINIR]` = o front não traz a informação; precisa de decisão.
> - `(arquivo)` = origem da informação, relativa a `src/` salvo indicação.
>
> **AVISO CENTRAL (leia antes de tudo).** Este front **não tem cliente HTTP nem endpoints reais**. Ele roda 100% no navegador: os "endpoints" são funções de *services* em `services/**` que gravam em IndexedDB (Dexie) através de repositórios (`repositories/types.ts`, `mock/repositories`). Só há uma chamada de rede no código inteiro: ViaCEP (`services/shipping/zip-code.ts:63`, desativada por `ZIP_CODE_PROVIDER=mock`). O contrato de API deste documento é, portanto, **derivado das assinaturas dos services, dos schemas Zod e dos tipos TypeScript**, e as URLs REST são **proposta minha** `[INFERIDO]`. Os nomes de campos, regras e validações são fiéis ao código. A pasta `supabase/migrations` está **vazia** (não há DDL pronto), e `repositories/supabase/index.ts` é só um stub que lança erro.

## Índice

1. [Visão geral do projeto](#1-visão-geral-do-projeto)
2. [Inventário de telas](#2-inventário-de-telas)
3. [Detalhamento de cada tela](#3-detalhamento-de-cada-tela)
   - 3.A [Loja (visitante e cliente)](#3a-loja-visitante-e-cliente)
   - 3.B [Painel administrativo](#3b-painel-administrativo)
4. [Modelo de dados](#4-modelo-de-dados)
5. [Contrato da API](#5-contrato-da-api-endpoints)
6. [Autenticação e autorização](#6-autenticação-e-autorização)
7. [Regras de negócio](#7-regras-de-negócio)
8. [Integrações externas](#8-integrações-externas)
9. [Upload e arquivos](#9-upload-e-arquivos)
10. [Padrões globais de API](#10-padrões-globais-de-api)
11. [Dados iniciais (seeds)](#11-dados-iniciais-seeds)
12. [Inconsistências, lacunas e perguntas](#12-inconsistências-lacunas-e-perguntas)
13. [Plano de implementação sugerido](#13-plano-de-implementação-sugerido)
14. [Checklist de cobertura](#14-checklist-de-cobertura)

---

## 1. Visão geral do projeto

| Item | Valor | Origem |
|---|---|---|
| Nome | GUINU Store — e-commerce de vestuário masculino (preview de alta fidelidade com dados mock) | `package.json`, `docs/analise.md` |
| Idioma / moeda / fuso | pt-BR, BRL, `America/Sao_Paulo` | `types/common.ts`, `schemas/*` |
| Framework | Next.js 16.4.6 (App Router, React 19.2) + TypeScript 5.9 | `package.json` |
| Estado | Zustand 5 (`stores/*`: cart, checkout, session, favorites, shipping, consent, toast, ui, campaigns) + TanStack Query 5 | `stores/`, `providers/AppProviders.tsx` |
| HTTP client | **nenhum** (services locais). ViaCEP via `fetch` só para CEP | `services/shipping/zip-code.ts` |
| Persistência atual | IndexedDB (Dexie 4) + cookie de sessão não assinado | `mock/database/db.ts`, `lib/session-cookie.ts` |
| UI | PrimeReact 10.9.9, styled-components 6, lucide-react, recharts, @dnd-kit (Kanban), jspdf, qrcode | `package.json` |
| Formulários/validação | react-hook-form + Zod 4 (`schemas/*`). **Os mesmos schemas validam formulário e service** | `schemas/common.ts` (comentário) |
| Testes | Vitest (273 integração/unidade) e Playwright (E2E) | `tests/` |
| Serviços planejados | Supabase (PostgreSQL), Mercado Pago, Correios/Melhor Envio, ViaCEP, e-mail (provedor não definido), fiscal | `.env.example`, `docs/proximas-fases.txt` |

### 1.1 Perfis de usuário

| Perfil | Valor de `role` | Origem | Observação |
|---|---|---|---|
| Visitante | (sem sessão) | `stores/session.ts` | Navega, monta sacola, compra como convidado (`settings.checkout.guestCheckout = true`). |
| Cliente (consumidor) | `customer` | `types/user.ts` | Tem `Customer` vinculado por `User.customerId`. |
| Lojista (atacado) | `wholesaler` | `types/user.ts` | **Fase 9 bloqueada** (aguarda cliente). Existem tipos, seed e preço de atacado, mas sem telas (ver §12). |
| Funcionário | `staff` | `types/user.ts` | Acesso ao painel limitado por `permissions` (módulo × ação). |
| Administrador | `admin` | `types/user.ts` | Acesso total. |
| Sistema | `system` (apenas no `Actor`) | `services/core/permissions.ts` | Eventos automáticos (expiração de Pix, pagamento recusado). Não é um usuário. |

### 1.2 Módulos do e-commerce encontrados

Catálogo (categorias, coleções, produtos, variações, tabela de medidas, provador de tamanho, avaliações) · Busca e filtros · Sacola e cupom · Frete · Checkout (Pix, crédito, débito) · Pedidos (cliente e painel, Kanban) · Pagamentos · Estoque (reservas, movimentações) · Entregas/rastreio · Trocas, devoluções e cancelamentos (com fotos e conversa) · Avaliações e moderação · Favoritos · Endereços · Conta e LGPD · Cupons · Banners (carrossel e "inteligentes") · Conteúdo (páginas, avisos, benefícios, seções da home) · Políticas · E-mails transacionais, templates editáveis e caixa simulada · Notificações do painel · Clientes, **clientes recorrentes** e **brindes** · Financeiro (despesas, exportação) · Fiscal demonstrativo (notas) · Usuários e permissões · Auditoria · Configurações · Dashboard · Newsletter e contato · **Promoções** (tela só informativa, regras pendentes).

---

## 2. Inventário de telas

Origem das rotas: `app/**/page.tsx` — **62 arquivos de página** (24 na loja/checkout/área do cliente e 38 no painel). As tabelas abaixo agrupam rotas que usam a mesma tela (ex.: catálogo, tabelas de medidas, produto novo/editar). "Login?" = exigido pelo `proxy.ts` (cookie) **e** revalidado nos services.

### 2.1 Loja

| # | Tela | Rota | Arquivo da feature | Perfil | Login? | Função | Endpoints (propostos, ver §5) |
|---|---|---|---|---|---|---|---|
| S1 | Home | `/` | `features/home/HomePage` | todos | não | Hero, seções, destaques, coleções, mais vendidos, benefícios, newsletter | `GET /home`, `GET /navigation`, `POST /newsletter` |
| S2 | Listagem de produtos | `/produtos` | `features/catalog/CatalogView` | todos | não | Grade com filtros, ordenação, paginação | `GET /products` |
| S3 | Categoria | `/categorias/[slug]` | `features/catalog/CatalogView` | todos | não | Idem, escopo da categoria (inclui regras "Lançamentos"/"Ofertas") | `GET /categories/{slug}/products` |
| S4 | Coleção | `/colecoes/[slug]` | `features/catalog/CatalogView` | todos | não | Idem, escopo da coleção | `GET /collections/{slug}/products` |
| S5 | Pesquisa | `/pesquisa` | `features/catalog/CatalogView` | todos | não | Busca por termo (`?q=`) + sugestões | `GET /products?q=`, `GET /products/suggest` |
| S6 | Produto | `/produtos/[slug]` | `features/product/ProductPage` (+`BuyBox`, `ReviewsSection`) | todos | não | Galeria por cor, variações, preço/Pix/parcelas, frete por CEP, tabela de medidas, provador, avaliações | `GET /products/{slug}`, `POST /shipping/quote`, `POST /products/{slug}/fit` |
| S7 | Favoritos | `/favoritos` | `features/catalog/FavoritesView` | todos | não (sincroniza se logado) | Lista de favoritos | `GET /products?ids=`, `GET/PUT /account/favorites` |
| S8 | Sacola | `/carrinho` | `features/cart/CartView` (+`CouponForm`) | todos | não | Itens, cupom, frete, resumo | `POST /cart/preview`, `GET/PUT /account/cart` |
| S9 | Checkout | `/checkout` | `features/checkout/CheckoutView` | todos | não (convidado permitido) | Identificação, endereço, entrega, pagamento, revisão | `POST /cart/preview`, `POST /shipping/quote`, `POST /orders`, `GET /checkout/profile` |
| S10 | Pedido recebido | `/checkout/pedido?id=` | `features/checkout/OrderReceived` | todos | não (id do pedido é a chave) | Instruções de Pix/cartão, status, simulação de pagamento | `GET /orders/{id}/receipt`, `POST /orders/{id}/payment-simulation`, `POST /orders/{id}/cancel` |
| S11 | Entrar | `/entrar` | `features/auth/StoreLogin` | visitante | não | Login do cliente | `POST /auth/login` |
| S12 | Cadastro | `/cadastro` | `features/auth/RegisterForm` | visitante | não | Criar conta | `POST /auth/register` |
| S13 | Recuperar senha | `/recuperar-senha` (`?token=`) | `features/auth/PasswordRecovery` | visitante | não | Pedir link e redefinir | `POST /auth/forgot-password`, `POST /auth/reset-password` |
| S14 | E-mails simulados | `/emails-simulados` | `features/auth/DemoInbox` | todos | não | **Caixa de e-mail demonstrativa** (só preview; ver §12) | — (some em produção) |
| S15 | Minha conta (resumo) | `/minha-conta` | `features/account/AccountOverview` | cliente | sim | Visão geral | `GET /account/overview` `[INFERIDO]` |
| S16 | Meus pedidos | `/minha-conta/pedidos` | `features/account/OrdersList` | cliente | sim | Lista por grupo (abertos/concluídos/cancelados) | `GET /account/orders?group=` |
| S17 | Detalhe do pedido | `/minha-conta/pedidos/[id]` | `features/account/OrderDetail` | cliente | sim | Itens, linha do tempo, rastreio, ações (cancelar, trocar/devolver, avaliar) | `GET /account/orders/{id}`, `POST /account/returns` |
| S18 | Trocas e devoluções | `/minha-conta/trocas` | `features/account/ReturnsList` | cliente | sim | Solicitações, conversa e fotos | `GET /account/returns`, `POST /account/returns/{id}/messages` |
| S19 | Avaliações | `/minha-conta/avaliacoes` | `features/account/ReviewsView` | cliente | sim | Itens avaliáveis e avaliações feitas | `GET /account/reviews`, `POST /account/reviews` |
| S20 | Dados pessoais | `/minha-conta/dados` | `features/account/ProfileView` | cliente | sim | Perfil e troca de senha | `GET/PATCH /account/profile`, `PUT /account/password` |
| S21 | Endereços | `/minha-conta/enderecos` | `features/account/AddressBook` | cliente | sim | CRUD de endereços | `GET/POST/PUT/DELETE /account/addresses` |
| S22 | Privacidade (LGPD) | `/minha-conta/privacidade` | `features/account/PrivacyView` | cliente | sim | Preferências de e-mail, exportar dados, pedir exclusão | `PATCH /account/preferences`, `GET /account/export`, `POST/DELETE /account/data-deletion` |
| S23 | E-mails da conta | `/minha-conta/emails` | `features/account/EmailsView` | cliente | sim | Caixa de e-mails do cliente (**simulada**) | `GET /account/emails`, `PATCH /account/emails/{id}/read` |
| S24 | Páginas institucionais | `/[pagina]` | `features/institutional/InstitutionalPage` (+`ContactForm`) | todos | não | `sobre`, `contato`, `perguntas-frequentes`, `privacidade`, `termos`, `entrega`, `trocas-e-devolucoes`, `formas-de-pagamento`, `atendimento` | `GET /pages/{slug}`, `POST /contact` |

Componentes globais da loja sem rota: cabeçalho/navegação, aviso de topo, `CartPreview`, banners inteligentes (modal/topbar/inline), consentimento de cookies, provador de tamanho (modal).

### 2.2 Painel administrativo (`/admin/**`)

Todas as rotas `/admin/(protected)/*` exigem `role ∈ {admin, staff}` (`proxy.ts`) e permissão `módulo:ação` (`services/core/permissions.ts`; módulo de cada item em `features/admin/AdminShell/nav.ts`).

| # | Tela | Rota | Feature | Módulo (permissão) | Função |
|---|---|---|---|---|---|
| A1 | Login | `/admin/login` | `StoreLogin`/`LoginForm` (área admin) + `PasswordReset` | público | Login da equipe; `?token=` redefine senha |
| A2 | Dashboard | `/admin/dashboard` | `Dashboard` | `dashboard` | KPIs, gráfico, funil, pendências, mais vendidos, estoque baixo, pedidos recentes |
| A3 | Pedidos (lista/Kanban) | `/admin/pedidos` | `Orders` | `orders` | Lista e Kanban com arrastar |
| A4 | Detalhe do pedido | `/admin/pedidos/[id]` | `OrderDetail` | `orders` | Linha do tempo, notas, mudar status, pagamento manual, NF |
| A5 | Trocas e devoluções | `/admin/trocas` | `Returns` | `returns` | Fila de solicitações |
| A6 | Detalhe da solicitação | `/admin/trocas/[id]` | `Returns/ReturnDetail` | `returns` | Aprovar/recusar/receber/concluir, conversa, reposição |
| A7 | Entregas | `/admin/entregas` | `Deliveries` | `shipping` | Envio, rastreio, eventos |
| A8 | Financeiro | `/admin/financeiro` | `Finance` | `finance` | KPIs, extrato, despesas, exportar Excel |
| A9 | Fiscal | `/admin/fiscal` | `Invoices` | `invoices` | Notas **demonstrativas** |
| A10 | Produtos (lista) | `/admin/produtos` | `Products` | `products` | Lista com filtros |
| A11 | Produto novo / editar | `/admin/produtos/novo`, `/admin/produtos/[id]` | `ProductEditor` | `products` | Editor completo |
| A12 | Categorias | `/admin/categorias` | `Categories` | `categories` | CRUD + subcategorias |
| A13 | Coleções | `/admin/colecoes` | `Collections` | `collections` | CRUD + produtos |
| A14 | Estoque | `/admin/estoque` | `Inventory` | `inventory` | Saldos, ajustes, movimentações, CRUD de registros |
| A15 | Tabelas de medidas | `/admin/tabelas-de-medidas`, `/admin/tabelas-de-medidas/nova`, `/admin/tabelas-de-medidas/[id]` | `SizeTables` | `sizeTables` | Lista e editor (com regra do provador) |
| A16 | Cupons | `/admin/cupons` | `Coupons` | `coupons` | CRUD |
| A17 | **Promoções** | `/admin/promocoes` | `shared/PlannedFeature` | `coupons` | **Só tela informativa** (regras pendentes) |
| A18 | Avaliações | `/admin/avaliacoes` | `Reviews` | `reviews` | Moderação e resposta |
| A19 | Clientes | `/admin/clientes`, `/admin/clientes/[id]` | `Customers` | `customers` | Lista, ficha, notas, bloqueio |
| A20 | **Clientes recorrentes** | `/admin/recorrentes` | `RecurringCustomers` | `customers` | Lista por critério ajustável e ficha |
| A21 | **Brindes** | `/admin/brindes` | `Gifts` | `customers` | Regras de brinde e disparo de e-mail |
| A22 | E-mails (caixa) | `/admin/emails` | `Emails` | `customers` | Caixa simulada |
| A23 | **Templates** | `/admin/templates` | `EmailTemplates` | `customers` | Identidade visual e textos dos e-mails |
| A24 | Privacidade (LGPD) | `/admin/privacidade` | `Privacy` | `customers` `[INFERIDO]` | Pedidos de exclusão e anonimização |
| A25 | Banners | `/admin/banners` | `Banners` | `banners` | Carrossel e faixa |
| A26 | Banners inteligentes | `/admin/banners/inteligentes` | `SmartBanners` | `banners` | Campanhas com público e regras |
| A27 | Conteúdo | `/admin/conteudo` | `Content` | `seo` | Páginas, avisos, benefícios, seções, marca |
| A28 | Políticas | `/admin/politicas`, `/admin/politicas/[tipo]` | `Policies` | `seo` `[INFERIDO]` | Rascunho/publicar/despublicar |
| A29 | Notificações | `/admin/notificacoes` | `Notifications` | (qualquer) | Central de avisos |
| A30 | Usuários e permissões | `/admin/usuarios` | `Team` | `users` | Equipe e permissões |
| A31 | Auditoria | `/admin/auditoria` | `Audit` | `audit` | Log de ações |
| A32 | Configurações | `/admin/configuracoes` | `Settings` | `settings` / pessoal | Meu perfil, Segurança, Informações da loja, Preferências, Notificações, Aparência |
| A33 | Roteiro demo | `/admin/demonstracao` | `Demo` | `settings:delete` p/ restaurar | **Só preview** (restaurar dados iniciais) |

> Contagem: **24 telas da loja** (S1–S24; S2–S5 compartilham a `CatalogView`) e **33 telas do painel** (A1–A33) = **57 telas documentadas**, cobrindo as **62 rotas** (`page.tsx`) — ver §14.

---

## 3. Detalhamento de cada tela

Legenda das tabelas de campos: **Obrig.** = obrigatório; as mensagens de erro são as do Zod (pt-BR) e devem ser reproduzidas pela API em 422 (ver §10.4). Textos "limpos" (`cleanText`) removem caracteres de controle e fazem `trim` antes de validar (`schemas/common.ts`). CPF/CNPJ/CEP/telefone chegam com ou sem máscara e são **gravados só com dígitos**.

### 3.A Loja (visitante e cliente)

#### S1 Home — `/` (`features/home/HomePage`, `services/catalog/home.service.ts`)
- **Objetivo:** vitrine. Exibe, na ordem de `settings.appearance.homeSections` (apenas `enabled`), as seções `new_arrivals`, `featured`, `collections`, `best_sellers`, `categories`, `on_sale`, `about`, `benefits`, `newsletter`, além do carrossel (`Banner.placement='hero'`) e faixa secundária (`'secondary'`), aviso de topo (`appearance.announcements`) e menu (`buildNavigation`).
- **Dados:** banners vivos (status `active` e dentro de `startsAt/endsAt`), produtos `ProductSummary`, coleções (`featuredCollectionIds`), categorias ativas.
- **Formulário Newsletter** (`schemas` em `services/marketing/newsletter.service.ts`):

| Label | Campo | Tipo | Obrig. | Regras |
|---|---|---|---|---|
| E-mail | `email` | email | sim | trim, minúsculas, e-mail válido, máx. 160 |
| "Confirmo que desejo receber e-mails" | `consent` | checkbox | sim | deve ser `true` — "Confirme que deseja receber e-mails da GUINU." |

  Resposta: `{ alreadySubscribed: boolean }`. `[A DEFINIR]` onde guardar os inscritos (o service grava; ver §4 `newsletter_subscribers` `[INFERIDO]`).
- **Erros esperados:** validação 422 no e-mail/consent.

#### S2–S5 Catálogo, categoria, coleção, pesquisa (`features/catalog/CatalogView`, `lib/catalog-params.ts`, `services/catalog/*`)
- **Filtros na URL (nomes em pt-BR, manter):** `?q=` (máx. 80), `tamanho=P,M` (até 20), `cor=preto`, `colecao=urban`, `preco=100-300` (**reais inteiros na URL**, centavos internamente), `estoque=1`, `ordem=` (`relevancia`|`lancamentos`|`mais-vendidos`|`menor-preco`|`maior-preco`), `pagina=` (>1).
- **Paginação:** `perPage` padrão **12** (`DEFAULT_PER_PAGE`), retorno `{items,total,page,perPage,pageCount,facets}`.
- **Facetas:** `sizes`, `colors` (com `hex`), `collections` (cada uma `{value,label,count}`) e `price {min,max}` em centavos.
- **Card (`ProductSummary`):** `id, slug, name, categoryName, categorySlug, priceCents, compareAtCents?, pixPriceCents, installment? {count,valueCents}, colors[{code,name,hex,image?,hoverImage?,available}], image?, imageAlt, hoverImage?, isNew, onSale, soldOut, lowStock (≤5 unidades disponíveis)`.
- **Visibilidade:** só produto `status='active'`, canal ≠ `wholesale`, categoria ativa (`visibleProducts`).
- **Busca:** `searchTerms` normaliza (sem acento, minúsculas); sugestões `suggest(q, limit=5)`.
- **Categorias virtuais:** `Category.rule='new_arrivals'` (produtos `isNew`) e `'on_sale'` (promoção vigente). Subcategorias (via `parentId`) entram na categoria-mãe.
- **Redirecionamento 301** de slug antigo: `SlugRedirect` (`findProductRedirect`).
- **Estados:** vazio ("nenhum produto"), 404 se slug inexistente/inativo.

#### S6 Produto — `/produtos/[slug]` (`features/product/*`, `services/catalog/product.service.ts`)
- **Dados (`ProductPageData`, `catalog/product.service.ts`):** `product` completo (só variações ativas), `category {name,slug}`, `collections[{name,slug}]`, `sizeTable?`, `stock` (**mapa `variantId → disponível`** = `onHand − reserved`), `prices` (mapa `variantId → {priceCents, compareAtCents?, onSale}`), `basePrice`, `pixPriceCents`, `installments[]` (`{count,valueCents,totalCents,interestFree}`), `settings {payments, shipping, returns}` (subconjunto público), `reviews[]` (**só aprovadas**) + `reviewSummary`, `related[]` e `completeTheLook[]` (`ProductSummary`; a regra de "Complete o look" é um mapa fixo categoria→categorias em `LOOK_PAIRS`, **no front** → `[A DEFINIR]` se vira regra do back-end), `breadcrumbs`. Imagens por cor (`ProductImage.colorCode`).
- **Ações:** escolher cor/tamanho; quantidade (1–99); adicionar à sacola (local); favoritar; calcular frete (CEP); abrir provador; ler/escrever avaliações (só em S19).
- **Calcular frete — formulário:** `zip` (CEP, 8 dígitos; máscara `00000-000`, `cepSchema`: "CEP inválido."). Retorna `ShippingQuote` (§5).
- **Provador (`services/fitting/fit.service.ts`, `fitInputSchema`):** `heightCm` (int 140–220, "Altura entre 140 e 220 cm."), `weightKg` (40–180, "Peso entre 40 e 180 kg."), `usualSize?` (string), `fit` (`slim|regular|loose`), `bodyMeasureCm?` (50–160, tórax para parte de cima ou cintura para calças/bermudas; "Medida entre 50 e 160 cm."). Saída `FitRecommendation {size, confidence: 'alta'|'média'|'baixa', reasons[]}`. Usa `SizeTable.fitRule` (faixas de altura/peso por tamanho e folga em cm por caimento). Hoje é um *mock* no navegador (provedor Sizebay previsto) → no back-end pode ficar no cliente `[A DEFINIR]`.
- **Dados estruturados/SEO:** `lib/product-structured-data.ts` (JSON-LD `ProductGroup`); avaliações demo (`isDemo`) nunca entram.

#### S7 Favoritos — `/favoritos`
- Lista local (`stores/favorites.ts`); logado sincroniza com `Customer.favoriteProductIds` (`favorites.service.ts`: `getAccountFavorites`, `saveAccountFavorites`, `mergeAccountFavorites` — união sem duplicar, ordem local primeiro `[INFERIDO]` de `mergeFavoriteIds`).

#### S8 Sacola — `/carrinho` (`features/cart/*`, `stores/cart.ts`, `services/cart/*`)
- **Estado local:** `lines [{variantId, qty, seenPriceCents?}]` + `couponCode`. Logado: persistido em `SavedCart` (`saved-cart.service.ts`; `mergeSavedCart` ao entrar).
- **Formulário Cupom:** `couponCode` (texto; normalizado `trim + MAIÚSCULAS + sem espaços`).
- **Pré-visualização (`previewCart`):** devolve `PricedCart` (linhas com preço atual, `issues[]` do tipo `removed | unavailable | qty_reduced | price_changed`, cupom, frete, parcelas, totais). Mensagens de issue em pt-BR no próprio service (ver §7).
- **Ações:** alterar quantidade, remover, aplicar/remover cupom, escolher frete.

#### S9 Checkout — `/checkout` (`features/checkout/CheckoutView/*`, `schemas/checkout.ts`, `services/order/order.service.ts#placeOrder`)
Fluxo em uma página com seções (`CheckoutForm`, `PaymentSection`, `OrderSummary`; o histórico `docs/` cita 5 etapas, hoje unificadas).

**Identificação** (`checkoutCustomerSchema`):

| Label | Campo | Tipo | Obrig. | Máscara/Regras |
|---|---|---|---|---|
| Nome completo | `customer.name` | text | sim | ≥ 2 palavras ("Informe nome e sobrenome."), máx. 120 |
| E-mail | `customer.email` | email | sim | minúsculas, válido, máx. 160 |
| CPF | `customer.cpf` | text | sim | `000.000.000-00`; dígito verificador ("CPF inválido.") |
| Telefone | `customer.phone` | tel | sim | DDD+número; `isValidPhone` ("Telefone inválido.") |

**Endereço** (`checkoutAddressSchema`):

| Label | Campo | Tipo | Obrig. | Regras |
|---|---|---|---|---|
| CEP | `address.zipCode` | text | sim | 8 dígitos, `00000-000`; auto-preenche via CEP |
| Destinatário | `address.recipient` | text | sim | máx. 120 |
| Rua | `address.street` | text | sim | máx. 160 |
| Número | `address.number` | text | sim | máx. 20 |
| Complemento | `address.complement` | text | não | máx. 80 |
| Bairro | `address.district` | text | sim | máx. 80 |
| Cidade | `address.city` | text | sim | máx. 80 |
| UF | `address.state` | select | sim | uma das 27 UFs (`UF_LIST`); **deve coincidir com a UF do CEP** (erro: "O CEP informado é de {UF}. Confira a UF do endereço.", `fieldErrors.state`) |
| Salvar endereço | `saveAddress` | checkbox | não | default `false`; só grava se logado e se não houver endereço igual (mesmo CEP+número+complemento) |

**Entrega:** `shippingMethod` radio `pac` \| `sedex` (obrig.; "Escolha a forma de entrega."). `pickup` existe no enum mas **não é aceito** no checkout.
**Pagamento** (`paymentChoiceSchema`, união discriminada por `method`):
- `pix` → sem campos.
- `credit_card` → `installments` (int 1–24; limitado pelas opções reais, máx. `settings.payments.maxInstallments`), `card`.
- `debit_card` → `card`.
- `boleto` está no schema mas **foi removido da loja** (D-49); só vale se estiver em `settings.payments.enabledMethods` (hoje `["pix","credit_card","debit_card"]`).

**Cartão** (`cardSchema`; **nunca persistir número/CVV**, só bandeira, 4 últimos e titular):

| Label | Campo | Tipo | Regras |
|---|---|---|---|
| Número | `card.number` | text | só dígitos; Luhn ("Número de cartão inválido."); bandeira reconhecida ("Bandeira não aceita.") |
| Nome no cartão | `card.holderName` | text | ≥ 2 palavras, máx. 80 ("Informe o nome como está no cartão.") |
| Validade | `card.expiry` | text `MM/AA` | `isValidExpiry` ("Validade inválida ou vencida.") |
| CVV | `card.cvv` | text | 3 ou 4 dígitos ("CVV inválido.") |

**Demais campos do payload:** `idempotencyKey` (string 8–80, gerada no cliente por tentativa), `lines[]` (`variantId` 1–80, `qty` int 1–99; 1–50 linhas; "Sua sacola está vazia."), `couponCode?` (máx. 40), `expectedTotalCents` (int ≥ 0), `acceptTerms` (`true`; "É preciso aceitar os termos de compra.").
**Resposta de sucesso (`PlaceOrderResult`):** pedido + pagamento; redireciona para `/checkout/pedido?id=`. **Erros específicos:**
- `OUT_OF_STOCK` com `details.code='CART_CHANGED'` e `details.issues[]` (sacola mudou: remover/esgotado/quantidade reduzida);
- `BUSINESS_RULE` com `details.code='TOTAL_CHANGED'` e `details.totalCents` (total divergente do que o cliente viu);
- `VALIDATION` com `details.field='coupon'` (cupom inválido);
- `UNAUTHENTICATED` se `guestCheckout=false` e sem login;
- idempotência: reenvio com a mesma `idempotencyKey` devolve o pedido existente (`duplicate: true`).
- **Cartões de teste (apenas mock, `services/payment/simulation.ts`):** final `0002` recusa (saldo), `0003` recusa (bloqueado), `0005` fica em processamento; demais aprovam. Em produção isto vem do gateway `[A DEFINIR]`.
- **Perfil do checkout:** `getCheckoutProfile` pré-preenche nome/e-mail/CPF/telefone/endereço padrão se logado; `emailHasAccount(email)` avisa para entrar (não revela outros dados).

#### S10 Pedido recebido — `/checkout/pedido?id=` (`features/checkout/OrderReceived`)
- Mostra instruções: **Pix** (código copia-e-cola, QR, expiração `pix.expiresAt`, contagem regressiva); **cartão** (status aprovado/recusado/processando).
- Ações (`PaymentSimulation = 'approve'|'expire'|'refuse'`) **só existem no preview**; em produção são webhooks do gateway. `cancelUnpaidOrder` permite ao cliente cancelar pedido ainda não pago.
- `getOrderReceipt(orderId, user)`: o acesso é por `id` do pedido (visitante) ou dono (logado). `[INFERIDO]` risco: `id` precisa ser não adivinhável (UUID) ou usar token (ver §12).

#### S11–S13 Autenticação (`schemas/auth.ts`, `services/auth/auth.service.ts`)
**Login** (`loginSchema`): `email` (e-mail, minúsculas), `password` (1–72; "Informe a senha."). `options.area: 'store' | 'admin'` define qual área está entrando (cliente não entra no admin e vice-versa `[INFERIDO]` de `login(..., {area})`).
**Cadastro** (`registerSchema`):

| Label | Campo | Tipo | Obrig. | Regras |
|---|---|---|---|---|
| Nome completo | `name` | text | sim | nome e sobrenome, máx. 120 |
| E-mail | `email` | email | sim | único (`CONFLICT` se já existir `[INFERIDO]`) |
| CPF | `cpf` | text | sim | válido |
| Telefone | `phone` | tel | sim | válido |
| Senha | `password` | password | sim | 8–72, ≥ 1 letra e ≥ 1 número |
| Confirmar senha | `confirmPassword` | password | sim | igual a `password` ("As senhas não conferem.") |
| Quero receber novidades | `marketingOptIn` | checkbox | não | default `false` |
| Aceito termos e privacidade | `acceptTerms` | checkbox | sim | `true`; grava `Customer.termsAcceptedAt` |

Efeitos do cadastro: cria `User` (role `customer`) + `Customer` (`stats {0,0}`) + sessão + e-mail `welcome`.
**Recuperar senha:** `POST` com `email` → **resposta sempre igual** (não revela se existe); gera token (validade **60 min**), envia e-mail `password_reset` com link `/recuperar-senha?token=` (cliente) ou `/admin/login?token=` (equipe). **Redefinir:** `token` (≥ 10), `password` (regras acima), `confirmPassword`. Redefinir encerra sessões `[INFERIDO]`.
**Sessão:** TTL **8 h** (`SESSION_TTL_MINUTES = 480`).

#### S15 Minha conta — `/minha-conta`
- Resumo: dados do cliente, pedidos recentes e atalhos. `[INFERIDO]` (feature `AccountOverview`, composta a partir de `getAccountProfile` + `listCustomerOrders`).

#### S16–S17 Pedidos do cliente (`services/customer/customer-orders.service.ts`, `services/order/order-rules.ts`)
- **Lista:** filtro `group`: `all | open | done | canceled` (`orderGroup`). Item `CustomerOrderSummary` (número, data, status, total, itens com imagem).
- **Detalhe (`CustomerOrderDetail`):** itens (snapshot), endereço, pagamento, rastreio, `timeline` **sem notas internas** (`publicOrder` remove `internal: true`), `actions: CustomerOrderActions`, `returnWindowDays`, quantidades ainda devolvíveis por item.
- **Ações (`CustomerOrderActions`):** `pay` (pagamento aberto), `cancel` (não pago, cancela direto), `requestCancellation` (pago e **não enviado**: `payment_approved | in_preparation | ready_to_ship`), `requestReturn` (entregue, dentro do prazo, com itens disponíveis), `review` (entregue), `cancellationPending`.
- **Modal Trocar ou devolver** (`returnRequestSchema`):

| Label | Campo | Tipo | Obrig. | Regras |
|---|---|---|---|---|
| Tipo | `type` | radio | sim | `cancellation` \| `return` \| `exchange` |
| Motivo | `reason` | select | sim | cancelamento: `Desisti da compra`, `Comprei por engano`, `Encontrei um preço melhor`, `O prazo de entrega ficou longo`, `Outro motivo`. Devolução/troca: `O tamanho não serviu`, `Produto com defeito`, `Recebi um produto diferente do pedido`, `Não gostei do caimento ou do tecido`, `Me arrependi da compra`, `Outro motivo` (máx. 120) |
| Detalhes | `details` | textarea | cond. | máx. 600; **obrigatório (≥ 5 car.)** se motivo = "Outro motivo" ("Conte um pouco mais sobre o motivo.") |
| Fotos | `photos[]` | file (imagens) | cond. | até **5**; cada uma `data:image/...` (≤ 700.000 caracteres, reduzida e convertida em WebP no navegador). **Exigida pela interface** quando motivo ∈ {`Produto com defeito`, `Recebi um produto diferente do pedido`} |
| Itens | `items[]` `{orderItemId, qty}` | checkbox+int | cond. | ≥ 1 item para `return`/`exchange` ("Selecione pelo menos um item."); `qty` ≤ disponível |
| Pedido | `orderId` | hidden | sim | — |

  Regras de servidor: ver §7.8.

#### S18 Trocas e devoluções — `/minha-conta/trocas`
- Lista das solicitações (`ReturnRequest`) com status, reembolso estimado, código de postagem reversa, histórico e **conversa** (`messages[]`). Quando a equipe pede informação (`requestsInfo=true`) a solicitação fica `awaitingCustomer`.
- **Responder** (`returnMessageSchema`): `returnId` (obrig.), `text` (1–800, "Informe a mensagem."), `photos[]` (até 5, mesmas regras).

#### S19 Avaliações — `/minha-conta/avaliacoes`
- Lista de itens entregues ainda não avaliados (`listReviewableItems`) e avaliações feitas (`listCustomerReviews`). **Formulário** (`reviewSchema`): `orderId`, `productId`, `rating` (int 1–5; "Escolha uma nota de 1 a 5."), `title` (1–80), `body` (10–1000; "Escreva pelo menos 10 caracteres."). Nasce `status='pending'` (moderada no painel); nome público abreviado (`publicName`).

#### S20 Dados pessoais — `/minha-conta/dados`
**Perfil** (`profileSchema`): `name` (nome+sobrenome, máx. 120), `phone` (válido), `cpf` (**só aceito se a conta ainda não tem CPF**; depois só pelo atendimento), `birthDate` (`AAAA-MM-DD`, ano ≥ 1900 e no passado; vazio permitido). **E-mail não muda por aqui.**
**Trocar senha** (`changePasswordSchema`): `currentPassword` (obrig., 1–72), `newPassword` (regras de senha, **diferente da atual**), `confirmPassword`. Efeito: encerra as **outras** sessões; e-mail `password_changed`.

#### S21 Endereços — `/minha-conta/enderecos` (`addressSchema` = endereço postal + `label`, `recipient`, `isDefault`)
Campos: `label` (1–40, "Informe um nome para o endereço."), `recipient` (1–120), `zipCode`, `street`, `number`, `complement?`, `district`, `city`, `state`, `isDefault` (default `false`). Ações: criar, editar, **definir padrão**, remover. Regra `[INFERIDO]`: o primeiro endereço vira padrão; só um padrão por cliente.

#### S22 Privacidade — `/minha-conta/privacidade`
- **Preferência de marketing:** `marketingOptIn` (boolean).
- **Exportar meus dados:** `exportPersonalData` → JSON (`PersonalDataExport`: perfil, endereços, pedidos, avaliações, trocas, e-mails `[INFERIDO]`).
- **Pedir exclusão** (`dataDeletionSchema`): `password` (obrig.), `reason?` (máx. 500), `confirm` (`true`). Efeito: grava `dataDeletionRequestedAt/Reason` e envia e-mail; a **equipe** decide (anonimizar ou recusar) em A24; o cliente pode **cancelar** o pedido.

#### S23 E-mails da conta — `/minha-conta/emails`
- Lista e marca como lido os e-mails do próprio cliente (`listAccountEmails`, `markEmailRead`). **Em produção esta tela some** (e-mails reais vão para a caixa do cliente) `[INFERIDO]`.

#### S24 Institucionais e Contato — `/[pagina]`
- Slugs: `sobre`, `contato`, `perguntas-frequentes`, `privacidade`, `termos`, `entrega`, `trocas-e-devolucoes`, `formas-de-pagamento`, `atendimento` (`settings.pages`). Texto "rich text" simples: parágrafos por linha em branco, `## `/`### `, listas `- `, `**negrito**`, `[link](url)` (`utils/rich-text`). Somente `status='published'` (ausente = publicada) aparece.
- **Formulário de Contato** (`contactSchema`): `name` (1–120), `email`, `subject` ∈ {`Dúvida sobre produto`, `Pedido e entrega`, `Trocas e devoluções`, `Atacado`, `Outros`}, `message` (10–2000), `orderNumber?` `[INFERIDO]` (o service o inclui no corpo). Efeito: e-mail `contact` para `settings.store.email` + e-mail `contact_ack` ao remetente.

### 3.B Painel administrativo

Regras comuns a todas as telas do painel (`features/admin/shared/*`, `services/admin/*`):
- **Paginação no cliente:** hoje as listagens carregam tudo e paginam no navegador; o tamanho vem da preferência do usuário `adminPrefs.pageSize ∈ {10,20,50,100}` (padrão 10). **No back-end, paginar no servidor** (`page`, `per_page`) mantendo esses valores.
- **Auditoria:** toda escrita grava `AuditLog` (`entity`, `entityId`, `action`, `before`, `after`, ator). Ver §4.35 e §5.20.
- **Permissão:** `assertCan(actor, módulo, ação)`; `admin` e `system` passam sempre; `staff` só com `permissions[módulo]` contendo a ação.
- **Status ativo/inativo:** botões verde (ativo) / vermelho (inativo) (D-62).
- **Exclusões:** confirmação sempre; várias entidades **não podem ser excluídas se já usadas** (regras em §7).

#### A1 Login do painel — `/admin/login`
Feature `features/admin/PasswordReset` (`AdminLoginSwitch`). `email`, `password` (mesmas regras de S11, `area:'admin'`). Só `admin`/`staff`. `?next=` redireciona após entrar. `?token=` abre o formulário de **definir/redefinir senha** da equipe (campos `password`, `confirmPassword`, mesmas regras) e `?recuperar=` abre o **pedido de recuperação** (e-mail). Link de redefinição vem em e-mail (`sendTeamResetLink` / `requestPasswordReset`). O bloco `DemoCredentials` (contas demo) é **só preview**.

#### A2 Dashboard — `/admin/dashboard` (`dashboard.service.ts`, permissão `dashboard:view`)
- **Filtro:** `range ∈ {7, 30, 90}` dias (padrão 30).
- **Resposta (`DashboardData`):** `kpis {revenueCents, orders, averageTicketCents, itemsSold, refundsCents}` (cada `Kpi` com valor e comparação com o período anterior `[INFERIDO]`), `days[]` (série diária no fuso da loja, `dayKey`), `channels {retailCents, wholesaleCents}`, `pipeline[{status,label,count}]`, `pending {awaitingPayment,toPrepare,readyToShip,openReturns,pendingReviews,cancellationRequests}`, `topProducts[]`, `lowStock {total, rows[]}`, `recentOrders[]`.
- **Regra:** receita considera pedidos pagos (`paidAt`) menos estornos `[INFERIDO]` — confirmar fórmula em `dashboard.service.ts` antes de implementar (`[A DEFINIR]` exatidão).

#### A3 Pedidos — `/admin/pedidos` (`order-admin.service.ts`, `orders:view/edit`)
- **Colunas:** Pedido (número `GN-000001`), Cliente, Itens, Total, Forma de pagamento, Status do pagamento, Status do pedido (`OrderAdminRow` também traz `channel`, `shippingMethod`, `trackingCode`, `createdAt`, `updatedAt`).
- **Filtros:** `q` (número/cliente/e-mail), `status` (8 valores de pedido), `channel` (`retail|wholesale`), `paymentMethod`, `from`/`to` (`AAAA-MM-DD`, inclusivo, fuso `-03:00`).
- **Visões:** lista e **Kanban** (colunas por status; arrastar = `moveOrder`).
- **Antes de listar:** o service varre e **cancela Pix/pedidos vencidos** (`sweepExpiredOrders`) — no Laravel isto deve ser um *scheduled job* (não no request).
- **Mover (Kanban/ações):** `moveKind`: `confirm_payment | advance | back | ship | cancel | cancel_composite`. Alvos válidos: `adminMoveTargets` (§7.2). `ship` exige `trackingCode`; `cancel*` exige `reason`.

#### A4 Detalhe do pedido — `/admin/pedidos/[id]`
- **Dados:** pedido (snapshots de cliente/endereço/itens), pagamento (`Payment` + `history`), remessa, `timeline[]` (incluindo notas internas), devoluções do pedido, e-mails relacionados (`relatedId = orderId`), `targets` (status permitidos).
- **Ações:** **Adicionar nota interna** (`text` 1–1000; "Escreva a nota."/"Use no máximo 1000 caracteres."); **Mover status** (campos `to`, `trackingCode?`, `reason?`); **Confirmar pagamento manualmente** (só pedido `awaiting_payment`; chama a aprovação do pagamento); **Emitir nota fiscal demonstrativa** (A9).

#### A5–A6 Trocas e devoluções — `/admin/trocas`, `/admin/trocas/[id]` (`return-admin.service.ts`, `return.service.ts`, `returns:view/edit`)
- **Colunas:** Pedido, Tipo, Motivo, Estorno, Aberta em, Status; destaque de "cliente respondeu" (`hasUnansweredCustomerMessage`).
- **Detalhe:** itens, fotos (galeria), conversa, histórico, `refundCents`, `reverseShippingCode`, `replacementOrderId`.
- **Ações e campos:**
  - **Aprovar** (`note?`): cancelamento é executado na hora (estorno total); troca/devolução gera `reverseShippingCode` (formato `LR#########BR`, demonstrativo) e e-mail com instruções (levar à agência em até 7 dias).
  - **Recusar** (`reason` ≥ 5 caracteres, "Explique o motivo da recusa para o cliente.").
  - **Registrar recebimento** (`resellable: Record<orderItemId, boolean>`, padrão `true`): status `received`.
  - **Concluir:** devolve ao estoque só o `resellable`, estorna proporcional (troca não estorna), atualiza estatísticas e, se tudo voltou, pedido → `returned`.
  - **Enviar mensagem** (`text` 1–800, `photos[]?`, `requestInfo?`): `requestInfo=true` marca `awaitingCustomer`; e-mail `return_message`/`return_info_requested`.
  - **Criar pedido de reposição** (só `exchange`, `createExchangeReplacement`): gera `Order` com `isExchangeReplacement=true`, **custo zero** (D-14).

#### A7 Entregas — `/admin/entregas` (`shipping-admin.service.ts`, `shipping:view/edit`)
- **Colunas:** Pedido, Destinatário, Envio, Rastreio, Previsão, Status (`DeliveryRow`: `method`, `carrier`, `city/state`, `priceCents`, `deadlineDays`, `shippedAt`, previsão = dias úteis desde a postagem).
- **Ações:** `shipOrder(orderId, trackingCode)` (pedido `ready_to_ship` → `shipped`); `advanceShipment(shipmentId, step ∈ {in_transit, out_for_delivery, delivered}, note?)`; `updateTrackingCode(shipmentId, trackingCode)`. Cada passo acrescenta evento em `Shipment.events` e, em `delivered`, move o pedido a `delivered` + e-mail.
- Status de remessa: `pending | label_created | posted | in_transit | out_for_delivery | delivered | returned`.

#### A8 Financeiro — `/admin/financeiro` (`finance-admin.service.ts`, `finance:*`)
- **Filtro:** `range ∈ {7, 30, 90, 365}`.
- **Resposta:** `kpis {grossCents, refundsCents, netRevenueCents, feesCents, cogsCents, expensesCents, profitCents}`, `marginPercent`, `paidOrders`, `byMethod[]`, `byChannel`, `byCategory[]`, `days[]`, `ledger[]` (extrato).
- **Despesas** (`expenseInputSchema`): `description` (1–120), `category` ∈ {`Marketing`, `Embalagens`, `Frete e logística`, `Plataforma e ferramentas`, `Impostos e taxas`, `Equipe`, `Produção`, `Outras`}, `amountCents` (int 1–100.000.000), `date` (`AAAA-MM-DD`, ao meio-dia `-03:00`). CRUD: criar, editar, excluir.
- **Exportar Excel** (`exportFinanceXlsx({view:'extrato'|'despesas', range})`): hoje gerado no navegador; no back-end, endpoint que devolve `.xlsx` `[A DEFINIR]` (colunas: ver `Finance/index.tsx`: Data, Tipo, Descrição, Valor / Data, Despesa, Categoria, Valor).
- **Taxas e CMV:** `Payment.feeCents` (percentual + fixo por método, `settings.payments.fees`); CMV = soma de `OrderItem.unitCostCents × qty`.

#### A9 Fiscal — `/admin/fiscal` (`invoice-admin.service.ts`, `invoices:*`)
- **DEMONSTRATIVO:** documentos marcados "SEM VALOR FISCAL" (`Invoice.isDemo: true`). Numeração fictícia sequencial (`Counter 'invoice'`), `series = settings.fiscal.series` ("900").
- **Colunas:** pedidos "para emitir" (Pedido, Cliente, Pago em, Total); notas (Número, Pedido, Emitido em, Valor, Situação `issued|canceled`).
- **Ações:** `getInvoiceDraft(orderId, notes?)` (pré-visualização/PDF), `issueInvoice(orderId, notes?)` (só pedido pago; uma nota emitida por pedido `[INFERIDO]`), `updateInvoiceNotes(id, notes)` (só `issued`), `cancelInvoice(id, reason)`. PDF gerado no front (`jspdf`). **Integração fiscal real: [A DEFINIR]** (`INVOICE_PROVIDER`).

#### A10 Produtos (lista) — `/admin/produtos` (`catalog-admin.service.ts`)
- **Colunas:** Produto, Categoria, Preço, Estoque (estado `ok|low|out` agregado), Status, Vendidos.
- **Filtros:** `q`, `status` (`draft|active|inactive`), `categoryId`, `stock` (`ok|low|out`).
- **Ações:** abrir/editar, **duplicar**, **mudar status**, **excluir** (só se `hasSales=false`; vendido só desativa).

#### A11 Editor de produto — `/admin/produtos/novo` e `/admin/produtos/[id]` (`schemas/admin-catalog.ts#productInputSchema`)
| Label | Campo | Tipo | Obrig. | Regras |
|---|---|---|---|---|
| Nome | `name` | text | sim | máx. 120 |
| Slug | `slug` | text | não | minúsculas/números/hífen, máx. 80; vazio = gerado do nome; ao mudar, grava `SlugRedirect` |
| Descrição curta | `shortDescription` | text | não | máx. 200 |
| Descrição | `description` | textarea | não | máx. 5000 |
| SKU base | `skuBase` | text | sim | `^[A-Z0-9-]{3,24}$`, maiúsculas; único `[INFERIDO]` |
| Marca | `brand` | text | não | máx. 60; padrão `GUINU` |
| Categoria | `categoryId` | select | sim | "Selecione a categoria." |
| Coleções | `collectionIds[]` | multiselect | não | — |
| Tags | `tags[]` | chips | não | até 20, cada ≤ 30, minúsculas |
| Status | `status` | select | sim | `draft|active|inactive` |
| Destaque | `featured` | switch | não | `false` |
| Lançamento | `isNew` | switch | não | `false` |
| Canal | `channel` | select | sim | `retail|wholesale|both` |
| Custo | `costCents` | money | sim | int ≥ 0 |
| Preço | `priceCents` | money | sim | int > 0 ("O preço precisa ser maior que zero.") |
| Promoção | `promotion {priceCents, startsAt?, endsAt?}` | money+datas | não | `priceCents` **menor** que o preço; `endsAt` > `startsAt` |
| Preço de atacado | `wholesalePriceCents` | money | cond. | **obrigatório se `channel ≠ retail`** ("Informe o preço de atacado.") |
| Cores | `colors[] {code?, name, hex}` | lista | sim (1–20) | `name` 1–40, sem nomes repetidos ("Há cores com o mesmo nome."), `hex` `#RRGGBB`; `code` gerado do nome |
| Tamanhos | `sizes[]` | chips | sim (1–12) | 1–6 caracteres, MAIÚSCULAS, sem repetidos |
| Variações | `variants[] {colorCode, size, minStock, active, priceCents?, initialStock?}` | tabela | não | `minStock` 0–9999, `priceCents` > 0 (sobrescreve o preço), `initialStock` 0–99999 **só para variação nova** (vira entrada de estoque) |
| Imagens | `images[] {id?, src, alt, colorCode?}` | upload | não (máx. 40) | `src`: caminho `/...` ou `data:image/...` (≤ 1.500.000 car.); `alt` obrig. 1–160; ordem = posição na lista |
| Composição / Tecido / Caimento | `specs.composition/fabric/fit` | text | não | ≤ 160 / 160 / 60 |
| Gramatura | `specs.weightGsm` | int | não | 1–2000 |
| Lavagem / Cuidados | `specs.washing/care` | text | não | ≤ 300 |
| Tabela de medidas | `sizeTableId` | select | não | — |
| Frete | `shipping {weightGrams, lengthCm, widthCm, heightCm}` | int | sim | peso 1–30000 g ("Informe o peso."); dimensões 1–200 cm |
| Fiscal | `fiscal {ncm, cest?, cfop, origin, unit}` | text | sim | NCM `0000.00.00`; CFOP 4 dígitos; origem `0`–`8`; unidade 1–6 (MAIÚSCULAS); CEST ≤ 10 |
| SEO | `seo {title?, description?}` | text | não | ≤ 70 / ≤ 160 |

- **Efeitos:** SKU de variação gerado `{skuBase}-{COR(3)}-{TAM}` (`colorSkuPart`; ex.: `GNU-CAM-001-PRE-M`); id de variação `{productId}_{cor}_{tam}`; criar variação cria `InventoryItem` e movimentação `in`.

#### A12 Categorias — `/admin/categorias` (`categoryInputSchema`)
`name` (1–60), `slug?`, `description` (≤ 400), `parentId?`, `image?`, `bannerImage?` (ref. de imagem), `sortOrder` (0–999), `status`, `seo {title≤70, description≤160}`. Ações: salvar, excluir (bloqueado se houver produtos/subcategorias `[INFERIDO]`), `applySubcategoryChanges` (editar subcategorias em lote dentro do modal da mãe). Categorias com `rule` (`new_arrivals`, `on_sale`) são do sistema `[INFERIDO]` (não excluir).

#### A13 Coleções — `/admin/colecoes` (`collectionInputSchema`)
`name` (1–60), `slug?`, `description` (≤ 600), `bannerImage?`, `bannerImageMobile?`, `startsAt?`, `endsAt?` (fim > início), `sortOrder`, `status`, `seo`, `productIds[]`. Coleção "viva" = ativa e dentro da janela (`isCollectionLive`).

#### A14 Estoque — `/admin/estoque` (`inventory-admin.service.ts`)
- **Colunas:** Variação, SKU, Físico (`onHand`), Reservado, Disponível (`onHand − reserved`), Mínimo, Nível (`ok|low|out`).
- **Filtros:** `q`, `level`, `productId`, `includeInactive`.
- **Ajuste** (`stockAdjustmentSchema`): `variantId`, `mode` ∈ {`entry` soma, `exit` subtrai, `count` define saldo físico}, `qty` (int 0–99999; **> 0** salvo em `count`), `reason` (1–160, obrig.), `minStock?` (0–9999). Gera `StockMovement` tipo `adjust` (qty com sinal).
- **Novo registro** (`stockRecordCreateSchema`): `productId`, `colorCode`, `size` (1–8), `qty` (0–99999), `minStock` (0–9999), `reason`.
- **Editar cadastro** (`stockRecordUpdateSchema`): `variantId`, `minStock`, `active` (**saldo só muda por movimentação**).
- **Histórico:** `listStockMovements(variantId, limit=50)`. **Excluir registro:** `deleteStockRecord(variantId)`.

#### A15 Tabelas de medidas — `/admin/tabelas-de-medidas` (+`/nova`, `/[id]`) (`sizeTableInputSchema`)
`name` (1–80), `garmentType` ∈ {`top`,`bottom`,`shorts`,`other`}, `status` (default `active`), `columns[] {key, label}` (1–8; `label` 1–30; chaves únicas), `rows[] {size, values{chave→número 0–400}}` (1–20; tamanhos únicos; todas as medidas preenchidas), `howToMeasure[]` (≤ 10, cada ≤ 240), `notes` (≤ 500), `categoryIds[]`, `fitRule {enabled, bodyRanges[{size,heightMinCm,heightMaxCm,weightMinKg,weightMaxKg}], measureColumnKey?, easeCm{slim,regular,loose}}` (se `enabled`, **toda linha precisa de faixa** e min ≤ max). Ações: salvar, ativar/inativar, duplicar, excluir.

#### A16 Cupons — `/admin/cupons` (`couponInputSchema`)
| Campo | Regras |
|---|---|
| `name` | 1–60 (nome interno) |
| `code` | `trim`, MAIÚSCULAS, sem espaços; 3–24; `^[A-Z0-9_-]+$`; **único**; não muda após o 1º uso |
| `description` | ≤ 160 |
| `type` | `percent` (value 1–100), `fixed` (value = centavos ≥ 1), `free_shipping` (value 0) |
| `minSubtotalCents` | ≥ 0 |
| `usageLimit`, `perCustomerLimit` | int 1–1.000.000; por cliente ≤ total; limite **não pode ficar abaixo dos usos** |
| `startsAt`, `endsAt` | datas; fim > início |
| `channel` | `retail|wholesale|both` (default `retail`) |
| `combinableWithPromotions` | boolean (default `false`) |
| `status` | `active|inactive` |
| `categoryIds[]`, `collectionIds[]`, `productIds[]` | escopo; categorias e coleções **somam** (vale se estiver em qualquer uma); subcategoria herda da mãe; "Lançamentos"/"Ofertas" são categorias por regra |

- **Colunas:** Cupom, Desconto, Utilização (reservados + confirmados), Validade, Status derivado `couponState`: `inactive > expired > exhausted > scheduled > active`.
- **Ações:** salvar, ativar/desativar, excluir (**não exclui cupom já usado**, só desativa).

#### A17 Promoções — `/admin/promocoes` — **NÃO IMPLEMENTADA**
Apenas `PlannedFeature` com texto institucional (`app/admin/(protected)/promocoes/page.tsx`). **Nenhum campo, tabela ou endpoint existe.** Regras a definir com a cliente em `docs/PENDENCIAS.md` §1. **Não implementar** até a definição. (Promoção **por produto** já existe e é outra coisa: `Product.promotion`, ver A11/§7.1.)

#### A18 Avaliações — `/admin/avaliacoes` (`review-admin.service.ts`, `reviews:*`)
Lista com sentimento (`positive|neutral|negative` derivado da nota). Ações: `setReviewStatus(id, 'approved'|'rejected'|'pending')` e `replyToReview(id, body)` (resposta pública da loja `{body, at, by}`). Só `approved` aparece na loja.

#### A19 Clientes — `/admin/clientes`, `/admin/clientes/[id]` (`customer-admin.service.ts`, `customers:*`)
- **Colunas:** Cliente, Telefone, Segmento, Pedidos, Total gasto, Última compra, Status. **Filtros:** busca, segmento, tipo (`consumer|wholesaler`), status.
- **Segmento (`customerSegment`):** `vip` (≥ 5 pedidos **ou** ≥ R$ 1.500,00 gastos), `new` (0 pedidos), `inactive` (sem compra há ≥ 180 dias), `recurring` (≥ 2 pedidos; **limite fixo, independe do ajuste de A20**), senão `new`.
- **Ficha:** cadastro, pedidos, trocas, avaliações, endereços, ticket médio. **Ações:** salvar observações internas (`notes`), bloquear/reativar (`status`; bloquear desativa o `User` e encerra sessões). **CPF/e-mail não são editados pela equipe.**

#### A20 Clientes recorrentes — `/admin/recorrentes` (`recurring-admin.service.ts`)
- **Regra atual (exemplo funcional, D-70):** consumidor com `stats.ordersCount ≥ minOrders`; `minOrders` ajustável (int 1–100, padrão **2**), guardado em `meta` (`recurringMinOrders`) → **no back-end: tabela de configurações**. Ordenação: mais pedidos, depois maior total gasto.
- **Ficha (`RecurringCustomerDetail`):** cadastro, endereços, `purchases[]` com itens, `ticketCents`, `products[]` agregados (nome, qtd, total; pedidos cancelados ignorados), `hasAccount`.
- **Pendente com a cliente:** critério definitivo e benefícios (`docs/PENDENCIAS.md` §2–3).

#### A21 Brindes — `/admin/brindes` (`gift-admin.service.ts`, `giftRuleInputSchema`)
| Campo | Regras |
|---|---|
| `name` | 1–60 |
| `gift` | 1–80 |
| `minOrders` | int 1–100 ("O mínimo é 1 pedido."); **vale o maior entre este e `recurringMinOrders`** (`effectiveMinOrders`) |
| `minPurchaseCents` | int 0–10.000.000; **informativo** (não validado no checkout) |
| `messageSubject` | 1–90; aceita `{nome}`, `{brinde}`, `{valor}` |
| `messageBody` | 10–1200; mesmas variáveis |
| `status` | `active|inactive` |

- **Elegibilidade:** `status='active'`, `marketingOptIn=true`, `anonymizedAt` vazio, `type='consumer'`, `stats.ordersCount ≥ minOrders efetivo`.
- **Disparo** (`dispatchGiftRule`): só regra ativa; envia e-mail (`template='gift_offer'`, `relatedId=ruleId`) **apenas a elegíveis que ainda não receberam** (`notifiedCustomerIds`); erros: "Ative a regra antes de enviar a mensagem.", "Nenhum cliente atende aos critérios…", "Todos os clientes elegíveis já receberam esta mensagem."; atualiza `lastDispatchAt/Count`.
- **Colunas:** nome/brinde, critérios (valor efetivo), elegíveis, último envio, ações. **Envio de teste** (A23). O brinde **não é concedido ao pedido** (pendente com a cliente).

#### A22 E-mails — `/admin/emails` (`inbox.service.ts`)
Caixa simulada: filtros `q`, `template`, `unreadOnly`; ver e-mail (HTML isolado em iframe sem scripts), marcar lido. **Em produção:** vira **log de e-mails enviados** (`EmailMessage`) `[INFERIDO]`.

#### A23 Templates — `/admin/templates` (`email-template-admin.service.ts`, `test-email.service.ts`)
- **Aba "Identidade visual"** (`EmailTemplateConfig`, vale para **todos** os e-mails): `logo?`, `showLogo`, `companyName` (obrig., ≤ 60), `siteUrl` (**deve começar com `http(s)://`**, ≤ 200), `headerAlign` (`left|center`), `colors{page,header,headerText,card,text,accent,buttonText,footer,footerText}` (`#RRGGBB`), `font` (`sans|humanist|verdana|serif`), `baseSize` (12–22), `title`, `greeting`, `body`, `image?`, `showButton`, `buttonLabel`, `buttonUrl`, `buttonAlign`, `address`, `phone`, `email`, `footerNote`, `socials[{id: instagram|facebook|whatsapp|tiktok|youtube, url}]`. Gravado em `meta` (`emailTemplateConfig`).
- **Aba "Textos de cada e-mail":** por tipo (**20 tipos**, catálogo em `services/notifications/email-kinds.ts`) edita `subject` (≤120), `title` (≤90), `greeting` (≤80), `intro` (≤600), `buttonLabel` (≤40) com variáveis `{nome} {pedido} {tipo} {motivo} {resultado} {minutos} {assunto}` conforme o tipo; campo vazio ou igual ao padrão volta ao padrão. Gravado em `meta` (`emailKindTexts`).
- **Enviar template de teste:** `{to, subject, body, html?, template: 'template_test'|'gift_test'}` → grava e-mail `[Teste] …` sem `relatedId`.
- **Restaurar padrão** e pré-visualização (desktop/celular) são do front.

#### A24 Privacidade (LGPD) — `/admin/privacidade` (`privacy-admin.service.ts`)
Lista pedidos de exclusão (`pending`) e anonimizados. Ações: **anonimizar** (`anonymizeCustomer`: nome → "Cliente anonimizado", limpa dados pessoais; pedidos/fiscais ficam; marca `anonymizedAt`) e **recusar** (`declineDeletion(customerId, reason)`, motivo obrigatório; e-mail `data_deletion_declined`).

#### A25 Banners — `/admin/banners` (`bannerInputSchema`)
`placement` (`hero|secondary`), `title` (1–80), `eyebrow` (≤ 40), `subtitle` (≤ 160), `buttonLabel` (≤ 30), `link` (começa com `/` ou `https://`, ≤ 300), `imageDesktop`, `imageMobile` (obrig.), `imageAlt` (1–140), `textTone` (`light|dark`), `align` (`left|center|right`), `startsAt?`, `endsAt?` (fim > início), `status`. Ações: salvar, ativar/inativar, **mover cima/baixo** (`sortOrder`), excluir. Estado derivado `active|inactive|scheduled|expired`.

#### A26 Banners inteligentes — `/admin/banners/inteligentes` (`campaignInputSchema`, `campaign-admin.service.ts`, `marketing/campaigns.ts`)
- **Campos:** `name`, `mode` (`image|builder`), `format` (`modal|topbar|inline`), `status` (`draft|active|inactive`), `priority` (0–100; maior vence), `startsAt?`, `endsAt?`, `audiences[]` (≥ 1 de `all, new, returning, authenticated, guest, just_logged_in, first_visit`), `rules {trigger(immediate|delay|after_login), delaySeconds 0–600, pages(home|all|specific), paths[≤20 caminhos "/..."], device(all|mobile|desktop), frequency(once_per_visitor|once_per_session|once_per_day|always|every_n_hours), frequencyHours 1–2160, dismissible, reappearAfterCloseHours 0–2160}`, `link {type(none|external|internal|section|product|collection), target ≤ 300, newTab}`, `image {desktop, mobile, alt, fit(cover|contain), position}`, `content {title, subtitle, description, productName, productImage, priceOriginal?, pricePromo?, discountPercent 1–99?, buttonLabel, buttonColor, buttonTextColor, backgroundType(color|image), backgroundColor, backgroundImage, textColor, layout(left|right|center), countdown}` (cores `#RRGGBB`; contador exige `endsAt`).
- **Ações:** salvar, ativar/inativar, **duplicar**, excluir; `listCampaignLinkTargets` (destinos para o seletor: páginas fixas, produtos, coleções). **Métricas** anônimas `CampaignStats` por `campaignId:device` (`views`, `clicks`, `closes`).
- **Loja:** `listLiveCampaigns` (vivas) e `trackCampaignEvent(campaignId, device, 'view'|'click'|'close')` (`CampaignEvent` em `marketing/campaign-tracking.ts`). A **seleção por público/frequência é feita no navegador** (`campaigns.ts`, histórico em `stores/campaigns.ts`); o back-end só serve as vivas e conta eventos.

#### A27 Conteúdo — `/admin/conteudo` (`content-admin.service.ts`, `admin-content.ts`; permissão `seo`)
- **Páginas institucionais** (`institutionalPageSchema`): `title` (1–80), `body` (20–20.000), `seoTitle` (≤ 70), `seoDescription` (≤ 160).
- **Avisos de topo:** lista até 6 `{id, text 1–90, link ("" | "/..." | "https://...")}`.
- **Benefícios:** 1–6 `{id, title 1–40, text 1–80, icon ∈ truck|refresh|credit-card|shield|package|store}`.
- **Seções da home:** `{key, title 1–40, enabled}` (chaves fixas listadas em S1).
- **Blocos da marca:** `aboutTitle` (1–80), `aboutText` (1–1200), `aboutImage`, `newsletterTitle` (1–80), `newsletterText` (1–200).

#### A28 Políticas — `/admin/politicas`, `/admin/politicas/[tipo]` (`policy-admin.service.ts`, `commerce/policies.ts`)
**Três** tipos fixos (`key` → slug): `termos-de-uso` → `termos`, `politica-de-privacidade` → `privacidade`, `trocas-e-devolucoes` → `trocas-e-devolucoes` (`POLICIES` em `commerce/policies.ts`). Cada um tem texto-modelo. Campos: `title` (1–80), `body` (20–40.000). Ações: **salvar rascunho** (`draft {title,body,updatedAt}` sem afetar o site), **publicar**, **despublicar**, excluir. Status `published|draft|unpublished`.

#### A29 Notificações — `/admin/notificacoes` (`admin-notifications.ts`, `inbox.service.ts`)
Tipos: `low_stock`, `new_order`, `wholesale_pending`, `return_requested`, `review_pending`, `data_request`, `system`. Filtros: `unreadOnly`, `kind`, `limit`. Ações: marcar lida, marcar todas. Contador de não lidas (sino). **`dedupeKey`** evita notificar duas vezes o mesmo evento. Preferências de aviso flutuante em A32.

#### A30 Usuários e permissões — `/admin/usuarios` (`team-admin.service.ts`, `users:*`)
`teamMemberSchema`: `name` (1–80), `email` (único; "Este e-mail já está em uso."), `role` (`admin|staff`), `permissions` (mapa módulo → ações `view|create|edit|delete`; **staff precisa de ≥ 1 módulo**: "Marque ao menos um módulo para o funcionário."). Módulos: `dashboard, products, categories, collections, inventory, orders, returns, customers, wholesale, finance, coupons, shipping, sizeTables, invoices, banners, reviews, seo, users, audit, settings`. Ações: criar (senha provisória aleatória + **link para definir senha** por e-mail), editar, ativar/inativar, **reenviar link de redefinição**. `isSelf` impede alterar a si mesmo `[INFERIDO]`.

#### A31 Auditoria — `/admin/auditoria` (`audit-admin.service.ts`, `audit:view`)
Colunas: Quando, Quem, Ação, Área, Registro. `AuditLog {id, at, actorId, actorName, actorRole, entity, entityId, action, before?, after?}`. Rótulos por `auditActionLabel(action)`.

#### A32 Configurações — `/admin/configuracoes` (`settings.service.ts`)
Seções: **Meu perfil** (`profileSchema` do painel: `name` 1–80, `email`, `phone` opcional ≥ 10 dígitos ≤ 13, `avatar` data URL ≤ 60.000 car.), **Segurança** (`securitySchema`: `currentPassword`, `newPassword`, `confirmPassword`, diferente da atual), **Informações da loja** (`storeInfoSchema`: `name`, `description ≤ 300`, `legalName ≤ 120`, `email`, `phone`, `whatsapp`, `serviceHours ≤ 120`, `instagram`, `facebook`, `logoDark`, `logoLight`), **Preferências** (`preferencesSchema`: `pageSize 10|20|50|100`, `toastEnabled`, `mutedKinds[]`, `toastSeconds 5|8|12`), **Notificações** e **Aparência** (tema claro/escuro; `guinu_admin_theme`).
> **LACUNA IMPORTANTE:** as configurações de **pagamento, frete, devoluções, atacado, fiscal, SEO global e checkout** (`Settings.payments/shipping/returns/...`) **não têm tela de edição** — só existem no seed. O back-end precisa de um local para elas (ver §4 `settings`) e `[A DEFINIR]` se haverá tela.

#### A33 Roteiro demo — `/admin/demonstracao`
Somente preview (roteiro de apresentação e "Restaurar dados iniciais" = `resetToSeed`, exige `settings:delete`). **Não implementar no Laravel** (usar seeders/`migrate:fresh --seed` em ambiente de homologação).

---

## 4. Modelo de dados

**Fonte:** `types/*.ts` (entidades), `mock/database/db.ts` (tabelas e índices do Dexie), `repositories/types.ts` (lista de repositórios), `mock/data/*.json` (seed). **Regras gerais** (`types/common.ts`):
- **IDs:** o front usa string estável (`prd_001`, `cus_001`…); o próprio tipo documenta "UUID v4 no Supabase". **Recomendo `uuid` (ou ULID) como PK** em todas as tabelas `[INFERIDO]`. O seed usa ids legíveis; ver §11.
- **Dinheiro:** **inteiro em centavos** (`Cents`, D-09). Nunca `decimal`/float. Colunas terminam em `_cents`. No JSON da API manter `...Cents` (camelCase).
- **Datas:** `timestamp` em UTC (ISO 8601 no JSON). Exibição em `America/Sao_Paulo`. Datas sem hora (nascimento, despesa) → `date`.
- **Chaves JSON:** camelCase (como nos tipos). No banco, snake_case; o `API Resource` converte.
- **Timestamps:** toda entidade com `created_at`/`updated_at` (`Entity`), exceto onde indicado.
- **Soft delete:** ver 4.37.

> Notação das tabelas: **Nulo?** `N` = não nulo, `S` = pode ser nulo. **Único/Índice:** `U` único, `I` índice. Para `varchar` sem tamanho, usar 255.

### 4.1 `users` (`types/user.ts#User`; Dexie `users: 'id, email, role, customerId'`)
| Coluna | Tipo | Nulo? | Único/Índice | Default | Descrição |
|---|---|---|---|---|---|
| id | uuid | N | PK | — | |
| email | varchar(160) | N | U | — | minúsculas |
| name | varchar(120) | N | | — | |
| role | enum(`admin`,`staff`,`customer`,`wholesaler`) | N | I | — | |
| password | varchar | N | | — | hash **bcrypt/argon2** (o front usa SHA-256+salt só no mock — **não portar**) |
| status | enum(`active`,`inactive`) | N | | `active` | inativo não loga |
| permissions | json | N | | `{}` | `PermissionMap`; só `staff` (admin = tudo) |
| customer_id | uuid FK→customers | S | I | | só `customer`/`wholesaler` |
| phone | varchar(20) | S | | | perfil da equipe |
| avatar | text / path | S | | | foto (data URL ≤ 60 KB no mock → guardar arquivo) |
| admin_prefs | json | S | | | `{pageSize,toastEnabled,mutedKinds[],toastSeconds}` |
| last_login_at | timestamp | S | | | |
| is_demo | boolean | N | | false | só seed demo |
| email_verified_at, remember_token | — | S | | | padrão Laravel (verificação de e-mail **não existe** no front → `[A DEFINIR]`) |

### 4.2 Sessões / tokens (`types/user.ts#Session`; Dexie `sessions`)
Usar `personal_access_tokens` do Sanctum (`id`, `tokenable`, `name`, `token`, `abilities`, `last_used_at`, `expires_at`). **TTL 8 h** (`SESSION_TTL_MINUTES=480`). "Encerrar as outras sessões" (trocar senha) = apagar os outros tokens do usuário.

### 4.3 Redefinição de senha (hoje guardada em `meta` com chave `reset:<token>`; `auth.service.ts`)
Usar `password_reset_tokens` padrão do Laravel. Validade **60 min**.

### 4.4 `customers` (`types/customer.ts#Customer`; Dexie `customers: 'id, email, userId, type, status, cpf'`)
| Coluna | Tipo | Nulo? | Único/Índice | Default | Descrição |
|---|---|---|---|---|---|
| id | uuid | N | PK | | |
| user_id | uuid FK→users | S | I | | ausente = comprou como visitante |
| type | enum(`consumer`,`wholesaler`) | N | I | `consumer` | |
| name | varchar(120) | N | | | vira "Cliente anonimizado" na LGPD |
| email | varchar(160) | N | U | | |
| cpf | char(11) | S | I | | só dígitos |
| phone | varchar(13) | N | | | só dígitos |
| birth_date | date | S | | | |
| status | enum(`active`,`inactive`) | N | I | `active` | bloqueio |
| marketing_opt_in | boolean | N | | false | |
| notes | text | N | | '' | observação interna |
| stats_orders_count | int | N | | 0 | desnormalizado: **+1 ao aprovar pagamento, −1 ao cancelar pedido pago** (`applySaleStats`) |
| stats_total_spent_cents | bigint | N | | 0 | idem (±`totalCents`) |
| stats_last_order_at | timestamp | S | | | só sobe ao aprovar |
| data_deletion_requested_at | timestamp | S | | | LGPD |
| data_deletion_reason | varchar(500) | S | | | |
| anonymized_at | timestamp | S | | | |
| terms_accepted_at | timestamp | S | | | |
| is_demo | boolean | N | | false | |
**Favoritos:** pivô `customer_favorites (customer_id, product_id, created_at)` substitui `favoriteProductIds[]`.

### 4.5 `addresses` (`Address`; Dexie `addresses: 'id, customerId'`)
`id` uuid PK · `customer_id` uuid FK N I · `label` varchar(40) N · `recipient` varchar(120) N · `zip_code` char(8) N · `street` varchar(160) N · `number` varchar(20) N · `complement` varchar(80) S · `district` varchar(80) N · `city` varchar(80) N · `state` char(2) N · `is_default` boolean N default false (**um por cliente**).

### 4.6 `wholesale_accounts` (`WholesaleAccount`; **fase 9 bloqueada**, só seed)
`id`, `customer_id` FK, `cnpj` char(14), `legal_name`, `trade_name`, `state_registration`, `contact_name`, `phone`, `email`, endereço (7 colunas como 4.5), `status` enum(`pending`,`approved`,`rejected`,`blocked`), `reviewed_by` FK users S, `reviewed_at` S, `rejection_reason` S. **`[A DEFINIR]` se entra no escopo** (ver §12).

### 4.7 `categories` (`Category`; Dexie `categories: 'id, slug, parentId, status'`)
`id` · `name` varchar(60) N · `slug` varchar(80) **U** · `description` varchar(400) N · `image` S · `banner_image` S · `parent_id` uuid FK(self) S I · `sort_order` smallint N · `status` enum(`active`,`inactive`) N · `rule` enum(`new_arrivals`,`on_sale`) S (categoria virtual) · `seo_title` varchar(70) S · `seo_description` varchar(160) S · `seo_og_image` S.

### 4.8 `collections` (`Collection`)
`id` · `name` varchar(60) · `slug` **U** · `description` varchar(600) · `banner_image` S · `banner_image_mobile` S · `starts_at` S · `ends_at` S · `sort_order` · `status` · SEO (3 colunas). Pivô `collection_product (collection_id, product_id)` (N:N com `Product.collectionIds`).

### 4.9 `products` (`Product`; Dexie `products: 'id, slug, categoryId, status, featured, isNew, channel'`)
| Coluna | Tipo | Nulo? | Índice | Default |
|---|---|---|---|---|
| id | uuid PK | N | | |
| name | varchar(120) | N | | |
| slug | varchar(80) | N | U | |
| short_description | varchar(200) | N | | '' |
| description | text (≤ 5000) | N | | '' |
| sku_base | varchar(24) | N | U `[INFERIDO]` | |
| brand | varchar(60) | N | | `GUINU` |
| category_id | uuid FK | N | I | |
| status | enum(`draft`,`active`,`inactive`) | N | I | `draft` |
| featured | boolean | N | I | false |
| is_new | boolean | N | I | false |
| channel | enum(`retail`,`wholesale`,`both`) | N | I | |
| cost_cents | int | N | | |
| price_cents | int | N | | > 0 |
| promotion_price_cents | int | S | | menor que `price_cents` |
| promotion_starts_at / promotion_ends_at | timestamp | S | | |
| wholesale_price_cents | int | S | | obrig. se `channel≠retail` |
| wholesale_closed_grid | json | N | | `{"M":2,"G":2}` |
| specs | json | N | | `{composition,fabric,fit,weightGsm?,washing,care}` |
| size_table_id | uuid FK | S | | |
| weight_grams, length_cm, width_cm, height_cm | int | N | | frete |
| fiscal | json | N | | `{ncm,cest?,cfop,origin,unit}` |
| seo_title, seo_description, seo_og_image | | S | | |
| sold_count | int | N | | 0 | desnormalizado: **+qty ao aprovar pagamento** |
| has_sales | boolean | N | | false | quando `true` só pode desativar |
| published_at | timestamp | S | | |
Tags: `product_tags (product_id, tag)` ou json `tags`.

### 4.10 `product_colors` (`ProductColor`)
`id`, `product_id` FK, `code` varchar(40) (slug da cor; **único por produto**), `name` varchar(40) (único por produto, sem diferenciar maiúsculas), `hex` char(7).

### 4.11 `product_variants` (`ProductVariant`)
`id` (no front `{productId}_{cor}_{tam}`), `product_id` FK I, `sku` varchar **U** (`GNU-CAM-001-PRE-M`), `color_code`, `size` varchar(6), `price_cents` S (sobrescreve), `wholesale_price_cents` S, `min_stock` smallint N, `active` boolean N. Único composto `(product_id, color_code, size)`.

### 4.12 `product_images` (`ProductImage`)
`id`, `product_id` FK I, `src` (caminho/URL), `alt` varchar(160), `color_code` S, `sort_order` smallint. Máx. 40 por produto.

### 4.13 `slug_redirects` (`SlugRedirect`)
`id`, `entity` enum(`product`,`category`,`collection`), `old_slug`, `target_id`, `created_at`; único `(entity, old_slug)`. Gravado ao mudar o slug.

### 4.14 `size_tables` (`SizeTable`)
`id`, `name` varchar(80), `garment_type` enum(`top`,`bottom`,`shorts`,`other`), `columns` json (`[{key,label}]`), `rows` json (`[{size,values{}}]`), `image` S, `how_to_measure` json (`string[]`), `notes` varchar(500), `fit_rule` json (`{enabled,bodyRanges[],measureColumnKey?,easeCm{}}`), `status`. Pivô `size_table_category (size_table_id, category_id)`.

### 4.15 `inventory_items` (`InventoryItem`; Dexie `inventory: 'id, variantId, productId, sku'`)
`id` (= `variant_id`), `variant_id` FK **U**, `product_id` FK I, `sku`, `on_hand` int N ≥ 0, `reserved` int N ≥ 0, `min_stock` smallint N, `updated_at`. **Disponível = on_hand − reserved**. CHECK `reserved ≤ on_hand` `[INFERIDO]` (a reserva falha com `OUT_OF_STOCK`).

### 4.16 `stock_movements` (`StockMovement`; Dexie `stockMovements`)
`id`, `variant_id` FK I, `product_id`, `sku`, `type` enum(`in`,`out`,`reserve`,`release`,`adjust`,`return`), `qty` int (positiva; em `adjust` com sinal), `on_hand_after` int, `reserved_after` int, `reason` varchar(160), `order_id` FK S, `user_id` FK S, **`idempotency_key` varchar U** (impede movimento duplicado; formatos: `reserve:{orderId}:{variantId}`, `release:…`, `out:…`), `created_at`. **Só insere** (sem update).

### 4.17 `stock_reservations` (`StockReservation`)
`id`, `order_id` FK I, `variant_id` FK I, `qty`, `status` enum(`active`,`consumed`,`released`), `expires_at` I, timestamps.

### 4.18 `orders` (`Order`; Dexie `orders: 'id, number, status, channel, customer.customerId, customer.email, idempotencyKey, createdAt'`)
| Coluna | Tipo | Nulo? | Índice/Obs. |
|---|---|---|---|
| id | uuid PK | N | **não adivinhável** (usado como credencial na página de pedido) |
| number | varchar(12) | N | **U**, `GN-000001` (contador sequencial) |
| channel | enum(`retail`,`wholesale`) | N | I |
| status | enum 8 valores (§4.38) | N | I |
| customer_id | uuid FK | S | I |
| customer_name / customer_email / customer_cpf / customer_cnpj / customer_phone | varchar | N/S | **snapshot** no momento da compra; email I |
| ship_recipient, ship_zip_code, ship_street, ship_number, ship_complement, ship_district, ship_city, ship_state | | | snapshot do endereço |
| subtotal_cents | int | N | soma dos itens |
| discount_cents | int | N | cupom |
| payment_discount_cents | int | N | desconto do Pix |
| shipping_cents | int | N | |
| interest_cents | int | N | juros do parcelado |
| total_cents | int | N | `subtotal − discount + shipping − payment_discount + interest` |
| coupon_code | varchar(24) | S | |
| shipping_method | enum(`pac`,`sedex`,`pickup`) | N | |
| shipping_deadline_days | smallint | N | |
| payment_method | enum(`pix`,`credit_card`,`debit_card`,`boleto`,`invoiced_boleto`) | N | |
| installments | smallint | N | 1 |
| tracking_code | varchar(20) | S | MAIÚSCULAS |
| idempotency_key | varchar(80) | N | **U** |
| internal_notes | text | N | '' |
| cancel_reason | varchar | S | |
| is_test | boolean | N | false |
| is_exchange_replacement | boolean | N | false |
| paid_at, shipped_at, delivered_at, canceled_at | timestamp | S | |

### 4.19 `order_items` (`OrderItem`) — **snapshot**
`id`, `order_id` FK I, `product_id`, `variant_id`, `product_name`, `sku`, `color_name`, `size`, `image` S, `qty` int, `unit_price_cents`, `list_price_cents` ("de"), `unit_cost_cents` (custo histórico), `discount_cents` (cupom + rateio do Pix), `total_cents` (= `unit×qty − discount`). **Rateio proporcional com soma exata** (`allocateProportionally`, D-09).

### 4.20 `order_timeline_entries` (`OrderTimelineEntry`)
`id`, `order_id` FK I, `at`, `type` enum(`created`,`status_changed`,`payment`,`note`,`edited`,`tracking`,`invoice`,`return`,`email`), `actor_id` varchar (pode ser `system`), `actor_name`, `from` S, `to` S, `message`, `internal` boolean (**notas internas nunca vão para o cliente**).

### 4.21 `payments` (`Payment`; Dexie `payments: 'id, orderId, status, method, idempotencyKey'`)
`id`, `order_id` FK I, `method` enum, `status` enum(`pending`,`processing`,`approved`,`refused`,`expired`,`canceled`,`refunded`) I, `amount_cents`, `installments`, `fee_cents`, `card_brand`/`card_last4`/`card_holder_name` S (**nunca número/CVV**), `pix_code` S, `pix_expires_at` S, `boleto_digitable_line`/`boleto_barcode`/`boleto_due_at` S, `refusal_reason` S, `idempotency_key` **U** (`pay:{orderKey}`), `approved_at` S, `refunded_at` S, `refunded_cents` int 0, `gateway_id`/`gateway_payload` json S `[A DEFINIR]` (não existe no front). Histórico: `payment_status_history (payment_id, at, from_status S, to_status, note)`.

### 4.22 `shipments` (`Shipment`)
`id`, `order_id` FK I, `method`, `carrier` (`Correios`/`Retirada`), `tracking_code` S, `status` enum(`pending`,`label_created`,`posted`,`in_transit`,`out_for_delivery`,`delivered`,`returned`), `price_cents`, `deadline_days`; eventos `shipment_events (shipment_id, at, status, description, location S)`.

### 4.23 `invoices` (`Invoice`; **demonstrativo**)
`id`, `order_id` FK I, `number` int **U** (sequencial fictício), `series` varchar(3), `status` enum(`issued`,`canceled`), `total_cents`, `notes` text S, `is_demo` boolean (sempre true), histórico `invoice_history (invoice_id, at, status, note, actor_name)`. **`[A DEFINIR]`** modelo para nota real.

### 4.24 `coupons` (`Coupon`; Dexie `coupons: 'id, code, status'`)
`id`, `code` varchar(24) **U** MAIÚSCULAS, `name` S, `description` varchar(160), `type` enum(`percent`,`fixed`,`free_shipping`), `value` int (percentual 1–100 **ou** centavos), `min_subtotal_cents`, `usage_limit` S, `per_customer_limit` S, `starts_at` S, `ends_at` S, `channel` enum(`retail`,`wholesale`,`both`), `combinable_with_promotions` boolean, `status`. Pivôs `coupon_category`, `coupon_collection`, `coupon_product`.

### 4.25 `coupon_usages` (`CouponUsage`)
`id`, `coupon_id` FK I, `code`, `order_id` FK I, `customer_key` varchar I (**`customerId` ou e-mail do visitante**), `discount_cents`, `status` enum(`reserved`,`confirmed`,`voided`) I, timestamps. **Contagem de usos = `reserved` + `confirmed`**.

### 4.26 `reviews` (`Review`)
`id`, `product_id` FK I, `customer_id` FK, `order_id` FK, `author_name` (abreviado), `rating` tinyint 1–5, `title` varchar(80), `body` text (10–1000), `status` enum(`pending`,`approved`,`rejected`) I, `reply_body` S, `reply_at` S, `reply_by` FK S, `is_demo` boolean. **Único `(customer_id, product_id)`**: o service recusa avaliar o mesmo produto duas vezes (`CONFLICT` "Você já avaliou este produto."); só pedido `delivered` ("Você poderá avaliar depois que o pedido for entregue."); produto precisa fazer parte do pedido ("Este produto não faz parte do pedido.").

### 4.27 `return_requests` (`ReturnRequest`; Dexie `returns`)
`id`, `order_id` FK I, `order_number`, `customer_id` S, `type` enum(`cancellation`,`return`,`exchange`), `status` enum(`requested`,`approved`,`rejected`,`received`,`completed`) I, `reason` varchar(120), `details` varchar(600), `awaiting_customer` boolean, `refund_cents`, `reverse_shipping_code` S, `replacement_order_id` FK S. Filhas: `return_items (return_id, order_item_id, qty, resellable S)`; `return_photos (return_id, src)` (até 5) e `return_messages (id, return_id, at, from enum(customer|staff), author_name, text varchar(800), requests_info boolean)` + `return_message_photos`; `return_history (return_id, at, status, note, actor_name)`. **Fotos: guardar como arquivos** (o front hoje envia data URL WebP).

### 4.28 `expenses` (`Expense`)
`id`, `description` varchar(120), `category` varchar (oito categorias de A8), `amount_cents`, `date` date, `created_by` FK users.

### 4.29 `banners` (`Banner`)
`id`, `placement` enum(`hero`,`secondary`), `title` 80, `subtitle` S 160, `eyebrow` S 40, `image_desktop`, `image_mobile`, `image_alt` 140, `link` 300, `button_label` S 30, `text_tone` enum(`light`,`dark`), `align` enum(`left`,`center`,`right`), `sort_order`, `starts_at` S, `ends_at` S, `status`.

### 4.30 `campaigns` (`Campaign`, banners inteligentes) e `campaign_stats` (`CampaignStats`)
`campaigns`: `id`, `name`, `mode`, `format`, `status` enum(`draft`,`active`,`inactive`), `priority` 0–100, `starts_at` S, `ends_at` S, `audiences` json, `rules` json, `link` json, `image` json, `content` json. (Estado `scheduled/expired` é **derivado** das datas.) `campaign_stats`: `id` (`{campaignId}:{device}`), `campaign_id` FK, `device` enum(`mobile`,`desktop`), `views`, `clicks`, `closes`, `updated_at`; único `(campaign_id, device)`.

### 4.31 Carrinho salvo `saved_carts` / `saved_cart_lines` (`services/cart/saved-cart.service.ts`)
`saved_carts (customer_id PK/FK, coupon_code, updated_at)`; `saved_cart_lines (customer_id, variant_id, product_id, qty, added_at, seen_price_cents S)` (hoje JSON em `meta` chave `cart:<customerId>`). **Mescla ao logar** (`mergeCartLines`): mesma variação nos dois lados = **a MAIOR quantidade (não soma)**; máx. **10 unidades por linha** e **50 linhas**; o cupom do navegador tem prioridade. Preço e estoque **nunca são verdade na sacola salva**: são revalidados ao abrir.

### 4.32 `newsletter_subscribers`
Hoje gravado em `meta` como JSON `{email, consentAt, source:'home'}` (`newsletter.service.ts`). Tabela sugerida: `id`, `email` **U**, `consent_at`, `source` varchar (`home`). Idempotente: repetir o e-mail devolve `alreadySubscribed:true` sem duplicar.

### 4.33 `emails` / `email_logs` (`EmailMessage`; Dexie `emails`)
`id`, `to`, `subject`, `body` (texto), `html` S, `action_url` S, `action_label` S, `template` varchar I (chave do tipo), `related_id` S I, `read` boolean, `created_at`. Em produção: **log de envios** + `mailables`/`Notification` do Laravel; "read" só faz sentido na caixa simulada.

### 4.34 `admin_notifications` (`AdminNotification`)
`id`, `kind` enum(`low_stock`,`new_order`,`wholesale_pending`,`return_requested`,`review_pending`,`data_request`,`system`), `title`, `message`, `link` S, **`dedupe_key` U**, `read` boolean, `created_at`. Lida por usuário? `[A DEFINIR]` (hoje é global).

### 4.35 `audit_logs` (`AuditLog`)
`id`, `at`, `actor_id` varchar, `actor_name`, `actor_role`, `entity` varchar I, `entity_id` I, `action` varchar I, `before` json S, `after` json S. **Somente inserção.**

### 4.36 Configurações e conteúdo
- **`settings`** (singleton `id='main'`; `types/system.ts#Settings`): `store` (nome, razão social, CNPJ, IE, endereço, e-mail, telefone, WhatsApp, horário, redes, logos), `checkout.guestCheckout`, `payments {enabledMethods[], pixDiscountPercent, pixExpirationMinutes, boletoDueDays, cardReservationMinutes, maxInstallments, interestFreeInstallments, monthlyInterestPercent, minInstallmentCents, fees{método→{percent,fixedCents}}}`, `shipping {originZipCode, methods[{method,label,enabled,priceFactor,extraDays}], freeShipping{enabled,minSubtotalCents,states[],method}, handlingDays}`, `wholesale{...}`, `returns.windowDays`, `uploads.maxSizeMb`, `fiscal{series,taxRegime,defaultCfop,defaultNcm}`, `seo{titleTemplate,defaultTitle,defaultDescription,ogImage}`, `appearance{announcements[],benefits[],about{},newsletter{},featuredCollectionIds[],homeSections[]}`, `commissions{enabled:false,note}`. Sugestão: tabela `settings (key, value json)` por grupo **ou** colunas json por grupo.
- **`institutional_pages`**: `slug` PK, `title`, `body`, `seo_title/description/og_image`, `status` enum(`published`,`draft`,`unpublished`) (ausente = publicada), `published_at` S, `draft_title`/`draft_body`/`draft_updated_at` S, `updated_at`.
- **`app_meta` (chave/valor, `MetaRecord`):** `recurringMinOrders` (int, padrão 2), `emailTemplateConfig` (json), `emailKindTexts` (json). Sugestão: tabela `app_settings (key U, value text)`.
- **`gift_rules`** (`GiftRule`): `id`, `name` 60, `gift` 80, `min_orders` 1–100, `min_purchase_cents`, `message_subject` 90, `message_body` 1200, `status`, `last_dispatch_at` S, `last_dispatch_count` S. Pivô **`gift_rule_notified (gift_rule_id, customer_id, notified_at)`** (substitui `notifiedCustomerIds[]`).
- **`counters`** (`Counter`): `id` enum(`order`,`invoice`), `value` int. No Laravel: **sequence/`lockForUpdate`** na geração de `GN-000001` e do número da NF.
- **`media`** (`Media`, hoje Blob no IndexedDB): `id`, `path`, `mime_type`, `width`, `height`, `size_bytes`, `created_at`. Ver §9.

### 4.37 Soft delete, slugs e timestamps
| Entidade | Soft delete? | Observação |
|---|---|---|
| products | **sim** `[INFERIDO]` | "já vendido = só desativa, nunca exclui" (`hasSales`); sem vendas pode excluir de fato. Usar `status=inactive`; `SoftDeletes` opcional |
| categories / collections / coupons / banners / campaigns / size_tables / gift_rules | não (exclusão real com regras) | cupom usado não exclui; categoria com produtos não exclui `[INFERIDO]` |
| customers | **não** | LGPD = **anonimização**, não exclusão |
| orders, payments, order_items, invoices, stock_movements, audit_logs, coupon_usages | **nunca excluir** | histórico fiscal/financeiro; "pedido de teste" (`is_test`) só pode ser excluído se nunca pago e sem NF |
| users | não (desativar `status`) | |
- **Slugs** (único + redirecionamento 301 ao mudar): `products.slug`, `categories.slug`, `collections.slug`; páginas institucionais usam `slug` fixo.
- **Timestamps:** `created_at`/`updated_at` em tudo, exceto `stock_movements`/`audit_logs`/`return_history`/eventos (só `at`/`created_at`).

### 4.38 Enums e status (todos os valores do front)
| Enum | Valores | Origem |
|---|---|---|
| `Role` | `admin`, `staff`, `customer`, `wholesaler` | `types/user.ts` |
| `PermissionModule` | `dashboard, products, categories, collections, inventory, orders, returns, customers, wholesale, finance, coupons, shipping, sizeTables, invoices, banners, reviews, seo, users, audit, settings` | idem |
| `PermissionAction` | `view, create, edit, delete` | idem |
| `ActiveStatus` | `active`, `inactive` | `common.ts` |
| `Channel` / `ChannelScope` | `retail`, `wholesale` / + `both` | idem |
| `ProductStatus` | `draft`, `active`, `inactive` | `catalog.ts` |
| `OrderStatus` | `awaiting_payment` (Aguardando pagamento), `payment_approved` (Pagamento aprovado), `in_preparation` (Em preparação), `ready_to_ship` (Pronto para envio), `shipped` (Enviado), `delivered` (Entregue), `canceled` (Cancelado), `returned` (Devolvido) | `order.ts`, `state-machine.ts` |
| `PaymentStatus` | `pending` (Pendente), `processing` (Em processamento), `approved` (Aprovado), `refused` (Recusado), `expired` (Expirado), `canceled` (Cancelado), `refunded` (Estornado) | idem |
| `PaymentMethod` | `pix`, `credit_card`, `debit_card`, `boleto`, `invoiced_boleto` (**hoje habilitados: pix, credit_card, debit_card**) | `order.ts`, seed |
| `ShippingMethod` | `pac`, `sedex`, `pickup` (checkout só `pac`/`sedex`) | idem |
| `ShipmentStatus` | `pending, label_created, posted, in_transit, out_for_delivery, delivered, returned` | `commerce.ts` |
| `TimelineEventType` | `created, status_changed, payment, note, edited, tracking, invoice, return, email` | `order.ts` |
| `CouponType` | `percent`, `fixed`, `free_shipping` | `commerce.ts` |
| `CouponState` (derivado) | `active, inactive, scheduled, expired, exhausted` | `coupon.ts` |
| `CouponUsage.status` | `reserved`, `confirmed`, `voided` | `commerce.ts` |
| `ReturnType` | `cancellation`, `return`, `exchange` (Cancelamento/Devolução/Troca) | idem |
| `ReturnStatus` | `requested` (Em análise), `approved` (Aprovada), `rejected` (Recusada), `received` (Produto recebido), `completed` (Concluída) | idem |
| `Review.status` | `pending`, `approved`, `rejected` | `catalog.ts` |
| `StockMovementType` | `in, out, reserve, release, adjust, return` | `inventory.ts` |
| `StockReservation.status` | `active, consumed, released` | idem |
| `StockLevel` / `StockState` | `ok`, `low`, `out` | admin services |
| `CustomerType` | `consumer`, `wholesaler` | `customer.ts` |
| `CustomerSegment` (derivado) | `new`, `recurring`, `vip`, `inactive` | `customer-admin.service.ts` |
| `WholesaleStatus` | `pending, approved, rejected, blocked` | `customer.ts` |
| `Banner.placement` | `hero`, `secondary` | `catalog.ts` |
| `CampaignMode/Format/Status/Audience/Trigger/Pages/Device/Frequency/LinkType` | ver A26 | `campaign.ts` |
| `NotificationKind` | `low_stock, new_order, wholesale_pending, return_requested, review_pending, data_request, system` | `system.ts` |
| `PageStatus` | `published`, `draft`, `unpublished` | `system.ts` |
| `GarmentType` / `FitPreference` | `top,bottom,shorts,other` / `slim,regular,loose` | `catalog.ts` |
| `DomainErrorCode` | `NOT_FOUND, CONFLICT, VALIDATION, FORBIDDEN, UNAUTHENTICATED, INVALID_TRANSITION, OUT_OF_STOCK, BUSINESS_RULE, READ_ONLY, NOT_IMPLEMENTED` | `core/errors.ts` |

### 4.39 Relacionamentos
- `users 1—0..1 customers`; `customers 1—N addresses`; `customers N—N products` (favoritos); `customers 1—0..1 saved_carts 1—N saved_cart_lines`.
- `categories 1—N categories` (auto, `parent_id`); `categories 1—N products`; `collections N—N products`; `products 1—N colors/variants/images`; `products N—1 size_tables`; `size_tables N—N categories`.
- `product_variants 1—1 inventory_items 1—N stock_movements`; `orders 1—N stock_reservations`.
- `orders 1—N order_items / timeline / payments(normalmente 1) / shipments / invoices / return_requests`; `orders N—1 customers` (nullable); `orders N—0..1 coupons` (via `coupon_usages`).
- `return_requests 1—N items / photos / messages / history`; `return_requests 0..1—1 orders` (reposição).
- `products 1—N reviews`; `reviews N—1 customers`, `N—1 orders`.
- `coupons N—N categories/collections/products`; `coupons 1—N coupon_usages`.
- `campaigns 1—N campaign_stats`; `gift_rules N—N customers` (notificados).

### 4.40 Diagrama ER (Mermaid)
```mermaid
erDiagram
  users ||--o| customers : "user_id"
  customers ||--o{ addresses : has
  customers ||--o{ orders : places
  customers }o--o{ products : favorites
  customers ||--o| saved_carts : has
  categories ||--o{ categories : parent
  categories ||--o{ products : contains
  collections }o--o{ products : groups
  size_tables ||--o{ products : guides
  size_tables }o--o{ categories : applies
  products ||--o{ product_colors : has
  products ||--o{ product_variants : has
  products ||--o{ product_images : has
  products ||--o{ reviews : receives
  product_variants ||--|| inventory_items : stock
  inventory_items ||--o{ stock_movements : logs
  orders ||--o{ order_items : has
  orders ||--o{ order_timeline_entries : has
  orders ||--o{ payments : paid_by
  orders ||--o{ shipments : shipped_by
  orders ||--o{ invoices : billed_by
  orders ||--o{ stock_reservations : reserves
  orders ||--o{ return_requests : originates
  return_requests ||--o{ return_items : has
  return_requests ||--o{ return_messages : has
  coupons ||--o{ coupon_usages : used_in
  orders ||--o{ coupon_usages : applies
  payments ||--o{ payment_status_history : logs
  shipments ||--o{ shipment_events : logs
  campaigns ||--o{ campaign_stats : measures
  gift_rules }o--o{ customers : notified
  users ||--o{ audit_logs : acts
```

---

## 5. Contrato da API (endpoints)

> **Todos os endpoints abaixo são `[INFERIDO]`**: o front não chama nenhum (ver aviso no topo). Cada linha cita a **função de service** que hoje faz o trabalho e que a API deve reproduzir. Prefixo `/api/v1`. Autorização: `público` · `auth` (cliente logado) · `admin:<módulo>:<ação>` (admin sempre passa; staff precisa da permissão). Respostas de sucesso e erro seguem §10.
>
> **Ids nos exemplos** usam os ids do seed (`prd_001`) para legibilidade; no Laravel serão UUID.

### 5.0 Exemplo-âncora (usado em todos os exemplos)
Produto **Camiseta Essential Algodão Pima** (`prd_001`, slug `camiseta-essential-algodao-pima`, categoria `cat_camisetas`, coleções `col_essential`/`col_premium`), preço `16990` (R$ 169,90), cores `preto (#111111)` e `branco`, tamanhos `M`,`G`, variação `prd_001_preto_m` (SKU `GNU-CAM-001-PRE-M`, 41 em estoque, 0 reservados). Cliente **Marina Costa** (`cus_001`, `cliente@guinu.demo`). Pedido `GN-000061`.

### 5.1 Autenticação e conta (`auth.service.ts`, `account.service.ts`)
| Método | URL | Auth | Origem (service) | Descrição |
|---|---|---|---|---|
| POST | `/auth/register` | público | `register` | Cria `User`+`Customer`, e-mail `welcome`, devolve token |
| POST | `/auth/login` | público | `login(area:'store')` | Login do cliente/lojista |
| POST | `/admin/auth/login` | público | `login(area:'admin')` | Login da equipe (só `admin`/`staff`) |
| POST | `/auth/logout` | auth | `logout` | Revoga o token atual |
| GET | `/auth/me` | auth | `getSessionUser` | Usuário + `permissions` + `expiresAt` |
| POST | `/auth/forgot-password` | público | `requestPasswordReset` | **Sempre 202** com a mesma mensagem |
| POST | `/auth/reset-password` | público | `resetPassword` | `token`,`password`,`confirmPassword` |
| GET | `/account/profile` | auth | `getAccountProfile` | |
| PATCH | `/account/profile` | auth | `updateProfile` | `name`,`phone`,`cpf?`,`birthDate?` |
| PUT | `/account/password` | auth | `changeAccountPassword` | `currentPassword`,`newPassword`,`confirmPassword`; revoga outros tokens |
| PATCH | `/account/preferences` | auth | `updatePreferences` | `marketingOptIn` |
| GET | `/account/export` | auth | `exportPersonalData` | JSON com os dados do titular (LGPD) |
| POST | `/account/data-deletion` | auth | `requestDataDeletion` | `password`,`reason?`,`confirm` |
| DELETE | `/account/data-deletion` | auth | `cancelDataDeletion` | |
| GET | `/account/emails` · PATCH `/account/emails/{id}/read` | auth | `listAccountEmails`, `markEmailRead` | só no preview `[INFERIDO]` |
| GET/POST/PUT/DELETE | `/account/addresses[/{id}]` | auth | `listAddresses`, `createAddress`, `updateAddress`, `removeAddress` | |
| PUT | `/account/addresses/{id}/default` | auth | `setDefaultAddress` | |
| GET/PUT | `/account/favorites` | auth | `getAccountFavorites`, `saveAccountFavorites` | `{productIds:[...]}` |
| POST | `/account/favorites/merge` | auth | `mergeAccountFavorites` | une favoritos locais |
| GET/PUT | `/account/cart` | auth | `loadSavedCart`, `saveCart` | |
| POST | `/account/cart/merge` | auth | `mergeSavedCart` | regras em §4.31 |
| GET | `/checkout/profile` | auth | `getCheckoutProfile` | pré-preenchimento |
| GET | `/checkout/email-has-account?email=` | público | `emailHasAccount` | `{hasAccount:boolean}` |

**`POST /auth/login`**
```json
// request
{ "email": "cliente@guinu.demo", "password": "Guinu@123" }
// 200
{ "data": { "token": "1|Xk3...", "tokenType": "Bearer", "expiresAt": "2026-12-07T21:00:00.000Z",
  "user": { "id": "usr_customer", "name": "Marina Costa", "email": "cliente@guinu.demo", "role": "customer",
            "permissions": {}, "customerId": "cus_001", "wholesaleStatus": null,
            "phone": null, "avatar": null, "adminPrefs": null } } }
// 422 (credenciais) -> ver §10.4; mensagem do front para login inválido: [A DEFINIR] (texto exato está em auth.service.ts#login)
```
`AuthUser` (resposta do front): `{id,name,email,role,permissions,customerId?,wholesaleStatus?,phone?,avatar?,adminPrefs?,sessionId,expiresAt}`.

**`POST /auth/register`** → `{ "name":"Ana Souza","email":"ana@exemplo.com","cpf":"529.982.247-25","phone":"(11) 98888-7777","password":"Senha@1234","confirmPassword":"Senha@1234","marketingOptIn":false,"acceptTerms":true }` → `201` com o mesmo corpo do login.

**Regras Laravel (módulo auth/conta):**
```php
// register
'name' => ['required','string','max:120', 'regex:/^\S+\s+\S+/'],           // nome e sobrenome
'email' => ['required','email:rfc','max:160','unique:users,email'],         // normalizar para minúsculas
'cpf' => ['required','string', new Cpf],                                    // aceita máscara; grava só dígitos
'phone' => ['required','string', new BrPhone],
'password' => ['required','string','min:8','max:72','regex:/[A-Za-z]/','regex:/\d/','confirmed'],
'marketingOptIn' => ['boolean'],
'acceptTerms' => ['accepted'],
// login
'email' => ['required','email'], 'password' => ['required','string','max:72'],
// reset
'token' => ['required','string','min:10'], 'password' => [...mesmas regras de senha,'confirmed'],
// profile
'name' => ['required','string','max:120','regex:/^\S+\s+\S+/'], 'phone' => ['required', new BrPhone],
'cpf' => ['nullable', new Cpf, 'prohibited_unless:<conta sem CPF>'],        // só se ainda não houver CPF
'birthDate' => ['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before:today'],
// change password
'currentPassword' => ['required','current_password'], 'newPassword' => [...senha,'different:currentPassword','confirmed'],
// address
'label' => ['required','string','max:40'], 'recipient' => ['required','string','max:120'],
'zipCode' => ['required', new Cep], 'street' => ['required','max:160'], 'number' => ['required','max:20'],
'complement' => ['nullable','max:80'], 'district' => ['required','max:80'], 'city' => ['required','max:80'],
'state' => ['required', Rule::in(UF_LIST)], 'isDefault' => ['boolean'],
// data deletion
'password' => ['required','current_password'], 'reason' => ['nullable','max:500'], 'confirm' => ['accepted'],
```
> `Cpf`, `Cnpj`, `Cep`, `BrPhone`: regras próprias (`utils/validators` do front: CPF/CNPJ com dígito verificador; CEP 8 dígitos; telefone: 10 ou 11 dígitos e **não começa com 0** (`isValidPhone` em `utils/documents.ts`); CEP: 8 dígitos e ≠ `00000000` (`isValidCEP`). O telefone do **perfil do painel** é mais frouxo: ≥ 10 e ≤ 13 dígitos, vazio permitido).

### 5.2 Catálogo público (`catalog.service.ts`, `home.service.ts`, `product.service.ts`)
| Método | URL | Auth | Origem | Descrição |
|---|---|---|---|---|
| GET | `/home` | público | `buildHomeData` | Hero, secundário, listas, categorias, coleções, seções, sobre, benefícios, newsletter |
| GET | `/navigation` | público | `buildNavigation` | Menu, avisos, loja, páginas, `freeShippingMinCents`, `pixDiscountPercent`, `returnsWindowDays`, `wholesaleEnabled` |
| GET | `/products` | público | `queryCatalog` | Query: `q`, `tamanho`, `cor`, `colecao`, `preco=min-max`(reais), `estoque=1`, `ordem`, `pagina`, `por_pagina` |
| GET | `/products/suggest?q=` | público | `suggest` | até 5 sugestões |
| GET | `/products/{slug}` | público | `buildProductPage` | `ProductPageData`; **301/410** conforme `SlugRedirect` (`findProductRedirect`) |
| GET | `/categories/{slug}/products` | público | `buildCatalogPage` | + `subcategories`, `banner`, `breadcrumbs` |
| GET | `/collections/{slug}/products` | público | `buildCatalogPage` | + `hideCollectionFilter:true` |
| GET | `/categories` · `/collections` | público | `loadCatalogSnapshot` | `[INFERIDO]` listas simples |
| GET | `/products?ids=a,b` | público | (favoritos) | resumos por id `[INFERIDO]` |
| GET | `/pages/{slug}` | público | `settings.pages` | só publicadas |
| GET | `/campaigns/live` | público | `listLiveCampaigns` | banners inteligentes vivos |
| POST | `/campaigns/{id}/events` | público | `trackCampaignEvent` | `{device:'mobile'|'desktop', event:'view'|'click'|'close'}` |
| POST | `/newsletter` | público | `subscribeNewsletter` | `{email, consent:true}` → `{alreadySubscribed}` |
| POST | `/contact` | público | `sendContactMessage` | corpo em S24 |
| POST | `/products/{slug}/fit` | público | `getFitProvider().recommend` | provador (ver S6) |

**`GET /products?ordem=menor-preco&pagina=1`** (resposta, mesmos nomes de `CatalogResult`):
```json
{ "data": [ { "id":"prd_001","slug":"camiseta-essential-algodao-pima","name":"Camiseta Essential Algodão Pima",
  "categoryName":"Camisetas","categorySlug":"camisetas","priceCents":16990,"pixPriceCents":16140,
  "installment":{"count":3,"valueCents":5664},
  "colors":[{"code":"preto","name":"Preto","hex":"#111111","image":"/images/products/camiseta-essential-algodao-pima-preto-0.webp","available":true},
            {"code":"branco","name":"Branco","hex":"#ffffff","available":true}],
  "image":"/images/products/camiseta-essential-algodao-pima-preto-0.webp","imageAlt":"Camiseta Essential Algodão Pima Preto",
  "isNew":false,"onSale":false,"soldOut":false,"lowStock":false } ],
  "meta": { "page":1,"perPage":12,"total":6,"pageCount":1 },
  "facets": { "sizes":[{"value":"M","label":"M","count":5}], "colors":[{"value":"preto","label":"Preto","hex":"#111111","count":4}],
              "collections":[{"value":"essential","label":"Essential","count":3}], "price":{"min":9990,"max":24990} } }
```
> **Arredondamento (obrigatório replicar, `utils/money.ts`):** `percentOf(cents, p) = Math.round(cents × p / 100)` (meio sempre para cima). Pix 5% de 16990 = 849,5 → **850** → `pixPriceCents` **16140**. Parcela sem juros = `ceil(total / n)`. Rateio de desconto entre itens = maior resto (`allocateProportionally`: parte inteira por item + centavos restantes para os maiores restos fracionários, empate pelo menor índice) — a soma dos itens bate exato com o total. `installment` do card segue `bestInterestFree` (até 3x sem juros no seed).

**`GET /products/{slug}`** (resumo; chaves iguais a `ProductPageData`):
```json
{ "data": { "product": { "id":"prd_001","name":"Camiseta Essential Algodão Pima","slug":"camiseta-essential-algodao-pima",
    "shortDescription":"Algodão pima de fibra longa, toque sedoso e caimento reto.","skuBase":"GNU-CAM-001","brand":"GUINU",
    "categoryId":"cat_camisetas","collectionIds":["col_essential","col_premium"],"tags":["camisetas","essential"],"status":"active",
    "featured":true,"isNew":false,"channel":"both","priceCents":16990,
    "colors":[{"code":"preto","name":"Preto","hex":"#111111"}],"sizes":["M","G"],
    "variants":[{"id":"prd_001_preto_m","sku":"GNU-CAM-001-PRE-M","colorCode":"preto","size":"M","minStock":3,"active":true}],
    "images":[{"id":"prd_001_img_0_0","src":"/images/products/...","alt":"...","colorCode":"preto","sortOrder":0}],
    "specs":{"composition":"100% algodão pima","fabric":"Malha 40.1 de fibra longa","fit":"Regular","washing":"...","care":"..."},
    "sizeTableId":"st_tops","shipping":{"weightGrams":250,"lengthCm":30,"widthCm":25,"heightCm":3},"seo":{} },
  "category":{"name":"Camisetas","slug":"camisetas"}, "collections":[{"name":"Essential","slug":"essential"}],
  "stock":{"prd_001_preto_m":41},"prices":{"prd_001_preto_m":{"priceCents":16990,"onSale":false}},
  "basePrice":{"priceCents":16990,"onSale":false},"pixPriceCents":16140,
  "installments":[{"count":1,"valueCents":16990,"totalCents":16990,"interestFree":true}],
  "reviews":[],"reviewSummary":{"average":0,"count":0},"related":[],"completeTheLook":[],"breadcrumbs":[] } }
```
**Importante (público):** **não** expor `costCents`, `fiscal`, `wholesale*`, `soldCount`, `hasSales` na loja (o front hoje recebe o produto inteiro; o back-end **deve** usar um Resource público). `[INFERIDO]` por segurança — o front não usa esses campos na vitrine.

### 5.3 Sacola, frete e cupom (`cart.service.ts`, `cart-pricing.ts`, `shipping.service.ts`, `coupon.ts`)
| Método | URL | Auth | Origem | Descrição |
|---|---|---|---|---|
| POST | `/cart/preview` | público | `previewCart`/`priceCart` | Recalcula tudo no servidor (verdade única) |
| 🚚 POST | `/shipping/quote` | público | `quoteShipping` | **FRETE (SuperFrete)** — `{zip, lines[], subtotalCents?}` → `data.options[]{method,label,priceCents,deadlineDays,free,carrier}` + `missingForFreeCents`. Preços reais via SuperFrete c/ fallback tabela demo. Ver `docs/SUPERFRETE_API.md` |
| 🚚 GET | `/zip-codes/{cep}` | público | `getZipCodeProvider().lookup` | **FRETE** — lookup CEP → `{zipCode,state,street?,district?,city?,demo}` |
| POST | `/coupons/validate` | público | `evaluateCoupon` (via preview) | opcional; o preview já devolve `coupon`/`couponError` |

**`POST /cart/preview`**
```json
// request  (CartRequest)
{ "lines":[{"variantId":"prd_001_preto_m","qty":2,"seenPriceCents":16990}],
  "couponCode":"BEMVINDO10","zip":"01310100","shippingMethod":"pac","paymentMethod":"credit_card","installments":3 }
// 200  (PricedCart)
{ "data": { "lines":[{"variantId":"prd_001_preto_m","productId":"prd_001","categoryId":"cat_camisetas","slug":"camiseta-essential-algodao-pima",
     "name":"Camiseta Essential Algodão Pima","sku":"GNU-CAM-001-PRE-M","colorCode":"preto","colorName":"Preto","size":"M",
     "image":"/images/products/...","qty":2,"available":41,"unitPriceCents":16990,"listPriceCents":16990,"onSale":false,
     "totalCents":33980,"discountCents":3398}],
  "issues":[], "itemsCount":2, "subtotalCents":33980, "promoSavingsCents":0,
  "coupon":{"code":"BEMVINDO10","label":"10% de desconto","discountCents":3398,"freeShipping":false},
  "discountCents":3398,
  "shipping":{"quote":{"destination":{"zipCode":"01310100","state":"SP","demo":false},"options":[
       {"method":"pac","label":"PAC","priceCents":1890,"deadlineDays":4,"free":false,"carrier":"Correios"},
       {"method":"sedex","label":"SEDEX","priceCents":3308,"deadlineDays":3,"free":false,"carrier":"Correios"}],"missingForFreeCents":9318},
     "selected":{"method":"pac","label":"PAC","priceCents":1890,"deadlineDays":4,"free":false,"carrier":"Correios"}},
  "shippingCents":1890,"paymentDiscountCents":0,"interestCents":0,
  "installmentOptions":[{"count":1,"valueCents":32472,"totalCents":32472,"interestFree":true},
                        {"count":2,"valueCents":16236,"totalCents":32472,"interestFree":true},
                        {"count":3,"valueCents":10824,"totalCents":32472,"interestFree":true}],
  "installments":3,"totalCents":32472,"pixTotalCents":30943 } }
```
Códigos de `issues[].kind`: `removed`, `unavailable`, `qty_reduced`, `price_changed` (mensagens em pt-BR, §7.4). **O preview nunca falha por sacola alterada**; devolve `issues`.

**Cotação de frete** (`ShippingQuote`): `{destination:{zipCode,state,street?,district?,city?,demo}, options:[{method,label,priceCents,deadlineDays,free,carrier}], missingForFreeCents:number|null}`. Erros: `NOT_FOUND` "Não entregamos neste CEP. Confira o número."; `VALIDATION` "Adicione um produto para calcular o frete.".

### 5.4 Pedidos e pagamento (`order.service.ts`, `customer-orders.service.ts`)
| Método | URL | Auth | Origem | Descrição |
|---|---|---|---|---|
| POST | `/orders` | público* | `placeOrder` | Cria pedido + pagamento + reserva de estoque. *Convidado só se `checkout.guestCheckout` |
| GET | `/orders/{id}/receipt` | público (id secreto) ou dono | `getOrderReceipt` | `{order, payment}` com timeline sem notas internas (`publicOrder`) |
| POST | `/orders/{id}/cancel` | auth/dono | `cancelUnpaidOrder` | só pedido `awaiting_payment` |
| POST | `/orders/{id}/payment-simulation` | **só dev/homolog** | `simulatePayment` | `{action:'approve'|'expire'|'refuse'}` — **NÃO existe em produção** (webhook do gateway no lugar) |
| POST | `/webhooks/payments/{gateway}` | assinatura do gateway | (eventos `payment.*`) | `[A DEFINIR]` |
| GET | `/account/orders?group=all|open|done|canceled` | auth | `listCustomerOrders` | |
| GET | `/account/orders/{id}` | auth | `getCustomerOrder` | |
| POST | `/account/returns` | auth | `requestReturn` | S17 |
| GET | `/account/returns` | auth | `listCustomerReturns` | |
| POST | `/account/returns/{id}/messages` | auth | `replyToReturn` | S18 |
| GET | `/account/reviews` · POST `/account/reviews` | auth | `listReviewableItems`+`listCustomerReviews` · `createReview` | S19 |

**`POST /orders`** (corpo = `PlaceOrderInput`):
```json
{ "idempotencyKey":"7f9c2b1e-5d3a-4c77-9b1e-0a1f2c3d4e5f",
  "lines":[{"variantId":"prd_001_preto_m","qty":2}],
  "couponCode":"BEMVINDO10",
  "customer":{"name":"Marina Costa","email":"cliente@guinu.demo","cpf":"529.982.247-25","phone":"(11) 99999-1234"},
  "address":{"recipient":"Marina Costa","zipCode":"01310-100","street":"Av. Paulista","number":"1000","complement":"Ap 12","district":"Bela Vista","city":"São Paulo","state":"SP"},
  "saveAddress":true,"shippingMethod":"pac",
  "payment":{"method":"credit_card","installments":3,"card":{"number":"4000 0000 0002 0000","holderName":"MARINA COSTA","expiry":"12/30","cvv":"123"}},
  "expectedTotalCents":32472,"acceptTerms":true }
```
```json
// 201 (PlaceOrderResult: order + payment; duplicate=true se a chave já existia -> 200)
{ "data": { "duplicate": false,
  "order": { "id":"ord_0061","number":"GN-000061","channel":"retail","status":"payment_approved",
    "customer":{"customerId":"cus_001","name":"Marina Costa","email":"cliente@guinu.demo","cpf":"52998224725","phone":"11999991234"},
    "shippingAddress":{"recipient":"Marina Costa","zipCode":"01310100","street":"Av. Paulista","number":"1000","complement":"Ap 12","district":"Bela Vista","city":"São Paulo","state":"SP"},
    "items":[{"id":"oi_1","productId":"prd_001","variantId":"prd_001_preto_m","productName":"Camiseta Essential Algodão Pima","sku":"GNU-CAM-001-PRE-M","colorName":"Preto","size":"M","image":"/images/products/...","qty":2,"unitPriceCents":16990,"listPriceCents":16990,"discountCents":3398,"totalCents":30582}],
    "subtotalCents":33980,"discountCents":3398,"paymentDiscountCents":0,"shippingCents":1890,"interestCents":0,"totalCents":32472,
    "couponCode":"BEMVINDO10","shippingMethod":"pac","shippingDeadlineDays":4,"paymentMethod":"credit_card","installments":3,
    "timeline":[{"id":"tl_1","at":"2026-12-07T14:00:00.000Z","type":"created","actorId":"usr_customer","actorName":"Marina Costa","message":"Pedido criado pela loja (cliente com conta).","internal":false}],
    "createdAt":"2026-12-07T14:00:00.000Z","paidAt":"2026-12-07T14:00:01.000Z" },
  "payment": { "id":"pay_0061","orderId":"ord_0061","method":"credit_card","status":"approved","amountCents":32472,"installments":3,
    "card":{"brand":"Visa","last4":"0000","holderName":"MARINA COSTA"},"refundedCents":0 } } }
```
Observações: `internalNotes`, `idempotencyKey`, `unitCostCents`, `isTest` **não** devem ir na resposta pública (hoje `publicOrder` só filtra a timeline; o restante do objeto vai inteiro — **corrigir no back-end** `[INFERIDO]`).
**Pagamento por método** (`Payment`): Pix → `pix {code, expiresAt}` (`expiresAt = now + settings.payments.pixExpirationMinutes`, hoje 30); cartão → decisão síncrona do gateway; boleto (removido) → `boleto {digitableLine, barcode, dueAt}`. Reserva de estoque expira em `pixExpirationMinutes` (Pix) ou `cardReservationMinutes` (cartão, hoje 15).

**Validações do `POST /orders` (Laravel):**
```php
'idempotencyKey' => ['required','string','min:8','max:80'],
'lines' => ['required','array','min:1','max:50'], 'lines.*.variantId' => ['required','string','max:80','exists:product_variants,id'],
'lines.*.qty' => ['required','integer','min:1','max:99'],
'couponCode' => ['nullable','string','max:40'],
'customer.name' => ['required','string','max:120','regex:/^\S+\s+\S+/'], 'customer.email' => ['required','email','max:160'],
'customer.cpf' => ['required', new Cpf], 'customer.phone' => ['required', new BrPhone],
'address.zipCode' => ['required', new Cep], 'address.recipient' => ['required','max:120'], 'address.street' => ['required','max:160'],
'address.number' => ['required','max:20'], 'address.complement' => ['nullable','max:80'], 'address.district' => ['required','max:80'],
'address.city' => ['required','max:80'], 'address.state' => ['required', Rule::in(UF_LIST)],
'saveAddress' => ['boolean'],
'shippingMethod' => ['required', Rule::in(['pac','sedex'])],
'payment.method' => ['required', Rule::in(['pix','credit_card','debit_card','boleto'])],   // + precisa estar em settings.payments.enabledMethods
'payment.installments' => ['required_if:payment.method,credit_card','integer','min:1','max:24'],
'payment.card.number' => ['required_if:payment.method,credit_card,debit_card', new Luhn, new SupportedCardBrand],
'payment.card.holderName' => ['required_with:payment.card','max:80','regex:/^\S+\s+\S+/'],
'payment.card.expiry' => ['required_with:payment.card', new CardExpiry],   // MM/AA, não vencido
'payment.card.cvv' => ['required_with:payment.card','regex:/^\d{3,4}$/'],
'expectedTotalCents' => ['required','integer','min:0'], 'acceptTerms' => ['accepted'],
```
**Cartão no back-end real:** nunca receber/armazenar PAN/CVV no Laravel se possível — usar **tokenização do gateway** (Mercado Pago) `[A DEFINIR]`; o front hoje envia número/CVV só ao *service* local.

### 5.5 Admin: pedidos, pagamentos, entregas, devoluções, notas (`/admin/...`)
| Método | URL | Permissão | Origem |
|---|---|---|---|
| GET | `/admin/orders` (`q,status,channel,paymentMethod,from,to,page,per_page`) | `orders:view` | `listOrdersAdmin` |
| GET | `/admin/orders/{id}` | `orders:view` | `getOrderAdmin` |
| POST | `/admin/orders/{id}/notes` `{text}` | `orders:edit` | `addOrderNote` |
| POST | `/admin/orders/{id}/status` `{to, trackingCode?, reason?}` | `orders:edit` | `moveOrder`→`changeOrderStatus` |
| POST | `/admin/orders/{id}/confirm-payment` | `orders:edit` | `confirmPaymentManually` |
| 🚚 GET | `/admin/deliveries` | `shipping:view` | **FRETE** · `listDeliveriesAdmin` — pedidos aguardando despacho |
| 🚚 POST | `/admin/deliveries/ship` `{orderId, trackingCode?}` | `shipping:edit` | **FRETE (SuperFrete)** · `shipOrder`/`emitLabel` — sem `trackingCode` → emite+paga etiqueta (checkout) e retorna `data.labelUrl` (PDF) + `trackingCode`; com `trackingCode` → manual |
| 🚚 POST | `/admin/shipments/{id}/advance` `{step, note?}` | `shipping:edit` | **FRETE** · `advanceShipment` — in_transit/out_for_delivery/delivered |
| 🚚 PATCH | `/admin/shipments/{id}` `{trackingCode}` | `shipping:edit` | **FRETE** · `updateTrackingCode` — editar rastreio |
| GET | `/admin/returns` · `/admin/returns/{id}` | `returns:view` | `listReturnsAdmin`, `getReturnAdmin` |
| POST | `/admin/returns/{id}/approve` `{note?}` | `returns:edit` | `approveReturn` |
| POST | `/admin/returns/{id}/reject` `{reason}` (≥5) | `returns:edit` | `rejectReturn` |
| POST | `/admin/returns/{id}/receive` `{resellable:{<orderItemId>:bool}}` | `returns:edit` | `receiveReturn` |
| POST | `/admin/returns/{id}/complete` | `returns:edit` | `completeReturn` |
| POST | `/admin/returns/{id}/messages` `{text, photos?, requestInfo?}` | `returns:edit` | `sendReturnMessage` |
| POST | `/admin/returns/{id}/replacement` | `returns:edit` | `createExchangeReplacement` |
| GET | `/admin/invoices` | `invoices:view` | `listInvoicesAdmin` |
| GET | `/admin/orders/{id}/invoice-draft?notes=` | `invoices:view` | `getInvoiceDraft` |
| POST | `/admin/orders/{id}/invoice` `{notes?}` | `invoices:create` | `issueInvoice` |
| GET | `/admin/invoices/{id}` | `invoices:view` | `getInvoiceDocument` |
| PATCH | `/admin/invoices/{id}` `{notes}` | `invoices:edit` | `updateInvoiceNotes` |
| POST | `/admin/invoices/{id}/cancel` `{reason}` | `invoices:edit` | `cancelInvoice` |

**`POST /admin/orders/{id}/status`**: `{ "to":"shipped", "trackingCode":"BR123456789BR" }` → `200 { data: Order }`. Erros: `INVALID_TRANSITION` ("Não é possível mudar o pedido de “X” para “Y”."); `VALIDATION` ("Informe o código de rastreio para marcar como enviado."/"Informe o motivo do cancelamento."); `BUSINESS_RULE` ("A aprovação vem do pagamento…", "Devoluções passam pelo fluxo de troca e devolução.").
**Admin Order (`OrderAdminDetail`)**: `{order, payment, shipment, returns[], emails[], targets[]}` + linha do tempo **com** notas internas.

### 5.6 Admin: catálogo (produtos, categorias, coleções, tabelas de medidas, imagens)
| Método | URL | Permissão | Origem |
|---|---|---|---|
| GET | `/admin/products` (`q,status,categoryId,stock`) | `products:view` | `listProductsAdmin` |
| GET | `/admin/products/{id}` | `products:view` | `getProductAdmin` (`ProductEditorData`) |
| GET | `/admin/catalog/options` | `products:view` | `getCatalogOptions` (categorias, coleções, tabelas de medidas para os selects) |
| POST | `/admin/products` | `products:create` | `createProduct` |
| PUT | `/admin/products/{id}` | `products:edit` | `updateProduct` |
| PATCH | `/admin/products/{id}/status` `{status}` | `products:edit` | `setProductStatus` |
| POST | `/admin/products/{id}/duplicate` | `products:create` | `duplicateProduct` |
| DELETE | `/admin/products/{id}` | `products:delete` | `deleteProduct` (422 se `hasSales`) |
| GET/POST/PUT/DELETE | `/admin/categories[/{id}]` | `categories:*` | `listCategoriesAdmin`, `saveCategory`, `deleteCategory` |
| PUT | `/admin/categories/{id}/subcategories` | `categories:edit` | `applySubcategoryChanges` |
| GET/POST/PUT/DELETE | `/admin/collections[/{id}]` | `collections:*` | `listCollectionsAdmin`, `saveCollection`, `deleteCollection` |
| GET | `/admin/collections/product-options` | `collections:view` | `listProductOptions` |
| GET/POST/PUT/PATCH/DELETE | `/admin/size-tables[/{id}]` (+`/status`, `/duplicate`) | `sizeTables:*` | `listSizeTablesAdmin`… |
| GET | `/admin/media` | `products:view` | `listImageLibrary` (biblioteca de imagens) |
| POST | `/admin/uploads` | autenticado admin | ver §9 |

Corpo de criação/edição de produto = `ProductInput` (A11). **Exemplo mínimo:**
```json
{ "name":"Camiseta Essential Algodão Pima","slug":"","shortDescription":"Algodão pima de fibra longa.","description":"",
  "skuBase":"GNU-CAM-001","brand":"GUINU","categoryId":"cat_camisetas","collectionIds":["col_essential"],"tags":["essential"],
  "status":"active","featured":true,"isNew":false,"channel":"both","costCents":6132,"priceCents":16990,
  "promotion":{"priceCents":13990,"startsAt":"2026-12-01T00:00:00-03:00","endsAt":"2026-12-31T23:59:00-03:00"},
  "wholesalePriceCents":9345,
  "colors":[{"name":"Preto","hex":"#111111"},{"name":"Branco","hex":"#ffffff"}],"sizes":["M","G"],
  "variants":[{"colorCode":"preto","size":"M","minStock":3,"active":true,"initialStock":41}],
  "images":[{"src":"/images/products/camiseta-preto-0.webp","alt":"Camiseta preta","colorCode":"preto"}],
  "specs":{"composition":"100% algodão pima","fabric":"Malha 40.1","fit":"Regular","weightGsm":180,"washing":"Lavar à mão","care":"Não alvejar"},
  "sizeTableId":"st_tops","shipping":{"weightGrams":250,"lengthCm":30,"widthCm":25,"heightCm":3},
  "fiscal":{"ncm":"6109.10.00","cfop":"5102","origin":"0","unit":"UN"},"seo":{"title":"","description":""} }
```
**Regras Laravel (produto):**
```php
'name' => ['required','string','max:120'],
'slug' => ['nullable','max:80','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('products','slug')->ignore($id)],
'shortDescription' => ['nullable','max:200'], 'description' => ['nullable','max:5000'],
'skuBase' => ['required','regex:/^[A-Z0-9-]{3,24}$/', Rule::unique('products','sku_base')->ignore($id)],
'brand' => ['nullable','max:60'], 'categoryId' => ['required','exists:categories,id'],
'collectionIds' => ['array'], 'collectionIds.*' => ['exists:collections,id'],
'tags' => ['array','max:20'], 'tags.*' => ['string','max:30'],
'status' => ['required', Rule::in(['draft','active','inactive'])], 'featured' => ['boolean'], 'isNew' => ['boolean'],
'channel' => ['required', Rule::in(['retail','wholesale','both'])],
'costCents' => ['required','integer','min:0'], 'priceCents' => ['required','integer','gt:0'],
'promotion.priceCents' => ['nullable','integer','min:0','lt:priceCents'],
'promotion.startsAt' => ['nullable','date'], 'promotion.endsAt' => ['nullable','date','after:promotion.startsAt'],
'wholesalePriceCents' => ['nullable','integer','gt:0','required_unless:channel,retail'],
'colors' => ['required','array','min:1','max:20'], 'colors.*.name' => ['required','max:40','distinct:ignore_case'],
'colors.*.hex' => ['required','regex:/^#[0-9a-fA-F]{6}$/'],
'sizes' => ['required','array','min:1','max:12'], 'sizes.*' => ['required','max:6','distinct'],
'variants.*.minStock' => ['integer','min:0','max:9999'], 'variants.*.priceCents' => ['nullable','integer','gt:0'],
'variants.*.initialStock' => ['nullable','integer','min:0','max:99999'],
'images' => ['array','max:40'], 'images.*.src' => ['required'], 'images.*.alt' => ['required','max:160'],
'specs.weightGsm' => ['nullable','integer','min:1','max:2000'],
'shipping.weightGrams' => ['required','integer','min:1','max:30000'],
'shipping.lengthCm' => ['required','integer','min:1','max:200'], 'shipping.widthCm' => [...], 'shipping.heightCm' => [...],
'fiscal.ncm' => ['required','regex:/^\d{4}\.\d{2}\.\d{2}$/'], 'fiscal.cfop' => ['required','regex:/^\d{4}$/'],
'fiscal.origin' => ['required','regex:/^[0-8]$/'], 'fiscal.unit' => ['required','max:6'], 'fiscal.cest' => ['nullable','max:10'],
'seo.title' => ['nullable','max:70'], 'seo.description' => ['nullable','max:160'],
```
**Categoria/Coleção/Estoque/Tabela de medidas/Cupom/Banner/Campanha/Conteúdo:** usar exatamente as tabelas de campos de A12–A16, A25–A28 (cada linha da coluna "Regras" já é traduzível para `Rule`). Pontos que **não são regras de campo** e precisam ir para a camada de serviço: unicidade de `code` de cupom, bloqueio de edição do `code` após uso, limite ≥ usos, exclusão de cupom usado, exclusão de produto vendido, `Product.slug` → `SlugRedirect`.

### 5.7 Admin: estoque (`inventory-admin.service.ts`, `inventory.service.ts`)
| Método | URL | Permissão | Origem |
|---|---|---|---|
| GET | `/admin/inventory` (`q,level,productId,includeInactive`) | `inventory:view` | `listInventoryAdmin` |
| GET | `/admin/inventory/{variantId}/movements?limit=50` | `inventory:view` | `listStockMovements` |
| POST | `/admin/inventory/adjust` | `inventory:edit` | `adjustStock` |
| POST | `/admin/inventory` | `inventory:create` | `createStockRecord` |
| PATCH | `/admin/inventory/{variantId}` | `inventory:edit` | `updateStockRecord` |
| DELETE | `/admin/inventory/{variantId}` | `inventory:delete` | `deleteStockRecord` |

`POST /admin/inventory/adjust` → `{ "variantId":"prd_001_preto_m","mode":"entry","qty":10,"reason":"Reposição fornecedor","minStock":3 }` → `{ data: InventoryItem }`. Regras Laravel: `'mode'=>['required',Rule::in(['entry','exit','count'])]`, `'qty'=>['required','integer','min:0','max:99999']` + `gt:0` salvo `count`, `'reason'=>['required','max:160']`, `'minStock'=>['nullable','integer','min:0','max:9999']`.

### 5.8 Admin: cupons, banners, campanhas, conteúdo, políticas
| Método | URL | Permissão | Origem |
|---|---|---|---|
| GET | `/admin/coupons` · `/admin/coupons/scope-options` | `coupons:view` | `listCouponsAdmin`, `getCouponScopeOptions` |
| POST/PUT | `/admin/coupons[/{id}]` | `coupons:create/edit` | `saveCoupon` |
| PATCH | `/admin/coupons/{id}/status` | `coupons:edit` | `setCouponStatus` |
| DELETE | `/admin/coupons/{id}` | `coupons:delete` | `deleteCoupon` |
| GET/POST/PUT/DELETE | `/admin/banners[/{id}]` · PATCH `/status` · POST `/{id}/move` `{direction:'up'|'down'}` | `banners:*` | `listBannersAdmin`… |
| GET/POST/PUT/DELETE | `/admin/campaigns[/{id}]` · PATCH `/status` · POST `/{id}/duplicate` · GET `/link-targets` | `banners:*` | `campaign-admin.service` |
| GET | `/admin/content` | `seo:view` | `getContent` |
| PUT | `/admin/content/pages/{slug}` · `/announcements` · `/benefits` · `/home-sections` · `/brand-blocks` | `seo:edit` | `savePage`, `saveAnnouncements`, `saveBenefits`, `saveHomeSections`, `saveBrandBlocks` |
| GET | `/admin/policies` · `/admin/policies/{key}` | `seo:view` `[INFERIDO]` | `listPolicies`, `getPolicy` |
| PUT | `/admin/policies/{key}/draft` · POST `/publish` · POST `/unpublish` · DELETE | `seo:edit` | `savePolicyDraft`, `publishPolicy`, `unpublishPolicy`, `deletePolicy` |
| GET | `/admin/store-destinations` | autenticado admin | `listStoreDestinations` (links para o seletor de banner) |

**Cupom — exemplo:**
```json
{ "name":"Primeira compra","code":"bemvindo10","description":"10% na primeira compra acima de R$ 199","type":"percent","value":10,
  "minSubtotalCents":19900,"perCustomerLimit":1,"channel":"retail","combinableWithPromotions":false,"status":"active",
  "categoryIds":[],"collectionIds":[],"productIds":[] }
// 201 → { "data": { "id":"cpn_bemvindo10","code":"BEMVINDO10", ... , "state":"active", "used":0 } }
```
Linha do painel (`CouponAdminRow`): cupom + `state`, `usage {reserved, confirmed, discountedCents}`, `scope[]` (rótulos).

### 5.9 Admin: avaliações, clientes, recorrentes, brindes, e-mails, templates, LGPD
| Método | URL | Permissão | Origem |
|---|---|---|---|
| GET | `/admin/reviews` | `reviews:view` | `listReviewsAdmin` |
| PATCH | `/admin/reviews/{id}/status` `{status}` | `reviews:edit` | `setReviewStatus` / `moderateReview` |
| POST | `/admin/reviews/{id}/reply` `{body}` | `reviews:edit` | `replyToReview` |
| GET | `/admin/customers` (`q,segment,type,status`) · `/{id}` | `customers:view` | `listCustomersAdmin`, `getCustomerAdmin` |
| PATCH | `/admin/customers/{id}/notes` `{notes}` · `/status` `{status}` | `customers:edit` | `saveCustomerNotes`, `setCustomerStatus` |
| GET | `/admin/recurring-customers` · `/{id}` | `customers:view` | `listRecurringCustomers`, `getRecurringCustomerDetail` |
| PUT | `/admin/recurring-customers/settings` `{minOrders}` | `customers:edit` | `setRecurringMinOrders` |
| GET/POST/PUT/DELETE | `/admin/gift-rules[/{id}]` · PATCH `/status` | `customers:*` | `listGiftRules`… |
| POST | `/admin/gift-rules/{id}/dispatch` | `customers:edit` | `dispatchGiftRule` → `{sent:number}` |
| GET | `/admin/emails` (`q,template,unreadOnly`) · `/{id}` · `/templates` | `customers:view` | `listEmails`, `getEmail`, `listEmailTemplates` |
| GET | `/admin/email-templates` | `customers:view` | `getEmailTemplateSettings` → `{config, texts, kinds[]}` |
| PUT | `/admin/email-templates/config` | `customers:edit` | `saveEmailTemplateConfig` |
| PUT | `/admin/email-templates/kinds/{kind}` | `customers:edit` | `saveEmailKindTexts` |
| POST | `/admin/email-templates/test` | `customers:edit` | `sendTestEmail` |
| GET | `/admin/privacy-requests` | `customers:view` | `listPrivacyRequests` |
| POST | `/admin/privacy-requests/{customerId}/anonymize` · `/decline` `{reason}` | `customers:edit` | `anonymizeCustomer`, `declineDeletion` |

> **Nota:** brindes, recorrentes, templates e e-mails estão sob o módulo `customers`; há decisão pendente se terão módulo próprio (`docs/PENDENCIAS.md` §4). Implementar assim por ora.

**`POST /admin/gift-rules`** → `{ "name":"Brinde para clientes recorrentes","gift":"Meia exclusiva Guinu","minOrders":2,"minPurchaseCents":25000,"messageSubject":"Um presente para você, {nome}","messageBody":"Olá, {nome}! ... na sua próxima compra de {valor} ou mais você ganha de brinde: {brinde}.","status":"active" }`.
**Linha (`GiftRuleRow`)** acrescenta: `eligibleCount`, `pendingCount`, `effectiveMinOrders`, `recurringMinOrders`, `lastDispatchAt`, `lastDispatchCount`.
**Disparo** → `{ "data": { "sent": 3 } }`; renderização `renderGiftMessage`: `{nome}` = **primeiro nome** (ou "cliente"), `{brinde}` = `gift`, `{valor}` = BRL formatado de `minPurchaseCents` ou "qualquer valor".

**`PUT /admin/email-templates/kinds/order_shipped`** → `{ "subject":"Seu pedido {pedido} foi enviado","title":"Seu pedido está a caminho","greeting":"Olá, {nome}!","intro":"O pedido {pedido} saiu para entrega.","buttonLabel":"Acompanhar entrega" }` (limites: 120/90/80/600/40; campo vazio/igual ao padrão volta ao padrão).
**Catálogo de e-mails (20 chaves, fonte `services/notifications/email-kinds.ts`):** `welcome, password_reset, password_changed, contact_ack, data_deletion_requested, data_deletion_declined, order_received, order_pending, payment_approved, order_canceled, order_in_preparation, order_ready_to_ship, order_shipped, order_delivered, return_requested, return_approved, return_rejected, return_message, return_info_requested, return_completed`. Variáveis por chave: ver o próprio arquivo (`vars`). **E-mails fora do catálogo** (texto montado no código): `contact` (para a loja), `gift_offer` (mensagem da regra), `template_test`/`gift_test` (teste), e o aviso de equipe (`sendTeamResetLink`).

### 5.10 Admin: finanças, dashboard, notificações, equipe, auditoria, configurações
| Método | URL | Permissão | Origem |
|---|---|---|---|
| GET | `/admin/dashboard?range=7|30|90` | `dashboard:view` | `getDashboard` |
| GET | `/admin/nav-counts` | autenticado admin | `getAdminNavCounts` (contadores da sidebar) |
| GET | `/admin/finance?range=7|30|90|365` | `finance:view` | `getFinanceAdmin` |
| GET/POST/PUT/DELETE | `/admin/expenses[/{id}]` | `finance:*` | `listExpensesAdmin`, `saveExpense`, `deleteExpense` |
| GET | `/admin/finance/export?view=extrato|despesas&range=` | `finance:view` | `exportFinanceXlsx` → `.xlsx` |
| GET | `/admin/notifications` (`unreadOnly,kind,limit`) · `/unread-count` | autenticado admin | `listNotifications`, `countUnreadNotifications` |
| POST | `/admin/notifications/{id}/read` · `/read-all` | autenticado admin | `markNotificationRead`, `markAllNotificationsRead` |
| GET/POST/PUT | `/admin/team[/{id}]` · PATCH `/status` · POST `/{id}/reset-link` | `users:*` | `listTeam`, `createTeamMember`, `updateTeamMember`, `setTeamMemberStatus`, `sendTeamResetLink` |
| GET | `/admin/audit` | `audit:view` | `listAudit` (`AuditOverview`) |
| GET/PUT | `/admin/settings/store` | `settings:view/edit` | `getStoreInfo`, `updateStoreInfo` |
| PUT | `/admin/me/profile` · `/admin/me/preferences` · `/admin/me/password` | autenticado admin | `updateMyProfile`, `updateMyPreferences`, `changePassword` |

**`POST /admin/team`** → `{ "name":"Equipe GUINU","email":"funcionario@guinu.demo","role":"staff","permissions":{"products":["view","create","edit"],"orders":["view","edit"]} }`. Cria usuário com senha aleatória e envia e-mail com link de definição de senha (token 60 min). `permissions` aceita só módulos/ações válidos (`permissionsSchema` descarta o resto).

### 5.11 Não-REST / eventos internos que viram jobs
| Evento no front | Origem | Equivalente Laravel |
|---|---|---|
| Varredura de Pix/pedidos vencidos antes de listar | `sweepExpiredOrders`, `expiredReservationOrderIds` | **Scheduled job** a cada minuto: expira pagamento `pending/processing` vencido → `payment.expired` → cancela pedido, libera reserva |
| Barramento `bus` (`payment.approved/refused/expired/canceled/refunded`) | `core/events.ts`, `order-workflow.ts` | **Events/Listeners** em transação (ver §7.3) |
| Efeitos pós-transação: e-mails | `fx.emails` | **Queue** (`ShouldQueue`) disparada `afterCommit` |
| Notificações do painel (novo pedido, estoque baixo, devolução, avaliação, LGPD) | `admin-notifications.ts`, `stock-alert.service.ts` | Listeners que gravam `admin_notifications` com `dedupe_key` |

---

## 6. Autenticação e autorização

### 6.1 Como o front trata sessão hoje (`services/auth/auth.service.ts`, `lib/session-cookie.ts`, `stores/session.ts`, `proxy.ts`)
- **Não há token Bearer.** O login cria uma `Session {id, userId, role, createdAt, expiresAt}` no IndexedDB (**TTL 8 h**) e o navegador grava o cookie **`guinu_session`** com o formato `<role>.<expiraEmSegundosEpoch>.<sessionId>`. O cookie é **não assinado e não httpOnly** (documentado como "não é controle de segurança real", D-07). O `proxy.ts` (middleware do Next 16) só olha esse cookie para **redirecionar antes de renderizar**:
  - `/admin/*` (exceto `/admin/login`) exige `role ∈ {admin, staff}`; senão → `/admin/login?next=<rota>`. Logado em `/admin/login` → `/admin/dashboard`; `/admin` → `/admin/dashboard`.
  - `/minha-conta/*` exige qualquer sessão; senão → `/entrar?next=<rota>`.
- Os services **revalidam sessão e permissão a cada chamada** (`getSessionUser`, `assertCan`). A sessão expirada é removida. **Não existe refresh token.**
- Logout: `logout(sessionId)` apaga a sessão e o front **limpa sacola/favoritos locais do navegador** (D-47: "sacola e favoritos ficam na conta; logout limpa o navegador").
- Mensagens: credenciais inválidas → `UNAUTHENTICATED` "**E-mail ou senha incorretos.**" (mesma para e-mail inexistente e senha errada); conta inativa → `FORBIDDEN` "**Esta conta está desativada. Fale com o atendimento.**"; cliente tentando painel → `FORBIDDEN` "**Esta conta não tem acesso ao painel administrativo.**".
- **Dois logins separados**: `/entrar` (`area:'store'`) e `/admin/login` (`area:'admin'`). Equipe pode entrar na loja? `[INFERIDO]` sim (o `area:'store'` não bloqueia `admin/staff`); confirmar.

### 6.2 O que o back-end precisa devolver
`AuthUser {id, name, email, role, permissions, customerId?, wholesaleStatus?, phone?, avatar?, adminPrefs?, sessionId, expiresAt}`. O front usa `role` e `permissions` para esconder menus/botões; `expiresAt` para expirar a sessão local. **Logout** deve revogar o token. **Refresh:** não existe; ao expirar, o front manda ao login.

### 6.3 Recomendação Sanctum + CORS `[INFERIDO]`
O front é Next.js (SSR + middleware lendo cookie). Duas rotas viáveis; **decidir antes de implementar (`[A DEFINIR]`)**:
1. **Token Bearer (recomendado p/ API independente):** `POST /auth/login` devolve `token`; o front guarda e envia `Authorization: Bearer`. O `proxy.ts` precisaria ler um cookie auxiliar (não sensível: `role` + expiração) — **mudança no front**.
2. **SPA com cookie (Sanctum stateful):** mesmo domínio-pai (`api.guinu.com.br` × `www.guinu.com.br`), `GET /sanctum/csrf-cookie`, `SESSION_DOMAIN=.guinu.com.br`, `SANCTUM_STATEFUL_DOMAINS`. Casa melhor com cookie httpOnly e com o `proxy.ts`.

**Configuração mínima (qualquer rota):** `config/cors.php`: `paths => ['api/*','sanctum/csrf-cookie']`, `allowed_origins => [env('FRONTEND_URL')]` (hoje `NEXT_PUBLIC_APP_URL=http://localhost:3000`), `supports_credentials => true` se usar cookie. `config/sanctum.php`: `expiration => 480` (8 h). **Rate limit** em login/registro/forgot-password (`throttle:5,1`) e no `POST /orders`. Resposta de login e "esqueci a senha" **não pode revelar** se o e-mail existe (o front já faz isso em `requestPasswordReset`).

### 6.4 Perfis e matriz de permissões
Regras de `services/core/permissions.ts#can`: `admin` e `system` **sempre**; `staff` só se `permissions[módulo]` contiver a ação; demais perfis **nunca** acessam o painel.

| Recurso (rota API) | Módulo | Visitante | Cliente | Staff | Admin |
|---|---|---|---|---|---|
| Catálogo, home, navegação, páginas, newsletter, contato, frete, preview da sacola | — | ✅ | ✅ | ✅ | ✅ |
| Criar pedido (`POST /orders`) | — | ✅ se `guestCheckout` | ✅ | ✅ | ✅ |
| Ver recibo do pedido | — | só com id secreto | dono | — | — |
| Conta, endereços, favoritos, sacola salva, pedidos/trocas/avaliações **próprios**, LGPD | — | ❌ | ✅ (só dados próprios) | — | — |
| Dashboard | `dashboard` | ❌ | ❌ | `view` | ✅ |
| Produtos / Categorias / Coleções | `products` / `categories` / `collections` | ❌ | ❌ | v/c/e/d | ✅ |
| Estoque | `inventory` | ❌ | ❌ | v/c/e/d | ✅ |
| Pedidos (lista, detalhe, status, nota, pagamento manual) | `orders` | ❌ | ❌ | v/e | ✅ |
| Entregas | `shipping` | ❌ | ❌ | v/e | ✅ |
| Trocas e devoluções | `returns` | ❌ | ❌ | v/e | ✅ |
| Fiscal | `invoices` | ❌ | ❌ | v/c/e | ✅ |
| Financeiro e despesas | `finance` | ❌ | ❌ | v/c/e/d | ✅ |
| Cupons (e **Promoções**) | `coupons` | ❌ | ❌ | v/c/e/d | ✅ |
| Tabelas de medidas | `sizeTables` | ❌ | ❌ | v/c/e/d | ✅ |
| Avaliações (moderação) | `reviews` | ❌ | ❌ | v/e | ✅ |
| Clientes, **recorrentes**, **brindes**, e-mails, **templates**, LGPD | `customers` | ❌ | ❌ | v/c/e/d | ✅ |
| Banners, banners inteligentes | `banners` | ❌ | ❌ | v/c/e/d | ✅ |
| Conteúdo, políticas | `seo` | ❌ | ❌ | v/c/e/d | ✅ |
| Usuários e permissões | `users` | ❌ | ❌ | v/c/e/d | ✅ |
| Auditoria | `audit` | ❌ | ❌ | `view` | ✅ |
| Configurações da loja | `settings` | ❌ | ❌ | v/c/e/d | ✅ |
| Restaurar dados iniciais | `settings:delete` | ❌ | ❌ | — | ✅ (**só preview**) |
| Perfil/preferências/senha do **próprio** usuário do painel; notificações; contadores | — (qualquer logado do painel) | ❌ | ❌ | ✅ | ✅ |
| Atacado (`wholesale`) | `wholesale` | — | — | — | **sem telas** (fase 9) |

Legenda: v=view, c=create, e=edit, d=delete (o que o staff **pode** ter; cada permissão é atribuída individualmente em A30). Exemplo de staff (seed `funcionario@guinu.demo`): `dashboard:[view]`, `products:[view,create,edit]`, `categories:[view]`, `collections:[view]`, `inventory:[view,edit]`, `orders:[view,edit]`, `returns:[view,edit]`, `customers:[view]`, `reviews:[view,edit]`, `shipping:[view]`, `sizeTables:[view]`.
**Implementar** com `Gate::define`/Policies por módulo (`can('orders','edit')`) e middleware `ability:` no Sanctum; Policies de **propriedade** (cliente só acessa `customer_id` próprio; `requireOwnOrder`, `requireCustomer`).

---

## 7. Regras de negócio

Todas verificadas no código; a fonte é citada. O que **não** estiver no front fica `[A DEFINIR]`.

### 7.1 Preços, promoção, Pix e parcelamento (`catalog/pricing.ts`, `utils/money.ts`)
- **Preço efetivo** = preço da variação (`ProductVariant.priceCents`) se houver, senão `Product.priceCents`. **Promoção vigente** (`now` entre `startsAt` e `endsAt`, limites opcionais) **só vale se o preço promocional for menor que o preço base**; então `compareAtCents` = preço base e `onSale=true`.
- **Pix:** desconto `pixDiscountPercent` (hoje **5%**) sobre os **produtos já com cupom** (não sobre o frete); `percentOf` = `Math.round(c*p/100)`.
- **Parcelamento** (`installmentOptions`): sempre `1x`; de 2 até `maxInstallments` (hoje **6**); até `interestFreeInstallments` (hoje **3**) **sem juros** (`ceil(total/n)`); acima, **Tabela Price** com `monthlyInterestPercent` (hoje **2,49%** a.m.): `parcela = ceil(total·i / (1 − (1+i)^−n))`, total = `parcela × n`; **para** no primeiro `n` cuja parcela seja `< minInstallmentCents` (hoje **R$ 50,00**). A base do parcelamento é `produtos − cupom + frete`. **Desconto Pix e parcelamento com juros são exclusivos por método.**
- **Total do pedido:** `total = produtos − cupom + frete − descontoPix + juros` (`priceCart`).
- **Moeda:** BRL; **centavos inteiros** em toda a API (D-09).

### 7.2 Sacola e itens (`cart-pricing.ts`)
- Linhas repetidas da mesma variação são somadas; quantidades ≤ 0 ignoradas. **Vendável** = produto `active` **e** canal ≠ `wholesale` **e** variação `active` **e** categoria ativa; senão a linha **sai** (`removed`).
- **Estoque disponível** = `onHand − reserved` (≥ 0). Sem estoque → `unavailable` ("… esgotou."); qty > disponível → reduz e avisa `qty_reduced` ("… restam N unidade(s). Ajustamos a quantidade.").
- **Preço visto vs atual** (`seenPriceCents`) → `price_changed` ("O preço de … baixou/mudou.") — **não bloqueia** o pedido; só os demais `issues` bloqueiam.
- Quantidade por linha: `1–99` no checkout; sacola salva limita a **10** por linha e **50** linhas. Sacola ≤ 50 linhas no pedido.
- Imagem da linha: primeira imagem da cor (por `sortOrder`), senão a primeira do produto.

### 7.3 Pedido, pagamento e estoque — fluxo transacional (`order.service.ts`, `order-workflow.ts`, `inventory.service.ts`)
**Criação (`placeOrder`)** — tudo **numa transação**, idempotente por `idempotencyKey`:
1. Chave já usada → devolve o pedido existente (`duplicate`). 2. `guestCheckout=false` e sem login → `UNAUTHENTICATED`. 3. Método fora de `enabledMethods` → `VALIDATION` "Meio de pagamento indisponível." 4. Varre vencidos. 5. Consulta CEP/frete **fora** da transação; **UF do endereço ≠ UF do CEP** → `VALIDATION`. 6. Recalcula **tudo** (`priceCart`); issues bloqueantes → `OUT_OF_STOCK`/`CART_CHANGED`; cupom inválido → `VALIDATION`; frete indisponível para o CEP → `VALIDATION`; **total ≠ `expectedTotalCents` → `BUSINESS_RULE`/`TOTAL_CHANGED`** (não cria). 7. Resolve/cria `Customer` (visitante vira cliente sem usuário). 8. Cria `Order` (`awaiting_payment`, `channel='retail'`, número sequencial `GN-######`), itens snapshot (com **custo histórico** e **rateio do Pix por item**), **reserva estoque**, `CouponUsage` (`reserved`), `Payment` (`pending`; taxa = `percent` + `fixedCents` do método), salva endereço se pedido, **notifica o painel** ("novo pedido") e enfileira e-mail `order_received` (cartão) ou `order_pending` (Pix). 9. **Cartão:** `pending → processing → approved|refused` na hora (decisão do gateway).
**Reserva de estoque:** expira em `pixExpirationMinutes` (Pix, hoje **30 min**), `cardReservationMinutes` (cartão, hoje **15 min**) ou no vencimento do boleto (`boletoDueDays`, **dias úteis**, removido da loja). Falha de estoque → `OUT_OF_STOCK` "{item}: restam N unidade(s).".
**Eventos de pagamento (`bus`)**:
- `payment.approved` (pedido precisa estar `awaiting_payment`): consome reservas (**baixa definitiva**, `StockMovement out`), cupom → `confirmed`, `applySaleStats(+1)` (cliente: `ordersCount+1`, `totalSpent+total`, `lastOrderAt`; produto: `soldCount+qty`, `hasSales=true`), pedido → `payment_approved` (`paidAt`), alerta de estoque baixo, e-mail `payment_approved`.
- `payment.refused` / `expired` / `canceled`: se `awaiting_payment` → **cancela o pedido** (`cancelOrder`): libera reservas, cupom → `voided`, pagamento aberto → `canceled`; e-mail `order_canceled`. Motivos: "Pagamento recusado. {motivo}", "Pagamento não realizado no prazo.", "Pagamento cancelado.".
- `payment.refunded`: registrado no pagamento (`refundedAt`, `refundedCents = amountCents`).
**Cancelamento (`cancelOrder`)**: pago (`payment_approved`) → devolve ao estoque (`StockMovement return`), `applySaleStats(−1)`, **estorna** o pagamento; não pago → libera reservas. Sempre: cupom `voided`, e-mail com texto de estorno ("será estornado pelo mesmo meio de pagamento") ou "Nenhum valor foi cobrado.". **Frete não é devolvido** na devolução (D-51).

### 7.4 Máquina de estados do pedido (`order/state-machine.ts`) — **fonte única**
```
awaiting_payment → payment_approved | canceled
payment_approved → in_preparation | canceled
in_preparation   → ready_to_ship | payment_approved   (voltar)
ready_to_ship    → shipped | in_preparation            (voltar)
shipped          → delivered | returned
delivered        → returned
canceled, returned → (final)
```
- **Quem muda:** pelo **painel** (`orders:edit`): `payment_approved` (só por "confirmar pagamento manualmente", que dispara a aprovação do pagamento — **não** movendo direto), `in_preparation`, `ready_to_ship`, `shipped` (exige rastreio), `delivered`, `canceled` (exige motivo; **só** a partir de `awaiting_payment` ou `payment_approved`, "cancelamento composto" no Kanban). **`returned` só pelo fluxo de devolução.** Cliente cancela direto só `awaiting_payment`; pedido pago exige **solicitação** (7.8).
- **E-mails automáticos:** avançar `payment_approved→in_preparation` (`order_in_preparation`) e `in_preparation→ready_to_ship` (`order_ready_to_ship`); `shipped` (`order_shipped` com rastreio); `delivered` (`order_delivered`). **Voltar etapa não envia e-mail.**
- **Pagamento** (`PAYMENT_TRANSITIONS`): `pending → processing|expired|canceled`; `processing → approved|refused|canceled`; `approved → refunded`; demais finais.
- Transição inválida → `INVALID_TRANSITION` ("Não é possível mudar o pedido de “X” para “Y”.").

### 7.5 Estoque (`inventory.service.ts`)
- Saldos `onHand`/`reserved` **nunca negativos**. Tipos de movimento: `in` (entrada), `reserve`, `release`, `out` (baixa por venda), `return` (devolução/cancelamento de pago), `adjust` (manual, com motivo).
- Todo movimento tem **`idempotencyKey` única** (`reserve:{order}:{variant}`, `release:`, `out:`…) — reprocessar não duplica.
- **Estoque baixo:** `available ≤ minStock` (nível `low`); `0` = `out`. Alerta (`notifyLowStock`) após baixa por venda. Card da vitrine: `lowStock` quando o **total disponível ≤ 5**.
- **Ajuste** (`entry/exit/count`): `count` **define** o saldo físico; `exit` não pode deixar `onHand < reserved` `[INFERIDO]`.
- **Exclusão de registro de estoque** e edição: saldo só muda por movimentação.
- **Expiração** (job): reservas `active` vencidas → `release`.

### 7.6 Cupom (`commerce/coupon.ts`, `schemas/admin-coupons.ts`)
- Ordem de validação (primeira falha vence; mensagens exatas): inativo → "Cupom inválido ou inativo."; fora da janela → "Este cupom ainda não está valendo." / "Este cupom expirou."; canal (`wholesale` → "Cupom exclusivo para pedidos de atacado.", `retail` → "Cupom válido só no varejo."); limite total → "Este cupom atingiu o limite de usos."; por cliente → "Você já usou este cupom o número máximo de vezes."; mínimo → "Cupom válido para compras a partir de {R$}."; nenhum item elegível → "Nenhum produto da sacola é elegível para este cupom." ou "Este cupom não vale para produtos em promoção.".
- **Elegibilidade por item:** item **em promoção só entra se `combinableWithPromotions`**; se há `productIds`, o produto deve estar na lista; se há `categoryIds` e/ou `collectionIds`, o produto deve estar em **qualquer** uma (**categorias herdam das ancestrais**; categorias "Lançamentos" e "Ofertas" valem por regra `isNew`/`onSale`).
- **Cálculo:** `percent` → `percentOf(totalDoItem, value)` **por item** (arredonda por item); `fixed` → `min(value, totalElegível)` **rateado proporcionalmente** (`allocateProportionally`); `free_shipping` → desconto 0 e frete grátis para a **modalidade configurada** em `freeShipping.method`.
- **Contagem de uso** = `reserved + confirmed` (voided não conta), total e por cliente (`customerKey` = `customerId` **ou e-mail** do visitante). Estados: `reserved` (pedido criado) → `confirmed` (pagamento aprovado) → `voided` (cancelado).
- **Painel:** código **não muda depois do 1º uso**; **limite não pode ficar abaixo dos usos**; **cupom usado não se exclui**; código único (3–24, `A-Z0-9_-`).

### 7.7 Frete (`shipping.service.ts`, `Settings.shipping`)
- Cotação = **provedor** (Correios/Melhor Envio no futuro; hoje tabela demonstrativa por região/UF do CEP, `PAC_TABLE`) + **regras da loja** (`applyShippingRules`): preço da modalidade = `round(preçoProvedor × priceFactor)` (SEDEX = **1,75×**); prazo = `diasProvedor + extraDays + handlingDays` (**1 dia** de manuseio); só modalidades `enabled`; ordena por preço e depois prazo.
- **Peso faturável (kg)** = `max(1, ceil(max(pesoRealKg, pesoCúbicoKg)))`, cúbico = `Σ(C×L×A×qty)/6000`.
- **Frete grátis:** `freeShipping.enabled` **e** UF permitida (`states` vazio = todas) **e** subtotal (**após cupom**) ≥ `minSubtotalCents` (hoje **R$ 399,00**) **ou** cupom de frete grátis; vale só para `freeShipping.method` (hoje `pac`). `missingForFreeCents` informa quanto falta.
- CEP desconhecido → `NOT_FOUND` "Não entregamos neste CEP. Confira o número."; **UF do CEP deve bater com a do endereço** no pedido.
- Peso/dimensões vêm do **produto** (`ProductShipping`).

### 7.8 Trocas, devoluções e cancelamentos (`return.service.ts`, `order-rules.ts`)
- **Cancelamento** (pedido **pago e não enviado**: `payment_approved|in_preparation|ready_to_ship`): cria solicitação; só **uma** em análise por pedido (`CONFLICT` "Já existe um pedido de cancelamento em análise."); pedido `awaiting_payment` → "…você pode cancelá-lo direto, sem solicitação."; `shipped|delivered` → "O pedido já foi enviado. Depois da entrega, você pode pedir a devolução.". **Aprovar** executa o cancelamento na hora com estorno **total** e conclui.
- **Troca/devolução:** só pedido `delivered` ("Trocas e devoluções ficam disponíveis depois da entrega."); **prazo** = `settings.returns.windowDays` (hoje **30 dias corridos** após `deliveredAt`); `qty` ≤ unidades ainda disponíveis (`returnableQuantities`: desconta solicitações **não recusadas**; cancelamentos não contam).
- **Fluxo:** `requested → approved → received → completed`; `requested|approved → rejected` (motivo ≥ 5). Aprovada: gera `reverseShippingCode` (demonstrativo).
- **Conclusão:** devolve ao estoque só itens `resellable !== false`; **estorno proporcional** ao valor dos itens (`estimateRefund`) — **frete não é estornado** (D-51); **troca não estorna** e a reposição sai **a custo zero** (D-14: gera novo pedido `isExchangeReplacement`); atualiza estatísticas; se **todos** os itens voltaram, pedido → `returned`.
- **Conversa:** equipe pode "pedir mais informações" (`requestsInfo`) → `awaitingCustomer`; resposta do cliente limpa o flag. Fotos: até **5**, cada `data:image/*` ≤ 700.000 caracteres.
- `[A DEFINIR]` com a cliente: **troca gera novo pedido ou crédito?** e **frete na devolução** (`docs/proximas-fases.txt`).

### 7.9 Avaliações (`review.service.ts`, `review-admin.service.ts`)
- Só quem **comprou e recebeu** pode avaliar: `listReviewableItems` lista, por **produto**, o pedido `delivered` mais recente ainda não avaliado; `createReview` exige pedido do cliente (`NOT_FOUND` "Pedido não encontrado."), `delivered`, produto no pedido e **uma avaliação por cliente e produto**; nota 1–5; nasce **`pending`**; só `approved` aparece na loja e no resumo; resposta pública da loja; nome público abreviado; avaliações `isDemo` não entram em dados estruturados.

### 7.10 Cliente, conta e LGPD (`account.service.ts`, `privacy-admin.service.ts`)
- **CPF** só preenchível se ainda não houver; e-mail não muda. **Exportar dados** a qualquer momento. **Excluir dados:** pedido com senha → equipe **anonimiza** (pedidos/NF mantidos pelo prazo legal, sem uso de marketing; nome vira "Cliente anonimizado") ou **recusa** com motivo; cliente pode **cancelar** o pedido enquanto aberto. Prazo informado ao cliente: **15 dias**. Cliente **anonimizado não recebe marketing nem brindes**.
- **Bloquear cliente** desativa o usuário e encerra sessões; reativar devolve o acesso.
- Cadastro grava `termsAcceptedAt`. Consentimento de cookies (analytics/marketing) é **só do navegador** (`stores/consent.ts`, versão 1) — **não** persistir no back-end `[INFERIDO]`.

### 7.11 Clientes recorrentes, brindes e e-mails (D-70, `docs/PENDENCIAS.md`)
- **Recorrente (exemplo funcional):** consumidor com `ordersCount ≥ recurringMinOrders` (padrão 2, ajustável 1–100). **Regra definitiva pendente.**
- **Segmento de cliente** (A19): VIP ≥ 5 pedidos **ou** ≥ R$ 1.500; sem compra há 180 dias = `inactive`; ≥ 2 = `recurring` (fixo).
- **Brinde:** elegível = ativo + `marketingOptIn` + não anonimizado + consumidor + `ordersCount ≥ max(minOrders, recurringMinOrders)`; mensagem enviada **uma vez por cliente e regra**; o brinde **não é concedido ao pedido** (pendente). `minPurchaseCents` é informativo.
- **E-mails:** todos passam pela **identidade visual** (`EmailTemplateConfig`) e, quando no catálogo, pelos **textos editáveis** (`{variável}`; variável desconhecida some; campo vazio = padrão). Texto fora do catálogo vem do código. HTML em tabelas com estilos inline; escapar tudo; links só `http(s)://`, `mailto:`, `tel:`.

### 7.12 Formatos e validações de documentos (`utils/documents.ts`, `schemas/common.ts`)
CPF e CNPJ com **dígito verificador**; CEP 8 dígitos ≠ `00000000`; telefone 10–11 dígitos sem `0` inicial; senha 8–72 com letra e número; e-mail minúsculo ≤ 160; UF ∈ 27 siglas; cartão: Luhn + bandeira conhecida + validade futura + CVV 3–4. **Gravar documentos só com dígitos**; **máscara é do front**.

### 7.13 O que **não** está definido
`[A DEFINIR]`: comissões (`commissions.enabled=false`), tributação real (`fiscal.taxRegime="A definir com a contabilidade"`), regras de atacado (mínimos, faixas, prazos; fase 9), taxas reais dos meios de pagamento (seed demonstrativo), política de crédito em troca, frete na devolução, **promoções condicionais**, **critério definitivo de recorrente**, **concessão de brinde**.

---

## 8. Integrações externas

| Integração | Estado no front | O que o front espera | Origem |
|---|---|---|---|
| **Pagamento — Mercado Pago** (`PAYMENT_PROVIDER=mercadopago`, `MERCADO_PAGO_ACCESS_TOKEN`, `MERCADO_PAGO_WEBHOOK_SECRET`) | **Mock**: decisão por final do cartão; Pix demonstrativo (`GUINU-DEMO-PIX-{id}-SEM-VALOR`, não é BR Code) | Criar cobrança Pix (código copia-e-cola + expiração; o front gera o QR a partir do código com `qrcode`), cobrança de cartão (síncrona: aprovado/recusado/processando), **webhook** que dispara `payment.approved/refused/expired`, estorno. Cartão **nunca guarda PAN/CVV** | `services/payment/simulation.ts`, `.env.example` |
| **Frete — Correios / Melhor Envio** (`SHIPPING_PROVIDER`, `CORREIOS_*`, `CORREIOS_ORIGIN_ZIP_CODE`) | **Mock** (tabela por região) | Tarifa por modalidade (`pac`,`sedex`) com preço e dias; CEP de origem = `settings.shipping.originZipCode` (`01310100`); código de rastreio e eventos | `services/shipping/shipping.service.ts` |
| **CEP — ViaCEP** (`ZIP_CODE_PROVIDER=viacep`) | Cliente implementado (`fetch https://viacep.com.br/ws/{cep}/json/`), **desligado** | `{zipCode,state,street?,district?,city?}`; CEP inexistente → `NOT_FOUND`. No back-end: cache + fallback | `services/shipping/zip-code.ts` |
| **Fiscal** (`INVOICE_PROVIDER`, `INVOICE_API_*`) | **Demonstrativo** (PDF "SEM VALOR FISCAL") | Emissão real de NF-e/NFC-e `[A DEFINIR]` (provedor, série `900` demo, regime) | `invoice-admin.service.ts` |
| **E-mail** (`EMAIL_PROVIDER=mock`, `EMAIL_API_KEY`) | Caixa simulada no painel | Provedor transacional (Resend/SES) `[A DEFINIR]`; HTML pronto (`html`) + texto (`body`); remetente/domínio SPF/DKIM | `notifications/email.service.ts` |
| **Supabase** (`NEXT_PUBLIC_DATA_PROVIDER=supabase`) | Stub que lança erro; `supabase/migrations` vazia; docs citam RPCs `create_order`, `confirm_payment`, `cancel_order` | **Não usar** (o back-end será Laravel); manter os mesmos contratos | `repositories/supabase/index.ts` |
| **Analytics** (`NEXT_PUBLIC_GA_ID`, `NEXT_PUBLIC_META_PIXEL_ID`, `NEXT_PUBLIC_GOOGLE_SITE_VERIFICATION`) | Carregados no navegador **somente após consentimento** | Nada do back-end | `stores/consent.ts` |
| **Armazenamento de imagens** | Arquivos em `/public/images` + uploads em IndexedDB/data URL | URL pública estável por imagem (ver §9) | `types/catalog.ts#Media` |
| **Provador (Sizebay)** | Mock por tabela de medidas | Pode permanecer no cliente | `fitting/fit.service.ts` |
| **Banco** | Dexie | MySQL/PostgreSQL via Eloquent | — |

---

## 9. Upload e arquivos

| Campo / tela | Tipos aceitos | Limite | Múltiplos | Ordem | Como o front guarda hoje | Como espera receber a URL |
|---|---|---|---|---|---|---|
| Imagens do produto (A11) | imagem (`PNG/JPG/WebP/GIF`, `ImageUpload`) | `settings.uploads.maxSizeMb` (**5 MB**; o componente cita "até 8 MB" no template de e-mail — **divergência**, ver §12) | até **40** por produto | `sortOrder` = posição | caminho `/images/...` **ou** `data:image/...` reduzido (≤ 1.500.000 car.) → `media:<id>` no IndexedDB | string `src` (URL absoluta ou relativa) |
| Cor da imagem | — | — | — | — | `colorCode` por imagem | idem |
| Categoria (`image`, `bannerImage`), Coleção (`bannerImage`, `bannerImageMobile`) | imagem | idem | 1 por campo | — | `imageRefSchema` | URL |
| Banners (`imageDesktop`, `imageMobile`) | imagem | idem | 2 (desktop/celular, **obrigatórias**) | — | idem | URL |
| Banners inteligentes (`image.desktop/mobile`, `content.productImage`, `content.backgroundImage`) | imagem | idem | — | — | idem | URL |
| Logos da loja (`logoDark`, `logoLight`) | imagem | idem | 1 cada | — | idem | URL |
| Bloco "Sobre" (`aboutImage`) | imagem | ≤ 1.500.000 car. | 1 | — | idem | URL |
| Template de e-mail (`logo`, `image`) | `PNG/JPG/WebP/GIF` (`safeImage`: `https`, `data:image/(png|jpe?g|webp|gif);base64,` ou `/`) | **"até 8 MB"** (texto da UI); recomendado logo 600×200 px | 1 cada | — | data URL no JSON de configuração | **URL absoluta `https`** (e-mail não renderiza caminho relativo; `absoluteUrl(siteUrl, url)` completa `/`) |
| Foto de perfil (`avatar`, A32) | imagem | ≤ 60.000 car. (~45 KB, já reduzida) | 1 | — | data URL | URL |
| Fotos de troca/devolução (S17/S18/A6) | imagem → **WebP** reduzido no navegador | até **5** por mensagem/solicitação; ≤ 700.000 car. cada | sim | ordem de envio | `data:image/webp` no registro | URL/arquivo |
| Tabela de medidas (`image`) | imagem | idem | 1 | — | idem | URL |

**Recomendação Laravel:** `POST /admin/uploads` (multipart) e `POST /account/uploads` (fotos de troca) → grava em `storage` público/S3 e devolve `{ "data": { "id":"...", "url":"https://cdn.../x.webp", "width":1200, "height":800, "sizeBytes":183422, "mimeType":"image/webp" } }`. Validar `mimes:png,jpg,jpeg,webp,gif`, `max` = `settings.uploads.maxSizeMb × 1024`. **Substituir** os campos `data:image/...` do payload por **URLs** `[INFERIDO]`: hoje o front aceita ambos (`imageRefSchema`: começa com `/` ou `data:image/`); o back-end deve **aceitar só URL/ID de upload** e rejeitar base64 gigante. O front redimensiona/converte no navegador antes de enviar (largura e WebP) — manter ou mover para o servidor `[A DEFINIR]`.

---

## 10. Padrões globais de API

### 10.1 Sucesso (`[INFERIDO]`; o front hoje recebe o objeto "cru" do service)
O front lê o **valor devolvido pela função** (objeto ou lista). Para o Laravel, recomendo o envelope do `JsonResource`: `{ "data": <objeto|lista>, "meta": {...}, "links": {...} }`. **O front precisará de um adaptador fino (`data` → valor)**; nenhum nome de campo muda. Operações sem retorno (`Promise<void>`) → `204 No Content`.

### 10.2 Chaves, números, datas, moeda
- **camelCase** nas chaves (como os tipos TS: `priceCents`, `createdAt`, `customerId`).
- **Dinheiro em centavos inteiros** com sufixo `Cents`. Percentuais como número (`5`, `2.49`), nunca string.
- **Datas** ISO 8601 UTC (`2026-12-07T14:00:00.000Z`); datas puras `AAAA-MM-DD`; o front exibe em `America/Sao_Paulo` (`-03:00`, sem horário de verão em uso).
- **IDs** string. **Booleanos** reais. Campos ausentes = **omitidos ou `null`** (o front trata `undefined`; **prefira omitir** para não quebrar `?.`/defaults) `[INFERIDO]`.
- Texto livre: o back-end também deve aplicar `cleanText` (remover caracteres de controle `\u0000-\u0008,\u000B,\u000C,\u000E-\u001F,\u007F` e `trim`).

### 10.3 Paginação, filtros, ordenação, busca
- **Loja:** `?pagina=` e tamanho 12 (`perPage`), resposta com `total, page, perPage, pageCount` + `facets`. Filtros em pt-BR (`tamanho, cor, colecao, preco, estoque, ordem, q`). **Manter** esses nomes na API pública ou traduzir no adaptador.
- **Painel:** hoje cliente-side (10/20/50/100). API: `?page=&per_page=` (padrão 10, máx. 100) + `meta {currentPage, perPage, total, lastPage}` e `links`. Filtros por campo (ver cada tela). Ordenação por padrão: pedidos/trocas/e-mails por `createdAt desc`; clientes recorrentes por `ordersCount desc, totalSpentCents desc`; banners por `sortOrder`.
- **Busca (`q`):** normalizar sem acento e minúsculas; no painel de pedidos casa número/cliente/e-mail `[INFERIDO]`.

### 10.4 Erros — formato que o front lê
O front trabalha com `DomainError { code, message, details? }` e, para formulários, `details.fieldErrors: { [campo]: mensagem }` (ex.: `fieldErrors.state`, `fieldErrors.currentPassword`, `fieldErrors.email`). A **mensagem é sempre pt-BR e pronta para o usuário** (toasts e `aria-live`). Mapeamento recomendado:

| `code` do front | HTTP | Quando |
|---|---|---|
| `VALIDATION` | **422** | falha de schema/regra de campo |
| `UNAUTHENTICATED` | **401** | sem sessão / credencial inválida |
| `FORBIDDEN` | **403** | sem permissão / conta inativa / área errada |
| `NOT_FOUND` | **404** | recurso inexistente (ou slug) |
| `CONFLICT` | **409** | e-mail já usado; solicitação duplicada |
| `INVALID_TRANSITION` | **409** | mudança de status inválida |
| `OUT_OF_STOCK` | **409** | estoque/sacola mudou (`details.code='CART_CHANGED'`, `details.issues[]`) |
| `BUSINESS_RULE` | **422** | regra de negócio (`details.code='TOTAL_CHANGED'`, `details.totalCents`) |
| `READ_ONLY` | **403** | modo somente leitura (demo) |
| `NOT_IMPLEMENTED` | **501** | provedor não implementado |

**Corpo de erro (proposto):**
```json
{ "code": "VALIDATION", "message": "Informe um e-mail válido.",
  "errors": { "email": ["Informe um e-mail válido."], "customer.cpf": ["CPF inválido."] },
  "details": { "fieldErrors": { "email": "Informe um e-mail válido." } } }
```
- **`errors`** é o formato nativo do Laravel (`{campo: [msgs]}`); **`details.fieldErrors`** (campo → **uma** mensagem, a primeira) é o que o front já usa; **mande os dois**. Para campos aninhados use **ponto** (`address.state`); o front mapeia `fieldErrors.state` para o campo de UF no checkout — **confirmar o nome exato do campo em cada formulário** (`fieldErrorsOf` em `hooks/useAccount.ts`).
- **As mensagens de validação são as do Zod** (listadas nas tabelas deste documento). Customize `lang/pt_BR/validation.php` e `Form Request::messages()` para **reproduzi-las**; senão o usuário verá textos diferentes dos que o front espera.

### 10.5 Recomendações Laravel
**API Resources** (um por entidade pública vs. admin; **nunca** expor custo/NCM/notas internas na loja); **Form Requests** (uma por ação; `prepareForValidation` para normalizar CPF/CEP/telefone/slug/código de cupom/e-mail em minúsculas); **Enums PHP 8.2** para todos os da §4.38 (`OrderStatus` com `canTransitionTo()` espelhando a tabela §7.4); **Value Objects/helpers** de dinheiro (`percentOf`, `allocateProportionally`); **Actions/Services** transacionais (`DB::transaction`) com `lockForUpdate` em estoque e contadores; **Events + Listeners** para `payment.*`; **Jobs** para e-mail e expiração; **Policies** por módulo; `config('guinu.*')` ou tabela `settings` para os parâmetros da §7; **idempotência** por cabeçalho/campo `idempotencyKey` em `POST /orders`.

---

## 11. Dados iniciais (seeds)

**Origem:** `mock/data/*.json` (gerados por `mock/seed/build*.ts` com `npm run seed`; versão em `mock/data/version.json`). O seed é "enxuto" de propósito; os 60 pedidos são **gerados pelos próprios services** (consistência de estoque, cupom e estatísticas). **No Laravel:** seeders de **referência** (obrigatórios em produção) × seeders de **demonstração** (só dev/homologação).

### 11.1 Obrigatórios em produção
| Seeder | Conteúdo real encontrado | Arquivo |
|---|---|---|
| **Usuário admin** | `admin@guinu.demo` ("Administração GUINU", `admin`, todas as permissões). **Trocar e-mail/senha**; senha demo = `Guinu@123` **só em dev** | `users.json` |
| **Settings (`main`)** | `checkout.guestCheckout=true`; `payments`: métodos `["pix","credit_card","debit_card"]`, Pix **5%**, Pix expira **30 min**, cartão reserva **15 min**, boleto vence **3 dias úteis**, até **6x**, **3x sem juros**, juros **2,49%** a.m., parcela mínima **R$ 50,00**, taxas (Pix 0,99%; crédito 3,99% + R$ 0,39; débito 1,99%; boleto R$ 3,49 fixo); `shipping`: origem CEP `01310100`, `pac` ×1, `sedex` ×1,75, **frete grátis** acima de **R$ 399,00** (todas UFs, modalidade `pac`), manuseio **1 dia**; `wholesale` (habilitado, mínimo 12 peças e R$ 600,00, faixas 12→0% e 36→10%, preço só para aprovados, pagamento Pix, Pix 3%, prazo 28 dias); `returns.windowDays=30`; `uploads.maxSizeMb=5`; `fiscal`: série `900`, CFOP `5102`, NCM `6109.10.00`, regime "A definir com a contabilidade"; `seo`: modelo `%s \| GUINU`, título "GUINU — Moda masculina"; `commissions.enabled=false`. **Taxas, atacado e fiscal são demonstrativos** | `settings.json` |
| **Categorias (9)** | Camisetas (`camisetas`), Camisetas oversized (`camisetas-oversized`, **filha de** Camisetas), Camisas, Calças, Bermudas, Polos, Acessórios, **Lançamentos** (`rule=new_arrivals`), **Ofertas** (`rule=on_sale`); `sortOrder` 1–9; todas ativas | `categories.json` |
| **Coleções (4)** | Essential, Classic, Urban, Premium (slugs minúsculos; `featuredCollectionIds=[col_urban,col_premium,col_essential,col_classic]`) | `collections.json`, `settings.json` |
| **Páginas institucionais (9)** | `sobre`, `contato`, `perguntas-frequentes`, `privacidade`, `termos`, `entrega`, `trocas-e-devolucoes`, `formas-de-pagamento`, `atendimento` (textos em `settings.pages`) | `settings.json` |
| **Aparência** | 3 avisos de topo ("Frete grátis para compras acima de R$ 399" → `/entrega`; "5% de desconto no Pix" → `/formas-de-pagamento`; "Primeira troca grátis em até 30 dias" → `/trocas-e-devolucoes`); 4 benefícios (Frete grátis `truck`, Troca fácil `refresh`, Até 6x `credit-card`, Compra segura `shield`); 9 seções da home (todas `enabled`) | `settings.json` |
| **Contadores** | `order`, `invoice` (iniciar em 0 em produção) | `counters.json` |
| **Configurações de e-mail** | (opcional) identidade visual e textos do catálogo (20 tipos) — **o padrão está no código** (`DEFAULT_TEMPLATE`, `EMAIL_KINDS`); **dados do rodapé são exemplos** (`Rua das Flores, 123`, `(11) 99999-0000`, `contato@guinu.com.br`, `https://www.guinu.com.br`) — **trocar** | `email-template.ts`, `email-kinds.ts` |
| **`recurringMinOrders`** | `2` | `recurring-admin.service.ts` |

### 11.2 Demonstração (não subir em produção)
| Seeder | Conteúdo | Arquivo |
|---|---|---|
| Usuários demo | `funcionario@guinu.demo` (staff, permissões em §6.4), `cliente@guinu.demo` (Marina Costa, `cus_001`), `lojista@guinu.demo` (Fernanda Pacheco, wholesaler), `compras2@lojista.demo`, `compras3@lojista.demo`; **senha `Guinu@123`** | `users.json` |
| Clientes (10) | `cus_001` Marina Costa (10 pedidos), `cus_002` Bruno Lima (8), `cus_003` Rafael Teixeira (12), `cus_004` Bianca Bastos (16), `cus_005` **Cliente anonimizado**, `cus_006–008` lojistas, + 2 compradores visitantes | `customers.json` |
| Produtos (6) | `prd_001` Camiseta Essential Algodão Pima (R$ 169,90; Preto/Branco; M,G); `prd_011` Camiseta Oversized Lavada (R$ 199,90, **promoção R$ 159,90** de 08/11/2026 a 27/01/2027; Grafite); `prd_016` Camisa Linho Premium (R$ 329,90; Off-white; `isNew`); `prd_021` Calça Chino Essential (R$ 289,90; Areia; tam. `40`); `prd_027` Bermuda Chino Essential (R$ 199,90; Areia; `42`); `prd_038` Boné Bordado Gnu (R$ 129,90; Preto; `U`). Descrições "demonstrativas" | `products.json` |
| Estoque (10 itens) + movimentos | ex.: `prd_001_preto_m` 41 un., mínimo 3 | `stock.json`, `stock-movements.json`, `stock-reservations.json` |
| Cupons (7) | `BEMVINDO10` (10%, mín. R$ 199, 1 por cliente), `FRETEGRATIS` (frete grátis, mín. R$ 150, combina com promoção), `GUINU50` (R$ 50, mín. R$ 399, limite 200, canal `both`), `CAMISAS15` (15% em camisas), `ATACADO5` (5% atacado, mín. R$ 1.000), `VERAO15` (**encerrado**: 01/02–12/05/2026), `BLACKDEMO` (**inativo**, 20%) | `coupons.json` |
| Banners (5) | `hero`: "Urban" (`/colecoes/urban`), "Linho, por natureza" (`/colecoes/premium`), "O básico bem feito" (`/colecoes/essential`); `secondary`: "Camisas" (`/categorias/camisas`), "Bermudas" (`/categorias/bermudas`) | `banners.json` |
| Banners inteligentes (2) | `cmp_boas_vindas` ("Oferta de boas-vindas", imagem, modal, prioridade **60**, novos e não autenticados, uma vez por sessão) e `cmp_clientes` ("Oferta exclusiva para clientes", `builder`, modal, prioridade **80**, autenticados e recorrentes, contador, uma vez por dia, até 31/12/2027) | `campaigns.json` |
| Tabelas de medidas (3) | `st_tops` (Camisetas, polos e camisas), `st_pants` (Calças), `st_shorts` (Bermudas); valores demonstrativos, com `fitRule` | `size-tables.json` |
| Pedidos (60) + pagamentos (60) + entregas (40) + NFs + e-mails (287) | status: 34 `delivered`, 8 `canceled`, 5 `shipped`, 3 `ready_to_ship`, 3 `in_preparation`, 3 `payment_approved`, 3 `awaiting_payment`, 1 `returned`; contador de pedidos em 60 | `orders.json`… |
| Avaliações (20), Trocas (2), Notificações (10), Endereços (8), Lojistas (3), Despesas (0), Brindes (1) | brinde: `gft_recorrente` ("Brinde para clientes recorrentes", "Meia exclusiva Guinu", 2 pedidos, R$ 250,00) | `reviews.json`, `returns.json`, `notifications.json`, `addresses.json`, `wholesale-accounts.json`, `gift-rules.json` |

> **Atenção:** o front tem uma versão do seed (`SEED_VERSION`) e **regrava os dados do navegador** quando ela sobe. Isto **não existe** no back-end; usar migrations/seeders idempotentes.

---

## 12. Inconsistências, lacunas e perguntas

### 12.1 Pontos de atenção estruturais
1. **Não há API.** Todo o contrato é inferido. A adoção do Laravel exige **trocar a camada `services/**`** por um cliente HTTP (ou adaptar `DataProvider`/repositórios). O front vai precisar de um **adaptador** para o envelope `{data,...}` e para os erros 422 (§10).
2. **Muita lógica de negócio vive no front** e precisa **migrar** para o back-end (nunca confiar no cliente): recálculo de preço/cupom/frete/total (`priceCart`), reserva e baixa de estoque, máquina de estados, expiração de Pix (hoje "varredura ao listar"), segmentação de cliente, métricas de dashboard/financeiro, geração de número de pedido/NF, elegibilidade de brindes, estatísticas denormalizadas (`stats`, `soldCount`, `hasSales`).
3. **Autenticação mock:** SHA-256 + salt no navegador, cookie não assinado; **sem refresh, sem verificação de e-mail**. Fluxo real `[A DEFINIR]` (§6.3).
4. **Segredo do pedido:** a página `/checkout/pedido?id=` e `getOrderReceipt` aceitam o `id` como credencial para **visitante**. Com UUID é aceitável; com id sequencial **não**. `[A DEFINIR]`: token de recibo ou exigir e-mail+número.
5. **Resposta de pedido expõe campos internos** (custo unitário, `internalNotes`, `isTest`, `idempotencyKey`) — o front só remove notas internas da **timeline**. O back-end deve usar Resources públicos.
6. **Cartão:** o front valida e descarta PAN/CVV no *service* local. Com gateway real, tokenizar no navegador (SDK do Mercado Pago) em vez de enviar PAN ao Laravel. `[A DEFINIR]`.

### 12.2 Telas/funcionalidades incompletas ou apenas visuais
| Item | Situação | Onde |
|---|---|---|
| **Promoções** (`/admin/promocoes`) | só tela informativa; **sem modelo, regra ou endpoint**; aguarda cliente | `PlannedFeature`, `docs/PENDENCIAS.md` §1 |
| **Atacado/lojista** | tipos, seed, preço de atacado, campo `channel`, `wholesaleStatus`, `ATACADO5`, `invoiced_boleto` **sem nenhuma tela** (sem cadastro/aprovação/compra por grade); "Seja lojista" foi removido (D-50); **fase 9 bloqueada** | `types/customer.ts`, `proximas-fases.txt` |
| **Brinde** | só e-mail; **não é concedido** ao pedido; `minPurchaseCents` informativo | `gift-admin.service.ts` |
| **Critério de recorrente** | exemplo; **segmento "Recorrente" fixo em 2** independe do ajuste | `customer-admin.service.ts`, `recurring-admin.service.ts` |
| **Configurações de pagamento/frete/devolução/atacado/fiscal/SEO** | **sem tela de edição** (só seed); só "Informações da loja" é editável | `Settings/index.tsx` |
| **Fiscal** | **demonstrativo** ("SEM VALOR FISCAL") | `invoice-admin.service.ts` |
| **E-mails** | caixa simulada (loja e painel); `/emails-simulados` e `/minha-conta/emails` são **só preview**; 20 tipos no catálogo, o resto com texto fixo | `inbox.service.ts` |
| **Boleto** | no schema/enum, **removido da loja** (D-49); `boletoLine` fictícia | `schemas/checkout.ts` |
| **Frete `pickup` (retirada)** | no enum, **não aceito** no checkout | `placeOrderSchema` |
| **Docker/Vercel/relatório final** | fase 13 pendente | `proximas-fases.txt` |
| **Roteiro demo / restaurar dados** | só preview | `Demo/index.tsx` |
| **Exportação Excel** | gerada no navegador | `exportFinanceXlsx` |
| **Comissões** | `commissions.enabled=false` (reservado) | `types/system.ts` |

### 12.3 Divergências e campos sem origem clara
- **Limite de upload:** `settings.uploads.maxSizeMb = 5`, mas o upload de imagem do template de e-mail diz "**até 8 MB**" (`ImageUpload`). Padronizar.
- **Fotos em data URL:** `Product.images[].src`, banners, logos, avatar e fotos de troca aceitam `data:image/...` embutido no registro (guardados no IndexedDB). Não replicar no banco; usar upload (§9).
- **Nomenclatura:** URLs públicas em pt-BR (`/produtos`, `/carrinho`, `/minha-conta/pedidos`, `?tamanho=&cor=&colecao=&preco=&estoque=&ordem=&pagina=`) × tipos/campos em inglês. Manter ambos; API em inglês (`/products`), **query da vitrine** ou em pt-BR (como o front serializa) ou traduzida no adaptador.
- **`DomainError.details` com chaves heterogêneas:** `fieldErrors` (mapa campo→msg), `field:'coupon'`, `code:'CART_CHANGED'|'TOTAL_CHANGED'`, `issues[]`, `totalCents`, `orderItemId`, `from/to`, `module/action`. Padronizar no back-end mantendo essas chaves.
- **Seed vs. documentação:** `docs/decisoes.md` descreve "exatamente 3 documentos fiscais" demonstrativos, mas `mock/data/invoices.json` tem **44** e o contador `invoice=44`. Confirmar com quem mantém o seed qual vale.
- **`Customer.userId` ausente** para quem comprou como visitante; ao se cadastrar depois com o mesmo e-mail o front **vincula?** — `[A DEFINIR]` (ver `register`/`resolveCustomer`; não confirmado).
- **Quantidade máxima** inconsistente por contexto: 99 (checkout), 10 (sacola salva), 50 linhas. Documentado em §7.2.
- **`ProductVariant.wholesalePriceCents`** e `Product.wholesale.closedGrid` existem no tipo e no seed; só o preço de atacado do **produto** é editável no editor (A11).
- **`Settings.wholesale.paymentMethods`** inclui só `pix` mas o enum prevê `invoiced_boleto` (28 dias) — regra de atacado indefinida.
- **Avaliação única:** o service impede avaliar o mesmo **produto** duas vezes por cliente (não por pedido) — `CONFLICT` "Você já avaliou este produto." (usar índice único `(customer_id, product_id)`).
- **Permissões por módulo ambíguas:** Brindes/Recorrentes/Templates/E-mails/LGPD usam `customers`; Promoções usa `coupons`; Conteúdo/Políticas usam `seo`. Decisão de módulo próprio pendente.
- **Notificações do painel são globais** (sem leitura por usuário).

### 12.4 Perguntas para o colega do front / para a cliente
**Para o front:**
1. A API será consumida por **cookie (Sanctum SPA)** ou **Bearer**? O `proxy.ts` precisa de qual cookie? Aceitam mudar o login do `/admin`?
2. O envelope `{data, meta, links}` e o erro `{code, message, errors, details}` são aceitáveis? Quem escreve o adaptador?
3. O catálogo continuará **filtrando/ordenando em memória** (hoje carrega todos os produtos) ou passa a **consultar o servidor** com os parâmetros pt-BR da URL?
4. As telas `/emails-simulados` e `/minha-conta/emails` e o "Roteiro demo" **saem** em produção?
5. As ações `simulatePayment` (aprovar/expirar/recusar) ficam só em homologação?
6. O provador de tamanho e a regra "Complete o look" (`LOOK_PAIRS`) continuam no cliente?
7. As fotos de troca continuam sendo reduzidas/convertidas em WebP no navegador antes do envio?
8. Haverá tela para editar **pagamento/frete/devoluções** em Configurações?
9. Cadastro com e-mail já usado em compra como visitante: **vincular** o histórico à conta?
10. Mensagens de validação: o back-end devolve texto pt-BR (como o Zod) ou só chaves?

**Para a cliente** (`docs/PENDENCIAS.md`, `docs/proximas-fases.txt`, `docs/guinu-perguntas-para-o-cliente.pdf`): regras de promoções; critério de recorrente e benefícios; concessão de brindes; aprovação dos 20 e-mails e do rodapé; atacado (mínimos, faixas, prazos, como o lojista chega ao cadastro); prazo de troca (30 dias hoje); **troca gera novo pedido ou crédito**; frete na devolução; taxas reais de pagamento; comissão; enquadramento tributário; logo vetorial; fotos reais do catálogo.

---

## 13. Plano de implementação sugerido

> Cada fase termina com testes (Pest/PHPUnit). Espelhe os **273 testes do front** (`tests/integration/*`) como suíte de contrato: eles descrevem o comportamento esperado (estoque, cupom, pedido, trocas, e-mails).

### Fase 0 — Fundação
- [ ] Projeto Laravel (PHP 8.2+, MySQL/PostgreSQL), Sanctum, CORS (§6.3), `pt_BR`, fuso `America/Sao_Paulo`
- [ ] Convenções: Enums, Value Objects de dinheiro (`percentOf`, `allocateProportionally`), regras `Cpf/Cnpj/Cep/BrPhone/Luhn/CardExpiry`, `cleanText`
- [ ] Padrão de resposta/erro (§10) + handler que converte `DomainException` em 401/403/404/409/422 com `fieldErrors`
- [ ] Tabela `settings`/`app_settings`, `counters` (com lock), `audit_logs`, serviço `Audit::record()`

### Fase 1 — Migrations, models e seeders de referência
- [ ] Migrations §4.1–4.36 (ordem: users → customers/addresses → categories/collections/size_tables → products/colors/variants/images → inventory → coupons → orders/items/payments/shipments/invoices → returns → reviews → banners/campaigns → emails/notifications/audit → settings/pages/gift_rules)
- [ ] Models + relações + casts (enums, json, datas)
- [ ] Seeders de referência (§11.1) e de demonstração (§11.2) separados

### Fase 2 — Autenticação e contas
- [ ] `POST /auth/register` · `/auth/login` · `/admin/auth/login` · `/auth/logout` · `GET /auth/me`
- [ ] `/auth/forgot-password` · `/auth/reset-password` (token 60 min, resposta neutra)
- [ ] `/account/profile` · `/account/password` · `/account/preferences` · `/account/addresses` (+padrão) · `/account/favorites` · `/account/cart` (+merge)
- [ ] LGPD: `/account/export` · `/account/data-deletion` (POST/DELETE)
- [ ] Policies/Gates (§6.4) + testes de permissão por módulo

### Fase 3 — Catálogo público
- [ ] `GET /home` · `/navigation` · `/products` (filtros, facetas, ordenação, paginação 12) · `/products/suggest` · `/products/{slug}` · `/categories/{slug}/products` · `/collections/{slug}/products` · `/pages/{slug}`
- [ ] Preço efetivo, Pix, parcelamento (§7.1); redirects 301 de slug
- [ ] `/newsletter` · `/contact` · `/campaigns/live` + eventos · `/shipping/quote` · `/zip-codes/{cep}`

### Fase 4 — Sacola, cupom, frete e checkout
- [ ] `POST /cart/preview` (`priceCart` completo; `issues`)
- [ ] Cupom (§7.6) + `coupon_usages`
- [ ] Frete (§7.7): provedor mock + interface para Correios/Melhor Envio
- [ ] `POST /orders` transacional e idempotente (§7.3); reserva de estoque; `Payment` mock
- [ ] `GET /orders/{id}/receipt` · `POST /orders/{id}/cancel`
- [ ] Eventos `payment.*` + job de expiração (1 min) + e-mails em fila

### Fase 5 — Pós-venda do cliente
- [ ] `GET /account/orders` · `/account/orders/{id}` (timeline pública)
- [ ] Trocas/devoluções/cancelamentos (§7.8) + upload de fotos + conversa
- [ ] Avaliações (§7.9)

### Fase 6 — Painel: operação
- [ ] Pedidos (lista, detalhe, nota, status, confirmar pagamento) com máquina de estados (§7.4)
- [ ] Entregas/rastreio · Trocas (aprovar/recusar/receber/concluir/reposição) · Fiscal demonstrativo
- [ ] Estoque (ajustes, registros, movimentos) · Notificações (dedupe) · Dashboard · Financeiro/despesas/exportação

### Fase 7 — Painel: catálogo e conteúdo
- [ ] Produtos (editor completo, duplicar, status, exclusão condicionada) · Categorias · Coleções · Tabelas de medidas
- [ ] Cupons · Banners · Banners inteligentes · Conteúdo · Políticas · Avaliações (moderação)
- [ ] Uploads (§9) e biblioteca de imagens

### Fase 8 — Painel: clientes e comunicação
- [ ] Clientes (segmento, notas, bloqueio) · Recorrentes (critério ajustável) · Brindes (regra + disparo sem duplicidade)
- [ ] E-mails (log) · Templates (identidade + 20 textos + teste) · Mailables com o mesmo HTML (§7.11)
- [ ] Usuários e permissões · Auditoria · Configurações (loja, perfil, preferências)

### Fase 9 — Integrações reais (depois dos acordos)
- [ ] Mercado Pago (Pix/cartão/estorno/webhook) · Correios/Melhor Envio · ViaCEP · e-mail transacional · fiscal
- [ ] Atacado (fase 9 do front) · Promoções · benefícios de recorrentes — **bloqueadas pela cliente**

### Fase 10 — Qualidade e entrega
- [ ] Suíte de contrato espelhando `tests/integration/*` · testes de concorrência de estoque/idempotência
- [ ] Rate limit, logs, backups, filas, agendador (`schedule:run`) · documentação OpenAPI

---

## 14. Checklist de cobertura

✅ = totalmente documentado · ⚠️ = parcial (motivo).

### 14.1 Loja
| Tela / rota | Status | Observação |
|---|---|---|
| `/` Home | ✅ | |
| `/produtos`, `/categorias/[slug]`, `/colecoes/[slug]`, `/pesquisa` | ✅ | mesma `CatalogView`; paginação/facetas/filtros |
| `/produtos/[slug]` | ⚠️ | `[INFERIDO]` provador (campos confirmados) e avaliações públicas listadas; "Complete o look" fica no front |
| `/favoritos` | ✅ | |
| `/carrinho` | ✅ | |
| `/checkout` | ✅ | |
| `/checkout/pedido` | ⚠️ | credencial do pedido (`id`) e simulação de pagamento só em preview |
| `/entrar`, `/cadastro`, `/recuperar-senha` | ✅ | verificação de e-mail não existe |
| `/emails-simulados`, `/minha-conta/emails` | ⚠️ | só preview; fora do escopo de produção |
| `/minha-conta` (resumo) | ⚠️ | composição `[INFERIDO]` (sem endpoint próprio) |
| `/minha-conta/pedidos`, `/pedidos/[id]` | ✅ | |
| `/minha-conta/trocas` | ✅ | fotos por upload |
| `/minha-conta/avaliacoes` | ✅ | |
| `/minha-conta/dados`, `/enderecos`, `/privacidade` | ✅ | |
| `/[pagina]` (9 institucionais + contato) | ✅ | |

### 14.2 Painel
| Tela / rota | Status | Observação |
|---|---|---|
| `/admin/login` | ✅ | |
| `/admin/dashboard` | ⚠️ | fórmulas exatas dos KPIs/comparativo precisam ser conferidas em `dashboard.service.ts` |
| `/admin/pedidos`, `/pedidos/[id]` | ✅ | |
| `/admin/trocas`, `/trocas/[id]` | ✅ | |
| `/admin/entregas` | ✅ | |
| `/admin/financeiro` | ⚠️ | exportação `.xlsx` e fórmulas de `byCategory`/`ledger` a conferir |
| `/admin/fiscal` | ⚠️ | demonstrativo; integração real indefinida |
| `/admin/produtos`, `/novo`, `/[id]` | ✅ | |
| `/admin/categorias`, `/colecoes` | ✅ | |
| `/admin/estoque` | ✅ | |
| `/admin/tabelas-de-medidas`, `/nova`, `/[id]` | ✅ | |
| `/admin/cupons` | ✅ | |
| `/admin/promocoes` | ⚠️ | **não implementada** (sem regras) — por decisão |
| `/admin/avaliacoes` | ✅ | |
| `/admin/clientes`, `/clientes/[id]` | ✅ | |
| `/admin/recorrentes` | ⚠️ | regra de exemplo; critério definitivo pendente |
| `/admin/brindes` | ⚠️ | brinde não concedido ao pedido; regras pendentes |
| `/admin/emails` | ✅ | log em produção |
| `/admin/templates` | ✅ | aprovação dos textos pendente |
| `/admin/privacidade` | ✅ | |
| `/admin/banners`, `/banners/inteligentes` | ✅ | |
| `/admin/conteudo`, `/politicas`, `/politicas/[tipo]` | ✅ | |
| `/admin/notificacoes` | ✅ | |
| `/admin/usuarios` | ✅ | |
| `/admin/auditoria` | ✅ | |
| `/admin/configuracoes` | ⚠️ | faltam telas de pagamento/frete/devolução/atacado/fiscal |
| `/admin/demonstracao` | ⚠️ | só preview |

### 14.3 Módulos sem telas (somente tipos/seed)
Atacado (cadastro/aprovação/compra por grade/preços por faixa), comissões, boleto, retirada (`pickup`).

