# Cashback API

Real-time promotional cashback service built with Laravel. Handles limited daily rewards with high-concurrency support.

## Setup

```bash
docker compose up -d
docker compose exec laravel.test php artisan test
```

API runs at `http://localhost`
Swagger documentation available at `http://localhost/api/doc`

## Overview

A fintech promotional campaign with the following rules:
- 100 total rewards split across 2 days (50 per day)
- Campaign active only between 09:00 and 20:00
- Each user can claim maximum one reward per day
- First come, first served

## Concurrency handling

The main technical challenge is preventing race conditions when multiple users try to claim the last reward at the same time.

The solution uses two layers:

1. **Redis atomic counter** - acts as a fast gatekeeper. The `DECR` command is atomic, meaning if the counter is at 1 and 100 simultaneous requests come in, only one will get 0 (approved), the rest get negative values (rejected).

2. **Database transaction with row locking** - after Redis approval, we use `SELECT FOR UPDATE` to lock the prize row, mark it as claimed, and create the reward record.

If the database transaction fails after Redis approved, we increment the counter back to maintain consistency between the two systems.

This approach handles thousands of concurrent requests reliably.

## API endpoints

All endpoints except register and login require Bearer token authentication

### Authentication

```bash
# register a new user
curl -X POST http://localhost/api/register \
  -H "Content-Type: application/json" \
  -d '{"name":"John","email":"john@test.com","password":"secret123","password_confirmation":"secret123"}'

# login
curl -X POST http://localhost/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"john@test.com","password":"secret123"}'

# logout
curl -X POST http://localhost/api/logout \
  -H "Authorization: Bearer TOKEN"
```

### Cashback

```bash
# attempt to claim a reward
curl -X POST http://localhost/api/play \
  -H "Authorization: Bearer TOKEN"

# check campaign status and your reward
curl http://localhost/api/status \
  -H "Authorization: Bearer TOKEN"
```

### Response codes for /api/play

| Code | Reason | Description |
|------|--------|-------------|
| 200 | success | Reward claimed, prize details in response |
| 400 | outside_hours | Campaign only runs 09:00-20:00 |
| 400 | no_campaign | No campaign configured for today |
| 409 | already_claimed | User already claimed a reward today |
| 410 | no_rewards_left | All daily rewards have been claimed |

## Localization

Partner names are available in English and German. Use the `Accept-Language` header:

```bash
curl http://localhost/api/status \
  -H "Authorization: Bearer TOKEN" \
  -H "Accept-Language: de"
```

Supported values: `en` (default), `de`

## Database structure

- **users** - authentication via Laravel Sanctum
- **partners** - companies providing the prizes
- **partner_translations** - localized partner names (en, de)
- **prizes** - individual rewards with claimed status
- **rewards** - links users to their claimed prizes
- **campaign_days** - daily configuration (date, hours, reward count)

The rewards table has a unique constraint on `(user_id, reward_date)` to enforce one reward per user per day at database level.

## Project structure

```
app/
├── DTOs/                     # Response data structures
│   ├── CampaignStatusDTO.php
│   ├── ClaimResultDTO.php
│   └── RewardDTO.php
├── Http/
│   ├── Controllers/Api/
│   │   ├── AuthController.php
│   │   └── CashbackController.php
│   ├── Middleware/
│   │   └── SetLocale.php
│   └── Requests/
│       ├── LoginRequest.php
│       └── RegisterRequest.php
├── Models/
│   ├── CampaignDay.php
│   ├── Partner.php
│   ├── PartnerTranslation.php
│   ├── Prize.php
│   ├── Reward.php
│   └── User.php
└── Services/
    └── CashbackService.php   # Core business logic

tests/
├── Feature/
│   ├── CashbackTest.php           # API integration tests
│   └── ConcurrencyStressTest.php  # Race condition tests
└── Unit/
    └── CashbackServiceTest.php    # Service layer tests
```

## Tech stack

- Laravel 12 / PHP 8.4
- MySQL 8.0
- Redis (atomic counters)
- Laravel Sanctum (API authentication)
- Docker via Laravel Sail

## Tests

27 tests with 100 assertions covering:
- Authentication flow (register, login, logout)
- Reward claiming (success and all failure scenarios)
- Concurrency stress tests (multiple users racing for limited rewards)
- Localization (English and German partner names)

```bash
docker compose exec laravel.test php artisan test
```
