<?php
// config.local.example.php
// HOSTING: copy this file to config.local.php (same folder as config.php) and fill in the
// values your web host shows for your MySQL database. Do NOT commit config.local.php.
define('DB_HOST', 'sqlXXX.example-host.com');   // MySQL hostname from the host's control panel
define('DB_NAME', 'your_database_name');         // full database name (often has a prefix)
define('DB_USER', 'your_database_user');         // MySQL username
define('DB_PASS', 'your_database_password');     // MySQL password
define('APP_ENV', 'production');                 // hides technical errors from visitors
