# 02 — Registro de Vulnerabilidades

Severidade: 🔴 ALTA · 🟠 MÉDIA · 🟡 BAIXA · ⚪ INFORMATIVA
Tipo: confirmada / potencial / config / boa-prática / não-verificável

**Status das correções (ver [05-corrections.md](05-corrections.md)):**
✅ corrigido no código: A1, M1, M2, M4, B1, B2, B4, B5 ·
✅ código (env-driven): B3 (TrustProxies lê `TRUSTED_PROXIES`) ·
📋 deploy/infra: M3 (`.env.example` endurecido), B6 (`.env.example` guiado) ·
⚪ aceito/informativo: B4 (feature intencional, mitigada)

---

## 🔴 A1 — Dependências com advisories ativos · `confirmada` → ✅ CORRIGIDO
> **Resolvido:** `composer update laravel/framework guzzlehttp/guzzle "symfony/*" --with-dependencies` → framework **13.45.0 → 13.48.0**, symfony/http-foundation **7.4.25 → 7.4.27**, guzzle **8.6.4 → 8.8.1** (sem bump de major). `composer audit` agora **limpo** (`No security vulnerability advisories found`). Suite 476/476 verde pós-update. Fecha CVE FileBag (upload), reset-link poisoning e guzzle proxy.


- **Arquivo:** `composer.lock`
- **Evidência:** `composer audit` → 32 advisories / 8 pacotes (datados 2026-12). Destaques:
  - **`symfony/http-foundation` (HIGH, CVE-2026-149603): "Crafted Multipart Requests Make FileBag Create Uploaded Files That Point to Any Server File"** — **diretamente no caminho de upload** desta API; multipart forjado pode fazer o arquivo recebido apontar para arquivo arbitrário do servidor.
  - `symfony/http-foundation` (HIGH, CVE-2026-151726): PdoSessionHandler vaza TLS de URL PostgreSQL — **não aplicável** (MySQL).
  - `symfony/http-foundation` (medium, CVE-2026-149622/149602): Forwarded headers deixam cliente escolher o próprio IP → afeta rate-limit por IP (ver B3).
  - `symfony/http-foundation` (HIGH, CVE-2026-149628): UriSigner — nomes de parâmetro lidos diferente pelo PHP permitem alterar URIs assinadas.
  - `symfony/http-kernel` (HIGH, CVE-2026-149617): HttpCache ESI em CDATA — só relevante se HttpCache/ESI estiver em uso (improvável aqui).
  - `symfony/error-handler` (medium, CVE-2026-149630): `{exception}` logado por inteiro a cada ocorrência (ruído/vazamento em log).
  - `laravel/framework 13.45.0` (< 13.46.0): operator injection em `whereRelation()/wherePivot()/whereNot()` 2-arg (**não alcançável** — ver A1b); TrustProxies aceita `X-Forwarded-Prefix` não-path → reset-link aponta p/ outro host (GHSA-mgcq-m6gm-6rf9); memory exhaustion na validação (DoS); open-redirect em `enforceSameOrigin()` via backslash; HTML injection em Vite asset tag via X-Forwarded-Prefix.
  - `guzzlehttp/guzzle` (HIGH, GHSA-jxpx-53gf-mvvw): proxy header usado como proxy HTTP em CLI servers.
- **Impacto:** leitura de arquivo arbitrário via upload (FileBag), account takeover (reset-link poisoning), IP spoofing no rate-limit, DoS.
- **Correção:** `composer update laravel/framework guzzlehttp/guzzle symfony/*` → framework ≥ 13.46.0 (puxa componentes symfony corrigidos). **Não** bump de major. Rodar `composer audit` após.
- **Teste de validação:** `composer audit` limpo; teste de reset-link com `X-Forwarded-Prefix` malicioso; multipart forjado no `/admin/uploads`.

## ✅ A1b — Operator injection NÃO alcançável no código · `resolvido`
- Grep em `app/`: **zero** usos de `whereRelation(`/`whereNot(`/`wherePivot(` 2-arg. A superfície do CVE de operator-injection não existe no código da aplicação. Upgrade ainda recomendado (A1) pelos demais advisories.

---

## 🟠 M1 — BOLA/IDOR no recibo de pedido (acesso de convidado) · `confirmada`

- **Arquivo:** `app/Http/Controllers/Order/OrderReceiptController.php:28-32`
- **Evidência:**
  ```php
  $user = Auth::guard('sanctum')->user();
  if ($user instanceof Customer && $order->customer_id && $order->customer_id !== $user->id) {
      abort(403, 'Acesso negado.');
  }
  ```
  Convidado (user null) ou admin não-Customer **pula a checagem**. Retorna PII completa: nome, e-mail, endereço, PIX code, `cardLast4`, bandeira.
