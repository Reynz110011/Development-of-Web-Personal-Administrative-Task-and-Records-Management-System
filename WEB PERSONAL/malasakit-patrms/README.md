PATRMS
========

PATRMS is a PHP/MySQL web application for managing administrative records and
document workflows.

Requirements
------------

- PHP 8.2 or newer
- MySQL/MariaDB
- Apache or another PHP-capable web server
- XAMPP is recommended for local development

Setup
-----

1. Copy `config/config.example.php` to `config/config.php`.
2. Update the database and session settings in `config/config.php`.
3. Import `database/schema.sql`, then `database/seed.sql`.
4. Serve the project through Apache at a local URL such as
   `http://localhost/malasakit-patrms/`.
5. Use the credentials provided by the seeded database for local testing.

Development conventions
-----------------------

- PHP API entry points live under `api/` and shared server code under `includes/`.
- Browser API access goes through `assets/js/api.js`; authentication helpers live
  in `assets/js/auth.js`.
- Use parameterized PDO queries for database access.
- Keep new validation values and page sizes in named constants or shared helpers.
- Run PHP syntax checks after PHP changes and JavaScript syntax checks after JS
  changes.