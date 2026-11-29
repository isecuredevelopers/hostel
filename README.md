# Hostel Management System

PHP & MySQL based Hostel & Academics Management System.

## Server Configuration (cPanel / Local)

Sensitive credentials are excluded from version control. Before running on a fresh environment, copy the example config files and fill in your credentials:

1. Copy `includes/config.example.php` to `includes/config.php` and set your MySQL database details (`$servername`, `$username`, `$password`, `$dbname`).
2. Copy `includes/whatsapp_api_config.example.php` to `includes/whatsapp_api_config.php` and set your Meta WhatsApp Cloud API credentials (or configure `WA_*` environment variables).
3. Update `includes/fast2sms_api_config.php` or Notification Settings inside the admin panel if using Fast2SMS.
4. Run the SQL migrations (`database_migration_*.sql` and `migrations/*.php`) against your database if setting up a fresh database.

## cPanel Git™ Version Control Deployment

This repository includes a `.cpanel.yml` file configured to deploy to `/home/qzzbjksj/public_html/`.

1. In **cPanel -> Git™ Version Control**, click **Create**.
2. Set **Clone URL** to `https://github.com/isecuredevelopers/hostel.git`.
3. Set **Repository Path** (e.g. `/home/qzzbjksj/repositories/hostel`) and **Repository Name** (`hostel`).
4. After cloning, open **Manage -> Pull or Deployment** and click **Update from Remote** followed by **Deploy HEAD Commit**.
5. Ensure `/home/qzzbjksj/public_html/includes/config.php` and `/home/qzzbjksj/public_html/includes/whatsapp_api_config.php` exist on the server (`.cpanel.yml` will not overwrite them).
