# CSV Import — Healthcare Platform

A full-stack CSV import system built with **Laravel** (backend) and **React + Vite** (frontend), running in Docker.

---

## Architecture
React Frontend  →  POST /api/import  →  Laravel API  →  Redis Queue
↓
GET /api/import/{id}  ←  poll      Queue Worker
↓
MySQL (bulk insert)
- **Upload is instant**: API stores the file, dispatches a job, returns `{ import_id }` immediately — no timeout risk.
- **Processing is async**: Queue worker reads CSV in chunks of 500 rows, validates each row, bulk-inserts valid records.
- **Frontend polls** every 2 seconds, showing live progress bar and error table.

---

## Setup

### Prerequisites
- Docker + Docker Compose
- WSL2 (Windows)

### Start

```bash
git clone https://github.com/RichardGagui/csv-import.git
cd csv-import

# Start all containers
docker compose up --build -d

# Generate app key
docker compose exec app php artisan key:generate

# Run migrations
docker compose exec app php artisan migrate
```

| Service | URL |
|---------|-----|
| React Frontend | http://localhost:3000 |
| Laravel API | http://localhost:8000 |

---

## API

### `POST /api/import`
Upload a CSV file for async processing.

**Request**: `multipart/form-data` with field `file` (CSV, max 100MB)

**Response** `202`:
```json
{ "import_id": 1 }
```

---

### `GET /api/import/{id}`
Poll status of an import job.

**Response** `200`:
```json
{
  "import_id": 1,
  "status": "processing",
  "total_rows": 100000,
  "processed_rows": 15000,
  "error_count": 42,
  "errors": [
    { "row": 6, "column": "email", "message": "'bad' is not a valid email address." }
  ]
}
```

Status values: `queued` → `processing` → `completed` | `failed`

---

## CSV Format

| Column | Type | Validation |
|--------|------|------------|
| `patient_id` | String | Required. Alphanumeric, 6–20 chars. Unique within file. |
| `full_name` | String | Required. Max 200 chars. |
| `email` | String | Required. Valid email. Unique within file. |
| `appointment_date` | DateTime | Required. ISO 8601. Must be future date. |
| `visit_type` | Enum | Required. One of: `new_patient`, `follow_up`, `urgent`, `telehealth`. |

Sample file: `sample_appointments.csv`

---

## Running Tests

```bash
docker compose exec app php artisan test
```

---

## Trade-offs

**Flat memory usage**
`fgetcsv()` loop reads one row at a time — memory usage is constant regardless of file size (1K or 100K rows).

**File-level uniqueness**
`patient_id` and `email` uniqueness tracked via PHP arrays. For 100K rows ~10–15MB RAM — acceptable. For 500K+ rows, Redis sets would be better (TODO).

**Bulk inserts**
Valid rows buffered into chunks, flushed with single `DB::table()->insert()` every 500 rows. Keeps DB round-trips at `total_rows / 500`.

**Error payload cap**
Status endpoint returns max 100 errors per response. Full count always accurate via `error_count`. Pagination is a TODO.

---

## TODO
- Supervisor config for queue worker
- Paginate errors response
- Redis-based uniqueness tracking for very large files
- Rate limiting on upload endpoint