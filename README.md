<div align="center">
  <img src="public/favicon.svg" alt="RAJASH Logo" width="84" />
  <h1>RAJASH</h1>
  <p><strong>Full-Stack SME Finance, Receivables &amp; Reporting Platform (Asah 2026 — Dicoding x GoTo Capstone)</strong></p>
  <p>
    <a href="#project-overview">Overview</a> ·
    <a href="#features">Features</a> ·
    <a href="#tech-stack">Tech Stack</a> ·
    <a href="#screenshots">Screenshots</a> ·
    <a href="#installation">Installation</a> ·
    <a href="#testing">Testing</a>
  </p>
</div>

---

## Project Overview

**RAJASH** is a full-stack financial management, expense tracking, customer receivables (*piutang*), and reporting platform built for **Depot Air Minum Isi Ulang RAJASH** (Ulee Kareng, Banda Aceh). Developed in **Asah 2026 — Dicoding x GoTo (Team A26-CS148)**, it pairs a **React 18 + Vite** SPA frontend with a **Laravel 13 Sanctum REST API** (`/api/v1`) and a **Python** AI/ML microservice (`ai-service/`).

---

## Features

- **Period Financial Recap & Cashflow (`BR-02` & `BR-04`):** Daily, weekly, and monthly summaries of actual cash inflow (*Cash Sales + Receivables Settlements*), operational expenses, net cash profit, and active receivables.
- **Income & Credit Receivables (`FR-INC`, `FR-DUP`, `FR-RCV`):** Records cash and credit gallon sales (*Air Mineral* vs *Air RO*), flags potential duplicate transactions, auto-creates receivable ledgers, and tracks partial/full installments until settled (`Lunas`).
- **Operational Expense Tracking (`FR-EXP`):** Tracks 6 operational categories (*BBM Becak, Servis Kendaraan, Penggantian Oli, Perbaikan Ban, Pembelian Pasokan Air, Lainnya*) with chart visualizations.
- **PDF & Excel Report Export:** Generates printable RAJASH-branded **PDF** (`jspdf` + `jspdf-autotable`) and **Excel (`.xls`)** financial reports directly from the dashboard.
- **Offline Demo Fallback:** Includes a `localStorage` demo mode for evaluation without a running backend API.

---

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend SPA** | React `18.3` · Vite `5.4` · React Router DOM `v6` · Axios · Bootstrap `5.3` · Phosphor Icons |
| **Report Export** | `jspdf` (`^4.2.1`) · `jspdf-autotable` (`^5.0.9`) · Excel (`.xls`) |
| **Backend REST API** | Laravel `13.x` · PHP `^8.3` · Laravel Sanctum `^4.0` · `FormRequest` validation (`/api/v1/*`) |
| **AI Microservice (`ai-service/`)** | Python · FastAPI (`main.py`, `genai_service.py`) · `scikit-learn` / `joblib` (`model_artifacts.joblib`) · optional Gemini insights |
| **Database** | SQLite / MySQL |
| **Testing & Tooling** | PHPUnit `^12.5` · Laravel Pint `^1.27` · Laravel Herd ready |

---

## Screenshots

| Landing Page | Owner Login |
| :---: | :---: |
| ![RAJASH Landing Page](docs/mockups/mockup-landing.png) | ![RAJASH Login](docs/mockups/mockup-login.png) |

| Dashboard &amp; Financial Recap | Income &amp; Expense Ledger |
| :---: | :---: |
| ![RAJASH Dashboard](docs/mockups/mockup-dashboard.png) | ![RAJASH Transactions](docs/mockups/mockup-transaksi.png) |

| Customer Receivables Management |
| :---: |
| ![RAJASH Receivables](docs/mockups/mockup-piutang.png) |

---

## Installation

### Option A — Laravel Herd (Local Windows/macOS)

1. Point Laravel Herd to the project and open `http://rajash.test`.
2. After modifying React files, run `npm run build` at the root to update the compiled bundle in `backend/public/`.

### Option B — Separate Backend & Frontend Dev Servers

```powershell
# 1. Backend Laravel (/backend)
git clone https://github.com/briandicky09/RAJASH.git
cd RAJASH/backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve

# 2. Frontend React (project root, new terminal)
cd ..
npm install
cp .env.example .env
npm run dev
```

Access the app at `http://localhost:5173`.

---

## Environment Configuration

- **Frontend Root ([`.env.example`](.env.example)):**
  - `VITE_API_BASE_URL` — Base URL of the Laravel REST API (`http://localhost:8000/api/v1`)
- **Backend ([`backend/.env.example`](backend/.env.example)):**
  - `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_URL` — Laravel app settings (`http://localhost:8000`)
  - `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` — `sqlite` locally or MySQL
  - `AI_SERVICE_URL`, `AI_SERVICE_TIMEOUT`, `GEMINI_API_KEY` — Optional AI service connection (`http://127.0.0.1:8001`)
- **AI Service ([`ai-service/.env.example`](ai-service/.env.example)):**
  - `GEMINI_API_KEY` — Optional Google Gemini API key for `/generate-insight`
  - `PORT` — Service port (`8001`)

---

## Usage

1. Sign in via `/login` using seeded backend credentials or click **"Isi Kredensial Demo"** for `localStorage` fallback mode:
   - **Username / Email:** `owner.rajash` or `dedy@rajash-depot.id`
   - **Password:** `rajash2026`
2. Switch between **Harian**, **Mingguan**, and **Bulanan** periods on the Dashboard, record cash/credit gallon sales under **Pemasukan**, log expenses under **Pengeluaran**, manage installments under **Piutang**, and export **PDF** or **Excel** reports.

---

## Testing

```powershell
# Backend PHPUnit tests
cd backend
php artisan test

# Frontend production build (Vercel target)
cd ..
npm run build:vercel
```

**Verified Locally in Audit Session:**
- `backend` `php artisan test`: `2 passed (2 assertions)` (`0.89s`)
- `npm run build:vercel`: passed (`5057` modules transformed, built in `27.64s`)

---

## Project Structure

```text
RAJASH/
├── ai-service/                 # Python AI microservice (main.py, genai_service.py, model_artifacts.joblib)
├── backend/                    # Laravel 13 Sanctum REST API (/api/v1/*), migrations, seeders & PHPUnit tests
├── dataset/                    # Training / reference dataset files
├── dist/                       # Prebuilt Vercel output directory
├── docs/
│   ├── mockups/                # Desktop & mobile UI mockups
│   └── screenshots/            # Raw desktop & mobile viewport captures
├── public/                     # Favicon & static landing assets
├── src/                        # React 18 SPA (components, context, mocks, pages, services, utils)
├── API_CONTRACT.md & PRD.md
└── vite.config.js & vercel.json
```

---

## Authors & Team Attribution

Developed under **Asah 2026 — Dicoding x GoTo (Team A26-CS148)**:
- **Brian Dicky Vanka Andaraneva** — Informatics Student at UPN "Veteran" Jawa Timur *(Frontend & UI/UX)*  
  - GitHub: [github.com/briandicky09](https://github.com/briandicky09)  
  - LinkedIn: [linkedin.com/in/briandicky](https://www.linkedin.com/in/briandicky/)
- **Reinald Oryza Apriancahya** — *(Backend REST API)*
