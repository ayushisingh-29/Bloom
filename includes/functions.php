<?php
const BASE_URL = '/bloom';

// Escape text before printing it (prevents XSS)
function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// Build a link that works from any folder
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}