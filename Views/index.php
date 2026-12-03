<?php
if (!defined('BASE_URL') || !class_exists('Seguridad', false)) { http_response_code(403); exit; }
$base = rtrim(parse_url(BASE_URL, PHP_URL_PATH) ?: '/', '/') . '/assets/';
$asset = static function ($path) use ($base) { return escaparHtml($base . $path); };
?>
<!doctype html>
<html lang="es-MX">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= escaparHtml($data['title']) ?></title>
<link rel="icon" href="<?= $asset('img/favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= $asset('vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= $asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= $asset('vendor/sweetalert2/sweetalert2.min.css') ?>">
<link rel="stylesheet" href="<?= $asset('css/identidad.css') ?>">
<link rel="stylesheet" href="<?= $asset('css/global.css') ?>">
<link rel="stylesheet" href="<?= $asset('css/login.css') ?>">
</head>
<body class="tm-app tm-login">
<main class="tm-login-shell">
<section class="tm-login-brand" aria-label="TallerMecanico">
<div class="tm-brand-content">
<img class="tm-brand" src="<?= $asset('img/logo-dark.svg') ?>" alt="TallerMecanico">
<span class="tm-kicker">GESTIÓN DEL TALLER</span>
<h1>Tu taller,<br>todo bajo control<span>.</span></h1>
<p>Organiza tus servicios, protege tus comprobantes y mantén el contacto con tus clientes.</p>
<ul class="tm-benefits"><li><i class="bi bi-car-front" aria-hidden="true"></i> Clientes y vehículos</li><li><i class="bi bi-shield-check" aria-hidden="true"></i> Refacciones y garantías</li><li><i class="bi bi-calendar-check" aria-hidden="true"></i> Recordatorios de mantenimiento</li></ul>
</div><small class="tm-local"><i class="bi bi-pc-display" aria-hidden="true"></i> Sistema de gestión local</small>
</section>
<section class="tm-login-main" aria-labelledby="login-title">
<div class="tm-login-panel">
<div class="tm-login-icon"><i class="bi bi-person-lock" aria-hidden="true"></i></div>
<p class="tm-kicker">ACCESO AL SISTEMA</p><h2 id="login-title">Bienvenido</h2><p class="tm-muted">Ingresa tus credenciales para continuar.</p>
<form class="tm-login-fields" id="tm-login-form" method="post" action="<?= escaparHtml(mvcEndpoint('Auth/login')) ?>">
<input type="hidden" name="_csrf" value="<?= escaparHtml(Seguridad::token()) ?>">
<p id="tm-login-error" role="alert" hidden></p>
<label for="usuario" class="form-label">Usuario</label><div class="tm-field"><i class="bi bi-person" aria-hidden="true"></i><input id="usuario" name="usuario" required class="form-control" type="text" autocomplete="username" placeholder="Tu usuario" maxlength="60"></div>
<label for="contrasena" class="form-label">Contraseña</label><div class="tm-field"><i class="bi bi-lock" aria-hidden="true"></i><input id="contrasena" name="contrasena" required class="form-control" type="password" autocomplete="current-password" placeholder="Tu contraseña" maxlength="72"><button type="button" id="tm-toggle" aria-controls="contrasena" aria-label="Mostrar contraseña" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button></div>
<button type="submit" class="btn btn-primary tm-login-submit" id="tm-preview-button">Iniciar sesión <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
</form><p class="tm-access-note"><i class="bi bi-shield-lock" aria-hidden="true"></i> Acceso reservado al personal autorizado</p>
</div><footer>TallerMecanico · Gestión de servicios</footer>
</section></main>
<script defer src="<?= $asset('vendor/sweetalert2/sweetalert2.min.js') ?>"></script>
<script defer src="<?= $asset('vendor/gsap/gsap.min.js') ?>"></script>
<script defer src="<?= $asset('vendor/animejs/anime.min.js') ?>"></script>
<script defer src="<?= $asset('js/modules/login.js?v=3041') ?>"></script>
</body></html>
