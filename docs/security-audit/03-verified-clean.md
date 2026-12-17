# 03 — Itens Verificados e Seguros (não mexer)

Registro do que foi inspecionado e considerado correto. Evita reauditar.

## Autenticação
- **Senhas** — cast `'hashed'` (Customer/User), `BCRYPT_ROUNDS=12`, `Hash::check` no login. `password`/`remember_token` ocultos via `#[Hidden]` (Customer). ✅
- **LoginController** (cliente) — erro genérico, checa `status=inactive`, `Auth::login` regenera sessão (anti session-fixation), token com expiração. ✅
- **RegisterController** — array explícito (sem mass-assignment), CPF/phone normalizados, dentro de transação. ✅
- **LogoutController** — deleta `currentAccessToken` (PAT) e invalida+regenera sessão no caminho SPA. ✅
- **ResetPasswordController** — token com hash no DB, `Hash::check`, expiração 60min com `abs()` (Carbon 3), apaga token, **revoga todos os tokens** pós-reset, notifica. ✅

## Autorização
- **AdminAbility** (`app/Support/AdminAbility.php`) — Admin bypass; Staff restrito a `permissions[module]` via `in_array(strict)`. ✅
- **RequireAdminRole** — exige `User` + role Admin|Staff; lança unauthenticated/forbidden. ✅
- **TeamController** — todos os métodos chamam `AdminAbility::check(Users, ...)`; validação explícita de `role in:admin,staff`. ✅

## Ownership / IDOR
- **AddressController** — tudo via `$request->user()->addresses()` (`findOwnAddress`). Sem IDOR. ✅
- **ProfileController** — campos explícitos (name, phone, cpf, birth_date); **não** permite alterar email/role/status. ✅
- **ExportController** — escopado ao `$request->user()` (LGPD). ✅
- **OrderCancelController** — convidado precisa casar `email` do pedido; só cancela `AwaitingPayment`. ✅

## Pagamento / Pedido
- **PlaceOrderRequest** — cliente envia só `variantId`+`qty`; preço nunca vem do cliente. Validação forte (regex nome, Cpf/BrPhone rules, Rule::in métodos). ✅
- **OrderService::placeOrder** — recalcula preços no servidor; valida contra `expectedTotalCents` (erro TOTAL_CHANGED). Checkout transparente: só `cardToken` (PAN nunca chega à API). ✅
- **Credenciais de gateway** — `Crypt::encryptString`/`decryptString` (AES via APP_KEY) em `PaymentSettingsService`. ✅

## SQL
- Todos os `whereRaw`/`selectRaw`/`havingRaw` usam bindings `?` (ex.: `CatalogQuery`, `AdminCustomerService`, `Dashboard/FinanceService`). `DB::raw` restrito a expressões de coluna sem input. ✅ (exceção informativa: OrderService:370)

## Integrações
- **MercadoPagoWebhook** — manifesto `id;request-id;ts` + HMAC-SHA256 + `hash_equals` (timing-safe). ✅ (ressalva fail-open: ver M2)
- **ShippingWebhook** — valida transportadora contra allowlist; delega assinatura ao driver sobre corpo bruto. ✅
- **SuperFreteCarrier::verifyWebhook** (`:156`) — **fail-closed** (secret vazio → false) + HMAC-SHA256 `hash_equals`. Melhor que o MP. ✅
- **QuoteController / ShippingService::quote** — host da SuperFrete vem de env fixo, não de input; `zip` reduzido a dígitos. **Sem SSRF**. ✅
- **ZipCodeService** — mapa estático local, **sem HTTP externo** → sem SSRF. ✅

## Mais ownership / autz (rodada 2)
- **ForgotPasswordController** — resposta 202 constante; **não revela** existência do e-mail. Token `Str::random(64)` com `bcrypt` no DB. ✅
- **ReturnService** — `requestReturn` via `$customer->orders()->find`; `replyToReturn` filtra `where customer_id`; `listCustomerReturns` por `customer_id`. **Sem IDOR**. ✅
- **SavedCartController** (show/update/merge) — tudo escopado a `$customer->id`; `seenPriceCents` é só exibição (preço real recalculado no checkout). ✅
- **Admin\OrderController::confirmPayment** (`:225`) — `AdminAbility::check(Orders, Edit)` antes de agir. ✅
- **ReviewsController** — index/store via `ReviewService` escopado ao `$customer`. ✅
- **DataDeletionController** — escopado ao `$request->user()`; `reason` passa por `cleanText()`. ✅
- **PrivacyAdminController** (LGPD) — todos os métodos `AdminAbility::check(Customers, View/Delete/Edit)`; `anonymize` bloqueia com pedidos/trocas em aberto, apaga endereços + tokens, mascara review/customer. Fluxo sólido. ✅
- **Scramble (API docs)** — `config/scramble.php` usa `RestrictedDocsAccess` (default bloqueia fora de `local`). ⚠️ confirmar no deploy que `/docs/api` não fica público em produção.

## Config
- **CORS** — origem única via env (sem wildcard), credentials true, headers restritos. ✅
- **Session** — `http_only=true`, `same_site=lax`, `serialization=json` (sem gadget chains PHP). ✅ (ressalva Secure em prod: M3)