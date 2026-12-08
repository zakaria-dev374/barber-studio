# Barber Studio

Web application for barbershop and beauty salon appointment booking and service management, built with PHP, MySQL, HTML5, CSS3, and JavaScript.

## Features

- Browse grooming and salon services with photos and pricing.
- Book appointments online and track booking status from the client portal.
- Manage services, bookings, cancellations, and revenue through the admin dashboard.

## Tech Stack

- **Backend:** PHP, MySQL
- **Frontend:** HTML5, CSS3, JavaScript
- **Environment:** XAMPP (Apache & MySQL / phpMyAdmin)

## Project Structure

- `admin/` — Admin dashboard and service/appointment management
- `client/` — Client interface, booking system, and database connection
- `css/` — Stylesheets for page layout and styling
- `database/` — SQL database structure and sample data (`data.sql`)
- `images/` — Service and staff images

## Local Setup

1. Place the project folder inside `htdocs` (for example `C:/xampp/htdocs/barber-studio`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **phpMyAdmin**, create the database, and import `database/data.sql`.
4. Verify database connection settings inside `client/`.
5. Open the application in your browser via `http://localhost/barber-studio/`.
