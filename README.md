# Digital Seva Kendra Management System

An advanced PHP + MySQL starter application for managing a small digital service centre.

## Features
- Admin/operator login with password hashing and role checks
- Customer directory and search
- Service catalogue and fee setup
- Application creation with unique tracking code
- Application status updates
- Payment recording (cash, UPI, card, bank transfer)
- Printable payment receipt
- Date-range business reports and print view
- Responsive dashboard

## Requirements
- Windows 10/11
- XAMPP with PHP 8.0+ and MySQL/MariaDB
- VS Code (or another code editor)
- Modern browser

## Installation (Windows + XAMPP)
1. Install XAMPP from https://www.apachefriends.org/
2. Open XAMPP Control Panel and start **Apache** and **MySQL**.
3. Extract `digital_seva_kendra.zip`.
4. Copy the `digital_seva_kendra` folder into `C:\xampp\htdocs\`.
5. Open `http://localhost/phpmyadmin`.
6. Choose **Import**, select `database/schema.sql`, then click **Import** / **Go**.
7. If your MySQL root account has a password, update `$pass` in `config/database.php`.
8. Open `http://localhost/digital_seva_kendra/setup/create_admin.php` once.
9. Sign in at `http://localhost/digital_seva_kendra/login.php` using:
   - Email: `admin@example.com`
   - Password: `ChangeMe123!`
10. Immediately delete `setup/create_admin.php` and change the initial password by creating a secure admin account workflow before real deployment. The included starter does not yet have a self-service password-change screen.
11. Add operators from **Staff**, configure services, add customers and start recording applications.

## Project structure
```text
digital_seva_kendra/
├── assets/css/style.css
├── assets/js/app.js
├── config/database.php
├── database/schema.sql
├── includes/functions.php
├── includes/header.php
├── includes/footer.php
├── setup/create_admin.php
├── index.php
├── login.php
├── logout.php
├── dashboard.php
├── customers.php
├── services.php
├── application_form.php
├── applications.php
├── payments.php
├── receipt.php
├── reports.php
└── staff.php
```

## Database tables
- `users`: login accounts and roles
- `customers`: customer contact details
- `services`: service names and default fees
- `applications`: tracking ID, customer, service, fee and status
- `payments`: one or more transactions per application
- `activity_logs`: reserved for audit events; audit logging can be extended

## Important production checklist
This is a college-ready local prototype, not a certified government portal or production-hardened public service. Before real deployment:
- Use HTTPS and a properly secured hosting environment.
- Change all default credentials and remove setup scripts.
- Add a password-change/reset workflow, login rate limiting and stronger audit logging.
- Restrict operator actions further if required by your business.
- Add automated database backups and test restoration.
- Define retention and deletion rules; collect only data genuinely required.
- Do not store OTPs, passwords, full Aadhaar numbers, bank credentials or unnecessary identity-document scans.
- Obtain customer consent and follow applicable Indian privacy, cybersecurity and service-provider rules.
- Clearly disclose that the centre is an independent assistance provider unless officially authorised to represent a government service.

## Troubleshooting
- **Database connection failed:** Check MySQL is running and credentials in `config/database.php`.
- **404 Not Found:** Ensure folder is directly under `C:\xampp\htdocs\digital_seva_kendra`.
- **Blank/error page:** Check PHP version and Apache error log in XAMPP.
- **Cannot import SQL:** Open phpMyAdmin and import `database/schema.sql`; ensure MySQL is running.


## Customer accounts and service management (updated)
- Customers can register at `register.php` with a unique username and password, then sign in at `login.php`.
- Passwords are stored as PHP password hashes (never plain text). Customer accounts are linked to their own customer ID.
- Admins can add, edit, activate, and deactivate services from Services. Deactivation keeps historical records.
- Customers see only the active service catalogue and their own wallet activity. Wallet starts at zero; payment gateway / crediting must be integrated and verified separately before real money is accepted.
- For a fresh install, import the updated `database/schema.sql`. If you already imported an older schema, back up the database and run the matching ALTER/CREATE migrations manually or recreate the local demo database.
- Customer registration is a demo account feature. Before public deployment, add email/mobile verification, rate limiting, stronger operational monitoring, HTTPS, backups, privacy notices, and security review.
