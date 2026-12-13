<?php
// General settings for the whole app
const APP_NAME  = 'Bloom';
const APP_DEBUG = false; // false = never show technical errors on screen

date_default_timezone_set('Asia/Kolkata');

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

// Runs when an error is not handled anywhere else
set_exception_handler(function (Throwable $e): void {
    // Full details go to the server log, for the developer
    error_log('Bloom error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    http_response_code(500);

    // Visitors only see a safe message
    echo APP_DEBUG
        ? htmlspecialchars($e->getMessage())
        : 'Something went wrong. Please try again.';
});