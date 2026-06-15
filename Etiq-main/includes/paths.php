<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
if (!defined('UPLOAD_ROOT')) {
    define('UPLOAD_ROOT', APP_ROOT . '/uploads');
}
if (!defined('UPLOAD_URL_ROOT')) {
    define('UPLOAD_URL_ROOT', 'uploads');
}
if (!defined('INSTALL_SCHEMAS_DIR')) {
    define('INSTALL_SCHEMAS_DIR', APP_ROOT . '/install/schemas');
}