- **Impacto:** vazamento de dados pessoais/pagamento de qualquer pedido para quem obtiver o UUID (log, referrer, link compartilhado).
- **Mitigante:** `id` é UUID (não enumerável).
- **Correção:** exigir e-mail de verificação no caminho de convidado (mesmo padrão do `OrderCancelController`), ou escopo por sessão/token.
- **Severidade:** MÉDIA (sem UUID seria CRÍTICA).

## 🟠 M2 — Webhook Mercado Pago falha-aberto sem secret · `config`

- **Arquivo:** `app/Http/Controllers/Payment/MercadoPagoWebhookController.php:72-74`
- **Evidência:** `if (empty($secret)) { return true; }` — assinatura ignorada. `.env.example` tem `MERCADOPAGO_WEBHOOK_SECRET=` vazio.
- **Impacto:** em produção sem secret, webhooks forjados aceitos.
- **Mitigante:** `PaymentWebhookService::handle()` re-busca o pagamento na API do MP (status não é confiado no corpo).
- **Correção:** falhar fechado quando `app()->isProduction()`.

## 🟠 M3 — Hardening de produção não garantido · `config`

- **Arquivos:** `.env.example`, `config/session.php`, `config/app.php`
- **Evidência:** `APP_DEBUG=true`, `LOG_LEVEL=debug`, `SESSION_SECURE_COOKIE` ausente (default null → cookie sem Secure), `SESSION_ENCRYPT=false`.
- **Impacto:** stack traces expostos, cookie de sessão trafegável em HTTP, auth SPA por cookie vulnerável a sniffing.
- **Correção (produção):** `APP_DEBUG=false`, `APP_ENV=production`, `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=warning`. Se front/API cross-site: `SESSION_SAME_SITE=none`+secure. **Parcial:** `.env.example` endurecido com essas chaves e comentários de produção (SESSION_SECURE_COOKIE/SESSION_SAME_SITE agora explícitos, nota em APP_DEBUG). Aplicação efetiva dos valores = deploy.

## 🟠 M4 — Upload: sem teto de megapixels + fallback grava binário cru · `confirmada`

- **Arquivo:** `app/Services/Media/UploadService.php:124-165`
- **Evidência:** `imagecreatefromstring($binary)` sem checar dimensões antes → decompression bomb (DoS por memória). Quando `toWebp` retorna null (GIF animado ou falha GD), grava **binário original** no disco público.
- **Mitigante:** MIME validado por `finfo` (`getMimeType`) contra allowlist; nome UUID aleatório; `max:5120` KB.
- **Correção:** `getimagesizefromstring` + limite de megapixels **antes** do decode; recusar se exceder; reprocessar sempre.

---

