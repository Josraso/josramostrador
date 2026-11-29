{**
 * josramostrador - cuestionario del carnicero (página suelta, sin la plantilla de la tienda)
 * @author josra
 *}<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Cuestionario del carnicero{if $jrm_name} · {$jrm_name|escape:'html':'UTF-8'}{/if}</title>
<link rel="stylesheet" href="{$jrm_css|escape:'html':'UTF-8'}">
</head>
<body>
<div id="jrs" class="jrs">
  <header class="jrs-top">
    <div class="jrs-top__t">Cuestionario del carnicero</div>
    <div class="jrs-top__s" data-s="saved">Se guarda solo</div>
  </header>
  <div class="jrs-bar"><i data-s="bar"></i></div>
  <main class="jrs-main" data-s="main"><p>Cargando…</p></main>
  <nav class="jrs-nav">
    <button type="button" class="jrs-btn jrs-btn--ghost" data-s="back">← Atrás</button>
    <button type="button" class="jrs-btn" data-s="next">Siguiente →</button>
  </nav>
</div>
<script>window.jrsBoot = {$jrm_boot nofilter};</script>
<script src="{$jrm_js|escape:'html':'UTF-8'}"></script>
</body>
</html>
