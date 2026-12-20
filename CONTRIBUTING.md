# Contributing to RAJASH

Thank you for contributing to **RAJASH**! Bug fixes, test improvements, and documentation updates are welcome.

## Prerequisites

- **Node.js 22+** & `npm` (frontend)
- **PHP 8.3+** & Composer 2.x (Laravel 13 API in `backend/`)
- **Python 3.11+** (optional, `ai-service/`)

## Local Setup

```bash
git clone https://github.com/<your-username>/RAJASH.git
cd RAJASH

# Frontend
npm ci
npm run dev

# Backend (new terminal)
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

## Quality Checks

```bash
# Frontend production build
npm run build

# Backend tests
cd backend
php artisan test
```

## Pull Request Guidelines

1. Fork this repository and create a focused branch from `main`.
2. Keep pull requests focused on one logical change.
3. Add tests for behavior changes where possible.
4. Never commit `.env` files, secrets, or generated asset churn unrelated to your change.

## License

By contributing to RAJASH, you agree that your contributions are licensed under the [MIT License](LICENSE).
