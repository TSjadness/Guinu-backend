# 01 — Inventário e Ambiente

## Versões (descobertas, não presumidas)

| Item | Valor | Fonte |
|---|---|---|
| Laravel | 13.45.0 | `php artisan --version` |
| PHP | 8.3.22 NTS (Win dev) | `php -v` |
| Sanctum | ^4.5 | `composer.json` |
| Scramble (API docs) | ^0.13.55 | `composer.json` |
| DB | MySQL `guinnu_atacadao_api` | `.env.example` |
| Session/Cache/Queue | driver `database` | `.env.example` |
| Storage padrão | `local` → `storage/app/private` | `config/filesystems.php` |

## Autenticação (arquitetura confirmada)

- **Sanctum híbrido**: `statefulApi()` em `bootstrap/app.php`. Origens stateful (`SANCTUM_STATEFUL_DOMAINS`) recebem sessão+CSRF (cookie HttpOnly); demais usam Bearer token.
- **Dois guards / duas identidades**:
  - `web` → `User` (admin/staff)
  - `customer` → `Customer` (cliente da loja)
- `config/sanctum.php`: `guard => ['web','customer']`, `expiration => 480` (8h), `token_prefix` vazio.
- `config/auth.php`: brokers de reset separados (`users`, `customers`), expire 60min, throttle 60s.
- Prefixo de rotas: `api/v1` (`apiPrefix` no bootstrap).

## Autorização

- Middleware `admin.role` (`RequireAdminRole`) → exige `User` com role `Admin`|`Staff`.
- Permissões granulares: `App\Support\AdminAbility::check(User, PermissionModule, PermissionAction)`.
  - `Role::Admin` → bypass total.
  - `Role::Staff` → só ações presentes em `user->permissions[module]`.
- Enums: `PermissionModule`, `PermissionAction`, `Role` (admin|staff).

## CORS (`config/cors.php`)

- `paths`: `api/*`, `sanctum/csrf-cookie`
- `allowed_origins`: `[env('FRONTEND_URL','http://localhost:3000')]` (sem wildcard — bom)
- `supports_credentials`: true
- `allowed_headers`: Content-Type, Authorization, X-Requested-With, Accept, X-XSRF-TOKEN

## Storage (`config/filesystems.php`)

- `local` → `storage_path('app/private')`, `serve=true` (privado) ✅
- `public` → `storage_path('app/public')`, visibility public, url `APP_URL/storage`
- `s3` disponível (produção via `FILESYSTEM_DISK=s3`)
- Uploads de imagem gravados no disco **public** com nome UUID aleatório.

## Inventário de endpoints — 219 rotas (`api/v1`)

### Públicas (sem auth)
- Catálogo (throttle 120/min): `/home`, `/navigation`, `/catalog/snapshot`, `/products*`, `/categories*`, `/collections*`, `/pages/{slug}`
- `/products/{slug}/fit` (POST, 30/min), `/products/suggest`
- Marketing: `/campaigns/live` (60), `/campaigns/{id}/events` (60), `/newsletter` (5), `/contact` (3)
- Frete/CEP: `/shipping/quote` (30), `/zip-codes/{cep}` (60)
- Webhooks (HMAC, sem token): `/webhooks/shipping/{carrier}`, `/webhooks/superfrete`, `/webhooks/mercadopago` (120)
- Cupom: `/coupons/{code}` (60)
- **Auth** (público): `/auth/register` (10), `/auth/login` (10), `/auth/forgot-password` (5), `/auth/reset-password` (5); idem `/admin/auth/*`
- **Carrinho/Pedido guest**: `/cart/preview` (30), `POST /orders` (10), `/orders/{id}/receipt` (30), `/orders/{id}/cancel` (10), `/orders/{id}/payment-simulation`
- `/checkout/email-has-account` (30)

### Autenticadas (`auth:sanctum`)
- `/auth/logout`, `/auth/me`, `/checkout/profile`
- `/account/*` — profile, password, preferences, export, data-deletion, addresses, favorites, cart, emails, orders, returns, reviews

### Admin (`auth:sanctum` + `admin.role`) — prefixo `/admin`
- ~160 rotas: orders, deliveries/shipments, returns, invoices, inventory, finance/expenses, notifications, products, categories, collections, size-tables, coupons, banners, campaigns, content/policies, reviews, uploads/media, customers, recurring-customers, gift-rules, emails/email-templates, privacy-requests (LGPD), team, audit, settings (store/payment/shipping), me (profile/preferences/password)
- **Sem throttle explícito** nas rotas admin (só auth+role).

### Observações de rate limiting
- Nenhuma rota autenticada (account/admin) tem `throttle` por-usuário.
- IDs de pedido = UUID (`HasUuids`) → enumeração inviável.