## 🟡 B1 — `$guarded = []` em todos os 46 models · `boa-prática` → ✅ CORRIGIDO (models sensíveis)
- **Evidência:** 46/46 models com `protected $guarded = [];`.
- **Estado anterior:** mitigado — nenhum `$request->all()`/`validated()` cru chega a `create/update`. Risco latente: futuro `Model::create($request->all())` = mass-assignment de role, permissions, status, *_cents, customer_id.
- **Correção aplicada:** `$fillable` explícito nos 4 models com colunas sensíveis — **User, Customer, Order, Payment** — **excluindo** as colunas de escalonamento/fraude/ownership (User: role/permissions/status/is_demo; Customer: type/status/is_demo/stats_*/anonymized_at; Order: customer_id/number/idempotency_key/*_cents/status/is_test/paid_at; Payment: order_id/*_cents/status/approved_at/refunded_at/gateway_id). Os writes legítimos dessas colunas (TeamService, RegisterController, AdminCustomerService, PrivacyAdminController, OrderService, AdminOrderService, ShipmentService, PaymentService, listeners de pagamento) foram migrados para `forceCreate()`/`forceFill()` — caminhos confiáveis, valores definidos pelo servidor. Atribuição direta (`$customer->stats_x = ...`) e query-builder `::where()->update()` não são afetados.
- **Teste:** `MassAssignmentProtectionTest` — `fill()` com role/status/customer_id/total_cents/amount_cents etc. é ignorado (coluna fica null), colunas de perfil passam.
- **Residual:** os outros 42 models seguem `$guarded = []` (campos sem escalonamento, escrita admin atrás de `AdminAbility`); mantida a disciplina de array explícito.

## 🟡 B2 — Rotas autenticadas sem rate limit por-usuário · `boa-prática`
- **Evidência:** grupos `auth:sanctum` e `admin.role` sem `throttle`. Exportações (`/account/export`, `/admin/finance/export`), bulk (`/admin/deliveries/ship-bulk`) sem limite.
- **Impacto:** abuso de consumo de recursos (API4 OWASP).
- **Correção:** `throttle` por usuário nos grupos autenticados; limites menores em export/bulk.

## 🟡 B3 — TrustProxies não configurado · `config` → ✅ CORRIGIDO (env-driven)
- **Evidência:** `bootstrap/app.php` sem `trustProxies`.
- **Impacto:** atrás de LB/proxy, `request->ip()` (rate-limit, audit log) incorreto. Interage com os CVEs de Forwarded-header do A1.
- **Correção aplicada:** `bootstrap/app.php` lê `TRUSTED_PROXIES` (IPs/CIDRs ou `*`) e chama `trustProxies()` só quando definido — allowlist de headers X-Forwarded-For/Host/Port/Proto, **sem** X-Forwarded-Prefix (vetor dos CVEs symfony, já corrigidos em A1). Default vazio = nenhum proxy confiável (seguro). Deploy apenas define o valor. `.env.example` orienta.

## 🟡 B5 — Sem middleware de headers de segurança · `confirmada`
- **Evidência:** grep em `app/` — nenhum `X-Content-Type-Options`/CSP/HSTS/`X-Frame-Options` em respostas. `withHeaders`/`header()` só aparecem em chamadas HTTP de saída (MP/SuperFrete) e leitura de webhook.
- **Impacto:** respostas JSON e **imagens servidas via disco `public` (`serve=true`)** sem `nosniff` → MIME-sniffing. Combina com M4 (fallback grava binário cru) → risco de stored-XSS via sniffing em navegador antigo.
- **Mitigante:** uploads normalmente reprocessados p/ WebP; API é JSON.
- **Correção:** middleware global adicionando `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` (ou `Content-Security-Policy: frame-ancestors`), HSTS em produção HTTPS.

## 🟡 B6 — DB com usuário root / sem TLS no exemplo · `config`
- **Evidência:** `.env.example` `DB_USERNAME=root`, `DB_PASSWORD=` vazio; `config/database.php` só liga SSL se `MYSQL_ATTR_SSL_CA` setado (ausente no exemplo).
- **Impacto:** app com privilégios totais no MySQL (viola menor-privilégio); conexão sem TLS se DB remoto.
- **Correção:** usuário MySQL dedicado com GRANTs mínimos (SELECT/INSERT/UPDATE/DELETE no schema); senha forte; TLS quando o DB não for localhost. Infra/deploy. `.env.example` agora traz essa orientação nos comentários do bloco DB.

## 🟡 B4 — Oráculo de enumeração de e-mail · `confirmada`
- **Arquivo:** `app/Http/Controllers/Checkout/EmailHasAccountController.php:20`
- **Evidência:** retorna `{hasAccount: true|false}` para qualquer e-mail. Throttle 30/min.
- **Impacto:** enumeração de clientes cadastrados → phishing direcionado, correlação de contas.
- **Mitigante:** feature de UX do checkout (reduz atrito). `ForgotPassword` e `Register` não vazam (resposta constante / erro de validação genérico).
- **Correção:** manter a feature, mas endurecer (throttle menor + por-IP, considerar captcha). Severidade BAIXA por ser intencional.

---

## ⚪ Informativos
- `app/Services/Order/OrderService.php:370` — `DB::raw` com `$item->qty` (int). Sem risco prático; preferir binding.
- `/orders/{id}/payment-simulation` corretamente bloqueado fora de local/staging (`PaymentSimulationController.php:19`).

---

## Diagnóstico estático — CONCLUÍDO

Varredura estática das Fases 1–10 encerrada. Itens abaixo ficam para a Fase 11 (exige ambiente de execução) ou são infra/deploy:

- **Fase 11 — testes dinâmicos** (local/staging): rate-limit real + 429/Retry-After; 401/403 por perfil; path traversal em download de mídia; multipart forjado no `/admin/uploads` (valida CVE FileBag do A1); brute-force controlado no login.
- **Infra/deploy** (fora do código): B6 (usuário MySQL/TLS), M3 (env de produção), B3 (TrustProxies), confirmar Scramble `/docs/api` não-público.
- **Resolvido na varredura:** paginação (todos `paginate` capados via `min()` ou fixos — sem abuso de `perPage`); Melhor Envio `verifyWebhook` (fail-closed, idêntico ao SuperFrete); FavoritesController (padrão escopado por `$customer`, igual aos demais /account).