# TicketApi — SOLID AI Support Ticket REST API (Laravel 12)

A production-oriented, security-hardened **Laravel 12 REST API** for managing customer support tickets with **AI-assisted automated resolution**, similarity-based knowledge reuse, Sanctum token authentication, HMAC-signed webhooks, and Redis caching.

Paired frontend SPA: [**TicketApiVue**](https://github.com/LKiraAhmed/TicketApiVue) (Vue 3 Composition API + Vite + Docker).

---

## Architecture & SOLID Design

```text
app/
├── Contracts/                 # DIP & ISP: Interfaces for Repository, AI Responder & Webhook Dispatcher
├── Repositories/              # SRP: EloquentTicketRepository (all persistence & similarity queries)
├── Services/                  # SRP & OCP: TicketService, OpenAiResponderService, HttpWebhookDispatcherService, AuthService
├── Policies/                  # Authorization: TicketPolicy (strict owner/admin IDOR protection)
├── Http/
│   ├── Controllers/Api/       # Thin controllers delegating to services & returning API Resources
│   ├── Requests/              # Strict FormRequest input validation
│   ├── Resources/             # Versioned JSON transformers (no raw model exposure)
│   └── Middleware/            # SecurityHeaders middleware
```

- **Single Responsibility (SRP):** Controllers stay thin; validation lives in `FormRequest` classes, serialization in `JsonResource` classes, data access in `EloquentTicketRepository`, and business orchestration in `TicketService`.
- **Open/Closed & Dependency Inversion (OCP / DIP):** `TicketService` depends strictly on `TicketRepositoryInterface`, `AiResponderInterface`, and `TicketWebhookDispatcherInterface` bound in `AppServiceProvider`, allowing effortless provider swaps and unit testing with mocks.
- **Smart Knowledge Reuse:** Before invoking OpenAI, `TicketService` checks for previously resolved tickets with high customer ratings (`>= 4/5`) and caches AI responses by SHA-256 normalized prompt keys.

---

## Security Highlights

- **Laravel Sanctum 4** Bearer token authentication protecting all ticket, customer, and contact routes.
- **IDOR Protection:** `TicketPolicy` enforces strict resource ownership on `show`, `update`, `respond`, and `destroy`.
- **Tiered Rate Limiting:** Dedicated limiters for `auth` (`10/min`), `ai` (`20/min`), and general `api` (`60/min`).
- **HTTP Security Headers:** `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `X-XSS-Protection`, and conditional `HSTS`.
- **Signed Outbound Webhooks:** Optional HMAC-SHA256 `X-Webhook-Signature` header when `TICKET_WEBHOOK_SECRET` is set.
- **Strict CORS:** Explicit origin allow-list driven by `CORS_ALLOWED_ORIGINS`.

---

## API Endpoints (`/api`)

| Method | Endpoint | Auth | Description |
| :--- | :--- | :---: | :--- |
| `GET` | `/api/health` | Public | Service health check |
| `POST` | `/api/v1/auth/register` | Public (throttled) | Register agent account & issue Sanctum token |
| `POST` | `/api/v1/auth/login` | Public (throttled) | Authenticate & issue Sanctum token |
| `GET` | `/api/v1/auth/me` | Sanctum | Fetch authenticated user profile |
| `POST` | `/api/v1/auth/logout` | Sanctum | Revoke current access token |
| `GET` | `/api/v1/tickets` | Sanctum | Paginated tickets with `status`, `priority`, `customer_id`, `search` filters |
| `POST` | `/api/v1/tickets` | Sanctum (AI throttled) | Create ticket & generate/reuse AI resolution |
| `GET` | `/api/v1/tickets/{ticket}` | Sanctum + Policy | View single ticket |
| `PATCH` | `/api/v1/tickets/{ticket}` | Sanctum + Policy | Update status, priority, rating, or details |
| `POST` | `/api/v1/tickets/{ticket}/respond` | Sanctum + Policy | Send response & dispatch signed webhook |
| `DELETE` | `/api/v1/tickets/{ticket}` | Sanctum + Policy | Delete ticket |
| `GET` | `/api/v1/customers` | Sanctum | Paginated customers directory |
| `GET` | `/api/v1/contacts` | Sanctum | Paginated customer contacts directory |

---

## Getting Started

### Local Setup
```bash
git clone https://github.com/LKiraAhmed/TicketApi.git
cd TicketApi
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

### Docker
```bash
docker compose up --build
```

### Run Tests & Code Style Check
```bash
php artisan test
./vendor/bin/pint --test
```
