# RPM — Remote Patient Monitoring System
### PHP 8.1+ / MySQL 8.0+

---

## Project Structure

```
rpm/
├── config/
│   ├── app.php          # App constants & settings
│   └── database.php     # DB class (PDO singleton)
├── includes/
│   ├── bootstrap.php    # Autoloader, session, env
│   ├── auth.php         # Session helpers & CSRF
│   └── helpers.php      # Utility functions
├── modules/
│   ├── auth/            AuthService.php
│   ├── patients/        PatientService.php
│   ├── vitals/          VitalService.php
│   ├── alerts/          AlertService.php
│   ├── appointments/    AppointmentService.php
│   └── messages/        MessageService.php
├── api/
│   ├── vitals.php       # REST: GET/POST vitals
│   └── alerts.php       # REST: GET/PATCH alerts
├── public/
│   ├── css/app.css
│   ├── login.php
│   ├── dashboard.php    # Role router → patient/doctor/admin view
│   └── ...              # (appointments, messages, etc.)
└── database/
    └── schema.sql       # Full DB schema + seed
```

---

## Quick Start

### 1 — Database

```bash
mysql -u root -p < database/schema.sql
```

### 2 — Environment (copy & edit)

```bash
cp .env.example .env
```

```
DB_HOST=localhost
DB_PORT=3306
DB_NAME=rpm_db
DB_USER=rpm_user
DB_PASS=strongpassword
APP_URL=http://localhost
APP_ENV=development
MAIL_HOST=smtp.mailtrap.io
MAIL_PORT=587
MAIL_USER=xxx
MAIL_PASS=xxx
```

### 3 — Web server

**Apache** — point DocumentRoot to `rpm/` or configure a VirtualHost.

**PHP built-in (dev only)**:
```bash
php -S localhost:8000 -t rpm/public
```

### 4 — First login

Seed an admin via CLI or update the placeholder in schema.sql:

```php
echo password_hash('Admin@123', PASSWORD_BCRYPT, ['cost' => 12]);
```

Paste that hash into the `INSERT` at the bottom of `schema.sql`, then:

```
URL:  http://localhost/public/login.php
Email: admin@rpm.local
Pass:  Admin@123
```

---

## Key Concepts

### Roles
| Role    | Can do                                           |
|---------|--------------------------------------------------|
| admin   | Manage users, view all data, system config       |
| doctor  | View/manage assigned patients, vitals, alerts    |
| patient | Log own vitals, view history, message doctor     |

### Vitals Logged
- Heart Rate (bpm)
- Systolic / Diastolic BP (mmHg)
- SpO₂ (%)
- Temperature (°C)
- Blood Glucose (mg/dL)
- Weight (kg)

### Alert Flow
1. Patient (or device) POSTs to `api/vitals.php`
2. `VitalService::record()` saves reading
3. `evaluateAlerts()` compares values against per-patient thresholds
4. On breach → row created in `alerts` table → in-app notification to assigned doctor

### REST API
All API endpoints require an active session (cookie-based). CSRF token
must be sent as `_csrf` POST field or `X-CSRF-Token` header for mutating
requests.

```
GET  /api/vitals.php?patient_id=X&from=Y&to=Z
POST /api/vitals.php           { heart_rate, systolic_bp, ... }

GET   /api/alerts.php?unread
PATCH /api/alerts.php          { alert_id: N }
```

---

## Next Steps

- [ ] Build patient dashboard view (`dashboard_patient.php`)
- [ ] Build doctor dashboard view (`dashboard_doctor.php`)
- [ ] Vitals chart page (Chart.js over `/api/vitals.php`)
- [ ] Appointments CRUD UI
- [ ] Messaging inbox UI
- [ ] Email notifications (PHPMailer / Symfony Mailer)
- [ ] Device / IoT ingestion endpoint with API key auth
- [ ] 2FA for doctors
- [ ] PDF report export per patient
