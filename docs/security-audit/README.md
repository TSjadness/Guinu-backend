# Auditoria de Segurança — Guinnu Atacadão API

Registro vivo da auditoria. Atualizado a cada rodada de verificação.

- **Branch:** `security/spa-cookie-auth`
- **Início:** 2026-12-17
- **Escopo:** Laravel 13.45 API, Sanctum (SPA cookie + Bearer), MySQL, storage local, SPA React/Next.
- **Regra:** nenhum arquivo de aplicação alterado até autorização da fase de correção.

## Arquivos

| Arquivo | Conteúdo |
|---|---|
| [01-inventory.md](01-inventory.md) | Ambiente, versões, inventário de 219 endpoints, config relevante |
| [02-findings.md](02-findings.md) | Registro de vulnerabilidades (ID, severidade, evidência, correção) |
| [03-verified-clean.md](03-verified-clean.md) | Itens verificados e considerados seguros (não mexer) |
| [05-corrections.md](05-corrections.md) | Correções aplicadas (Fase 13) + revalidação (Fase 14) |

## Status por fase

| Fase | Tema | Status |
|---|---|---|
| 1 | Recon / inventário | ✅ concluída |
| 2 | Autenticação Sanctum | ✅ login/logout/register/reset/forgot revisados |
| 3 | Rate limiting | 🟡 estático feito; testes dinâmicos (F11) pendentes |
| 4 | Upload de arquivos | ✅ UploadService revisado (M4 + CVE FileBag em A1) |
| 5 | MySQL / SQLi / mass assignment | ✅ SQLi limpo; mass-assignment latente (B1) |
| 6 | Controle de acesso (IDOR/BOLA/BFLA) | ✅ account/returns/cart/reviews/privacy ok; M1 convidado |
| 7 | OWASP API Top 10 | ✅ mapeado nos findings (API1=M1, API2 ok, API4=B2, API8=A1/M3/B5/B6) |
| 8 | Outras vulns (SSRF/XSS/etc) | ✅ SSRF descartado; headers=B5 |
| 9 | Produção / config | ✅ estático (M3/B3/B6); confirmação no deploy |
| 10 | Dependências / análise estática | ✅ `composer audit` (A1 resolvido, audit limpo) |
| 11 | Testes de segurança | ✅ feature tests (401/403/422/webhook/headers/mass-assignment); 429/ZAP em staging |
| 12 | Relatório | ✅ neste diretório |
| 13 | Correção | ✅ A1/M1/M2/M4/B1/B2/B3/B4/B5 no código; M3/B6 = deploy, B3 só define env ([05](05-corrections.md)) |
| 14 | Revalidação | ✅ 476/476 verde, `composer audit` limpo, pint limpo |

## Classificação de severidade

CRÍTICA · ALTA · MÉDIA · BAIXA · INFORMATIVA
Tipos: `confirmada` · `potencial` · `config insegura` · `boa prática` · `não verificável`</invoke>
