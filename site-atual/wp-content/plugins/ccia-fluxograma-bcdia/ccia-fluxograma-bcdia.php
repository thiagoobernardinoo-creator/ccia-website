<?php
/**
 * Plugin Name: CCIA — Fluxograma BCDIA
 * Description: Grade interativa BCDIA (PPC versão janeiro/2026). Shortcode [ccia_fluxograma_bcdia].
 * Version: 1.0.0
 * Requires at least: 6.0
 * Text Domain: ccia-bcdia
 */
if (!defined('ABSPATH')) { exit; }
function ccia_bcdia_shortcode() {
    $base = plugin_dir_path(__FILE__);
    $data = [];
    foreach (['bcdia', 'relacoes', 'optativas'] as $slug) {
        $file = $base . 'assets/data/' . $slug . '.json';
        if (!is_readable($file)) return '<p>Dados do fluxograma BCDIA não encontrados.</p>';
        $decoded = json_decode(file_get_contents($file), true);
        if (!is_array($decoded)) return '<p>Dados do fluxograma BCDIA inválidos.</p>';
        $data[$slug] = $decoded;
    }
    wp_enqueue_style('ccia-bcdia-styles', plugins_url('assets/styles.css', __FILE__), [], '1.0.0');
    wp_enqueue_script('ccia-bcdia-app', plugins_url('assets/app.js', __FILE__), [], '1.0.0', true);
    $json = wp_json_encode(['curriculum'=>$data['bcdia'],'relations'=>$data['relacoes'],'options'=>$data['optativas']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    wp_add_inline_script('ccia-bcdia-app', 'window.CCIA_BCDIA_INLINE_DATA = ' . $json . ';', 'before');
    ob_start(); include $base . 'template.php'; return ob_get_clean();
}
add_shortcode('ccia_fluxograma_bcdia', 'ccia_bcdia_shortcode');
