<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\OpenApiVersion;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;

return [
    'api_path' => 'api/v1',

    'api_domain' => null,

    'export_path' => 'api.json',

    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    'openapi_version' => OpenApiVersion::V3_1,

    'info' => [
        'version' => env('API_VERSION', '1.0.0'),
        'description' => <<<'MD'
# Guinnu Atacadão API

API REST do sistema Guinnu Atacadão — plataforma de atacado B2C/B2B com painel administrativo completo.

## Autenticação

A autenticação é feita via **Bearer Token** (Laravel Sanctum).

```
Authorization: Bearer {token}
```

Obtenha o token via `POST /auth/login` ou `POST /admin/auth/login`.

## Estrutura

| Prefixo | Descrição |
|---------|-----------|
| `/auth` | Autenticação do cliente |
| `/admin/auth` | Autenticação do administrador |
| `/account` | Área do cliente autenticado |
| `/catalog` | Catálogo público (produtos, categorias, coleções) |
| `/orders` | Pedidos (público + autenticado) |
| `/cart` | Carrinho e preview de preços |
| `/shipping` | Cotação de frete |
| `/admin` | Painel administrativo |

## Respostas de Erro

| Código | Significado |
|--------|-------------|
| `400` | Requisição inválida / dados incorretos |
| `401` | Não autenticado |
| `403` | Sem permissão |
| `404` | Recurso não encontrado |
| `409` | Conflito (ex: e-mail já cadastrado) |
| `422` | Falha de validação |
| `500` | Erro interno |

Erros de validação retornam o formato padrão do Laravel:
```json
{
  "message": "The name field is required.",
  "errors": {
    "name": ["The name field is required."]
  }
}
```

Erros de domínio (`DomainException`) retornam:
```json
{
  "message": "Este produto já foi vendido e não pode ser excluído."
}
```
MD,
    ],

    'ui' => [
        'title' => 'Guinnu Atacadão — API Docs',
    ],

    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    'renderer' => 'scalar',

    'renderers' => [
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'light',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'include',
            'layout' => 'responsive',
            'router' => 'hash',
        ],
        'scalar' => [
            'view' => 'scramble::scalar',
            'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference',
            'theme' => 'default',
            'proxyUrl' => 'https://proxy.scalar.com',
            'darkMode' => false,
            'showDeveloperTools' => 'never',
            'agent' => ['disabled' => true],
            'credentials' => 'include',
        ],
        'fabric' => [
            'view' => 'scramble::fabric',
        ],
    ],

    'servers' => null,

    'enum_cases_description_strategy' => 'description',

    'enum_cases_names_strategy' => false,

    'enum_cases_auto_description_strategy' => 'sentence',

    'flatten_deep_query_parameters' => true,

    'middleware' => [
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    'security_strategy' => MiddlewareAuthSecurityStrategy::class,
];
