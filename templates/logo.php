<?php /* Logo do Somalto (SVG inline). O texto usa currentColor para funcionar no tema claro e escuro. */
$logo_id = 'logo-titulo-' . ($GLOBALS['logo_contador'] = ($GLOBALS['logo_contador'] ?? 0) + 1); // id único se o logo aparecer mais de uma vez ?>
<svg class="logo" viewBox="0 0 190 48" role="img" aria-labelledby="<?= $logo_id ?>" xmlns="http://www.w3.org/2000/svg">
  <title id="<?= $logo_id ?>">Somalto</title>
  <rect x="0" y="0" width="48" height="48" rx="12" fill="#0F7B5F"/>
  <rect x="11" y="26" width="7" height="11" rx="2" fill="#FFFFFF"/>
  <rect x="20.5" y="19" width="7" height="18" rx="2" fill="#FFFFFF"/>
  <rect x="30" y="11" width="7" height="26" rx="2" fill="#FFFFFF"/>
  <rect x="8" y="38.5" width="32" height="3" rx="1.5" fill="#D99A00"/>
  <text x="60" y="33" fill="currentColor" font-family="system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif" font-size="27" font-weight="700" letter-spacing="0.5">Somalto</text>
</svg>
