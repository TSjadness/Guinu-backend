# 05 — Correções Aplicadas (Fase 13) + Validação (Fase 14)

Baseline antes das correções: **466 testes / 1489 asserts — verde.**
Depois (rodada 1 — código): **472 testes / 1504 asserts.**
Depois (rodada 2 — A1 + B1): **476 testes / 1526 asserts — verde.** `composer audit` limpo. `pint` limpo.

## Corrigido no código

| ID | Arquivo(s) | Mudança | Teste |
|---|---|---|---|
| **A1** | `composer.lock` | `composer update laravel/framework guzzlehttp/guzzle "symfony/*" --with-dependencies` (sem major): framework 13.45.0→**13.48.0**, symfony/http-foundation 7.4.25→**7.4.27**, guzzle 8.6.4→**8.8.1**. Fecha CVE FileBag (upload→arquivo arbitrário), reset-link poisoning e guzzle proxy. | `composer audit` → `No security vulnerability advisories found`; suite 476/476 verde |
| **B3** | `bootstrap/app.php` + `.env.example` | `trustProxies()` env-driven via `TRUSTED_PROXIES` (IPs/CIDRs ou `*`); ativado só quando definido, allowlist X-Forwarded-For/Host/Port/Proto (sem Prefix). Default vazio = nenhum proxy confiável. | suite 476/476 verde (default não altera comportamento) |
| **B1** | Models `User`/`Customer`/`Order`/`Payment` + `TeamService`, `RegisterController`, `AdminCustomerService`, `PrivacyAdminController`, `OrderService`, `AdminOrderService`, `ShipmentService`, `PaymentService`, `HandlePaymentApproved`, `HandlePaymentFailed` | `$fillable` explícito nos 4 models sensíveis **excluindo** colunas de escalonamento/fraude/ownership (role, permissions, status, type, is_demo, stats_*, anonymized_at, customer_id, *_cents, number, idempotency_key, paid_at, gateway_id, approved_at…). Writes legítimos dessas colunas migrados p/ `forceCreate()`/`forceFill()`. Demais 42 models seguem `$guarded=[]` (sem campos de escalonamento). | `MassAssignmentProtectionTest` (4 testes): `fill()` de coluna sensível é ignorado; perfil passa |
| **M1** | `app/Http/Controllers/Order/OrderReceiptController.php` | Pedido com `customer_id` só é visível ao dono autenticado; pedido de convidado (`customer_id` null) segue acessível por UUID (confirmação pós-checkout). Fecha acesso anônimo a pedidos de conta. | `OrderReceiptTest`: guest→403, outro cliente→403, dono→200 |
| **M2** | `app/Http/Controllers/Payment/MercadoPagoWebhookController.php` | `verifySignature` agora **fail-closed em produção** quando não há secret (`return ! app()->isProduction()`). Dev/sandbox inalterado. | `MercadoPagoPaymentTest::test_webhook_fails_closed_in_production_without_secret` |
| **M4** | `app/Services/Media/UploadService.php` + `app/Http/Controllers/Admin/UploadController.php` | Teto de 25 MP checado via `getimagesizefromstring` **antes** do decode no `toWebp` (cobre upload, data-url e fotos de devolução). Regra `dimensions:max 5000×5000` no controller → 422 limpo. Neutraliza decompression bomb. | `AdminUploadTest::test_upload_rejects_oversized_dimensions` |
| **B2** | `routes/api.php` | `throttle:120,1` no grupo `auth:sanctum` (account), `throttle:240,1` no grupo admin, `throttle:10,1` no `/account/export`. | coberto indiretamente (suite verde) |
| **B4** | `routes/api.php` | `/checkout/email-has-account` 30→**10/min** (dificulta enumeração). | — |
| **B5** | `app/Http/Middleware/SecurityHeaders.php` (novo) + `bootstrap/app.php` | Middleware global: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `X-Permitted-Cross-Domain-Policies: none`, HSTS sob HTTPS. | `SecurityHeadersTest` |

## Ação de deploy/infra (não aplicável ao app rodando)

Estes dependem do ambiente de execução/topologia e não têm correção "em código" no app. `.env.example` foi endurecido com orientação; a aplicação efetiva é no deploy.

| ID | Ação | Comando / local |
|---|---|---|
| **M3** | Env de produção (`.env.example` já traz as chaves + comentários) | `APP_DEBUG=false`, `APP_ENV=production`, `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=warning`; se front/API cross-site: `SESSION_SAME_SITE=none` |
| **B3** | Só definir o valor (código pronto) | `TRUSTED_PROXIES=<ips/cidrs ou *>` no `.env` do deploy |
| **B6** | Usuário MySQL de menor privilégio + TLS (`.env.example` já orienta) | GRANTs mínimos; `MYSQL_ATTR_SSL_CA` se DB remoto |

## Fase 14 — Revalidação

- `php artisan test` → **476/476 verde** (1526 asserts).
- `composer audit` → limpo (pós-A1).
- `vendor/bin/pint --dirty` → limpo.
- Cobertura dinâmica via feature tests: 401 (upload sem auth), 403 (IDOR recibo), 422 (upload mime/tamanho/dimensão), assinatura de webhook (válida/ inválida/ fail-closed prod), headers de segurança presentes.
- **Pendente de ambiente externo** (não executável aqui): `composer audit` pós-update (A1); ZAP/scan dinâmico; teste de reset-link com `X-Forwarded-Prefix` após A1; validação de 429 real sob carga.

## O que NÃO afirmar
Backend não está "100% seguro". A1 foi resolvido (deps atualizadas, `composer audit` limpo **nesta data**) mas advisories novos surgem — reexecutar `composer audit` em CI. Itens de deploy (M3/B3/B6) dependem da infra e só valem quando aplicados no ambiente. Recomenda-se scan dinâmico externo (ZAP) em staging antes de produção.
</content>
