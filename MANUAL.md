# MANUAL — Webhook PaggPix

## Endpoints

| Método | URL                     | Método do Controller | Autenticação      |
| ------ | ----------------------- | -------------------- | ----------------- |
| GET    | `/api/webhooks/paggpix` | `verification`       | Nenhuma (público) |
| POST   | `/api/webhooks/paggpix` | `handle`             | HMAC Signature    |

Rotas definidas em `routes/api.php`.

---

## GET `/api/webhooks/paggpix` — Verificação

### Propósito

A PaggPix envia uma requisição GET com um parâmetro `challenge` para confirmar que o endpoint está ativo e respondendo.

### Fluxo

1. Extrai o query parameter `challenge` (default: string vazia).
2. Registra em log o valor recebido.
3. Retorna o mesmo valor como `text/plain` com status `200`.

### Request

```
GET /api/webhooks/paggpix?challenge=abc123
```

### Response

```http
HTTP/1.1 200 OK
Content-Type: text/plain

abc123
```

---

## POST `/api/webhooks/paggpix` — Notificação de Evento

### Propósito

Recebe notificações de eventos da PaggPix (pagamentos, expirações, cancelamentos).

### Fluxo

1. **Verificação de assinatura** — valida o header `X-PaggPix-Signature` contra o body raw usando HMAC-SHA256 com o token configurado em `services.paggpix.webhook_verify_token`.
    - Se inválido → retorna `401` com `{"error": "Invalid Signature"}`.
    - Se o token não está configurado → sempre retorna `false`.

2. **Parsing do payload** — extrai `event` e `data` do body JSON.

3. **Roteamento por evento** — apenas `PAYMENT` é tratado. Outros tipos são logados e ignorados.

4. **Processamento de pagamento** (`handlePaymentEvent`):
    - Busca `PixTransaction` pelo `pix_id` em `data`.
    - Se não encontrado → log warning, retorna.
    - Busca o `Payment` associado via relação `belongsTo`.

5. **Atualização de status**:

    | Status recebido | Ação                         | Condição                                |
    | --------------- | ---------------------------- | --------------------------------------- |
    | `DONE`          | `payment.status = 'paid'`    | Se status atual é `pending` ou `failed` |
    | `EXPIRED`       | `payment.status = 'expired'` | Se status atual é `pending`             |
    | `CANCELED`      | `payment.status = 'failed'`  | Se status atual é `pending`             |
    | `CANCELLED`     | `payment.status = 'failed'`  | Se status atual é `pending`             |
    | `ACTIVE`        | Log apenas                   | —                                       |
    | outro           | Log apenas                   | —                                       |

6. **Resposta** → `{"status": "received"}` com status `200`. Em erro interno → `500` com `{"error": "Internal Server Error"}`.

### Request

```
POST /api/webhooks/paggpix
Content-Type: application/json
X-PaggPix-Signature: sha256=abc123...

{
  "event": "PAYMENT",
  "data": {
    "pix_id": "uuid-do-pix",
    "status": "DONE"
  }
}
```

### Response (sucesso)

```json
{ "status": "received" }
```

### Response (assinatura inválida)

```json
{ "error": "Invalid Signature" }
```

---

## Assinatura HMAC

O token de verificação está em `config/services.php` → `paggpix.webhook_verify_token`.

```php
// app/Services/PaggPixService.php
$calculated = hash_hmac('sha256', $payload, $token);
$received   = preg_replace('/^sha256=/', '', $signature);
return hash_equals($calculated, $received);
```

O header `X-PaggPix-Signature` vem no formato `sha256=<hash>`. O prefixo `sha256=` é removido antes da comparação.

---

## Models Envolvidos

### Payment

- `id`, `sale_id`, `status`, `amount`, `payment_method`
- Relação: `hasMany(PixTransaction)`

### PixTransaction

- `id`, `payment_id`, `pix_id`, `pix_code`, `qr_code_image`, `receivable_value`, `paggpix_fee_percentage`, `paggpix_fee_value`
- Relação: `belongsTo(Payment)`

---

## Configuração

Em `config/services.php`:

```php
'paggpix' => [
    'api_base_url'         => 'https://public-api.paggpix.com',
    'webhook_verify_token' => 'PAGGPIX_WEBHOOK_VERIFY_TOKEN',
],
```
