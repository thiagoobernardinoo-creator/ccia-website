<?php
/**
 * Plugin Name: CCIA — Núcleo de Conteúdo
 * Description: Tipos de conteúdo, campos acadêmicos e configurações do portal CCIA. Independente do tema.
 * Version: 0.2.0
 * Requires PHP: 8.0
 * Text Domain: ccia-core
 */
if (!defined('ABSPATH')) { exit; }

define('CCIA_CORE_VERSION', '0.2.0');
require_once __DIR__ . '/includes/content-types.php';
require_once __DIR__ . '/includes/meta-fields.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/public-data.php';

register_activation_hook(__FILE__, static function () {
    ccia_register_content_types();
    ccia_seed_courses();
    flush_rewrite_rules();
});
register_deactivation_hook(__FILE__, 'flush_rewrite_rules');
