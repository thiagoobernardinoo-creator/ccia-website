<?php
/**
 * Plugin Name: CCIA — Fluxograma BCC
 * Description: Grade curricular interativa horizontal do BCC. Use o shortcode [ccia_fluxograma_bcc].
 * Version: 1.0.0
 * Requires at least: 6.0
 * Text Domain: ccia-bcc
 */
if (!defined('ABSPATH')) { exit; }
function ccia_bcc_shortcode() {
    $base = plugin_dir_path(__FILE__);
    $data = [];
    foreach (['bcc', 'relacoes', 'optativas'] as $slug) {
        $file = $base . 'assets/data/' . $slug . '.json';
        if (!is_readable($file)) return '<p>Não foi possível carregar os dados do fluxograma.</p>';
        $decoded = json_decode(file_get_contents($file), true);
        if (!is_array($decoded)) return '<p>Dados do fluxograma inválidos.</p>';
        $data[$slug] = $decoded;
    }
    wp_enqueue_style('ccia-bcc-styles', plugins_url('assets/styles.css', __FILE__), [], '1.0.0');
    wp_enqueue_script('ccia-bcc-app', plugins_url('assets/app.js', __FILE__), [], '1.0.0', true);
    $json = wp_json_encode([
        'curriculum'=>$data['bcc'], 'relations'=>$data['relacoes'], 'options'=>$data['optativas']
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    wp_add_inline_script('ccia-bcc-app', 'window.CCIA_BCC_INLINE_DATA = ' . $json . ';', 'before');
    ob_start(); include $base . 'template.php'; return ob_get_clean();
}
add_shortcode('ccia_fluxograma_bcc', 'ccia_bcc_shortcode');
