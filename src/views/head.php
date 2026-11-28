<?php
/** @var string $title  @var string $bodyClass  @var array $css */
$css = $css ?? [];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-path" content="<?= e(base_path()) ?>">
<meta name="theme-color" content="#0f2e1f">
<title><?= e($title ?? 'Glitch\'s Cafeteria') ?> · <?= e(setting('cafeteria_name', "Glitch's Cafeteria")) ?></title>
<link rel="icon" href="<?= e(asset('assets/img/logo.svg')) ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&family=Playfair+Display:ital,wght@0,600;0,700;1,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
<?php foreach ($css as $c): ?><link rel="stylesheet" href="<?= e(asset("assets/css/$c.css")) ?>">
<?php endforeach; ?>
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<div class="toast-wrap" id="toasts" aria-live="polite"></div>
